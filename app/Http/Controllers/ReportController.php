<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\TournamentReport;
use App\Services\ReportService;
use InvalidArgumentException;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports)
    {
    }

    /** Anyone signed in can read a report. Only the organizer sees the generate and archive buttons. */
    public function show(Tournament $tournament)
    {
        $report = TournamentReport::where('tournament_id', $tournament->id)->first();
        $canManage = $this->reports->mayManage(auth()->user(), $tournament);

        // Players and spectators only see a report once the organizer has made it.
        abort_if(! $report && ! $canManage, 404);

        return view('reports.show', [
            'tournament' => $tournament,
            'report' => $report,
            'canManage' => $canManage,
            'finished' => $this->reports->isFinished($tournament),
            'archived' => $tournament->status === 'archived',
        ]);
    }

    public function generate(Tournament $tournament)
    {
        abort_unless($this->reports->mayManage(auth()->user(), $tournament), 403);

        try {
            $this->reports->generate($tournament);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['report' => $e->getMessage()]);
        }

        return redirect()->route('report.show', $tournament)->with('status', 'Report generated.');
    }

    public function archive(Tournament $tournament)
    {
        abort_unless($this->reports->mayManage(auth()->user(), $tournament), 403);

        try {
            $this->reports->archive($tournament, auth()->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['report' => $e->getMessage()]);
        }

        return redirect()->route('report.show', $tournament)
            ->with('status', 'Tournament archived. It is now read-only.');
    }
}
