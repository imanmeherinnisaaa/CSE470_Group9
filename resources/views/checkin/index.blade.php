<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between">
            <h2 class="font-semibold text-xl">{{ $tournament->name }}: Check-in</h2>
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

        @if ($isOrganizer)
            <div class="bg-white shadow rounded p-6 space-y-4">
                <h3 class="font-semibold">Organizer controls</h3>

                <form method="POST" action="{{ route('checkin.open', $tournament) }}" class="flex flex-wrap gap-3 items-end">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium">Check-in closes in (minutes)</label>
                        <input type="number" name="minutes" min="1" max="1440" value="10" class="mt-1 rounded-md border-gray-300 shadow-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium">Round</label>
                        <select name="round_id" class="mt-1 rounded-md border-gray-300 shadow-sm">
                            <option value="">All ready matches</option>
                            @foreach ($rounds as $round)
                                <option value="{{ $round->id }}">{{ $round->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="px-4 py-2 bg-gray-800 text-white rounded">Open check-in</button>
                </form>

                <form method="POST" action="{{ route('checkin.close', $tournament) }}"
                      onsubmit="return confirm('Close check-in now? Players who have not checked in will forfeit.')">
                    @csrf
                    <button class="px-4 py-2 bg-red-600 text-white rounded">Close check-in now and process forfeits</button>
                </form>
            </div>
        @endif

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-3">Matches ready to play</h3>

            @forelse ($matches as $match)
                @php $open = $match->isCheckInOpen(); @endphp
                <div class="border rounded p-4 mb-3">
                    <div class="flex justify-between text-sm text-gray-600">
                        <span>Match #{{ $match->match_number }} | {{ $match->round->name }}</span>
                        <span>
                            @if (! $match->check_in_deadline)
                                Check-in not open
                            @elseif ($open)
                                Closes {{ $match->check_in_deadline->diffForHumans() }}
                            @else
                                Closed {{ $match->check_in_deadline->diffForHumans() }}
                            @endif
                        </span>
                    </div>

                    @if ($match->forfeit_reason === 'double_no_show')
                        <div class="mt-2 p-2 bg-red-100 rounded text-sm">
                            Neither player checked in. The organizer must reopen check-in or award a forfeit.
                        </div>
                    @endif

                    @foreach ([1, 2] as $slot)
                        @php
                            $entry = $slot === 1 ? $match->entry1 : $match->entry2;
                            $at = $match->{'entry'.$slot.'_checked_in_at'};
                        @endphp
                        <div class="flex justify-between items-center border-t mt-2 pt-2">
                            <div>
                                {{ $match->slotLabel($slot) }}
                                @if ($at)
                                    <span class="text-green-700 text-sm">(checked in)</span>
                                @else
                                    <span class="text-gray-500 text-sm">(not checked in)</span>
                                @endif
                            </div>
                            <div class="flex gap-2">
                                @if ($entry && $open && ! $at && in_array($entry->id, $myEntryIds))
                                    <form method="POST" action="{{ route('checkin.store', [$match, $entry]) }}">
                                        @csrf
                                        <button class="px-3 py-1 bg-gray-800 text-white rounded text-sm">Check in</button>
                                    </form>
                                @endif
                                @if ($isOrganizer && $entry)
                                    <form method="POST" action="{{ route('checkin.forfeit', [$match, $entry]) }}"
                                          onsubmit="return confirm('Forfeit this player? Their opponent advances.')">
                                        @csrf
                                        <button class="px-3 py-1 bg-red-600 text-white rounded text-sm">Forfeit</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="text-gray-500">No matches are ready to play yet.</p>
            @endforelse
        </div>

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-3">Forfeit log</h3>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600">
                        <th class="py-1">Match</th><th>Forfeited</th><th>Winner</th><th>Reason</th><th>When</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($forfeits as $f)
                        <tr class="border-t">
                            <td class="py-1">#{{ $f->gameMatch->match_number }}</td>
                            <td>{{ $f->forfeitingEntry?->display_name ?? '-' }}</td>
                            <td>{{ $f->winnerEntry?->display_name ?? '-' }}</td>
                            <td>{{ str_replace('_', ' ', $f->reason) }} ({{ $f->triggered_by }})</td>
                            <td>{{ $f->processed_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-2 text-gray-500">No forfeits yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>