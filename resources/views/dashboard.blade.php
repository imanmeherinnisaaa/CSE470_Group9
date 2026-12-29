<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800">
            Tournament Dashboard
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

            <div style="background:linear-gradient(120deg,#172554,#1d4ed8);
                        color:white;padding:32px;border-radius:16px;
                        margin-bottom:28px;">

                <p style="font-size:13px;letter-spacing:2px;color:#bfdbfe;">
                    TOURNEYFORGE
                </p>

                <h1 style="font-size:30px;font-weight:700;margin:8px 0;">
                    Welcome, {{ auth()->user()->name }}!
                </h1>

                <p style="color:#dbeafe;">
                    Manage tournaments, track rankings and access your team.
                </p>

                <div style="margin-top:18px;">
                    <span style="background:#ffffff25;padding:6px 14px;
                                 border-radius:20px;font-size:13px;">
                        {{ ucfirst(auth()->user()->role ?? 'Player') }}
                    </span>
                </div>
            </div>

            <h2 style="font-size:22px;font-weight:700;color:#1f2937;
                       margin-bottom:16px;">
                Quick Access
            </h2>

            <div style="display:grid;
                        grid-template-columns:repeat(auto-fit,minmax(240px,1fr));
                        gap:20px;">

                <a href="{{ route('tournaments.index') }}"
                   style="background:white;border:1px solid #e5e7eb;
                          border-radius:14px;padding:24px;
                          box-shadow:0 3px 10px #0000000a;">

                    <div style="font-size:20px;font-weight:700;color:#1d4ed8;">
                        Tournaments
                    </div>

                    <p style="color:#64748b;margin-top:8px;">
                        Browse tournaments, registrations, brackets and matches.
                    </p>

                    <div style="margin-top:16px;color:#1d4ed8;font-weight:600;">
                        View tournaments →
                    </div>
                </a>

                <a href="{{ route('leaderboard.index') }}"
                   style="background:white;border:1px solid #e5e7eb;
                          border-radius:14px;padding:24px;
                          box-shadow:0 3px 10px #0000000a;">

                    <div style="font-size:20px;font-weight:700;color:#15803d;">
                        Season Leaderboard
                    </div>

                    <p style="color:#64748b;margin-top:8px;">
                        View seasonal rankings and tournament placement points.
                    </p>

                    <div style="margin-top:16px;color:#15803d;font-weight:600;">
                        View leaderboard →
                    </div>
                </a>

                <a href="{{ route('teams.mine') }}"
                   style="background:white;border:1px solid #e5e7eb;
                          border-radius:14px;padding:24px;
                          box-shadow:0 3px 10px #0000000a;">

                    <div style="font-size:20px;font-weight:700;color:#7c3aed;">
                        My Team
                    </div>

                    <p style="color:#64748b;margin-top:8px;">
                        Access your team and manage roster information.
                    </p>

                    <div style="margin-top:16px;color:#7c3aed;font-weight:600;">
                        Manage team →
                    </div>
                </a>

                @if (auth()->user()->role === 'organizer')
                    <a href="{{ route('tournaments.create') }}"
                       style="background:white;border:1px solid #e5e7eb;
                              border-radius:14px;padding:24px;
                              box-shadow:0 3px 10px #0000000a;">

                        <div style="font-size:20px;font-weight:700;color:#b45309;">
                            Create Tournament
                        </div>

                        <p style="color:#64748b;margin-top:8px;">
                            Configure a new tournament as an organizer.
                        </p>

                        <div style="margin-top:16px;color:#b45309;font-weight:600;">
                            Create tournament →
                        </div>
                    </a>
                @endif

            </div>

            <div style="margin-top:28px;background:white;
                        border:1px solid #e5e7eb;border-radius:14px;padding:24px;">

                <h3 style="font-size:18px;font-weight:700;color:#1f2937;">
                    Tournament Management
                </h3>

                <p style="color:#64748b;margin-top:8px;">
                    Open a tournament to access its entry, check-in,
                    bracket, scheduling and match-related features.
                    Available actions depend on your role and tournament status.
                </p>

                <a href="{{ route('tournaments.index') }}"
                   style="display:inline-block;margin-top:16px;
                          background:#1d4ed8;color:white;padding:10px 18px;
                          border-radius:8px;font-weight:600;">
                    Browse Tournaments
                </a>

            </div>
        </div>
    </div>
</x-app-layout>