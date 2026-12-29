<?php

namespace App\Http\Controllers;

use App\Http\Requests\TournamentRequest;
use App\Models\Tournament;
use App\Services\TournamentConfigurationService;

class TournamentController extends Controller
{
    public function index()
    {
        $tournaments = Tournament::latest()->paginate(10);

        return view('tournaments.index', compact('tournaments'));
    }

    public function create()
    {
        $tournament = new Tournament([
            'format' => 'single_elimination',
            'min_participants' => 4,
            'max_participants' => 16,
            'best_of' => 1,
        ]);

        return view('tournaments.create', compact('tournament'));
    }

    public function store(TournamentRequest $request)
    {
        $data = $request->validated();
        $data['organizer_id'] = auth()->id();
        $data['status'] = 'draft';
        if ($data['format'] !== 'swiss') {
            $data['swiss_rounds'] = null;
        }

        $tournament = Tournament::create($data);

        return redirect()->route('tournaments.show', $tournament)->with('status', 'Tournament created.');
    }

    public function show(Tournament $tournament, TournamentConfigurationService $config)
    {
        $estimate = $config->estimatedMatches(
            $tournament->format,
            $tournament->max_participants,
            $tournament->swiss_rounds
        );

        $user = auth()->user();
        $isOrganizer = $user && $tournament->organizer_id === $user->id;
        $isConfirmedParticipant = false;
        $matches = collect();

        if ($user) {
            $isConfirmedParticipant = \App\Models\Entry::where('tournament_id', $tournament->id)
                ->where('status', \App\Models\Entry::CONFIRMED)
                ->where(function ($query) use ($user) {
                    $query->where('user_id', $user->id)
                        ->orWhereHas('team.rosterSlots', function ($rosterQuery) use ($user) {
                            $rosterQuery->where('player_id', $user->id)
                                ->where('is_substitute', false);
                        });
                })
                ->exists();

            $matches = $tournament->matches()
                ->with(['round', 'entry1.user', 'entry1.team.captain', 'entry2.user', 'entry2.team.captain', 'timeSlot.station'])
                ->orderBy('round_id')
                ->orderBy('match_number')
                ->get()
                ->filter(function ($match) use ($user, $isOrganizer) {
                    if ($isOrganizer) {
                        return true;
                    }

                    foreach ([$match->entry1, $match->entry2] as $entry) {
                        if (! $entry) {
                            continue;
                        }
                        if ((int) $entry->user_id === (int) $user->id || (int) $entry->team?->captain_id === (int) $user->id) {
                            return true;
                        }
                    }

                    return false;
                })
                ->values();
        }

        return view('tournaments.show', compact('tournament', 'estimate', 'matches', 'isConfirmedParticipant'));
    }

    public function edit(Tournament $tournament)
    {
        $this->ensureEditable($tournament);

        return view('tournaments.edit', compact('tournament'));
    }

    public function update(TournamentRequest $request, Tournament $tournament)
    {
        $this->ensureEditable($tournament);

        $data = $request->validated();
        if ($data['format'] !== 'swiss') {
            $data['swiss_rounds'] = null;
        }
        $tournament->update($data);

        return redirect()->route('tournaments.show', $tournament)->with('status', 'Tournament updated.');
    }

    public function destroy(Tournament $tournament)
    {
        abort_unless($tournament->organizer_id === auth()->id(), 403);
        $tournament->delete();

        return redirect()->route('tournaments.index')->with('status', 'Tournament deleted.');
    }

    private function ensureEditable(Tournament $tournament): void
    {
        abort_unless($tournament->organizer_id === auth()->id(), 403);
        abort_if($tournament->isLocked(), 403, 'Bracket already generated; settings are locked.');
    }
}