<?php

namespace App\Http\Controllers;

use App\Services\SeasonLeaderboardService;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    public function index(Request $request, SeasonLeaderboardService $service)
    {
        $year = (int) $request->query('year', now()->year);

        abort_unless($year >= 2000 && $year <= now()->year, 404);

        $players = $service->leaderboard($year);

        return view('leaderboard.index', compact('players', 'year'));
    }
}
