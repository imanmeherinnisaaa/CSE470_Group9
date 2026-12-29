<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RescheduleProposal extends Model
{
    public const PENDING = 'pending';
    public const ACCEPTED = 'accepted';
    public const COUNTERED = 'countered';
    public const DECLINED = 'declined';
    public const EXPIRED = 'expired';

    protected $fillable = [
        'match_id', 'parent_id', 'proposed_by', 'responder_id',
        'original_slot_id', 'proposed_slot_id',
        'original_time', 'proposed_time', 'status', 'expires_at', 'responded_at',
    ];

    protected $casts = [
        'original_time' => 'datetime',
        'proposed_time' => 'datetime',
        'expires_at'    => 'datetime',
        'responded_at'  => 'datetime',
    ];

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_id');
    }

    public function originalSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class, 'original_slot_id');
    }

    public function proposedSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class, 'proposed_slot_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
