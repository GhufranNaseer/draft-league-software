<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="reverb-key" content="{{ config('broadcasting.connections.reverb.key') }}">
    <meta name="reverb-host" content="{{ env('VITE_REVERB_HOST', request()->getHost()) }}">
    <meta name="reverb-port" content="{{ env('VITE_REVERB_PORT', request()->getPort() ?: (request()->isSecure() ? 443 : 80)) }}">
    <meta name="reverb-scheme" content="{{ env('VITE_REVERB_SCHEME', request()->isSecure() ? 'https' : 'http') }}">
    <script>
        window.__REVERB_KEY__ = "{{ config('broadcasting.connections.reverb.key') }}";
    </script>
    <title>Team Dashboard</title>
    @include('partials.head-favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/navbar.css') }}">
    @vite(['resources/js/app.js'])
    <script src="{{ asset('assets/js/draft-timer.js') }}"></script>
    @livewireStyles
</head>
<body class="bg-light">
@include('partials.portal-navbar')

<div class="container py-4">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card mb-4">
        <div class="card-body">
            <h3 class="mb-2 text-center">{{ $team->name }}</h3>

            {{-- Prominent Team Turn Clock --}}
            <div class="d-flex flex-column align-items-center justify-content-center my-3"
                 x-data="ktplDraftTimerComponent()"
                 x-init="initTimer({
                     remaining: {{ (int) ($remainingTurnSeconds ?? 0) }},
                     total: {{ (int) ($activeRound->turn_time_seconds ?? 60) }},
                     isPaused: {{ ($activeRound && $activeRound->is_paused) ? 'true' : 'false' }},
                     turnKey: '{{ $activeRound ? ($activeRound->id . '-' . $activeRound->current_pick_number . '@' . ($activeRound->current_turn_started_at?->toIso8601String() ?? '')) : 'none' }}',
                     hasActiveRound: {{ $activeRound ? 'true' : 'false' }},
                     turnStartedAtMs: {{ $activeRound && $activeRound->current_turn_started_at ? $activeRound->current_turn_started_at->getTimestampMs() : 'null' }},
                     serverTimeMs: {{ (int) round(microtime(true) * 1000) }},
                     stateVersion: {{ (int) round(microtime(true) * 1000) }}
                 })"
                 x-destroy="destroyTimer()">
                <div class="text-uppercase small fw-bold text-muted mb-1">
                    <i class="bi bi-clock-history"></i> Team Turn Clock
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="px-4 py-2 rounded-3 bg-dark text-white shadow-sm border border-secondary" style="font-family: monospace; letter-spacing: 2px;">
                        <span style="font-size: 2.8rem; font-weight: 800; line-height: 1;" wire:ignore x-text="formatTime(remaining)">00:00</span>
                    </div>
                    <span class="badge bg-warning text-dark fs-6" x-show="isPaused" style="{{ ($activeRound && $activeRound->is_paused) ? '' : 'display: none;' }}">
                        <i class="bi bi-pause-fill"></i> PAUSED
                    </span>
                </div>
                @if($activeRound)
                    <div class="mt-2 text-muted small">
                        <span>Current Turn: <strong>{{ $activeRound->currentTeam?->name ?: 'N/A' }}</strong></span>
                        @if($isTeamTurn)
                            <span class="badge text-bg-success ms-2"><i class="bi bi-play-circle-fill"></i> Your Turn</span>
                        @endif
                    </div>
                @else
                    <div class="mt-2 text-muted small">No active round</div>
                @endif
            </div>

            <div class="row">
                <div class="col-md-8">
                    <p class="mb-1"><strong>Email:</strong> {{ $team->email }}</p>
                    <p class="mb-1"><strong>League:</strong> {{ $teamLeagueLabel ?? ucfirst((string) ($teamLeagueType ?? $team->league_type ?? 'male')) }}</p>
                    <p class="mb-1"><strong>Captain:</strong> {{ $team->captain_name ?: 'Not set' }}</p>
                    <p class="mb-0"><strong>Roster:</strong> {{ $participants->count() }} / {{ $team->max_players }}</p>
                </div>
                <div class="col-md-4">
                    <div class="d-flex flex-column align-items-center">
                        @if($team->logo)
                            <img src="{{ asset('storage/' . ltrim($team->logo, '/')) }}" alt="Team Logo" class="img-thumbnail mb-3" style="max-width: 150px; max-height: 150px;">
                        @else
                            <div class="bg-secondary text-white d-flex align-items-center justify-content-center rounded mb-3" style="width: 150px; height: 150px;">
                                <i class="bi bi-image" style="font-size: 2rem;"></i>
                            </div>
                        @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <livewire:team-draft-dashboard :team-id="$team->id" />
        </div>
    </div>

    <div class="card" id="drafted-players-card">
        <div class="card-body">
            <h5 class="mb-3">Drafted Players</h5>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Player Picture</th>
                            <th>Nickname</th>
                            <th>Name</th>
                            <th>Skills</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($participants as $participant)
                            <tr>
                                <td>
                                    @if($participant->passport_picture)
                                        <img
                                            src="{{ asset('storage/' . ltrim($participant->passport_picture, '/')) }}"
                                            alt="{{ $participant->full_name }}"
                                            class="rounded"
                                            style="width: 44px; height: 44px; object-fit: cover;"
                                        >
                                    @else
                                        <div class="bg-secondary text-white d-flex align-items-center justify-content-center rounded" style="width: 44px; height: 44px;">
                                            <i class="bi bi-person"></i>
                                        </div>
                                    @endif
                                </td>
                                <td><strong>{{ $participant->nick_name ?: '-' }}</strong></td>
                                <td>{{ $participant->full_name }}</td>
                                <td>
                                    @php $participantSkills = collect($participant->skill_categories ?? [])->filter()->values()->all(); @endphp
                                    @if(count($participantSkills))
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach($participantSkills as $skill)
                                                <span class="badge text-bg-light border">{{ $skill }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <small class="text-muted">No specific skills</small>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-3">No players drafted yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
@livewireScripts
</body>
</html>
