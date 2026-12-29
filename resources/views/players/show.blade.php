<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">Player: {{ $player->name }}</h2>
    </x-slot>

    <div class="max-w-4xl mx-auto p-6 space-y-6">

        <div class="bg-white p-6 rounded shadow grid grid-cols-2 gap-3">
            <p><strong>Current rating:</strong> {{ $player->rating }}</p>
            <p><strong>Matches played:</strong> {{ $summary['played'] }}</p>
            <p><strong>Wins:</strong> {{ $summary['wins'] }}</p>
            <p><strong>Losses:</strong> {{ $summary['losses'] }}</p>
            <p><strong>Current streak:</strong> {{ $summary['current_streak'] }}</p>
            <p><strong>Longest win streak:</strong> {{ $summary['longest_win_streak'] }}</p>
        </div>

        <div class="bg-white p-6 rounded shadow">
            <h3 class="font-bold text-lg mb-3">Match history (newest first)</h3>

            @forelse($summary['history'] as $row)
                <div class="border-b py-2 flex justify-between">
                    <span>
                        {{ $row['match']->entry1?->display_name }}
                        vs
                        {{ $row['match']->entry2?->display_name }}
                    </span>
                    <span class="{{ $row['won'] ? 'text-green-700' : 'text-red-700' }}">
                        {{ $row['won'] ? 'Win' : 'Loss' }}
                    </span>
                </div>
            @empty
                <p class="text-gray-500">No finished matches yet.</p>
            @endforelse
        </div>

        <div class="bg-white p-6 rounded shadow">
            <h3 class="font-bold text-lg mb-3">Rating history</h3>

            @forelse($ratings as $row)
                <div class="border-b py-2">
                    {{ $row->tournament }}:
                    {{ $row->before }} → {{ $row->after }}
                    ({{ $row->change >= 0 ? '+' : '' }}{{ $row->change }})
                </div>
            @empty
                <p class="text-gray-500">No rated matches yet.</p>
            @endforelse
        </div>

        <a href="{{ route('players.head-to-head') }}" class="text-blue-600 underline">
            Compare with another player
        </a>
    </div>
</x-app-layout>