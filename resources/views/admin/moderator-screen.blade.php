<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="reverb-key" content="{{ config('broadcasting.connections.reverb.key') }}">
<meta name="reverb-host" content="{{ env('VITE_REVERB_HOST', request()->getHost()) }}">
<meta name="reverb-port" content="{{ env('VITE_REVERB_PORT', request()->getPort() ?: (request()->isSecure() ? 443 : 80)) }}">
<meta name="reverb-scheme" content="{{ env('VITE_REVERB_SCHEME', request()->isSecure() ? 'https' : 'http') }}">
<title>PTPL 2026 - Moderator Screen</title>
@include('partials.head-favicon')
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;700&family=Bebas+Neue&display=swap" rel="stylesheet">
@vite(['resources/js/app.js'])
<style>
  :root {
    --lime: #c6f03a;
    --ink: #07150c;
    --panel: rgba(6, 24, 12, 0.72);
    --line: rgba(198, 240, 58, 0.28);
  }
  html, body {
    margin: 0;
    min-height: 100%;
    background: #0b2a14;
    color: #fff;
    font-family: 'Barlow Condensed', 'Segoe UI', sans-serif;
  }
  body {
    min-height: 100vh;
    background:
      radial-gradient(900px 480px at 8% 100%, rgba(135,118,45,.42), transparent 70%),
      radial-gradient(800px 460px at 92% 0%, rgba(0,40,16,.55), transparent 72%),
      linear-gradient(180deg, #245c2c 0%, #1d4a28 42%, #16341f 100%);
  }
  #adminControlBar {
    position: fixed; top: 14px; right: 16px; z-index: 20;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end;
    max-width: min(720px, calc(100vw - 32px));
    background: rgba(8, 28, 14, 0.88);
    border: 1px solid var(--line);
    border-radius: 40px;
    padding: 6px 14px;
    box-shadow: 0 4px 24px rgba(0,0,0,.45);
  }
  .ctrl-btn {
    background: rgba(255,255,255,.08);
    border: 1px solid rgba(255,255,255,.15);
    color: #fff;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 13px;
    text-decoration: none;
    cursor: pointer;
  }
  .ctrl-btn.active, .ctrl-btn:hover {
    background: rgba(198,240,58,.2);
    border-color: var(--lime);
    color: var(--lime);
  }
  .status-dot {
    width: 9px; height: 9px; border-radius: 50%; background: #28a745;
    box-shadow: 0 0 8px #28a745;
  }
  .status-dot.connecting { background: #ffc107; box-shadow: 0 0 8px #ffc107; }
  .status-dot.disconnected { background: #dc3545; box-shadow: 0 0 8px #dc3545; }
  .league-badge { color: #38e8ff; font-size: 13px; font-weight: 700; letter-spacing: .4px; }
  .stage {
    box-sizing: border-box;
    min-height: 100vh;
    padding: 28px 28px 22px;
  }
  .empty-screen, .board { min-height: calc(100vh - 50px); }
  .empty-screen {
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
  }
  .empty-screen h1, .kicker, .player-name, .team-name, .stat b, .queue-name, .recent-name {
    font-family: 'Bebas Neue', 'Barlow Condensed', Impact, sans-serif;
    font-weight: 400;
    letter-spacing: .04em;
  }
  .empty-screen h1 {
    margin: 0;
    font-size: clamp(64px, 8vw, 120px);
    line-height: .9;
  }
  .empty-screen p {
    margin: 14px 0 0;
    font-size: 28px;
    letter-spacing: .18em;
    color: rgba(255,255,255,.78);
  }
  .is-hidden { display: none !important; }
  .top {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 16px;
    margin-bottom: 18px;
    padding-right: 180px;
  }
  .kicker {
    color: var(--lime);
    font-size: 22px;
    letter-spacing: .22em;
  }
  .screen-title {
    margin: 0;
    font-family: 'Bebas Neue', Impact, sans-serif;
    font-size: clamp(42px, 5vw, 68px);
    line-height: .9;
  }
  .status-pill {
    border: 1px solid var(--line);
    background: rgba(0,0,0,.28);
    color: var(--lime);
    border-radius: 999px;
    padding: 8px 16px;
    font-size: 20px;
    letter-spacing: .14em;
  }
  .status-pill.paused, .status-pill.waiting { color: #ffd15c; }
  .hero {
    display: grid;
    grid-template-columns: 1.15fr .85fr;
    gap: 18px;
  }
  .panel {
    background: var(--panel);
    border: 1px solid var(--line);
    border-radius: 28px;
    padding: 22px 24px;
    box-shadow: 0 16px 40px rgba(0,0,0,.22);
    min-height: 340px;
  }
  .panel-label {
    color: rgba(255,255,255,.7);
    letter-spacing: .2em;
    font-size: 18px;
  }
  .player-row, .clock-row {
    display: flex;
    gap: 22px;
    align-items: center;
    margin-top: 16px;
  }
  .avatar, .logo {
    width: 168px;
    height: 168px;
    border-radius: 24px;
    object-fit: cover;
    background: rgba(255,255,255,.06);
    border: 1px solid rgba(255,255,255,.12);
    flex: none;
  }
  .logo { object-fit: contain; padding: 12px; }
  .initials {
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Bebas Neue', Impact, sans-serif;
    font-size: 64px;
    color: var(--lime);
  }
  .player-name, .team-name {
    margin: 0;
    font-size: clamp(48px, 5vw, 78px);
    line-height: .9;
  }
  .meta {
    margin-top: 10px;
    font-size: 26px;
    color: rgba(255,255,255,.86);
  }
  .clock {
    margin-left: auto;
    text-align: right;
  }
  .clock b {
    display: block;
    font-family: 'Bebas Neue', Impact, sans-serif;
    font-size: clamp(72px, 8vw, 120px);
    line-height: .85;
    color: var(--lime);
    font-weight: 400;
  }
  .stats {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 12px;
    margin-top: 16px;
  }
  .stat {
    background: rgba(0,0,0,.22);
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 18px;
    padding: 12px 14px;
  }
  .stat span {
    display: block;
    letter-spacing: .14em;
    font-size: 14px;
    color: rgba(255,255,255,.62);
  }
  .stat b {
    display: block;
    margin-top: 4px;
    font-size: 32px;
    line-height: 1;
  }
  .lower {
    display: grid;
    grid-template-columns: .9fr 1.1fr;
    gap: 16px;
    margin-top: 16px;
  }
  .queue, .recent { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
  .queue-item, .recent-item {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    background: rgba(255,255,255,.04);
    border-radius: 14px;
    padding: 8px 12px;
  }
  .queue-name, .recent-name { font-size: 28px; }
  .skip-banner {
    margin-top: 14px;
    border-radius: 16px;
    padding: 10px 16px;
    background: rgba(120, 16, 28, .72);
    letter-spacing: .08em;
    font-size: 22px;
  }
  @media (max-width: 1100px) {
    .hero, .lower, .stats { grid-template-columns: 1fr 1fr; }
    .stats { grid-template-columns: repeat(3, 1fr); }
    .top { padding-right: 0; margin-top: 54px; }
    .player-row, .clock-row { align-items: flex-start; }
    .clock { margin-left: 0; text-align: left; }
  }
  @media (max-width: 720px) {
    .stage { padding: 16px; }
    .hero, .lower, .stats, .player-row, .clock-row { grid-template-columns: 1fr; display: grid; }
    .avatar, .logo { width: 120px; height: 120px; }
  }
</style>
</head>
<body>
<div id="adminControlBar">
  <span class="status-dot connecting" id="liveStatusDot" title="Connecting"></span>
  <span class="league-badge" id="leagueBadgeText">{{ strtoupper($leagueType) }} LEAGUE</span>
  @if(($availableLeagues ?? collect())->count() > 1)
    @foreach($availableLeagues as $lg)
      <a href="{{ route('admin.moderator-screen', ['league' => $lg->slug]) }}" class="ctrl-btn {{ $leagueType === $lg->slug ? 'active' : '' }}">{{ $lg->name }}</a>
    @endforeach
  @endif
  <button type="button" class="ctrl-btn" id="fsToggleBtn">Fullscreen</button>
  @if(auth()->user()?->isAdmin())
    <a href="{{ route('admin.dashboard') }}" class="ctrl-btn">Admin Panel</a>
  @else
    <form method="POST" action="{{ route('logout') }}" style="margin:0;">
      @csrf
      <button type="submit" class="ctrl-btn">Logout</button>
    </form>
  @endif
</div>

<div class="stage" data-started="{{ !empty($state['started']) ? '1' : '0' }}">
  <div id="emptyScreen" class="empty-screen {{ !empty($state['started']) ? 'is-hidden' : '' }}">
    <div>
      <div class="kicker">MODERATOR SCREEN</div>
      <h1>DRAFT NOT STARTED</h1>
      <p>WAITING FOR THE LIVE DRAFT</p>
    </div>
  </div>

  <div id="board" class="board {{ empty($state['started']) ? 'is-hidden' : '' }}">
    <div class="top">
      <div>
        <div class="kicker" id="leagueKicker">MODERATOR SCREEN</div>
        <h1 class="screen-title">LIVE DRAFT</h1>
      </div>
      <div class="status-pill" id="statusPill">LIVE</div>
    </div>

    <div class="hero">
      <section class="panel" id="playerPanel">
        <div class="panel-label">CURRENT DRAFT PICK</div>
        <div class="player-row">
          <img id="playerPhoto" class="avatar is-hidden" alt="">
          <div id="playerInitials" class="avatar initials">—</div>
          <div>
            <h2 class="player-name" id="playerName">WAITING FOR FIRST PICK</h2>
            <div class="meta" id="playerMeta"></div>
          </div>
        </div>
      </section>

      <section class="panel">
        <div class="panel-label">NEXT PICK</div>
        <div class="clock-row">
          <img id="teamLogo" class="logo is-hidden" alt="">
          <div id="teamInitials" class="logo initials">—</div>
          <div>
            <h2 class="team-name" id="teamName">—</h2>
            <div class="meta" id="teamMeta"></div>
          </div>
          <div class="clock">
            <b id="clockText">--:--</b>
            <div id="clockLabel">CLOCK</div>
          </div>
        </div>
      </section>
    </div>

    <div class="stats">
      <div class="stat"><span>ROUND</span><b id="statRound">—</b></div>
      <div class="stat"><span>CATEGORY</span><b id="statCategory">—</b></div>
      <div class="stat"><span>PICK</span><b id="statPick">—</b></div>
      <div class="stat"><span>COMPLETED</span><b id="statCompleted">—</b></div>
      <div class="stat"><span>PICKS LEFT</span><b id="statRemaining">—</b></div>
      <div class="stat"><span>PLAYERS LEFT</span><b id="statPlayers">—</b></div>
    </div>

    <div class="lower">
      <section class="panel">
        <div class="panel-label">COMING UP</div>
        <div class="queue" id="upcomingList"></div>
      </section>
      <section class="panel">
        <div class="panel-label">RECENT PICKS</div>
        <div class="recent" id="recentList"></div>
      </section>
    </div>
    <div id="skipBanner" class="skip-banner is-hidden"></div>
  </div>
</div>

<script type="application/json" id="moderator-initial">@json($state)</script>
<script>
(function () {
  var currentLeagueType = @json($leagueType);
  var stateUrl = @json(route('admin.moderator-screen.state'));
  var state = JSON.parse(document.getElementById('moderator-initial').textContent || '{}');
  var clock = { remaining: 0, running: false, turnStartedAtMs: null, turnTime: 60, serverOffset: 0 };
  var pollTimer = null;
  var echoBound = false;
  var echoAttempts = 0;

  function $(id) { return document.getElementById(id); }

  function show(el, visible) {
    if (!el) return;
    el.classList.toggle('is-hidden', !visible);
  }

  function text(id, value) {
    var el = $(id);
    if (el) el.textContent = value == null || value === '' ? '—' : String(value);
  }

  function safeUrl(url) {
    return typeof url === 'string' && (url.indexOf('http://') === 0 || url.indexOf('https://') === 0 || url.indexOf('/') === 0);
  }

  function initials(name) {
    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '—';
    return (parts[0][0] + (parts[1] ? parts[1][0] : '')).toUpperCase();
  }

  function setPortrait(imgId, fallbackId, url, name) {
    var img = $(imgId);
    var fallback = $(fallbackId);
    if (safeUrl(url)) {
      img.src = url;
      img.alt = name || '';
      show(img, true);
      show(fallback, false);
      return;
    }
    img.removeAttribute('src');
    fallback.textContent = initials(name);
    show(img, false);
    show(fallback, true);
  }

  function formatClock(total) {
    var seconds = Math.max(0, parseInt(total, 10) || 0);
    var mins = Math.floor(seconds / 60);
    var secs = seconds % 60;
    return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
  }

  function syncClock(data) {
    var round = data && data.round ? data.round : null;
    var stats = data && data.stats ? data.stats : null;
    if (!round || !stats) {
      clock.running = false;
      clock.remaining = 0;
      return;
    }
    clock.turnTime = stats.turnTimeSeconds || round.turnTimeSeconds || 60;
    clock.running = !!stats.isRunningTurn && !stats.isPaused && !stats.isWaitingForAdmin;
    clock.turnStartedAtMs = round.turnStartedAtMs || null;
    if (data.serverTimeMs) clock.serverOffset = data.serverTimeMs - Date.now();
    if (!clock.running) clock.remaining = stats.remainingSeconds || 0;
  }

  function tickClock() {
    if (clock.running && clock.turnStartedAtMs) {
      var elapsed = Math.floor((Date.now() + clock.serverOffset - clock.turnStartedAtMs) / 1000);
      clock.remaining = Math.max(0, clock.turnTime - elapsed);
    }
    text('clockText', state && state.started ? formatClock(clock.remaining) : '--:--');
  }

  function fillList(id, rows, render) {
    var list = $(id);
    list.textContent = '';
    if (!rows || !rows.length) {
      var empty = document.createElement('div');
      empty.className = 'meta';
      empty.textContent = 'None yet';
      list.appendChild(empty);
      return;
    }
    rows.forEach(function (row) {
      list.appendChild(render(row));
    });
  }

  function render(data) {
    state = data || { started: false };
    var started = !!state.started;
    show($('emptyScreen'), !started);
    show($('board'), started);
    if (!started) {
      syncClock(state);
      tickClock();
      return;
    }

    var pick = state.currentPick;
    var player = pick && pick.player ? pick.player : null;
    var clockTeam = state.onTheClock || {};
    var stats = state.stats || {};
    var status = stats.statusLabel || 'LIVE';

    text('leagueKicker', (state.leagueName || currentLeagueType) + '  ·  MODERATOR');
    text('statusPill', status);
    $('statusPill').className = 'status-pill' + (stats.isPaused || stats.isWaitingForAdmin ? ' paused' : '');

    if (player) {
      text('playerName', player.fullName);
      text('playerMeta', [
        pick.teamName ? 'Drafted by ' + pick.teamName : '',
        'Pick ' + (pick.pickNumber || '—'),
        player.nickName && player.nickName !== '—' ? '“' + player.nickName + '”' : '',
        player.category || '',
        player.role && player.role !== '—' ? player.role : '',
        player.city && player.city !== '—' ? player.city : ''
      ].filter(Boolean).join('   ·   '));
      setPortrait('playerPhoto', 'playerInitials', player.passportPictureUrl, player.fullName);
    } else {
      text('playerName', 'WAITING FOR FIRST PICK');
      text('playerMeta', 'No player has been drafted in this round yet');
      setPortrait('playerPhoto', 'playerInitials', null, '');
    }

    text('teamName', clockTeam.teamName || '—');
    text('teamMeta', 'Pick ' + (clockTeam.pickNumber || stats.currentPickNumber || '—') + '   ·   ' + status);
    text('clockLabel', stats.isWaitingForAdmin ? 'SKIPPED' : (stats.isPaused ? 'PAUSED' : 'ON THE CLOCK'));
    setPortrait('teamLogo', 'teamInitials', clockTeam.teamLogoUrl, clockTeam.teamName);

    text('statRound', stats.roundNumber);
    text('statCategory', stats.categoryName);
    text('statPick', (stats.currentPickNumber || 0) + ' / ' + (stats.totalPicksPlanned || 0));
    text('statCompleted', stats.picksCompleted);
    text('statRemaining', stats.picksRemaining);
    text('statPlayers', stats.playersRemaining);

    fillList('upcomingList', state.upcoming, function (row) {
      var item = document.createElement('div');
      item.className = 'queue-item';
      var name = document.createElement('div');
      name.className = 'queue-name';
      name.textContent = row.teamName || 'Team';
      var pickNo = document.createElement('div');
      pickNo.textContent = 'Pick ' + (row.pickNumber || '—');
      item.appendChild(name);
      item.appendChild(pickNo);
      return item;
    });

    fillList('recentList', state.recentPicks, function (row) {
      var item = document.createElement('div');
      item.className = 'recent-item';
      var name = document.createElement('div');
      name.className = 'recent-name';
      name.textContent = row.playerName || '—';
      var detail = document.createElement('div');
      detail.textContent = (row.teamName || '—') + '  ·  Pick ' + (row.pickNumber || '—');
      item.appendChild(name);
      item.appendChild(detail);
      return item;
    });

    var skip = $('skipBanner');
    if (state.latestSkip && state.latestSkip.displayText) {
      skip.textContent = state.latestSkip.displayText;
      show(skip, true);
    } else {
      skip.textContent = '';
      show(skip, false);
    }

    syncClock(state);
    tickClock();
  }

  function markLive(mode) {
    var dot = $('liveStatusDot');
    dot.className = 'status-dot' + (mode === 'live' ? '' : (mode === 'poll' ? ' connecting' : ' disconnected'));
  }

  function refreshState() {
    return fetch(stateUrl + '?league=' + encodeURIComponent(currentLeagueType), {
      headers: { 'Accept': 'application/json' },
      cache: 'no-store'
    }).then(function (response) {
      if (!response.ok) throw new Error('state ' + response.status);
      return response.json();
    }).then(function (data) {
      markLive(window.Echo && window.Echo.connector && window.Echo.connector.pusher && window.Echo.connector.pusher.connection.state === 'connected' ? 'live' : 'poll');
      render(data);
    }).catch(function () {
      markLive('down');
    });
  }

  function bindEcho() {
    if (echoBound) return;
    if (!window.Echo) {
      echoAttempts += 1;
      if (echoAttempts === 1) {
        window.addEventListener('echo:ready', bindEcho, { once: true });
      }
      if (echoAttempts < 20) setTimeout(bindEcho, 300);
      return;
    }
    echoBound = true;
    var names = ['draft.screen', 'draft.league.' + currentLeagueType];
    if (currentLeagueType === 'male') names.push('draft.league.males');
    if (currentLeagueType === 'males') names.push('draft.league.male');
    if (currentLeagueType === 'female') names.push('draft.league.females');
    if (currentLeagueType === 'females') names.push('draft.league.female');
    names.forEach(function (name) {
      var channel = window.Echo.channel(name);
      ['.draft.player.picked', 'draft.player.picked', '.draft.turn.changed', 'draft.turn.changed'].forEach(function (eventName) {
        channel.listen(eventName, function () { refreshState(); });
      });
    });
    markLive('live');
  }

  $('fsToggleBtn').addEventListener('click', function () {
    if (!document.fullscreenElement) {
      document.documentElement.requestFullscreen();
    } else {
      document.exitFullscreen();
    }
  });

  render(state);
  bindEcho();
  pollTimer = setInterval(refreshState, 1500);
  setInterval(tickClock, 250);
  window.addEventListener('beforeunload', function () { clearInterval(pollTimer); });
})();
</script>
</body>
</html>
