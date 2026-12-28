<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Season Leaderboard
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow rounded-lg p-6">

                <h3 class="text-lg font-semibold mb-2">
                    {{ $year }} Season Rankings
                </h3>

                <p class="text-sm text-gray-600 mb-6">
                    Rankings are based on tournament placements.
                    Inactive players lose 10% of their points per full
                    30 days of inactivity, up to 50%.
                </p>

                @if($players->isEmpty())
                    <p class="text-gray-600">
                        No completed qualifying tournaments yet.
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-gray-100">
                                <tr>
                                    <th class="p-3">Rank</th>
                                    <th class="p-3">Player</th>
                                    <th class="p-3">Tournaments</th>
                                    <th class="p-3">Earned points</th>
                                    <th class="p-3">Decay</th>
                                    <th class="p-3">Final points</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($players as $player)
                                    <tr class="border-b">
                                        <td class="p-3">{{ $player['rank'] }}</td>
                                        <td class="p-3">{{ $player['name'] }}</td>
                                        <td class="p-3">{{ $player['tournaments'] }}</td>
                                        <td class="p-3">{{ $player['raw_points'] }}</td>
                                        <td class="p-3">{{ $player['decay_percent'] }}%</td>
                                        <td class="p-3 font-semibold">{{ $player['points'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-6 text-sm text-gray-600">
                    <strong>Placement points:</strong>
                    1st: 100 · 2nd: 70 · 3rd: 50 · 4th: 30 · Others: 10
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
