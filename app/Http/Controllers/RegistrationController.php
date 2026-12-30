<?php

namespace App\Http\Controllers;

use App\Models\Tournament;

class RegistrationController extends Controller
{
    /** The organizer opens entry for a tournament (draft -> registration). */
    public function open(Tournament $tournament)
    {
        abort_unless(auth()->id() === $tournament->organizer_id, 403);

        if ($tournament->status === 'draft') {
            $tournament->forceFill(['status' => 'registration'])->save();
        }

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('status', 'Registration is open. Players can now enter.');
    }
}