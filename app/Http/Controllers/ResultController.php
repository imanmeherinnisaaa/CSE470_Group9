<?php

namespace App\Http\Controllers;

use App\Models\GameMatch;
use App\Models\MatchReport;
use App\Services\BracketService;
use App\Services\DisputeService;
use App\Services\MatchRatingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResultController extends Controller
{
    public function create(GameMatch $gameMatch)
    {
        $gameMatch->load(['entry1.team', 'entry1.user', 'entry2.team', 'entry2.user', 'reports']);

        abort_unless(
            $this->canReport($gameMatch->entry1) ||
            $this->canReport($gameMatch->entry2),
            403
        );

        return view('results.create', compact('gameMatch'));
    }

    public function store(
        Request $request,
        GameMatch $gameMatch,
        BracketService $bracketService
    ) {
        $validated = $request->validate([
            'score1' => ['required', 'integer', 'min:0'],
            'score2' => ['required', 'integer', 'min:0'],
        ]);

        if ($validated['score1'] === $validated['score2']) {
            throw ValidationException::withMessages([
                'score2' => 'A match must have a winner. Scores cannot be equal.',
            ]);
        }

        return DB::transaction(function () use (
            $gameMatch,
            $validated,
            $bracketService
        ) {
            $match = GameMatch::with(['entry1.team', 'entry2.team', 'tournament'])
                ->lockForUpdate()
                ->findOrFail($gameMatch->id);

            abort_unless(
                $this->canReport($match->entry1) ||
                $this->canReport($match->entry2),
                403
            );

            if ($match->status !== 'ready') {
                throw ValidationException::withMessages([
                    'match' => 'This match is not accepting result reports.',
                ]);
            }

            if ($match->reports()->where('reporter_id', auth()->id())->exists()) {
                throw ValidationException::withMessages([
                    'match' => 'You have already reported this match.',
                ]);
            }

            // Best of 3 or 5: the scores are games won. Best of 1: any different scores are fine.
            $bestOf = (int) ($match->tournament->best_of ?? 1);

            if ($bestOf > 1) {
                $winsNeeded = intdiv($bestOf, 2) + 1;
                $high = max($validated['score1'], $validated['score2']);
                $low = min($validated['score1'], $validated['score2']);

                if ($high !== $winsNeeded || $low >= $winsNeeded) {
                    throw ValidationException::withMessages([
                        'score2' => "This is a best-of-{$bestOf} match. The winner needs {$winsNeeded} wins, and the loser must have fewer.",
                    ]);
                }
            }

            MatchReport::create([
                'game_match_id' => $match->id,
                'reporter_id' => auth()->id(),
                'score1' => $validated['score1'],
                'score2' => $validated['score2'],
            ]);

            $reports = $match->reports()->orderBy('id')->get();

            if ($reports->count() === 2) {
                $first = $reports[0];
                $second = $reports[1];

                if (
                    $first->score1 !== $second->score1 ||
                    $first->score2 !== $second->score2
                ) {
                    $match->update(['status' => 'conflicting']);

                    // F9: open a dispute so both players can send evidence.
                    app(DisputeService::class)->open($match);

                    return redirect()
                        ->route('matches.result.create', $match)
                        ->with('error', 'The reports disagree. The match is now in dispute.');
                }

                $winnerId = $first->score1 > $first->score2
                    ? $match->entry1_id
                    : $match->entry2_id;

                $match->update([
                    'score1' => $first->score1,
                    'score2' => $first->score2,
                ]);

                $bracketService->advanceWinner($match->fresh(), $winnerId);

                // F10: update player ratings for this confirmed result.
                app(MatchRatingService::class)->apply($match->fresh());

                return redirect()
                    ->route('matches.result.create', $match)
                    ->with('success', 'Both reports agree! The result is confirmed and the winner advances.');
            }

            return redirect()
                ->route('matches.result.create', $match)
                ->with('success', 'Your report was submitted. Waiting for the other participant to confirm.');
        });
    }

    private function canReport($entry): bool
    {
        if (!$entry) {
            return false;
        }

        if ($entry->user_id) {
            return (int) $entry->user_id === (int) auth()->id();
        }

        return $entry->team &&
            (int) $entry->team->captain_id === (int) auth()->id();
    }
}