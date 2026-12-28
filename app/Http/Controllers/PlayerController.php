<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PlayerStatsService;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    /** Profile page for one player. */
    public function show(User $user, PlayerStatsService $stats)
    {
        return view('players.show', [
            'player' => $user,
            'summary' => $stats->summary($user),
            'ratings' => $stats->ratingHistory($user),
        ]);
    }

    /** Head-to-head page. Shows results only after two different players are chosen. */
    public function headToHead(Request $request, PlayerStatsService $stats)
    {
        $players = User::whereIn('role', ['player', 'team_captain'])
            ->orderBy('name')
            ->get();

        $a = null;
        $b = null;
        $h2h = null;

        if ($request->filled('player1') && $request->filled('player2')) {
            $validated = $request->validate([
                'player1' => ['required', 'integer', 'exists:users,id'],
                'player2' => ['required', 'integer', 'exists:users,id', 'different:player1'],
            ]);

            $a = User::findOrFail($validated['player1']);
            $b = User::findOrFail($validated['player2']);
            $h2h = $stats->headToHead($a, $b);
        }

        return view('players.head-to-head', compact('players', 'a', 'b', 'h2h'));
    }
}