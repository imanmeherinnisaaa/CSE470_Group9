<?php

namespace App\Services;

use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentReport;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * F20: summarises a finished tournament and then archives it as read-only.
 *
 * The report holds the champion's path, the upsets, the average match duration and the
 * no-show rate. It is stored as a snapshot, so later name changes do not rewrite history.
 */
class ReportService
{
    /** Matches slower than this are ignored when averaging, because the start time is then unreliable. */
    private const MAX_MINUTES = 1440;

    /** Only the organizer who owns the tournament may generate the report or archive the event. */
    public function mayManage(User $user, Tournament $tournament): bool
    {
        return $user->role === 'organizer' && (int) $tournament->organizer_id === (int) $user->id;
    }

    /** True when every match is settled and the event has a final result. */
    public function isFinished(Tournament $tournament): bool
    {
        $matches = $tournament->matches()->get();

        if ($matches->isEmpty()) {
            return false;
        }

        if ($matches->contains(fn ($m) => ! in_array($m->status, ['completed', 'bye', 'void'], true))) {
            return false;
        }

        if ($tournament->isElimination()) {
            $final = $this->finalMatch($tournament, $matches);

            return $final !== null && $final->status === 'completed' && $final->winner_entry_id !== null;
        }

        if ($tournament->format === 'swiss') {
            $rounds = $tournament->rounds()->where('bracket', 'swiss')->count();

            return (int) $tournament->swiss_rounds > 0 && $rounds >= (int) $tournament->swiss_rounds;
        }

        return false;
    }

    /** Builds (or rebuilds) the report. An archived event keeps the report it was archived with. */
    public function generate(Tournament $tournament): TournamentReport
    {
        return DB::transaction(function () use ($tournament) {
            $t = Tournament::lockForUpdate()->findOrFail($tournament->id);

            $existing = TournamentReport::where('tournament_id', $t->id)->first();

            if ($t->status === 'archived' && $existing) {
                return $existing;
            }

            if (! $this->isFinished($t)) {
                throw new InvalidArgumentException(
                    'The report can only be made once every match is finished and the event has a result.'
                );
            }

            $matches = $t->matches()
                ->with(['round', 'entry1.user', 'entry1.team', 'entry2.user', 'entry2.team', 'timeSlot'])
                ->get();

            $champion = $this->champion($t, $matches);
            $real = $matches->filter(fn ($m) => $m->status === 'completed' && ! $m->is_bye);
            $noShows = $real->filter(fn ($m) => $m->is_forfeit
                && in_array($m->forfeit_reason, ['no_show', 'double_no_show'], true))->count();
            $durations = $this->durations($real);
            $upsets = $this->upsets($real);

            $report = TournamentReport::updateOrCreate(
                ['tournament_id' => $t->id],
                [
                    'champion_entry_id' => $champion?->id,
                    'champion_name' => $champion?->display_name,
                    'total_matches' => $real->count(),
                    'forfeit_count' => $real->where('is_forfeit', true)->count(),
                    'no_show_count' => $noShows,
                    'no_show_rate' => $real->count() > 0 ? round($noShows / $real->count() * 100, 2) : 0,
                    'average_match_minutes' => $durations->isEmpty() ? null : round($durations->avg(), 1),
                    'duration_sample' => $durations->count(),
                    'upset_count' => count($upsets),
                    'champion_path' => $champion ? $this->championPath($champion->id, $matches) : [],
                    'upsets' => $upsets,
                    'generated_at' => now(),
                ]
            );

            if (! in_array($t->status, ['completed', 'archived'], true)) {
                $t->update(['status' => 'completed']);
            }

            Log::info('F20 report generated', ['tournament_id' => $t->id, 'champion' => $report->champion_name]);

            return $report;
        });
    }

    /** Generates the report if needed, then locks the event. Archiving twice changes nothing. */
    public function archive(Tournament $tournament, User $by): TournamentReport
    {
        if (! $this->mayManage($by, $tournament)) {
            throw new InvalidArgumentException('Only the organizer of this tournament can archive it.');
        }

        $report = $this->generate($tournament);

        return DB::transaction(function () use ($tournament, $by, $report) {
            $t = Tournament::lockForUpdate()->findOrFail($tournament->id);

            if ($t->status === 'archived') {
                return $report->fresh();
            }

            $report->update(['archived_at' => now(), 'archived_by' => $by->id]);
            $t->update(['status' => 'archived']);

            Log::info('F20 tournament archived', ['tournament_id' => $t->id, 'by' => $by->id]);

            return $report->fresh();
        });
    }

    // ------------------------------------------------------------------ helpers

    private function finalMatch(Tournament $tournament, Collection $matches): ?GameMatch
    {
        if ($tournament->format === 'double_elimination') {
            return $matches->firstWhere('bracket', 'grand_final');
        }

        return $matches->where('bracket', 'winners')->sortByDesc('round_id')->first();
    }

