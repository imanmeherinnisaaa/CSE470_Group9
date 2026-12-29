<?php

namespace App\Models;

use App\Models\Concerns\HasEntryRules;
use App\Services\TournamentConfigurationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    use HasEntryRules;

    protected $fillable = [
        'name', 'game', 'format', 'min_participants', 'max_participants', 'swiss_rounds',
        'best_of', 'rules', 'registration_opens_at', 'registration_closes_at',
        'starts_at', 'ends_at', 'status', 'organizer_id', 'bracket_generated_at',
        'entry_opens_at', 'entry_closes_at', 'min_rating', 'max_rating',
        'entry_type', 'team_size', 'roster_lock_at',
    ];

    protected $casts = [
        'registration_opens_at' => 'datetime',
        'registration_closes_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'bracket_generated_at' => 'datetime',
        'entry_opens_at' => 'datetime',
        'entry_closes_at' => 'datetime',
        'roster_lock_at' => 'datetime',
        'min_rating' => 'integer',
        'max_rating' => 'integer',
        'team_size' => 'integer',
    ];
        /** F20: once archived, the tournament can no longer be changed or deleted. */
    protected static function booted(): void
    {
        static::updating(function (Tournament $t) {
            if ($t->getOriginal('status') === 'archived') {
                throw new \RuntimeException('This tournament is archived and read-only.');
            }
        });

        static::deleting(function (Tournament $t) {
            if ($t->status === 'archived') {
                throw new \RuntimeException('This tournament is archived and read-only.');
            }
        });
    }
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(GameMatch::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(Station::class);
    }

    public function timeSlots(): HasMany
    {
        return $this->hasMany(TimeSlot::class);
    }

    public function isElimination(): bool
    {
        return in_array($this->format, ['single_elimination', 'double_elimination'], true);
    }

    public function isLocked(): bool
    {
        return $this->matches()->exists();
    }

    public function formatLabel(): string
    {
        return TournamentConfigurationService::FORMATS[$this->format] ?? $this->format;
    }
}
