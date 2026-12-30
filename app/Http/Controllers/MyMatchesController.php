<?php

namespace App\Http\Controllers;

use App\Models\Dispute;
use App\Models\GameMatch;
use App\Models\SuspiciousFlag;
use Illuminate\Http\Request;

class MyMatchesController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $uid = $user->id;

        // Matches this player is in (as a solo player or a team captain).
        $matches = GameMatch::query()
            ->whereIn('status', ['ready', 'conflicting', 'completed'])
            ->where(function ($q) use ($uid) {
                $q->whereHas('entry1', function ($e) use ($uid) {
                    $e->where('user_id', $uid)
                        ->orWhereHas('team', fn ($t) => $t->where('captain_id', $uid));
                })->orWhereHas('entry2', function ($e) use ($uid) {
                    $e->where('user_id', $uid)
                        ->orWhereHas('team', fn ($t) => $t->where('captain_id', $uid));
                });
            })
            ->with(['entry1.user', 'entry2.user', 'tournament'])
            ->orderByDesc('id')
            ->get();

        // Moderators see the open work: disputes to rule on and flags to review.
        $openDisputes = collect();
        $openFlags = collect();

        if ($user->role === 'moderator') {
            $openDisputes = Dispute::where('status', Dispute::OPEN)
                ->with(['gameMatch.entry1', 'gameMatch.entry2', 'gameMatch.tournament'])
                ->orderBy('evidence_deadline')
                ->get();

            $openFlags = SuspiciousFlag::where('status', SuspiciousFlag::OPEN)
                ->with(['gameMatch.entry1', 'gameMatch.entry2'])
                ->orderBy('created_at')
                ->get();
        }

        return view('my-matches.index', compact('matches', 'openDisputes', 'openFlags'));
    }
}