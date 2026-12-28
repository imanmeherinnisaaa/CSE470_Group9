<?php

namespace App\Http\Controllers;

use App\Models\Dispute;
use App\Models\GameMatch;
use App\Services\DisputeService;
use Illuminate\Http\Request;

class DisputeController extends Controller
{
    /** Dispute page. Only the two players and moderators can see it. */
    public function show(GameMatch $gameMatch, DisputeService $disputes)
    {
        $dispute = Dispute::where('game_match_id', $gameMatch->id)
            ->with(['evidence.submitter', 'winner.user', 'winner.team'])
            ->first();

        abort_unless($dispute, 404);

        $gameMatch->load(['entry1.team', 'entry1.user', 'entry2.team', 'entry2.user']);

        $user = auth()->user();
        $isPlayer = $disputes->isParticipant($gameMatch, $user);
        $isModerator = $user->role === 'moderator';

        abort_unless($isPlayer || $isModerator, 403);

        return view('disputes.show', compact('gameMatch', 'dispute', 'isPlayer', 'isModerator'));
    }

    /** A player adds evidence. */
    public function evidence(Request $request, GameMatch $gameMatch, DisputeService $disputes)
    {
        $dispute = Dispute::where('game_match_id', $gameMatch->id)->firstOrFail();

        $validated = $request->validate([
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $disputes->addEvidence($dispute, $request->user(), $validated['description']);

        return redirect()
            ->route('disputes.show', $gameMatch)
            ->with('success', 'Your evidence was added.');
    }

    /** A moderator picks the winner. Protected by the moderator role in routes/features.php. */
    public function ruling(Request $request, GameMatch $gameMatch, DisputeService $disputes)
    {
        $dispute = Dispute::where('game_match_id', $gameMatch->id)->firstOrFail();

        $validated = $request->validate([
            'winner_entry_id' => ['required', 'integer'],
            'ruling' => ['required', 'string', 'max:2000'],
        ]);

        $disputes->applyRuling(
            $dispute,
            $request->user(),
            (int) $validated['winner_entry_id'],
            $validated['ruling']
        );

        return redirect()
            ->route('disputes.show', $gameMatch)
            ->with('success', 'Ruling saved. The winner has advanced.');
    }
}