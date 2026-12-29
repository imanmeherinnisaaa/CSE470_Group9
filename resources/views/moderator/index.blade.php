<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Moderator Inbox</h2>
    </x-slot>

    <div class="max-w-4xl mx-auto p-6">
        <div class="bg-white p-6 rounded shadow">
            <h3 class="font-bold text-lg mb-4">Open disputes</h3>

            @forelse($disputes as $dispute)
                <a href="{{ route('disputes.show', $dispute->gameMatch) }}"
                   class="block border-b py-3 hover:bg-gray-50">
                    Match #{{ $dispute->game_match_id }}
                    — evidence deadline {{ $dispute->evidence_deadline->format('d M Y, H:i') }}
                </a>
            @empty
                <p class="text-gray-500">No open disputes.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>