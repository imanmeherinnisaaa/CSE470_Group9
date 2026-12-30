<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            {{ $tournament->name }}
        </h2>
    </x-slot>

    <div class="tf-page">

        <div class="tf-banner">
            <span class="tf-tag">{{ ucfirst($tournament->status) }}</span>
            <h1 style="margin-top:12px;">{{ $tournament->name }}</h1>
            <p>{{ $tournament->game }} | {{ $tournament->formatLabel() }}</p>
        </div>

        @if (session('status'))
            <div class="tf-panel text-green-700">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="tf-panel text-red-700">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="tf-panel">
            <h3 class="tf-heading">Tournament Information</h3>

            <div class="tf-grid">
                <p><b>Game:</b> {{ $tournament->game }}</p>
                <p><b>Format:</b> {{ $tournament->formatLabel() }}</p>
                <p><b>Status:</b> {{ ucfirst($tournament->status) }}</p>
                <p><b>Participants:</b> {{ $confirmed->count() }} / {{ $tournament->max_participants }}</p>
                <p><b>Minimum:</b> {{ $tournament->min_participants }}</p>
                <p><b>Maximum:</b> {{ $tournament->max_participants }}</p>
                <p><b>Match type:</b> Best of {{ $tournament->best_of }}</p>

                @if ($tournament->format === 'swiss')
                    <p><b>Swiss rounds:</b> {{ $tournament->swiss_rounds }}</p>
                @endif

                <p><b>Estimated matches:</b> {{ $estimate }}</p>

                <p>
                    <b>Registration:</b>
                    {{ $tournament->registration_opens_at?->format('d M Y, h:i A') ?? 'Not specified' }}
                    –
                    {{ $tournament->registration_closes_at?->format('d M Y, h:i A') ?? 'Not specified' }}
                </p>

                <p>
                    <b>Schedule:</b>
                    {{ $tournament->starts_at?->format('d M Y, h:i A') ?? 'Not specified' }}
                    –
                    {{ $tournament->ends_at?->format('d M Y, h:i A') ?? 'Not specified' }}
                </p>
            </div>

            @if ($tournament->rules)
                <div class="mt-4">
                    <b>Tournament Rules</b>
                    <p class="whitespace-pre-line tf-muted">{{ $tournament->rules }}</p>
                </div>
            @endif
        </div>

        <div class="tf-panel">
            <h3 class="tf-heading">Tournament Actions</h3>

            <div class="tf-actions">

                @if (auth()->check() && in_array(auth()->user()->role, ['player', 'team_captain'], true)
                    && auth()->id() !== $tournament->organizer_id)

                    <a class="tf-btn" href="{{ route('tournaments.entry.show', $tournament) }}">
                        Enter Tournament
                    </a>

                    <a class="tf-btn" href="{{ route('checkin.index', $tournament) }}">
                        Check-in
                    </a>

                    @if ($confirmed->contains(function ($entry) {
                        return $entry->user_id === auth()->id();
                    }))
                        <a class="tf-btn" href="{{ route('availability.index', $tournament) }}">
                            Submit Availability
                        </a>
                    @endif

                @endif

                @if (in_array($tournament->format, ['single_elimination', 'double_elimination'], true))
                    <a class="tf-btn" href="{{ route('bracket.show', $tournament) }}">
                        View Bracket
                    </a>
                @endif

                @auth
                    <a class="tf-btn" href="{{ route('ledger.show', $tournament) }}">
                        Prize Ledger
                    </a>
                @endauth


                @if (in_array($tournament->status, ['completed', 'archived'], true)
                    || (auth()->check() && auth()->id() === $tournament->organizer_id))
                    <a class="tf-btn" href="{{ route('report.show', $tournament) }}">
                        Report
                    </a>
                @endif

                @if (auth()->check() && auth()->id() === $tournament->organizer_id && $tournament->status !== 'archived')

                    <a class="tf-btn" href="{{ route('schedule.index', $tournament) }}">
                        Manage Schedule
                    </a>

                    <a class="tf-btn" href="{{ route('participants.index', $tournament) }}">
                        Manage Participants
                    </a>

                    <a class="tf-btn tf-secondary" href="{{ route('tournaments.edit', $tournament) }}">
                        Edit Tournament
                    </a>

                    @if (in_array($tournament->format, ['single_elimination', 'double_elimination'], true))
                        <form method="POST" action="{{ route('bracket.generate', $tournament) }}">
                            @csrf
                            <button class="tf-btn" type="submit">
                                Generate / Regenerate Bracket
                            </button>
                        </form>
                    @endif

                    <form method="POST"
                          action="{{ route('tournaments.destroy', $tournament) }}"
                          onsubmit="return confirm('Are you sure you want to delete this tournament?')">
                        @csrf
                        @method('DELETE')
                        <button class="tf-btn tf-danger" type="submit">
                            Delete Tournament
                        </button>
                    </form>

                @endif

            </div>

            <a class="tf-btn tf-secondary" href="{{ route('tournaments.index') }}">
                Back to Tournaments
            </a>
        </div>

        <div class="tf-panel">
            <h3 class="tf-heading">Confirmed Participants ({{ $confirmed->count() }})</h3>

            @forelse ($confirmed as $entry)
                <p class="border-b py-2">{{ $entry->display_name }}</p>
            @empty
                <p class="tf-muted">No confirmed participants yet.</p>
            @endforelse
        </div>

        <div class="tf-panel">
            <h3 class="tf-heading">Waitlist ({{ $waitlist->count() }})</h3>

            @forelse ($waitlist as $entry)
                <p class="border-b py-2">{{ $entry->display_name }}</p>
            @empty
                <p class="tf-muted">No one is on the waitlist.</p>
            @endforelse
        </div>

    </div>
</x-app-layout>