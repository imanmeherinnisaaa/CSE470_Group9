<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\LedgerEntry;
use App\Models\PrizeSetting;
use App\Models\Tournament;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * F18 Prize and Points Ledger. All money/points logic lives here; the controller only calls it.
 * Everything is integer arithmetic so the ledger always sums exactly to the pool.
 */
class LedgerService
{
    public const TYPES = ['prize', 'points'];

    /** Tournament status after which payouts may be recorded (same word Team::FINISHED_STATUSES uses). */
    public const PAYABLE_STATUS = 'completed';

    public function settingsFor(Tournament $tournament): PrizeSetting
    {
        return PrizeSetting::firstOrNew(
            ['tournament_id' => $tournament->id],
            [
                'prize_pool'         => 0,
                'prize_type'         => 'points',
                'payout_percentages' => PrizeSetting::DEFAULT_PERCENTAGES,
            ]
        );
    }

    /** Save pool size, payout type and placement percentages. Locked once distributed. */
    public function configure(Tournament $tournament, int $pool, string $type, array $percentages): PrizeSetting
    {
        $settings = $this->settingsFor($tournament);

        if ($settings->isFinalized()) {
            throw new DomainException('The ledger has already been distributed; settings are locked.');
        }
        if ($pool < 1) {
            throw new DomainException('The prize pool must be at least 1.');
        }
        if (! in_array($type, self::TYPES, true)) {
            throw new DomainException('Unknown payout type.');
        }

        $percentages = array_values(array_map('intval', $percentages));

        if ($percentages === [] || min($percentages) < 1) {
            throw new DomainException('Each placement percentage must be at least 1.');
        }
        if (array_sum($percentages) !== 100) {
            throw new DomainException('Payout percentages must add up to exactly 100.');
        }

        $settings->fill([
            'prize_pool'         => $pool,
            'prize_type'         => $type,
            'payout_percentages' => $percentages,
        ])->save();

        return $settings;
    }

    /**
     * Pure placement formula. If there are fewer participants than percentages the unused
     * percentages are dropped and the rest rescaled; rounding remainder goes to 1st place.
     * The result always sums exactly to $pool.
     *
     * @return int[] amount per placement, index 0 = 1st place
     */
    public function calculateShares(int $pool, array $percentages, int $participants): array
    {
        $weights = array_slice(array_values($percentages), 0, $participants);

        if ($weights === [] || $pool < 1) {
            return [];
        }

        $totalWeight = array_sum($weights);
        $shares = array_map(fn (int $w) => intdiv($pool * $w, $totalWeight), $weights);

        $shares[0] += $pool - array_sum($shares);

        return $shares;
    }

    /**
     * Write the immutable ledger rows, exactly once per tournament.
     *
     * @param  int[]  $rankedEntryIds  Entry ids, 1st place first (from F11 standings or the organizer's confirmation)
     * @return Collection<int, LedgerEntry>
     */
    public function distribute(Tournament $tournament, array $rankedEntryIds): Collection
    {
        return DB::transaction(function () use ($tournament, $rankedEntryIds) {
            // Lock the tournament row so two clicks (or two organizers) cannot both distribute.
            $tournament = Tournament::whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $settings = PrizeSetting::where('tournament_id', $tournament->id)->lockForUpdate()->first();

            if (! $settings || $settings->prize_pool < 1) {
                throw new DomainException('Configure the prize pool and payout percentages first.');
            }
            if ($settings->isFinalized()) {
                throw new DomainException('This tournament has already been distributed.');
            }
            if ($tournament->status !== self::PAYABLE_STATUS) {
                throw new DomainException('Payouts can only be recorded after the tournament is completed.');
            }

            $rankedEntryIds = array_values(array_unique(array_map('intval', $rankedEntryIds)));
            $shares = $this->calculateShares($settings->prize_pool, $settings->percentages(), count($rankedEntryIds));

            if ($shares === []) {
                throw new DomainException('There are no ranked participants to pay out.');
            }

            $paidIds = array_slice($rankedEntryIds, 0, count($shares));

            // Only confirmed entries of THIS tournament can be paid (not withdrawn or disqualified ones).
            $entries = Entry::where('tournament_id', $tournament->id)
                ->where('status', Entry::CONFIRMED)
                ->whereIn('id', $paidIds)
                ->get()
                ->keyBy('id');

            if ($entries->count() !== count($paidIds)) {
                throw new DomainException('Every paid placement must be a confirmed entry of this tournament.');
            }

            $rows = collect();

            foreach ($shares as $index => $amount) {
                $entry = $entries->get($paidIds[$index]);

                $rows->push(LedgerEntry::create([
                    'tournament_id' => $tournament->id,
                    'entry_id'      => $entry->id,
                    'user_id'       => $entry->user_id,
                    'team_id'       => $entry->team_id,
                    'placement'     => $index + 1,
                    'amount'        => $amount,
                    'kind'          => $settings->prize_type,
                    'note'          => 'Placement #' . ($index + 1),
                ]));
            }

            // Hard invariant: the ledger always sums to the pool, otherwise nothing is saved.
            if ($rows->sum('amount') !== $settings->prize_pool) {
                throw new DomainException('Ledger total does not match the prize pool; nothing was saved.');
            }

            $settings->update(['finalized_at' => now()]);

            return $rows;
        });
    }

    public function total(Tournament $tournament): int
    {
        return (int) LedgerEntry::where('tournament_id', $tournament->id)->sum('amount');
    }
}
