<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * F18: one immutable payout row. Once created it cannot be updated or deleted through Eloquent.
 * (Raw query-builder updates bypass model events; a database trigger would be the stricter option.)
 */
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;   // only created_at exists

    protected $fillable = [
        'tournament_id', 'entry_id', 'user_id', 'team_id',
        'placement', 'amount', 'kind', 'note',
    ];

    protected $casts = [
        'placement' => 'integer',
        'amount'    => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Ledger entries are immutable and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Ledger entries are immutable and cannot be deleted.');
        });
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** Team name for team entries, player name otherwise (reuses F2's Entry::display_name). */
    public function recipientName(): string
    {
        return $this->entry?->display_name ?? 'Unknown entrant';
    }
}
