<?php

namespace App\Http\Controllers;

use App\Models\Dispute;

class ModeratorController extends Controller
{
    /** Moderator inbox: all open disputes, earliest deadline first. */
    public function index()
    {
        $disputes = Dispute::where('status', Dispute::OPEN)
            ->with('gameMatch')
            ->orderBy('evidence_deadline')
            ->get();

        return view('moderator.index', compact('disputes'));
    }
}