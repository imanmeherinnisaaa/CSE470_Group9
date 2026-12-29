<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl">Reschedule match #{{ $match->match_number ?? $match->id }}</h2>
            <a href="{{ route('tournaments.show', $tournament) }}" class="underline text-sm">Back to tournament</a>
        </div>
    </x-slot>

    {{-- Presentation only: every rule is enforced by RescheduleService. --}}
    <div class="py-6 max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-4">
        @if (session('status')) <div class="p-3 bg-green-100 rounded">{{ session('status') }}</div> @endif
        @if ($errors->any())
            <div class="p-3 bg-red-100 text-red-800 rounded">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <div class="bg-white shadow rounded p-6 text-sm">
            <div><b>Players:</b> {{ $players->pluck('name')->implode(' vs ') ?: 'Not set yet' }}</div>
            <div><b>Current time:</b> {{ $startsAt?->format('d M Y H:i') ?? 'Not scheduled' }}</div>
            <div><b>Limits:</b> {{ $settings->max_proposals }} proposals, {{ $settings->response_hours }}h to respond, {{ $settings->min_notice_hours }}h minimum notice</div>
        </div>

        @if ($isPlayer)
            @if ($active)
                <div class="bg-white shadow rounded p-6 border-l-4 border-indigo-500 space-y-3">
                    <h3 class="font-semibold">Open proposal</h3>
                    <p>
                        {{ $active->proposer->name }} proposed <b>{{ $active->proposed_time->format('d M Y H:i') }}</b>.
                        Respond by {{ $active->expires_at->format('d M H:i') }}, otherwise the original time stands.
                    </p>

                    @if ($active->responder_id === $userId)
                        <div class="flex flex-wrap gap-3 items-end">
                            <form method="POST" action="{{ route('reschedule.accept', $active) }}">
                                @csrf @method('PATCH')
                                <button class="px-4 py-2 bg-green-600 text-white rounded" type="submit">Accept</button>
                            </form>
                            <form method="POST" action="{{ route('reschedule.decline', $active) }}">
                                @csrf @method('PATCH')
                                <button class="px-4 py-2 border border-red-600 text-red-700 rounded" type="submit">Decline</button>
                            </form>
                            @if ($remaining > 0 && $slots->isNotEmpty())
                                <form method="POST" action="{{ route('reschedule.counter', $active) }}" class="flex gap-2">
                                    @csrf
                                    <select name="time_slot_id" class="border rounded" required>
                                        <option value="">Choose a time slot</option>
                                        @foreach ($slots as $slot)
                                            <option value="{{ $slot->id }}">{{ $slot->slot_date }} {{ $slot->start_time }} - {{ $slot->end_time }} | {{ $slot->station?->name ?? 'No station' }}</option>
                                        @endforeach
                                    </select>
                                    <button class="px-4 py-2 bg-indigo-600 text-white rounded" type="submit">Counter</button>
                                </form>
                            @endif
                        </div>
                    @else
                        <p class="text-gray-500">Waiting for your opponent to respond.</p>
                    @endif
                </div>
            @elseif ($rescheduleReason)
                <div class="bg-white shadow rounded p-6 text-sm text-gray-600">{{ $rescheduleReason }}</div>
            @elseif ($remaining > 0 && $slots->isNotEmpty())
                <form method="POST" action="{{ route('reschedule.store', $match) }}" class="bg-white shadow rounded p-6 space-y-3">
                    @csrf
                    <h3 class="font-semibold">Propose a new time</h3>
                    <select name="time_slot_id" class="border rounded" required>
                        <option value="">Choose a time slot</option>
                        @foreach ($slots as $slot)
                            <option value="{{ $slot->id }}" @selected(old('time_slot_id') == $slot->id)>{{ $slot->slot_date }} {{ $slot->start_time }} - {{ $slot->end_time }} | {{ $slot->station?->name ?? 'No station' }}</option>
                        @endforeach
                    </select>
                    <button class="px-4 py-2 bg-indigo-600 text-white rounded" type="submit">Send proposal</button>
                    <p class="text-xs text-gray-500">{{ $remaining }} proposal(s) left for this match.</p>
                </form>
            @elseif ($remaining > 0)
                <p class="bg-white shadow rounded p-6 text-sm text-gray-600">
                    No time slot is free for both players.
                    @if (\Illuminate\Support\Facades\Route::has('availability.index'))
                        <a class="underline" href="{{ route('availability.index', $tournament) }}">Update your availability</a> or ask the organizer to add slots.
                    @else
                        Ask the organizer to add available time slots.
                    @endif
                </p>
            @else
                <p class="bg-white shadow rounded p-6 text-sm text-gray-600">The organizer's proposal limit for this match has been reached.</p>
            @endif
        @endif

        @if ($isOrganizer)
            <form method="POST" action="{{ route('reschedule.settings', [$tournament, $match->id]) }}" class="bg-white shadow rounded p-6 grid grid-cols-3 gap-3 text-sm">
                @csrf @method('PUT')
                <h3 class="font-semibold col-span-3">Organizer limits (whole tournament)</h3>
                <label>Max proposals per match <input type="number" name="max_proposals" min="1" max="10" value="{{ old('max_proposals', $settings->max_proposals) }}" class="border rounded w-full"></label>
                <label>Hours to respond <input type="number" name="response_hours" min="1" max="168" value="{{ old('response_hours', $settings->response_hours) }}" class="border rounded w-full"></label>
                <label>Minimum notice (hours) <input type="number" name="min_notice_hours" min="0" max="168" value="{{ old('min_notice_hours', $settings->min_notice_hours) }}" class="border rounded w-full"></label>
                <div class="col-span-3"><button class="px-4 py-2 bg-indigo-600 text-white rounded" type="submit">Save limits</button></div>
            </form>
        @endif

        <div class="bg-white shadow rounded p-6">
            <h3 class="font-semibold mb-3">History</h3>
            <table class="w-full text-sm">
                <thead><tr class="text-left border-b"><th class="py-1">From</th><th>Proposed time</th><th>Status</th><th class="text-right">Sent</th></tr></thead>
                <tbody>
                @forelse ($history as $p)
                    <tr class="border-b">
                        <td class="py-1">{{ $p->proposer->name }}</td>
                        <td>{{ $p->proposed_time->format('d M Y H:i') }}</td>
                        <td>{{ ucfirst($p->status) }}</td>
                        <td class="text-right">{{ $p->created_at->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-2 text-gray-500">No proposals yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
