<?php

namespace App\Http\Controllers;

use App\Models\BracketRepair;
use App\Models\Entry;
use App\Models\Tournament;
use App\Services\RepairService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ParticipantController extends Controller
{
    public function __construct(private RepairService $repairs)
    {
    }

    public function index(Tournament $tournament)
    {
        abort_unless($this->repairs->mayManage(auth()->user(), $tournament), 403);

        $entries = $tournament->entries()
            ->with(['user', 'team'])
            ->orderByRaw('seed IS NULL')
            ->orderBy('seed')
            ->orderBy('id')
            ->get();

        $log = BracketRepair::where('tournament_id', $tournament->id)
            ->with(['entry.user', 'entry.team', 'performer'])
            ->latest()
            ->get();

        return view('participants.index', [
            'tournament' => $tournament,
            'entries' => $entries,
            'log' => $log,
            'finished' => in_array($tournament->status, ['completed', 'archived', 'cancelled'], true),
        ]);
    }

    public function withdraw(Request $request, Entry $entry)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $repair = $this->repairs->withdraw($entry, auth()->user(), $data['reason'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['repair' => $e->getMessage()]);
        }

        return back()->with('status', $this->summary('withdrawn', $repair));
    }

    public function disqualify(Request $request, Entry $entry)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        try {
            $repair = $this->repairs->disqualify($entry, auth()->user(), $data['reason']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['repair' => $e->getMessage()]);
        }

        return back()->with('status', $this->summary('disqualified', $repair));
    }

    private function summary(string $word, BracketRepair $repair): string
    {
        return "Entry {$word}. {$repair->matches_forfeited} match(es) forfeited, {$repair->slots_vacated} slot(s) emptied.";
    }
}