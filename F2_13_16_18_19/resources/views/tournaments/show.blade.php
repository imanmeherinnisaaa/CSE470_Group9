<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">{{ $tournament->name }}</h2></x-slot>
    <div class="py-6 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">
        @if (session('status')) <div class="p-3 bg-green-100 rounded">{{ session('status') }}</div> @endif

        <div class="bg-white shadow rounded p-6 grid grid-cols-2 gap-3 text-sm">
            <div><b>Game:</b> {{ $tournament->game }}</div>
            <div><b>Format:</b> {{ $tournament->formatLabel() }}</div>
            <div><b>Participants:</b> {{ $tournament->min_participants }} – {{ $tournament->max_participants }}</div>
            <div><b>Match type:</b> Best of {{ $tournament->best_of }}</div>
            @if ($tournament->format === 'swiss')
                <div><b>Swiss rounds:</b> {{ $tournament->swiss_rounds }}</div>
            @endif
            <div><b>Status:</b> {{ $tournament->status }}</div>
            <div><b>Registration:</b> {{ $tournament->registration_opens_at?->format('d M Y H:i') ?? '—' }} → {{ $tournament->registration_closes_at?->format('d M Y H:i') ?? '—' }}</div>
            <div><b>Schedule window:</b> {{ $tournament->starts_at?->format('d M Y H:i') ?? '—' }} → {{ $tournament->ends_at?->format('d M Y H:i') ?? '—' }}</div>
            <div class="col-span-2"><b>Estimated matches at full capacity:</b> {{ $estimate }}</div>
            <div class="col-span-2"><b>Rules:</b><p class="whitespace-pre-line">{{ $tournament->rules ?: '—' }}</p></div>
        </div>

        <div class="flex flex-wrap gap-3">
            <a href="{{ route('tournaments.index') }}" class="px-4 py-2 bg-gray-200 rounded">Back</a>
            <a href="{{ route('tournaments.entry.show', $tournament) }}" class="px-4 py-2 bg-blue-600 text-white rounded">Entry</a>
            <a href="{{ route('ledger.show', $tournament) }}" class="px-4 py-2 bg-gray-200 rounded">Ledger</a>
            @if (auth()->id() === $tournament->organizer_id)
                <a href="{{ route('schedule.index', $tournament) }}" class="px-4 py-2 bg-gray-200 rounded">Schedule</a>
                @unless ($tournament->isLocked())
                    <a href="{{ route('tournaments.edit', $tournament) }}" class="px-4 py-2 bg-gray-200 rounded">Edit</a>
                @endunless
                <form method="POST" action="{{ route('tournaments.destroy', $tournament) }}" onsubmit="return confirm('Delete this tournament?')">
                    @csrf
                    @method('DELETE')
                    <button class="px-4 py-2 bg-red-600 text-white rounded">Delete</button>
                </form>
            @elseif ($isConfirmedParticipant)
                <a href="{{ route('availability.index', $tournament) }}" class="px-4 py-2 bg-gray-200 rounded">Availability</a>
            @endif
        </div>

        @if ($matches->isNotEmpty())
            <div class="bg-white shadow rounded p-6 space-y-3 text-sm">
                <h3 class="font-semibold text-base">Matches</h3>
                @foreach ($matches as $match)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                        <div>
                            <div class="font-medium">
                                {{ $match->round?->name ?? 'Match' }} #{{ $match->match_number }}:
                                {{ $match->entry1?->display_name ?? 'TBD' }} vs {{ $match->entry2?->display_name ?? 'TBD' }}
                            </div>
                            <div class="text-gray-600">
                                @if ($match->timeSlot)
                                    {{ $match->timeSlot->slot_date }} {{ $match->timeSlot->start_time }} - {{ $match->timeSlot->end_time }}
                                    @if ($match->timeSlot->station)
                                        | {{ $match->timeSlot->station->name }}
                                    @endif
                                @else
                                    Not scheduled yet
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('reschedule.show', $match) }}" class="px-3 py-1 bg-indigo-600 text-white rounded">Reschedule</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>