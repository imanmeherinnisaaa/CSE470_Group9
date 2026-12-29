<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Suspicious Results</h2>
    </x-slot>

    <div class="max-w-4xl mx-auto p-6 space-y-4">

        @if(session('success'))
            <div class="bg-green-100 text-green-800 p-3 rounded">{{ session('success') }}</div>
        @endif

        @forelse($flags as $flag)
            <div class="bg-white p-4 rounded shadow">
                <p class="font-semibold">
                    {{ $flag->reason === 'rating_jump' ? 'Rating jump' : 'Repeated identical result' }}
                </p>

                <p>
                    Match #{{ $flag->game_match_id }}:
                    {{ $flag->gameMatch->entry1?->display_name ?? 'TBD' }}
                    vs
                    {{ $flag->gameMatch->entry2?->display_name ?? 'TBD' }}
                </p>

                <p class="text-sm text-gray-700 mt-1">{{ $flag->details }}</p>

                <a href="{{ route('matches.result.create', $flag->gameMatch) }}"
                   class="text-blue-600 underline text-sm">View match</a>

                <div class="flex gap-2 mt-3">
                    <form method="POST" action="{{ route('flags.review', $flag) }}">
                        @csrf
                        <input type="hidden" name="decision" value="dismiss">
                        <button type="submit" class="bg-gray-600 text-white px-3 py-1 rounded">
                            Looks fine
                        </button>
                    </form>

                    <form method="POST" action="{{ route('flags.review', $flag) }}">
                        @csrf
                        <input type="hidden" name="decision" value="confirm">
                        <button type="submit" class="bg-red-600 text-white px-3 py-1 rounded">
                            Mark suspicious
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <p class="text-gray-500">No open flags.</p>
        @endforelse
    </div>
</x-app-layout>