    private function champion(Tournament $tournament, Collection $matches)
    {
        if ($tournament->isElimination()) {
            $final = $this->finalMatch($tournament, $matches);

            return $final?->winner_entry_id
                ? $final->winner_entry_id === $final->entry1_id ? $final->entry1 : $final->entry2
                : null;
        }

        // Swiss: the entry with the most match wins; ties go to the better (lower) seed.
        $wins = $matches->where('status', 'completed')->whereNotNull('winner_entry_id')
            ->groupBy('winner_entry_id')->map->count();

        $bye = $matches->where('is_bye', true)->groupBy('entry1_id')->map->count();
        foreach ($bye as $id => $n) {
            $wins[$id] = ($wins[$id] ?? 0) + $n;
        }

        if ($wins->isEmpty()) {
            return null;
        }

        $entries = $matches->flatMap(fn ($m) => [$m->entry1, $m->entry2])->filter()->unique('id')
            ->keyBy('id');

        $best = $wins->keys()->filter(fn ($id) => $entries->has($id))
            ->sortBy([
                fn ($a, $b) => $wins[$b] <=> $wins[$a],
                fn ($a, $b) => ($entries[$a]->seed ?? PHP_INT_MAX) <=> ($entries[$b]->seed ?? PHP_INT_MAX),
            ])->first();

        return $best ? $entries[$best] : null;
    }

    /** Every match the champion played, in the order of the bracket. */
    private function championPath(int $championId, Collection $matches): array
    {
        return $matches
            ->filter(fn ($m) => $m->slotOf($championId) !== null && in_array($m->status, ['completed', 'bye'], true))
            ->sortBy(fn ($m) => [$m->round_id, $m->position])
            ->map(function ($m) use ($championId) {
                $slot = $m->slotOf($championId);
                $opponent = $slot === 1 ? $m->entry2 : $m->entry1;

                if ($m->is_bye || $opponent === null) {
                    return [
                        'round' => $m->round?->name ?? 'Round',
                        'opponent' => 'Bye',
                        'score' => null,
                        'result' => 'Bye',
                    ];
                }

                $won = (int) $m->winner_entry_id === $championId;
                $mine = $slot === 1 ? $m->score1 : $m->score2;
                $theirs = $slot === 1 ? $m->score2 : $m->score1;

                return [
                    'round' => $m->round?->name ?? 'Round',
                    'opponent' => $opponent->display_name,
                    'score' => ($m->is_forfeit || $mine === null) ? null : "{$mine}-{$theirs}",
                    'result' => $m->is_forfeit ? ($won ? 'Won by forfeit' : 'Lost by forfeit') : ($won ? 'Won' : 'Lost'),
                ];
            })->values()->all();
    }

    /** An upset is a real (not forfeited) win by the entry with the worse seed number. */
    private function upsets(Collection $real): array
    {
        return $real
            ->filter(function ($m) {
                if ($m->is_forfeit || ! $m->winner_entry_id || ! $m->loser_entry_id) {
                    return false;
                }
                $winner = $m->winner_entry_id === $m->entry1_id ? $m->entry1 : $m->entry2;
                $loser = $m->winner_entry_id === $m->entry1_id ? $m->entry2 : $m->entry1;

                return $winner && $loser && $winner->seed && $loser->seed && $winner->seed > $loser->seed;
            })
            ->sortBy(fn ($m) => [$m->round_id, $m->position])
            ->map(function ($m) {
                $winner = $m->winner_entry_id === $m->entry1_id ? $m->entry1 : $m->entry2;
                $loser = $m->winner_entry_id === $m->entry1_id ? $m->entry2 : $m->entry1;

                return [
                    'round' => $m->round?->name ?? 'Round',
                    'winner' => $winner->display_name,
                    'winner_seed' => $winner->seed,
                    'loser' => $loser->display_name,
                    'loser_seed' => $loser->seed,
                    'gap' => $winner->seed - $loser->seed,
                ];
            })->values()->all();
    }

    /**
     * Minutes from the start of a match to its confirmed result. The start is the moment both
     * players had checked in, or else the scheduled time slot. Matches with neither are skipped.
     */
    private function durations(Collection $real): Collection
    {
        return $real
            ->filter(fn ($m) => ! $m->is_forfeit && $m->completed_at !== null)
            ->map(function ($m) {
                $start = $this->startOf($m);

                if ($start === null) {
                    return null;
                }

                $minutes = $start->diffInMinutes($m->completed_at, false);

                return ($minutes > 0 && $minutes <= self::MAX_MINUTES) ? (float) $minutes : null;
            })
            ->filter(fn ($v) => $v !== null)
            ->values();
    }

    private function startOf(GameMatch $m): ?Carbon
    {
        if ($m->entry1_checked_in_at && $m->entry2_checked_in_at) {
            return $m->entry1_checked_in_at->greaterThan($m->entry2_checked_in_at)
                ? $m->entry1_checked_in_at
                : $m->entry2_checked_in_at;
        }

        $slot = $m->timeSlot;

        if ($slot && $slot->slot_date && $slot->start_time) {
            return Carbon::parse(substr((string) $slot->slot_date, 0, 10).' '.$slot->start_time);
        }

        return null;
    }
}
