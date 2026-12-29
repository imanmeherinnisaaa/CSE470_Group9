<?php

namespace App\Observers;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Services\NotificationService;

/**
 * F16 trigger: reacts to GameMatch changes so the features that update a match
 * (F6 scheduling, F7 check-in, F8 result reporting, F9 disputes) never need to know about notifications.
 *
 * CONTRACT with the GameMatch model (owned by F4/F6/F7/F8): columns entry1_id, entry2_id, status,
 * entry1_checked_in_at, and entry2_checked_in_at.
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
        $this->notifyStatusChange($match);
        $this->notifyOpponentCheckedIn($match);
    }

    private function notifyStatusChange(GameMatch $match): void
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
            ->whereIn('id', array_filter([$match->entry1_id, $match->entry2_id]))
            ->get();

        foreach ($entries as $entry) {
            $this->notifications->notifyEntry($entry, $type, $message, $match->id);
        }
    }

    private function notifyOpponentCheckedIn(GameMatch $match): void
    {
        $checks = [
            ['field' => 'entry1_checked_in_at', 'opponent_id' => $match->entry2_id],
            ['field' => 'entry2_checked_in_at', 'opponent_id' => $match->entry1_id],
        ];

        foreach ($checks as $check) {
            $field = $check['field'];
            if (
                ! $check['opponent_id']
                || ! $match->wasChanged($field)
                || $match->getOriginal($field) !== null
                || $match->{$field} === null
            ) {
                continue;
            }

            $opponent = Entry::with('user', 'team.captain')->find($check['opponent_id']);
            if ($opponent) {
                $this->notifications->notifyEntry(
                    $opponent,
                    AppNotification::OPPONENT_CHECKED_IN,
                    "Your opponent has checked in for match #{$match->id}.",
                    $match->id
                );
            }
        }
    }
}
