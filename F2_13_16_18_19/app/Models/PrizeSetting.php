<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F18: prize pool, payout type and placement percentages for one tournament.
 * Once finalized_at is set the settings (and the ledger) are locked.
 */
class PrizeSetting extends Model
{
    public const DEFAULT_PERCENTAGES = [50, 30, 20];

    protected $fillable = ['tournament_id', 'prize_pool', 'prize_type', 'payout_percentages', 'finalized_at'];

    protected $casts = [
        'prize_pool'         => 'integer',
        'payout_percentages' => 'array',
        'finalized_at'       => 'datetime',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function isFinalized(): bool
    {
        return $this->finalized_at !== null;
    }

    public function percentages(): array
    {
        return $this->payout_percentages ?: self::DEFAULT_PERCENTAGES;
    }
}
