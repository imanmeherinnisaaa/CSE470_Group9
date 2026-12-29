<?php

namespace App\Observers;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Services\NotificationService;

/**
 * F16 trigger: reacts to GameMatch status changes so the features that change a match
 * (F6 scheduling, F8 result reporting, F9 disputes) never need to know about notifications.
 *
 * CONTRACT with the GameMatch model (owned by F4/F6/F8): columns entry_a_id, entry_b_id and status.
 * Status strings are the two constants below; change them here if your team uses different words.
 */
class GameMatchObserver
{
    public const STATUS_READY = 'ready';
    public const STATUS_CONFLICTING = 'conflicting';

    public function __construct(private NotificationService $notifications)
    {
    }

    public function updated(GameMatch $match): void
    {
        if (! $match->wasChanged('status')) {
            return;
        }

        [$type, $message] = match ($match->status) {
            self::STATUS_READY => [
                AppNotification::MATCH_READY,
                "Your match #{$match->id} is ready to play.",
            ],
            self::STATUS_CONFLICTING => [
                AppNotification::RESULT_DISPUTED,
                "The reported result for match #{$match->id} conflicts and has been disputed.",
            ],
            default => [null, null],
        };

        if ($type === null) {
            return;
        }

        $entries = Entry::with('user', 'team.captain')
            ->whereIn('id', array_filter([$match->entry_a_id, $match->entry_b_id]))
            ->get();

        foreach ($entries as $entry) {
            $this->notifications->notifyEntry($entry, $type, $message, $match->id);
        }
    }
}
