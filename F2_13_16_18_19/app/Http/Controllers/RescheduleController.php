<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProposeTimeRequest;
use App\Http\Requests\RescheduleSettingsRequest;
use App\Models\GameMatch;
use App\Models\RescheduleProposal;
use App\Models\RescheduleSetting;
use App\Models\TimeSlot;
use App\Models\Tournament;
use App\Services\RescheduleService;
use DomainException;
use Illuminate\Http\Request;

/**
 * F19. Thin controller: all rules live in RescheduleService. Routes are wrapped in 'auth'.
 */
class RescheduleController extends Controller
{
    public function __construct(private RescheduleService $reschedule)
    {
    }

    public function show(Request $request, GameMatch $gameMatch)
    {
        $user = $request->user();
        $tournament = Tournament::findOrFail($gameMatch->tournament_id);
        $isOrganizer = $tournament->organizer_id === $user->id;

        abort_unless($isOrganizer || $this->reschedule->isParticipant($gameMatch, $user), 403);

        return view('reschedule.show', [
            'match'            => $gameMatch,
            'startsAt'         => $this->reschedule->startOf($gameMatch),
            'slots'            => $this->reschedule->availableSlots($gameMatch),
            'rescheduleReason' => $this->reschedule->reschedulableProblem($gameMatch),
            'tournament'       => $tournament,
            'players'          => $this->reschedule->participants($gameMatch),
            'active'           => $this->reschedule->activeProposal($gameMatch),
            'history'          => RescheduleProposal::with('proposer')->where('match_id', $gameMatch->id)->latest('id')->get(),
            'remaining'        => $this->reschedule->remainingProposals($gameMatch),
            'settings'         => RescheduleSetting::forTournament($tournament),
            'isOrganizer'      => $isOrganizer,
            'isPlayer'         => $this->reschedule->isParticipant($gameMatch, $user),
            'userId'           => $user->id,
        ]);
    }

    public function store(ProposeTimeRequest $request, GameMatch $gameMatch)
    {
        return $this->attempt(
            fn () => $this->reschedule->propose($gameMatch, $request->user(), TimeSlot::findOrFail($request->validated('time_slot_id'))),
            $gameMatch->id,
            'Proposal sent to your opponent.'
        );
    }

    public function counter(ProposeTimeRequest $request, RescheduleProposal $proposal)
    {
        return $this->attempt(
            fn () => $this->reschedule->counter($proposal, $request->user(), TimeSlot::findOrFail($request->validated('time_slot_id'))),
            $proposal->match_id,
            'Counter-proposal sent.'
        );
    }

    public function accept(Request $request, RescheduleProposal $proposal)
    {
        return $this->attempt(
            fn () => $this->reschedule->accept($proposal, $request->user()),
            $proposal->match_id,
            'Accepted. The match time has been updated.'
        );
    }

    public function decline(Request $request, RescheduleProposal $proposal)
    {
        return $this->attempt(
            fn () => $this->reschedule->decline($proposal, $request->user()),
            $proposal->match_id,
            'Declined. The original time stands.'
        );
    }

    /** Organizer sets the limits for the whole tournament. */
    public function updateSettings(RescheduleSettingsRequest $request, Tournament $tournament, int $matchId)
    {
        abort_unless($tournament->organizer_id === $request->user()->id, 403, 'Only the tournament organizer can change these limits.');

        RescheduleSetting::updateOrCreate(['tournament_id' => $tournament->id], $request->validated());

        return redirect()->route('reschedule.show', $matchId)->with('status', 'Reschedule limits saved.');
    }

    /** Runs a service action, turning rule violations into form errors. */
    private function attempt(callable $action, int $matchId, string $success)
    {
        try {
            $action();
        } catch (DomainException $e) {
            return redirect()->route('reschedule.show', $matchId)->withErrors(['reschedule' => $e->getMessage()])->withInput();
        }

        return redirect()->route('reschedule.show', $matchId)->with('status', $success);
    }
}
