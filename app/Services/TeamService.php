<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Column;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TeamService
{
    /**
     * @var list<array{name: string, type: string}>
     */
    private const DEFAULT_COLUMNS = [
        ['name' => 'To Do', 'type' => 'todo'],
        ['name' => 'In Progress', 'type' => 'in_progress'],
        ['name' => 'Done', 'type' => 'done'],
    ];

    public function __construct(private ChatService $chatService) {}

    /**
     * The creator joins the team, switches to it, and the team is seeded with the default
     * board columns and a public "general" channel.
     */
    public function create(string $name, User $creator): Team
    {
        $team = Team::create(['name' => $name]);

        TeamMembership::create([
            'team_id' => $team->id,
            'user_id' => $creator->id,
        ]);

        $creator->update(['team_id' => $team->id]);

        $this->createDefaultColumns($team);
        $this->createDefaultChannel($team, $creator);

        return $team;
    }

    public function rename(Team $team, string $name): void
    {
        $team->update(['name' => $name]);
    }

    /**
     * Runs in a transaction; the attachment files are removed from disk only once it has committed.
     */
    public function delete(Team $team): void
    {
        $attachmentPaths = DB::transaction(function () use ($team): array {
            $attachmentPaths = $this->deleteAttachments($team);

            User::query()->where('team_id', $team->id)->update(['team_id' => null]);
            Conversation::query()->where('team_id', $team->id)->delete();

            $team->delete();

            return $attachmentPaths;
        });

        Storage::disk('local')->delete($attachmentPaths);
    }

    public function setActiveTeam(User $user, Team $team): void
    {
        $user->update(['team_id' => $team->getKey()]);
    }

    public function currentTeam(User $user): ?Team
    {
        if ($user->team_id === null) {
            return null;
        }

        return $user->team()->with('memberships.user')->first();
    }

    /**
     * The team only becomes the user's active team when they have none yet.
     */
    public function addMember(Team $team, User|int $user): User
    {
        $member = $user instanceof User ? $user : User::query()->findOrFail($user);

        TeamMembership::firstOrCreate([
            'team_id' => $team->id,
            'user_id' => $member->id,
        ]);

        if ($member->team_id === null) {
            $member->update(['team_id' => $team->id]);
        }

        return $member;
    }

    public function removeMember(Team $team, User $user): void
    {
        TeamMembership::query()
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->delete();

        if ($user->team_id === $team->id) {
            $user->update(['team_id' => null]);
        }

        $this->pruneChannelAccess($user);
    }

    public function promoteToAdmin(User $user): void
    {
        $user->update(['role' => 'admin']);
    }

    /**
     * The demoted user keeps an explicit membership of the given team, since they no longer
     * implicitly belong to every team.
     */
    public function demoteToMember(User $user, ?Team $team = null): void
    {
        if ($team !== null) {
            $this->addMember($team, $user);
        }

        $user->update(['role' => 'member']);

        // Privileged users were auto-joined to the channels of every team.
        $this->pruneChannelAccess($user);
    }

    /**
     * @return EloquentCollection<int, Team>
     */
    public function listForSettings(User $user): EloquentCollection
    {
        return $user->accessibleTeamsQuery()
            ->withCount('users')
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Privileged users implicitly belong to every team, so they are always
     * listed even when they have no explicit membership.
     *
     * @return list<array{id: int, name: string, email: string, role: string}>
     */
    public function members(Team $team): array
    {
        $fromMemberships = $team->memberships->map(
            fn (TeamMembership $membership): array => $this->memberRow($membership->user),
        );

        $privileged = User::query()
            ->whereIn('role', ['owner', 'admin'])
            ->whereNotIn('id', $fromMemberships->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $user): array => $this->memberRow($user));

        return $fromMemberships->concat($privileged)->sortBy('name')->values()->all();
    }

    /**
     * @return list<array{id: int, name: string, email: string}>
     */
    public function availableUsers(Team $team): array
    {
        $memberIds = array_column($this->members($team), 'id');

        return User::query()
            ->whereNotIn('id', $memberIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->all();
    }

    private function createDefaultColumns(Team $team): void
    {
        foreach (self::DEFAULT_COLUMNS as $index => $column) {
            Column::create([
                'team_id' => $team->id,
                'name' => $column['name'],
                'type' => $column['type'],
                'order' => $index + 1,
            ]);
        }
    }

    private function createDefaultChannel(Team $team, User $creator): void
    {
        $channel = Conversation::create([
            'team_id' => $team->id,
            'type' => 'channel',
            'name' => 'general',
            'description' => "General discussion for {$team->name}",
            'is_private' => false,
            'created_by' => $creator->id,
        ]);

        $memberIds = User::inTeam($team->id)->pluck('id')->push($creator->id)->unique();

        foreach ($memberIds as $memberId) {
            ConversationParticipant::firstOrCreate(
                ['conversation_id' => $channel->id, 'user_id' => $memberId],
                ['role' => $memberId === $creator->id ? 'admin' : 'member'],
            );
        }
    }

    /**
     * Tasks and channel messages are removed by foreign key cascades, but their
     * polymorphic attachments are not, so they are deleted explicitly first.
     *
     * @return list<string> the stored paths of the deleted attachments
     */
    private function deleteAttachments(Team $team): array
    {
        $taskIds = Task::query()->where('team_id', $team->id)->select('id');
        $messageIds = Message::withTrashed()
            ->whereIn('conversation_id', Conversation::query()->where('team_id', $team->id)->select('id'))
            ->select('id');

        return [
            ...Attachment::deleteFor(Task::class, $taskIds),
            ...Attachment::deleteFor(Message::class, $messageIds),
        ];
    }

    /**
     * Removes the user from the channels of teams they can no longer access, then makes
     * sure each of those channels still has an admin.
     */
    private function pruneChannelAccess(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $conversationIds = ConversationParticipant::query()
                ->where('user_id', $user->id)
                ->whereHas('conversation', fn ($query) => $query
                    ->where('type', 'channel')
                    ->whereNotNull('team_id')
                    ->whereNotIn('team_id', $user->accessibleTeamsQuery()->select('teams.id')))
                ->pluck('conversation_id');

            if ($conversationIds->isEmpty()) {
                return;
            }

            ConversationParticipant::query()
                ->where('user_id', $user->id)
                ->whereIn('conversation_id', $conversationIds)
                ->delete();

            Conversation::query()
                ->whereKey($conversationIds)
                ->get()
                ->each(fn (Conversation $conversation) => $this->chatService->ensureAdmin($conversation));
        });
    }

    /**
     * @return array{id: int, name: string, email: string, role: string}
     */
    private function memberRow(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }
}
