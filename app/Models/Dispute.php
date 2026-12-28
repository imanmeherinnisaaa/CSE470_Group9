<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispute extends Model
{
    public const OPEN = 'open';
    public const RESOLVED = 'resolved';

    protected $fillable = [
        'game_match_id',
        'status',
        'evidence_deadline',
        'winner_entry_id',
        'ruled_by',
        'ruling',
    ];

    protected $casts = [
        'evidence_deadline' => 'datetime',
    ];

    public function gameMatch(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class, 'game_match_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(Evidence::class)->orderBy('id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winner_entry_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function deadlinePassed(): bool
    {
        return now()->greaterThan($this->evidence_deadline);
    }
}