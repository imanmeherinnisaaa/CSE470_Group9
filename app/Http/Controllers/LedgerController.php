<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfigureLedgerRequest;
use App\Http\Requests\DistributeLedgerRequest;
use App\Models\LedgerEntry;
use App\Models\Tournament;
use App\Services\LedgerService;
use DomainException;
use Throwable;

/**
 * F18. Thin controller. Routes are wrapped in 'auth' (view) and 'role:organizer' (change);
 * the owner check below stops an organizer from touching someone else's tournament.
 */
class LedgerController extends Controller
{
    public function __construct(private LedgerService $ledger)
    {
    }

    public function show(Tournament $tournament)
    {
        $settings = $this->ledger->settingsFor($tournament);
        $candidates = $tournament->confirmedEntries()->with('user', 'team')->get();

        return view('ledger.show', [
            'tournament'  => $tournament,
            'settings'    => $settings,
            'entries'     => LedgerEntry::with('entry.user', 'entry.team')
                ->where('tournament_id', $tournament->id)->orderBy('placement')->get(),
            'total'       => $this->ledger->total($tournament),
            'isOrganizer' => auth()->id() === $tournament->organizer_id,
            'candidates'  => $candidates,
            'paidPlaces'  => min(count($settings->percentages()), $candidates->count()),
            'suggested'   => $this->suggestedRanking($tournament),
        ]);
    }

    public function configure(ConfigureLedgerRequest $request, Tournament $tournament)
    {
        $this->authorizeOwner($tournament);

        try {
            $this->ledger->configure(
                $tournament,
                (int) $request->validated('prize_pool'),
                $request->validated('prize_type'),
                $request->validated('percentages')
            );
        } catch (DomainException $e) {
            return back()->withErrors(['ledger' => $e->getMessage()])->withInput();
        }

        return redirect()->route('ledger.show', $tournament)->with('status', 'Payout settings saved.');
    }

    public function distribute(DistributeLedgerRequest $request, Tournament $tournament)
    {
        $this->authorizeOwner($tournament);

        try {
            $this->ledger->distribute($tournament, $request->rankedEntryIds());
        } catch (DomainException $e) {
            return back()->withErrors(['ledger' => $e->getMessage()])->withInput();
        }

        return redirect()->route('ledger.show', $tournament)
            ->with('status', 'Payouts recorded. The ledger is now locked.');
    }

    private function authorizeOwner(Tournament $tournament): void
    {
        abort_unless($tournament->organizer_id === auth()->id(), 403, 'Only the tournament organizer can manage the ledger.');
    }

    /**
     * Pre-fills the placement form from F11's standings when that feature exists.
     * Until then the organizer picks the placements by hand. Assumes Standing has
     * tournament_id, entry_id and a numeric `rank` (1 = best); any mismatch simply means no pre-fill.
     *
     * @return int[]
     */
    private function suggestedRanking(Tournament $tournament): array
    {
        $standing = 'App\\Models\\Standing';

        if (! class_exists($standing)) {
            return [];
        }

        try {
            return $standing::where('tournament_id', $tournament->id)->orderBy('rank')->pluck('entry_id')->all();
        } catch (Throwable) {
            return [];
        }
    }
}
