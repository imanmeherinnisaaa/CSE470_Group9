<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between">
            <h2 class="font-semibold text-xl">{{ $tournament->name }}: Tournament report</h2>
            <a href="{{ route('tournaments.show', $tournament) }}" class="underline text-sm">Back</a>
        </div>
    </x-slot>

    <div class="py-6 max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
        @if (session('status'))
            <div class="p-3 bg-green-100 rounded">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="p-3 bg-red-100 rounded">{{ $errors->first() }}</div>
        @endif

        @if ($archived)
            <div class="p-3 bg-gray-200 rounded">
                This tournament is archived and read-only
                @if ($report && $report->archived_at)
                    (archived {{ $report->archived_at->format('d M Y, h:i A') }}).
                @endif
            </div>
        @endif

        @if ($canManage && ! $archived)
            <div class="bg-white shadow rounded p-6">
                @if (! $finished)
                    <p class="text-sm text-gray-600">
                        The report can be made once every match is finished and the event has a result.
                    </p>
                @else
                    <p class="text-sm text-gray-600 mb-3">
                        Generating the report summarises the event. Archiving also locks it, so results, brackets and
                        the tournament itself can no longer be changed.
                    </p>
                    <div class="flex gap-3">
                        <form method="POST" action="{{ route('report.generate', $tournament) }}">
                            @csrf
                            <button type="submit"
                                    style="background:#2563eb;color:#ffffff;padding:10px 18px;border:0;border-radius:6px;font-weight:bold;cursor:pointer;">
                                {{ $report ? 'Regenerate report' : 'Generate report' }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('report.archive', $tournament) }}"
                              onsubmit="return confirm('Archive this tournament? It becomes read-only and this cannot be undone.')">
                            @csrf
                            <button type="submit"
                                    style="background:#374151;color:#ffffff;padding:10px 18px;border:0;border-radius:6px;font-weight:bold;cursor:pointer;">
                                Archive tournament
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @endif

        @if ($report)
            <div class="bg-white shadow rounded p-6">
                <div class="text-sm text-gray-600">Champion</div>
                <div class="text-2xl font-bold">{{ $report->champion_name ?? 'Not decided' }}</div>
                <div class="text-xs text-gray-500 mt-1">
                    {{ $tournament->formatLabel() }} · generated {{ $report->generated_at?->format('d M Y, h:i A') }}
                </div>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-600">Matches played</div>
                    <div class="text-xl font-bold">{{ $report->total_matches }}</div>
                </div>
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-600">Upsets</div>
                    <div class="text-xl font-bold">{{ $report->upset_count }}</div>
                </div>
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-600">Average match time</div>
                    <div class="text-xl font-bold">
                        {{ $report->average_match_minutes !== null ? $report->average_match_minutes.' min' : 'Not available' }}
                    </div>
                    <div class="text-xs text-gray-500">
                        @if ($report->duration_sample > 0)
                            from {{ $report->duration_sample }} timed {{ \Illuminate\Support\Str::plural('match', $report->duration_sample) }}
                        @else
                            no match had a start time
                        @endif
                    </div>
                </div>
                <div class="bg-white shadow rounded p-4">
                    <div class="text-sm text-gray-600">No-show rate</div>
                    <div class="text-xl font-bold">{{ rtrim(rtrim(number_format($report->no_show_rate, 2), '0'), '.') }}%</div>
                    <div class="text-xs text-gray-500">
                        {{ $report->no_show_count }} no-show {{ \Illuminate\Support\Str::plural('match', $report->no_show_count) }},
                        {{ $report->forfeit_count }} {{ \Illuminate\Support\Str::plural('forfeit', $report->forfeit_count) }} in total
                    </div>
                </div>
            </div>

            <div class="bg-white shadow rounded p-6">
                <h3 class="font-semibold mb-3">Champion's path</h3>
                @if (empty($report->champion_path))
                    <p class="text-sm text-gray-600">No path recorded.</p>
                @else
                    <table class="w-full text-sm">
                        <thead>
                        <tr class="text-left text-gray-600">
                            <th class="py-1">Round</th><th>Opponent</th><th>Score</th><th>Result</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($report->champion_path as $step)
                            <tr class="border-t">
                                <td class="py-1">{{ $step['round'] }}</td>
                                <td>{{ $step['opponent'] }}</td>
                                <td>{{ $step['score'] ?? '-' }}</td>
                                <td>{{ $step['result'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="bg-white shadow rounded p-6">
                <h3 class="font-semibold mb-1">Upsets</h3>
                <p class="text-xs text-gray-500 mb-3">A win by the lower seed (bigger seed number). Forfeits do not count.</p>
                @if (empty($report->upsets))
                    <p class="text-sm text-gray-600">No upsets in this event.</p>
                @else
                    <table class="w-full text-sm">
                        <thead>
                        <tr class="text-left text-gray-600">
                            <th class="py-1">Round</th><th>Winner</th><th>Beat</th><th>Seed gap</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($report->upsets as $u)
                            <tr class="border-t">
                                <td class="py-1">{{ $u['round'] }}</td>
                                <td>#{{ $u['winner_seed'] }} {{ $u['winner'] }}</td>
                                <td>#{{ $u['loser_seed'] }} {{ $u['loser'] }}</td>
                                <td>{{ $u['gap'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif
    </div>
</x-app-layout>
