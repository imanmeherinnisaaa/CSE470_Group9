<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl">My Matches</h2>
    </x-slot>

    <div class="max-w-4xl mx-auto p-6 space-y-4">

        @if(session('success'))
            <div class="bg-green-100 text-green-800 p-3 rounded">{{ session('success') }}</div>
        @endif

        {{-- Player tools: available to everyone --}}
        <div class="bg-white p-4 rounded shadow">
            <h3 class="font-bold text-lg mb-3">Player tools</h3>

            <div class="flex flex-wrap gap-3">
                <a href="{{ route('players.show', auth()->user()) }}"
                   class="bg-gray-800 text-white px-3 py-2 rounded">
                    My profile
                </a>

                <a href="{{ route('players.head-to-head') }}"
                   class="bg-blue-600 text-white px-3 py-2 rounded">
                    Head to head
                </a>

                <a href="{{ route('players.head-to-head') }}"
                   class="bg-blue-100 text-blue-800 px-3 py-2 rounded">
                    Compare players
                </a>
            </div>
        </div>

        {{-- Moderator tasks: only shown to moderators --}}
        @if(auth()->user()->role === 'moderator')
            <div class="bg-yellow-50 border border-yellow-300 rounded p-4 space-y-3">
                <h3 class="font-bold text-lg">Moderator tasks</h3>

                <p class="font-semibold">Open disputes</p>

                @forelse($openDisputes as $dispute)
                    <div class="flex justify-between items-center bg-white rounded p-3">
                        <span>
                            Match #{{ $dispute->game_match_id }}:
                            {{ $dispute->gameMatch->entry1?->display_name ?? 'TBD' }}
                            vs
                            {{ $dispute->gameMatch->entry2?->display_name ?? 'TBD' }}
                            ({{ $dispute->gameMatch->tournament->name }})
                        </span>
                        <a href="{{ route('disputes.show', $dispute->gameMatch) }}"
                           class="bg-gray-800 text-white px-3 py-1 rounded">
                            Rule on dispute
                        </a>
                    </div>
                @empty
                    <p class="text-sm text-gray-600">No open disputes.</p>
                @endforelse

                <p class="font-semibold">Suspicious results</p>

                <div class="flex justify-between items-center bg-white rounded p-3">
                    <span>{{ $openFlags->count() }} open flag(s) to review</span>
                    <a href="{{ route('flags.index') }}"
                       class="bg-red-600 text-white px-3 py-1 rounded">
                        Review flags
                    </a>
                </div>
            </div>
        @endif

        {{-- Player's own matches --}}
        <h3 class="font-bold text-lg">Your matches</h3>

        @forelse($matches as $match)
            <div class="bg-white p-4 rounded shadow">
                <p class="text-sm text-gray-500">
                    {{ $match->tournament->name }} · Match #{{ $match->match_number }} · {{ ucfirst($match->status) }}
                    @if($match->status === 'completed' && $match->score1 !== null)
                        · Score {{ $match->score1 }} - {{ $match->score2 }}
                    @endif
                </p>

                <p class="font-semibold mt-1">
                    @if($match->entry1?->user)
                        <a href="{{ route('players.show', $match->entry1->user) }}" class="underline">
                            {{ $match->entry1->display_name }}
                        </a>
                    @else
                        {{ $match->entry1?->display_name ?? 'TBD' }}
                    @endif

                    vs

                    @if($match->entry2?->user)
                        <a href="{{ route('players.show', $match->entry2->user) }}" class="underline">
                            {{ $match->entry2->display_name }}
                        </a>
                    @else
                        {{ $match->entry2?->display_name ?? 'TBD' }}
                    @endif
                </p>

                <div class="flex flex-wrap gap-3 mt-3">
                    @if($match->status === 'ready')
                        <a href="{{ route('matches.result.create', $match) }}"
                           class="bg-blue-600 text-white px-3 py-1 rounded">
                            Report result
                        </a>
                    @elseif($match->status === 'conflicting')
                        <a href="{{ route('disputes.show', $match) }}"
                           class="bg-red-600 text-white px-3 py-1 rounded">
                            Open dispute
                        </a>
                    @else
                        <a href="{{ route('matches.result.create', $match) }}"
                           class="bg-gray-600 text-white px-3 py-1 rounded">
                            View result
                        </a>
                    @endif

                    <a href="{{ route('bracket.show', $match->tournament) }}"
                       class="underline py-1">
                        See bracket
                    </a>
                </div>
            </div>
        @empty
            <p class="text-gray-500">You have no matches yet. Once the bracket is made, your matches appear here.</p>
        @endforelse
    </div>
</x-app-layout>