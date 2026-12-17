<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Channels have no admins of their own: owners and admins of the instance manage them
 * and belong to all of them, private ones included. A channel participant's role only
 * mirrors the user's instance role, so member lists can show and sort admins first;
 * permissions always check the instance role itself.
 */
class ChannelMembershipService
{
    public function roleFor(User $user): string
    {
        return $user->isPrivileged() ? 'admin' : 'member';
    }

    /**
     * The participants of a new channel: the creator and the chosen users, the whole team
     * for a public channel, and the owners and admins for a private one.
     *
     * @param  Collection<int, int>  $chosenIds
     * @return list<array{user_id: int, role: string, joined_via_role: bool}>
     */
    public function initialMembers(Conversation $channel, User $creator, Collection $chosenIds): array
    {
        $explicitIds = $chosenIds->map(fn ($id) => (int) $id)->push($creator->id)->unique();

        $implicitIds = $channel->is_private
            ? User::query()->whereIn('role', ['owner', 'admin'])->pluck('id')
            : User::inTeam((int) $channel->team_id)->pluck('id');

        $roles = User::query()
            ->whereKey($explicitIds->merge($implicitIds)->unique()->all())
            ->pluck('role', 'id');

        return $roles
            ->map(fn (string $role, int $userId) => [
                'user_id' => $userId,
                'role' => in_array($role, ['owner', 'admin'], true) ? 'admin' : 'member',
                'joined_via_role' => $channel->is_private && ! $explicitIds->contains($userId),
            ])
            ->values()
            ->all();
    }

    /**
     * Brings a user's channels in line with their instance role, after it changed. Owners
     * and admins join every channel they were not in; a user who loses the role leaves
     * the private channels they only saw through it, and the channels of teams they no
     * longer access. Runs in a transaction.
     */
    public function syncUser(User $user): void
    {
        DB::transaction(function () use ($user): void {
            ConversationParticipant::query()
                ->where('user_id', $user->id)
                ->whereHas('conversation', fn ($query) => $query->where('type', 'channel'))
                ->update(['role' => $this->roleFor($user)]);

            if ($user->isPrivileged()) {
                $this->joinEveryChannel($user);

                return;
            }

            ConversationParticipant::query()
                ->where('user_id', $user->id)
                ->where('joined_via_role', true)
                ->delete();

            $this->pruneInaccessibleChannels($user);
        });
    }

    /**
     * Removes the user from the channels of teams they can no longer access.
     */
    public function pruneInaccessibleChannels(User $user): void
    {
        ConversationParticipant::query()
            ->where('user_id', $user->id)
            ->whereHas('conversation', fn ($query) => $query
                ->where('type', 'channel')
                ->whereNotNull('team_id')
                ->whereNotIn('team_id', $user->accessibleTeamsQuery()->select('teams.id')))
            ->delete();
    }

    private function joinEveryChannel(User $user): void
    {
        $now = now();

        $rows = Conversation::query()
            ->where('type', 'channel')
            ->whereDoesntHave('participants', fn ($query) => $query->where('user_id', $user->id))
            ->get(['id', 'is_private'])
            ->map(fn (Conversation $channel) => [
                'conversation_id' => $channel->id,
                'user_id' => $user->id,
                'role' => 'admin',
                'joined_via_role' => (bool) $channel->is_private,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        foreach ($rows->chunk(500) as $chunk) {
            ConversationParticipant::query()->insert($chunk->values()->all());
        }
    }
}
