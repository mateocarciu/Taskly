<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public const SEARCH_PER_PAGE = 50;

    public const MANAGED_PER_PAGE = 10;

    public function __construct(
        private ChatService $chatService,
        private ChannelMembershipService $channelMembership,
        private PresenceService $presence,
    ) {}

    /**
     * Users matched on name or email, for the pickers. A team keeps its members (owners
     * and admins belong to every team), an outside team keeps everyone else; when
     * joining a conversation, its participants are left out and a channel only offers
     * members of its team.
     *
     * @return CursorPaginator<int, User>
     */
    public function search(
        User $user,
        ?string $search = null,
        ?int $teamId = null,
        ?int $outsideTeamId = null,
        ?Conversation $joining = null,
        bool $excludeSelf = false,
        int $perPage = self::SEARCH_PER_PAGE,
    ): CursorPaginator {
        $teamId = $joining ? $joining->team_id : $teamId;

        return User::query()
            ->when($excludeSelf, fn (Builder $query) => $query->whereKeyNot($user->id))
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->whereNameOrEmailContains($search))
            ->when($joining, fn (Builder $query, Conversation $conversation) => $query
                ->whereNotIn('id', $conversation->participants()->select('user_id'))
            )
            ->when($teamId, fn (Builder $query, int $teamId) => $query->inTeam($teamId))
            ->when($outsideTeamId, fn (Builder $query, int $outsideTeamId) => $query
                ->whereNotIn('id', User::query()->inTeam($outsideTeamId)->select('id'))
            )
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate($perPage, ['id', 'name', 'email', 'team_id']);
    }

    /**
     * Every user of the instance, for the user management page.
     *
     * @return LengthAwarePaginator<int, array{id: int, name: string, email: string, role: string}>
     */
    public function paginateForManagement(?string $search = null): LengthAwarePaginator
    {
        return User::query()
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->whereNameOrEmailContains($search))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::MANAGED_PER_PAGE, ['id', 'name', 'email', 'role'])
            ->withQueryString()
            ->through(fn (User $user): array => $user->only(['id', 'name', 'email', 'role']));
    }

    /**
     * @param  array{name: string, email: string, password: string, role: string}  $data
     */
    public function create(array $data, User $actor): User
    {
        // Admins cannot create other admins; only the owner can.
        if ($data['role'] === 'admin' && ! $actor->isOwner()) {
            $data['role'] = 'member';
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
        ]);

        // Admins belong to every channel from the start.
        $this->channelMembership->syncUser($user);

        return $user;
    }

    /**
     * A new email address has to be verified again.
     *
     * @param  array{name: string, email: string}  $data
     */
    public function updateProfile(User $user, array $data): void
    {
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
    }

    public function updatePassword(User $user, string $password): void
    {
        $user->update(['password' => $password]);
    }

    /**
     * Their participations are removed by foreign key cascades, so the conversations they
     * were in are collected first to make sure each keeps an admin. Notifications are
     * polymorphic, with no foreign key to cascade, so they are deleted here. Their
     * contacts are told they went offline. Runs in a transaction.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $conversationIds = $user->conversations()->pluck('conversations.id');

            $user->notifications()->delete();
            $this->presence->forget($user->id);
            $user->delete();

            Conversation::query()
                ->whereKey($conversationIds)
                ->get()
                ->each(fn (Conversation $conversation) => $this->chatService->ensureAdmin($conversation));
        });
    }

    /**
     * The current owner steps down to admin. The new owner belongs to every channel, which
     * they may not have as a member before.
     */
    public function transferOwnership(User $currentOwner, int $targetId): User
    {
        $target = User::query()->findOrFail($targetId);

        $currentOwner->update(['role' => 'admin']);
        $target->update(['role' => 'owner']);

        $this->channelMembership->syncUser($target);

        return $target;
    }
}
