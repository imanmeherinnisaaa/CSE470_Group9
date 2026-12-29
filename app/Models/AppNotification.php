<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * F16 Workflow Notifications: one in-app message for one user.
 */
class AppNotification extends Model
{
    public const MATCH_READY = 'match_ready';
    public const OPPONENT_CHECKED_IN = 'opponent_checked_in';
    public const RESULT_DISPUTED = 'result_disputed';
    public const RESCHEDULE_PROPOSED = 'reschedule_proposed';

    public const TYPES = [
        self::MATCH_READY,
        self::OPPONENT_CHECKED_IN,
        self::RESULT_DISPUTED,
        self::RESCHEDULE_PROPOSED,
    ];

    protected $table = 'app_notifications';

    protected $fillable = ['user_id', 'type', 'message', 'match_id', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function typeLabel(): string
    {
        return ucwords(str_replace('_', ' ', $this->type));
    }
}
