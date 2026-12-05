@php
    $user = auth()->user();

    $brandHref = route('login');
    $brandLabel = 'Portal';

    if ($user) {
        if ($user->isAdmin()) {
            $brandHref = route('admin.dashboard');
            $brandLabel = 'Admin Panel';
        } elseif ($user->hasRole('moderator')) {
            $brandHref = route('admin.moderator-screen');
            $brandLabel = 'Moderator';
        } elseif ($user->hasRole('participant')) {
            $brandHref = route('admin.participants');
            $brandLabel = 'Participants Portal';
        } elseif ($user->hasRole('team')) {
            $brandHref = route('team.dashboard');
            $brandLabel = 'Team Portal';
        } elseif ($user->hasRole('player')) {
            $brandHref = route('player.profile');
            $brandLabel = 'Player Portal';
        }
    }
@endphp

<nav class="navbar navbar-expand-lg navbar-dark sticky-top app-navbar">
    <div class="container-fluid">
        <a class="navbar-brand" href="{{ $brandHref }}">
            <i class="bi bi-diagram-3"></i> {{ $brandLabel }}
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#portalNavbar" aria-controls="portalNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="portalNavbar">
            <ul class="navbar-nav ms-auto">
                @if($user && $user->isAdmin())
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif href="{{ route('admin.dashboard') }}">
                            <i class="bi bi-house"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.participants') || request()->routeIs('admin.participant.*') ? 'active' : '' }}" @if(request()->routeIs('admin.participants') || request()->routeIs('admin.participant.*')) aria-current="page" @endif href="{{ route('admin.participants') }}">
                            <i class="bi bi-people"></i> Participants
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.teams') ? 'active' : '' }}" href="{{ route('admin.teams') }}">
                            <i class="bi bi-shield"></i> Teams
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.drafting-screen') ? 'active' : '' }}" href="{{ route('admin.drafting-screen') }}">
                            <i class="bi bi-tv"></i> Drafting Screen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.moderator-screen') ? 'active' : '' }}" href="{{ route('admin.moderator-screen') }}">
                            <i class="bi bi-easel"></i> Moderator Screen
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.users') ? 'active' : '' }}" href="{{ route('admin.users') }}">
                            <i class="bi bi-person-gear"></i> Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.settings') ? 'active' : '' }}" href="{{ route('admin.settings') }}">
                            <i class="bi bi-gear"></i> Settings
                        </a>
                    </li>
                @elseif($user && $user->hasRole('moderator'))
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.moderator-screen') ? 'active' : '' }}" @if(request()->routeIs('admin.moderator-screen')) aria-current="page" @endif href="{{ route('admin.moderator-screen') }}">
                            <i class="bi bi-easel"></i> Moderator Screen
                        </a>
                    </li>
                @elseif($user && $user->hasRole('participant'))
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('admin.participants') || request()->routeIs('admin.participant.*') ? 'active' : '' }}" @if(request()->routeIs('admin.participants') || request()->routeIs('admin.participant.*')) aria-current="page" @endif href="{{ route('admin.participants') }}">
                            <i class="bi bi-people"></i> Participants
                        </a>
                    </li>
                @elseif($user && $user->hasRole('team'))
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('team.dashboard') ? 'active' : '' }}" href="{{ route('team.dashboard') }}">
                            <i class="bi bi-speedometer2"></i> Team Dashboard
                        </a>
                    </li>
                @elseif($user && $user->hasRole('player'))
                    <li class="nav-item">
                        <a class="nav-link {{ request()->routeIs('player.profile') ? 'active' : '' }}" href="{{ route('player.profile') }}">
                            <i class="bi bi-person-circle"></i> Player Profile
                        </a>
                    </li>
                @endif

                @if($user)
                    @if($user->isAdmin() || (! $user->hasRole('participant') && ! $user->hasRole('moderator')) || $user->hasRole('team'))
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('activities.index') ? 'active' : '' }}" href="{{ route('activities.index') }}">
                                <i class="bi bi-activity"></i> Activities
                            </a>
                        </li>
                    @endif
                    <li class="nav-item">
                        <form id="logout-form" method="POST" action="{{ route('logout') }}" class="d-inline">
                            @csrf
                            <button type="submit" class="nav-link" style="border: none; background: none; cursor: pointer;">
                                <i class="bi bi-box-arrow-right"></i> Logout
                            </button>
                        </form>
                    </li>
                @endif
            </ul>
        </div>
    </div>
</nav>

@if($user && $user->hasRole('team'))
    @php
        $teamUserTeam = \App\Models\Team::whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])->first()
            ?? \App\Models\Team::whereRaw('LOWER(name) = ?', [strtolower((string) $user->name)])->first();
    @endphp
    @if($teamUserTeam)
        <script>
            (function () {
                const teamId = {{ (int) $teamUserTeam->id }};
                const leagueType = "{{ $teamUserTeam->league_type ?? 'male' }}";
                const targetUrl = "{{ route('team.dashboard') }}";
                const checkUrl = "{{ route('team.draft.check-turn') }}";

                function redirectToDraft() {
                    const currentPath = window.location.pathname.replace(/\/+$/, '');
                    const targetPath = new URL(targetUrl, window.location.origin).pathname.replace(/\/+$/, '');
                    if (currentPath !== targetPath) {
                        window.location.href = targetUrl;
                    }
                }

                function handleTurnEvent(event) {
                    if (!event) return;
                    const cTeamId = parseInt(event.currentTeamId || (event.detail && event.detail.currentTeamId));
                    const isStatusActive = (event.status === 'active' || (event.detail && event.detail.hasActiveRound));
                    const isPaused = Boolean(event.isPaused || (event.detail && event.detail.isPaused));
                    const isWaiting = Boolean(event.isWaitingForAdmin);

                    if (cTeamId === teamId && isStatusActive && !isPaused && !isWaiting) {
                        redirectToDraft();
                    }
                }

                // WebSocket Listener via Echo
                document.addEventListener('DOMContentLoaded', function () {
                    if (typeof window.Echo !== 'undefined') {
                        try {
                            window.Echo.channel('draft.league.' + leagueType)
                                .listen('.draft.turn.changed', handleTurnEvent)
                                .listen('DraftTurnChanged', handleTurnEvent);
                        } catch (e) {
                            console.warn('Echo listener registration failed:', e);
                        }
                    }

                    // Fallback timer-sync window event
                    window.addEventListener('timer-sync', handleTurnEvent);

                    // Polling fallback every 4 seconds when user is on another page
                    const currentPath = window.location.pathname.replace(/\/+$/, '');
                    const targetPath = new URL(targetUrl, window.location.origin).pathname.replace(/\/+$/, '');
                    if (currentPath !== targetPath) {
                        setInterval(function () {
                            fetch(checkUrl, {
                                headers: {
                                    'Accept': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest'
                                }
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data && data.is_turn) {
                                    redirectToDraft();
                                }
                            })
                            .catch(() => {});
                        }, 4000);
                    }
                });
            })();
        </script>
    @endif
@endif
