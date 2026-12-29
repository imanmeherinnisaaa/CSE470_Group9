<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between">
            <h2 class="font-semibold text-xl">{{ $tournament->name }}: Participants and repairs</h2>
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

        @if ($finished)
            <div class="p-3 bg-yellow-100 rounded">This tournament is finished, so entries can no longer be removed.</div>
        @endif

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-1">Entries</h3>
            <p class="text-sm text-gray-600 mb-3">
                Withdrawing or disqualifying an entry forfeits its unfinished matches, so the opponent advances.
                Standings are calculated from the matches, so they update by themselves.
            </p>

            @forelse ($entries as $entry)
                <div class="border-t py-3">
                    <div class="flex justify-between items-center">
                        <div>
                            <span class="font-medium">{{ $entry->seed ? '#'.$entry->seed.' ' : '' }}{{ $entry->display_name }}</span>
                            <span class="text-sm text-gray-600">({{ $entry->status }})</span>
                            @if ($entry->status_reason && ! $entry->isActive())
                                <div class="text-xs text-gray-500">{{ $entry->status_reason }}</div>
                            @endif
                        </div>
                    </div>

                    @if ($entry->isActive() && ! $finished)
                        <div class="flex flex-wrap gap-4 mt-2">
                            <form method="POST" action="{{ route('participants.withdraw', $entry) }}" class="flex gap-2 items-center"
                                  onsubmit="return confirm('Withdraw this entry? Its unfinished matches will be forfeited.')">
                                @csrf
                                <input type="text" name="reason" placeholder="Reason (optional)" maxlength="255"
                                       class="rounded-md border-gray-300 shadow-sm text-sm">
                                <button class="px-3 py-1 bg-gray-800 text-white rounded text-sm">Withdraw</button>
                            </form>

                            <form method="POST" action="{{ route('participants.disqualify', $entry) }}" class="flex gap-2 items-center"
                                  onsubmit="return confirm('Disqualify this entry? Its unfinished matches will be forfeited.')">
                                @csrf
                                <input type="text" name="reason" placeholder="Reason (required)" maxlength="255" required
                                       class="rounded-md border-gray-300 shadow-sm text-sm">
                                <button class="px-3 py-1 bg-red-600 text-white rounded text-sm">Disqualify</button>
                            </form>
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-gray-500">No entries yet.</p>
            @endforelse
        </div>

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-3">Repair log</h3>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600">
                        <th class="py-1">Entry</th><th>Action</th><th>Reason</th><th>By</th><th>Changes</th><th>When</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($log as $row)
                        <tr class="border-t align-top">
                            <td class="py-1">{{ $row->entry?->display_name ?? '-' }}</td>
                            <td>{{ $row->action }}</td>
                            <td>{{ $row->reason ?? '-' }}</td>
                            <td>{{ $row->performer?->name ?? '-' }}</td>
                            <td>
                                {{ $row->matches_forfeited }} forfeited, {{ $row->slots_vacated }} emptied
                                @if ($row->details)
                                    <div class="text-xs text-gray-500 whitespace-pre-line">{{ $row->details }}</div>
                                @endif
                            </td>
                            <td>{{ $row->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-2 text-gray-500">No repairs yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>