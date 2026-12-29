<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">Tournaments</h2>
    </x-slot>

    <div class="tf-page">
        <div class="tf-banner">
            <h1>Tournament Center</h1>
            <p>Browse tournaments and access competition management.</p>
        </div>

        @if(session('status'))
            <div class="tf-panel text-green-700">{{ session('status') }}</div>
        @endif

        <div class="tf-actions">
            @if(auth()->user()->role === 'organizer')
                <a class="tf-btn" href="{{ route('tournaments.create') }}">
                    + Create Tournament
                </a>
            @endif
        </div>

        <div class="tf-grid">
            @forelse($tournaments as $t)
                <a class="tf-panel tf-card-link"
                   href="{{ route('tournaments.show', $t) }}">
                    <span class="tf-tag">{{ ucfirst($t->status) }}</span>
                    <h3 class="tf-heading" style="margin-top:12px;">
                        {{ $t->name }}
                    </h3>
                    <p class="tf-muted">{{ $t->game }} | {{ $t->formatLabel() }}</p>
                    <p class="text-blue-700 font-semibold mt-4">View tournament &rarr;</p>
                </a>
            @empty
                <div class="tf-panel">
                    <h3 class="tf-heading">No tournaments yet</h3>
                    <p class="tf-muted">Tournaments will appear here once created.</p>
                </div>
            @endforelse
        </div>

        <div class="mt-4">{{ $tournaments->links() }}</div>
    </div>
</x-app-layout>