<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/**
 * F16. Every trigger (observers, check-in, reschedule, disputes) goes through notify(),
 * so no message-building or persistence logic lives in controllers or other features.
 */
class NotificationService
{
    public function notify(User $user, string $type, string $message, ?int $matchId = null): AppNotification
    {
        if (! in_array($type, AppNotification::TYPES, true)) {
            throw new InvalidArgumentException("Unknown notification type: {$type}");
        }

        return AppNotification::create([
            'user_id'  => $user->id,
            'type'     => $type,
            'message'  => $message,
            'match_id' => $matchId,
        ]);
    }

    /** @param iterable<User> $users */
    public function notifyMany(iterable $users, string $type, string $message, ?int $matchId = null): void
    {
        foreach ($users as $user) {
            $this->notify($user, $type, $message, $matchId);
        }
    }

    /**
     * Who should hear about an entry: the player for solo entries, the team captain for team entries
     * (entries.user_id is null for team entries).
     */
    public function recipientForEntry(Entry $entry): ?User
    {
        return $entry->user ?? $entry->team?->captain;
    }

    public function notifyEntry(Entry $entry, string $type, string $message, ?int $matchId = null): ?AppNotification
    {
        $user = $this->recipientForEntry($entry);

        return $user ? $this->notify($user, $type, $message, $matchId) : null;
    }

    public function listFor(User $user, int $perPage = 15): LengthAwarePaginator
    {
        return AppNotification::forUser($user->id)->latest('id')->paginate($perPage);
    }

    public function unreadCount(User $user): int
    {
        return AppNotification::forUser($user->id)->unread()->count();
    }

    /** Returns false (and changes nothing) if the notification belongs to someone else. */
    public function markRead(AppNotification $notification, User $user): bool
    {
        if ($notification->user_id !== $user->id) {
            return false;
        }

        if (! $notification->isRead()) {
            $notification->update(['read_at' => now()]);
        }

        return true;
    }

    public function markAllRead(User $user): int
    {
        return AppNotification::forUser($user->id)->unread()->update(['read_at' => now()]);
    }
}
