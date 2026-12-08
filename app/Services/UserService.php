<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public function __construct(private ChatService $chatService) {}

    /**
     * @return list<array{id: int, name: string, email: string, role: string}>
     */
    public function list(): array
    {
        return User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
            ])
            ->all();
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

        return User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
        ]);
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
     * were in are collected first to make sure each keeps an admin. Runs in a transaction.
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $conversationIds = $user->conversations()->pluck('conversations.id');

            $user->delete();

            Conversation::query()
                ->whereKey($conversationIds)
                ->get()
                ->each(fn (Conversation $conversation) => $this->chatService->ensureAdmin($conversation));
        });
    }

    /**
     * The current owner steps down to admin.
     */
    public function transferOwnership(User $currentOwner, int $targetId): User
    {
        $target = User::query()->findOrFail($targetId);

        $currentOwner->update(['role' => 'admin']);
        $target->update(['role' => 'owner']);

        return $target;
    }
}
