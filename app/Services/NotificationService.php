<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

class NotificationService
{
    /**
     * How many notifications the dropdown shows before the user loads more.
     */
    public const PER_PAGE = 5;

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginateFor(User $user): LengthAwarePaginator
    {
        return $user->notifications()->latest()->paginate(self::PER_PAGE);
    }

    public function unreadCountFor(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    public function isOwnedBy(DatabaseNotification $notification, User $user): bool
    {
        return $notification->notifiable()->whereKey($user->getKey())->exists();
    }

    public function markAsRead(DatabaseNotification $notification): void
    {
        $notification->markAsRead();
    }

    public function markAllAsRead(User $user): void
    {
        $user->unreadNotifications()->update(['read_at' => now()]);
    }
}
