<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameMatch extends Model
{
    protected $table = 'game_matches';
    protected $guarded = [];

    protected $casts = [
        'completed_at' => 'datetime',
        'is_bye' => 'boolean',
        'slot1_empty' => 'boolean',
        'slot2_empty' => 'boolean',
        'check_in_deadline' => 'datetime',
        'entry1_checked_in_at' => 'datetime',
        'entry2_checked_in_at' => 'datetime',
        'is_forfeit' => 'boolean',
    ];
        /** F20: matches of an archived tournament are read-only. */
    protected static function booted(): void
    {
        $guard = function (GameMatch $match) {
            if (Tournament::whereKey($match->tournament_id)->value('status') === 'archived') {
                throw new \RuntimeException('This tournament is archived and read-only.');
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function entry1(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'entry1_id');
    }

    public function entry2(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'entry2_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winner_entry_id');
    }

    /** F6: the time slot this match is scheduled in. */
    public function timeSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class);
    }

    /** F8: the two score reports submitted by the players. */
    public function reports(): HasMany
    {
        return $this->hasMany(MatchReport::class, 'game_match_id');
    }

    public function slotLabel(int $slot): string
    {
        $entry = $slot === 1 ? $this->entry1 : $this->entry2;

        if ($entry) {
            return ($entry->seed ? "#{$entry->seed} " : '') . $entry->display_name;
        }

        return $this->{"slot{$slot}_empty"} ? 'BYE' : 'TBD';
    }

    /** Which slot (1 or 2) an entry occupies in this match, or null if it is not playing here. */
    public function slotOf(int $entryId): ?int
    {
        if ((int) $this->entry1_id === $entryId) {
            return 1;
        }

        if ((int) $this->entry2_id === $entryId) {
            return 2;
        }

        return null;
    }

    /** True while the match is ready and its check-in deadline has not passed. */
    public function isCheckInOpen(): bool
    {
        return $this->status === 'ready'
            && $this->check_in_deadline !== null
            && now()->lt($this->check_in_deadline);
    }
}