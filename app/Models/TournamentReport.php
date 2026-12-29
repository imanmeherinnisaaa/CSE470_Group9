<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentReport extends Model
{
    protected $fillable = [
        'tournament_id', 'champion_entry_id', 'champion_name',
        'total_matches', 'forfeit_count', 'no_show_count', 'no_show_rate',
        'average_match_minutes', 'duration_sample', 'upset_count',
        'champion_path', 'upsets', 'generated_at', 'archived_at', 'archived_by',
    ];

    protected $casts = [
        'champion_path' => 'array',
        'upsets' => 'array',
        'generated_at' => 'datetime',
        'archived_at' => 'datetime',
        'no_show_rate' => 'float',
        'average_match_minutes' => 'float',
    ];

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
