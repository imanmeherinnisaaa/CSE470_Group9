<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** F19: organizer-set limits for reschedule negotiation (defaults apply until the organizer saves). */
class RescheduleSetting extends Model
{
    protected $fillable = ['tournament_id', 'max_proposals', 'response_hours', 'min_notice_hours'];

    protected $casts = [
        'max_proposals'    => 'integer',
        'response_hours'   => 'integer',
        'min_notice_hours' => 'integer',
    ];

    public static function forTournament(Tournament $tournament): self
    {
        return self::firstOrNew(
            ['tournament_id' => $tournament->id],
            ['max_proposals' => 3, 'response_hours' => 24, 'min_notice_hours' => 2]
        );
    }
}
