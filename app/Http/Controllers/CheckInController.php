<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\MatchForfeit;
use App\Models\Tournament;
use App\Services\CheckInService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CheckInController extends Controller
{
    public function __construct(private CheckInService $service)
    {
    }

    public function index(Tournament $tournament)
    {
        $user = auth()->user();

        $matches = $tournament->matches()
            ->where('status', 'ready')
            ->with(['round', 'entry1.user', 'entry1.team', 'entry2.user', 'entry2.team'])
            ->orderBy('match_number')
            ->get();

        // Entries this user may check in (their own, or their team as captain)
        $myEntryIds = $matches
            ->flatMap(fn ($m) => [$m->entry1, $m->entry2])
            ->filter()
            ->filter(fn ($entry) => $this->service->userRepresents($user, $entry))
            ->pluck('id')
            ->all();

        $forfeits = MatchForfeit::where('tournament_id', $tournament->id)
            ->with(['gameMatch', 'forfeitingEntry.user', 'forfeitingEntry.team', 'winnerEntry.user', 'winnerEntry.team'])
            ->latest('processed_at')
            ->get();

        return view('checkin.index', [
            'tournament' => $tournament,
            'matches' => $matches,
            'myEntryIds' => $myEntryIds,
            'forfeits' => $forfeits,
            'rounds' => $tournament->rounds()->orderBy('bracket')->orderBy('number')->get(),
            'isOrganizer' => $tournament->organizer_id === $user->id,
        ]);
    }

    public function checkIn(GameMatch $match, Entry $entry)
    {
        try {
            $this->service->checkIn($match, $entry, auth()->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['checkin' => $e->getMessage()]);
        }

        return back()->with('status', 'You are checked in.');
    }

    public function open(Request $request, Tournament $tournament)
    {
        $this->authorizeOrganizer($tournament);
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'round_id' => ['nullable', 'integer', 'exists:rounds,id'],
        ]);
        $count = $this->service->openCheckIn($tournament, now()->addMinutes((int) $data['minutes']), isset($data['round_id']) ? (int) $data['round_id'] : null);

        return back()->with('status', "Check-in opened for {$count} match(es).");
    }

    public function close(Tournament $tournament)
    {
        $this->authorizeOrganizer($tournament);
        $count = $this->service->closeNow($tournament);

        return back()->with('status', "Check-in closed. {$count} match(es) processed.");
    }

    public function forfeit(GameMatch $match, Entry $entry)
    {
        abort_unless($match->tournament->organizer_id === auth()->id(), 403);

        try {
            $this->service->organizerForfeit($match, $entry->id);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['checkin' => $e->getMessage()]);
        }

        return back()->with('status', 'Forfeit recorded. The opponent advances.');
    }

    private function authorizeOrganizer(Tournament $tournament): void
    {
        abort_unless($tournament->organizer_id === auth()->id(), 403);
    }
}