<div class="d-inline-flex align-items-center gap-1" wire:key="team-comp-ctrl-{{ $leagueType }}">
    <select
        class="form-select form-select-sm"
        wire:model="selectedCompositionTeamId"
        aria-label="Select Team for Composition"
        style="min-width: 170px;"
    >
        @forelse($teams as $compTeam)
            <option value="{{ $compTeam->id }}">{{ $compTeam->name }}</option>
        @empty
            <option value="">No teams available</option>
        @endforelse
    </select>
    <button
        class="btn btn-sm btn-primary fw-bold text-nowrap"
        wire:click="showTeamComposition"
        wire:loading.attr="disabled"
        type="button"
        @if($teams->isEmpty()) disabled @endif
        title="Show Selected Team Composition on Live Drafting Screen"
    >
        <i class="bi bi-people-fill"></i>
        <span wire:loading.remove wire:target="showTeamComposition">Show Team Composition</span>
        <span wire:loading wire:target="showTeamComposition">Showing...</span>
    </button>
</div>
