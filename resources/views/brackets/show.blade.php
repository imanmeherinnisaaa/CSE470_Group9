<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between">
            <h2 class="font-semibold text-xl">{{ $tournament->name }}: Bracket</h2>
            <a href="{{ route('tournaments.show', $tournament) }}" class="underline text-sm">Back</a>
        </div>
    </x-slot>

    @php
        // The last match of the main bracket (or the grand final, for double elimination).
        $finalMatch = $rounds->get('grand_final')?->last()?->matches->first()
            ?? $rounds->get('winners')?->last()?->matches->first();
        $champion = $finalMatch?->winner;
    @endphp

    <div class="py-6 px-4 space-y-8">

        @if (session('status'))
            <div class="p-3 bg-green-100 rounded">
                {{ session('status') }}
            </div>
        @endif

        @if ($champion)
            <div class="p-4 bg-yellow-100 border border-yellow-400 rounded text-lg">
                <strong>Winner:</strong> {{ $champion->display_name }}
            </div>
        @elseif ($finalMatch && $finalMatch->status === 'conflicting')
            <div class="p-4 bg-red-100 border border-red-400 rounded">
                The final is in dispute. A moderator must rule on it.
            </div>
        @elseif ($finalMatch)
            <div class="p-4 bg-gray-100 rounded">
                The final has not been decided yet.
            </div>
        @endif

        @if ($rounds->isEmpty())
            <p class="text-gray-500">No bracket has been generated yet.</p>
        @endif

        @foreach (['winners' => 'Winners Bracket', 'losers' => 'Losers Bracket', 'grand_final' => 'Grand Final'] as $key => $title)

            @continue(!isset($rounds[$key]))

            <section>
                <h3 class="font-semibold text-lg mb-2">
                    {{ $key === 'winners' && $tournament->format === 'single_elimination' ? 'Bracket' : $title }}
                </h3>

                <div class="flex gap-6 overflow-x-auto pb-4">

                    @foreach ($rounds[$key] as $round)

                        <div class="min-w-[220px] flex flex-col">

                            <h4 class="text-sm font-semibold text-gray-600 mb-2">
                                {{ $round->name }}
                            </h4>

                            <div class="flex flex-col justify-around flex-1 gap-3">

                                @foreach ($round->matches->where('status', '!=', 'void') as $match)

                                    <div class="border rounded bg-white shadow-sm text-sm {{ $match->is_bye ? 'opacity-60' : '' }}">

                                        <div class="px-2 py-1 text-xs text-gray-500">
                                            Match #{{ $match->match_number }} · {{ ucfirst($match->status) }}
                                            @if ($match->status === 'completed' && $match->score1 !== null)
                                                · Score {{ $match->score1 }} - {{ $match->score2 }}
                                            @endif
                                        </div>

                                        @foreach ([1, 2] as $slot)

                                            <div class="px-2 py-1 border-t flex justify-between {{ $match->winner_entry_id && $match->winner_entry_id === $match->{'entry'.$slot.'_id'} ? 'font-bold bg-green-50' : '' }}">
                                                <span>{{ $match->slotLabel($slot) }}</span>
                                                @if ($match->winner_entry_id && $match->winner_entry_id === $match->{'entry'.$slot.'_id'})
                                                    <span class="text-green-700">Winner</span>
                                                @endif
                                            </div>

                                        @endforeach

                                        @if (auth()->check() && $match->status === 'ready')

                                            @php
                                                $isParticipant =
                                                    (int) ($match->entry1?->user_id ?? 0) === (int) auth()->id() ||
                                                    (int) ($match->entry2?->user_id ?? 0) === (int) auth()->id() ||
                                                    (int) ($match->entry1?->team?->captain_id ?? 0) === (int) auth()->id() ||
                                                    (int) ($match->entry2?->team?->captain_id ?? 0) === (int) auth()->id();
                                            @endphp

                                            @if ($isParticipant)
                                                <div class="p-2 border-t">
                                                    <a href="{{ route('matches.result.create', $match) }}"
                                                       class="text-blue-600 underline font-semibold">
                                                        Report Result
                                                    </a>
                                                </div>
                                            @endif

                                        @endif

                                        @if (auth()->check() && $match->status === 'conflicting')
                                            <div class="p-2 border-t">
                                                <a href="{{ route('disputes.show', $match) }}"
                                                   class="text-red-600 underline font-semibold">
                                                    Open dispute
                                                </a>
                                            </div>
                                        @endif

                                    </div>

                                @endforeach

                            </div>
                        </div>

                    @endforeach

                </div>
            </section>

        @endforeach

    </div>
</x-app-layout>