<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchForfeit extends Model
{
    protected $fillable = [
        'tournament_id', 'game_match_id', 'forfeiting_entry_id', 'winner_entry_id',
        'reason', 'triggered_by', 'processed_at',
    ];

    protected $casts = ['processed_at' => 'datetime'];

    public function gameMatch(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class);
    }

    public function forfeitingEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'forfeiting_entry_id');
    }

    public function winnerEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winner_entry_id');
    }
}
