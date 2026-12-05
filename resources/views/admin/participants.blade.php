<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Participants - Admin Panel</title>
    @include('partials.head-favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-participants.css') }}?v={{ @filemtime(public_path('assets/css/admin-participants.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('assets/css/navbar.css') }}?v={{ @filemtime(public_path('assets/css/navbar.css')) ?: time() }}">
</head>
<body>
    @include('partials.portal-navbar')

    <!-- Main Content -->
    <div class="container-fluid main-container">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if(session('account_credentials'))
            @php
                $credentials = session('account_credentials');
            @endphp
            <div class="alert alert-warning">
                <strong>{{ $credentials['label'] ?? 'New Account' }} Credentials:</strong>
                <div>Email: <code>{{ $credentials['email'] ?? '' }}</code></div>
                <div>Password: <code>{{ $credentials['password'] ?? '' }}</code></div>
                <small class="text-muted">Share these once and ask user to change password after first login.</small>
            </div>
        @endif

        <!-- Page Header -->
        <div class="page-header">
            <img src="{{ asset('images/ptpl-Logo.png') }}" alt="PTPL Logo" class="page-logo">
            <h1><i class="bi bi-people"></i> Participants Management</h1>
            <p>View, approve, and manage participant submissions</p>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" action="/admin/participants">
                @if(request()->filled('sort'))
                    <input type="hidden" name="sort" value="{{ request('sort') }}">
                @endif
                @if(request()->filled('direction'))
                    <input type="hidden" name="direction" value="{{ request('direction') }}">
                @endif
                <div class="row">
                    <div class="col-12 col-md-12 col-lg-4 mb-3">
                        <label class="form-label">Search</label>
                        <input type="text" name="search" class="form-control" placeholder="Search by name, nickname, skills, category..." value="{{ request('search') }}">
                    </div>
                    <div class="col-12 col-md-6 col-lg-2 mb-3">
                        <label class="form-label">League</label>
                        <select name="league_type" class="form-select">
                            <option value="">All Leagues</option>
                            @foreach(($leagues ?? collect()) as $league)
                                <option value="{{ $league->slug }}" {{ request('league_type') === $league->slug ? 'selected' : '' }}>{{ $league->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Filter by Category</label>
                        <select name="category_id" class="form-select">
                            <option value="">All Categories</option>
                            @foreach(($categories ?? collect()) as $category)
                                <option value="{{ $category->id }}" {{ (string) request('category_id') === (string) $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                            <option value="uncategorized" {{ request('category_id') === 'uncategorized' ? 'selected' : '' }}>No Category</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3 mb-3">
                        <label class="form-label">Filter by Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Status</option>
                            <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Approved</option>
                            <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>
                    <div class="col-12 mb-1 d-flex flex-wrap align-items-end gap-2 filter-actions">
                        <button type="submit" class="btn btn-primary flex-grow-1 filter-search-btn">
                            <i class="bi bi-search"></i> Search
                        </button>
                        <a href="{{ route('admin.export', request()->query()) }}" class="btn btn-success">
                            <i class="bi bi-download"></i> CSV
                        </a>
                        <a href="{{ route('admin.participants.print', request()->query()) }}" target="_blank" class="btn btn-danger">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </a>
                        <a href="{{ route('admin.participants.print', array_merge(request()->query(), ['detailed' => 1])) }}" target="_blank" class="btn btn-outline-danger fw-semibold">
                            <i class="bi bi-file-earmark-pdf"></i> Detailed PDF
                        </a>
                        <button type="button" class="btn btn-warning text-dark fw-semibold" data-bs-toggle="modal" data-bs-target="#importParticipantsModal">
                            <i class="bi bi-file-earmark-excel"></i> Import Excel
                        </button>
                        <a href="/admin/participants" class="btn btn-secondary">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Table -->
        @if($participants->count() > 0)
            <div class="table-container">
                <div class="table-responsive d-none d-md-block">
                    <table class="table align-middle participants-table">
                        <thead>
                            <tr>
                                @foreach([
                                    ['key' => 'id', 'label' => 'ID', 'width' => '110px'],
                                    ['key' => null, 'label' => 'Photo', 'width' => '90px'],
                                    ['key' => 'nick_name', 'label' => 'Nickname'],
                                    ['key' => 'name', 'label' => 'Name'],
                                    ['key' => 'skills', 'label' => 'Skills', 'class' => 'col-skills'],
                                    ['key' => 'city', 'label' => 'City'],
                                    ['key' => 'status', 'label' => 'Status', 'width' => '150px'],
                                    ['key' => null, 'label' => 'Action', 'width' => '170px'],
                                ] as $column)
                                    <th @class([$column['class'] ?? null]) @if(! empty($column['width'])) style="width: {{ $column['width'] }};" @endif>
                                        @if($column['key'])
                                            <div class="column-sort">
                                                <span>{{ $column['label'] }}</span>
                                                <span class="column-sort-buttons">
                                                    @foreach(['asc' => 'ascending', 'desc' => 'descending'] as $direction => $directionLabel)
                                                        <a
                                                            href="{{ route('admin.participants', array_merge(request()->except(['sort', 'direction', 'page']), ['sort' => $column['key'], 'direction' => $direction])) }}"
                                                            @class([
                                                                'column-sort-btn',
                                                                'is-active' => $activeSort === $column['key'] && $activeDirection === $direction,
                                                            ])
                                                            title="Sort {{ $column['label'] }} {{ $directionLabel }}"
                                                            aria-label="Sort {{ strtolower($column['label']) }} {{ $directionLabel }}"
                                                        >
                                                            <i class="bi bi-arrow-{{ $direction === 'asc' ? 'up' : 'down' }}"></i>
                                                        </a>
                                                    @endforeach
                                                </span>
                                            </div>
                                        @else
                                            {{ $column['label'] }}
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($participants as $participant)
                                @php
                                    $formattedParticipantId = $displayIdMap[$participant->id] ?? str_pad($participant->id, 4, '0', STR_PAD_LEFT);
                                    $skillsText = is_array($participant->skill_categories)
                                        ? collect($participant->skill_categories)->filter()->implode(' / ')
                                        : trim((string) ($participant->skill_categories ?? ''));
                                @endphp
                                <tr>
                                    <td>
                                        <span class="badge text-bg-light border font-monospace px-2 py-1 fs-6">
                                            {{ $formattedParticipantId }}
                                        </span>
                                    </td>
                                    <td>
                                        <img
                                            src="{{ $participant->profile_photo_url }}"
                                            alt="{{ $participant->full_name }}"
                                            class="rounded shadow-sm"
                                            style="width: 65px; height: 65px; object-fit: cover;"
                                        >
                                    </td>
                                    <td>
                                        <strong>{{ $participant->nick_name ?? '—' }}</strong>
                                    </td>
                                    <td>
                                        <div><strong>{{ $participant->full_name }}</strong></div>
                                        <small class="text-muted">
                                            <i class="bi bi-geo-alt"></i> {{ $participant->city }} | {{ ucfirst((string) ($participant->league_type ?? 'male')) }}
                                        </small>
                                        @if($skillsText !== '')
                                            <div class="tablet-skills-inline">{{ $skillsText }}</div>
                                        @endif
                                    </td>
                                    <td class="col-skills">
                                        @if($skillsText !== '')
                                            <span>{{ $skillsText }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $participant->city ?: '—' }}</td>
                                    <td>
                                        <span class="status-badge {{ $participant->status }}">
                                            {{ ucfirst($participant->status) }}
                                        </span>
                                        @if($participant->category)
                                            <div class="mt-1">
                                                <span class="badge bg-success">{{ $participant->category->name }}</span>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button"
                                                    class="btn btn-primary btn-sm px-3 selection-trigger-btn"
                                                    data-id="{{ $participant->id }}"
                                                    data-display-id="{{ $formattedParticipantId }}"
                                                    data-name="{{ $participant->full_name }}"
                                                    data-nickname="{{ $participant->nick_name ?? '' }}"
                                                    data-photo="{{ $participant->profile_photo_url }}"
                                                    data-status="{{ $participant->status }}"
                                                    data-category-id="{{ $participant->category_id ?? '' }}"
                                                    data-league="{{ ucfirst((string) ($participant->league_type ?? 'male')) }}"
                                                    data-skills="{{ is_array($participant->skill_categories) ? implode(', ', $participant->skill_categories) : ($participant->skill_categories ?? '') }}">
                                                <i class="bi bi-person-check me-1"></i> Selection
                                            </button>
                                            <a href="/admin/participants/{{ $participant->id }}" class="action-btn-small view" title="View Full Details">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                            <form action="/admin/participants/{{ $participant->id }}" method="POST" style="display: inline;" onsubmit="return confirm('Delete this participant?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-btn-small delete" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Card View (< 768px) -->
                <div class="d-md-none participants-mobile-cards">
                    <div class="participant-mobile-sort">
                        <span class="participant-mobile-sort-label">Sort</span>
                        @foreach([
                            'id' => 'ID',
                            'nick_name' => 'Nickname',
                            'name' => 'Name',
                            'skills' => 'Skills',
                            'city' => 'City',
                            'status' => 'Status',
                        ] as $sortKey => $sortLabel)
                            <span class="mobile-sort-group">
                                <span>{{ $sortLabel }}</span>
                                @foreach(['asc' => 'ascending', 'desc' => 'descending'] as $direction => $directionLabel)
                                    <a
                                        href="{{ route('admin.participants', array_merge(request()->except(['sort', 'direction', 'page']), ['sort' => $sortKey, 'direction' => $direction])) }}"
                                        @class([
                                            'column-sort-btn',
                                            'is-active' => $activeSort === $sortKey && $activeDirection === $direction,
                                        ])
                                        title="Sort {{ $sortLabel }} {{ $directionLabel }}"
                                        aria-label="Sort {{ strtolower($sortLabel) }} {{ $directionLabel }}"
                                    >
                                        <i class="bi bi-arrow-{{ $direction === 'asc' ? 'up' : 'down' }}"></i>
                                    </a>
                                @endforeach
                            </span>
                        @endforeach
                    </div>
                    @foreach($participants as $participant)
                        @php
                            $formattedParticipantId = $displayIdMap[$participant->id] ?? str_pad($participant->id, 4, '0', STR_PAD_LEFT);
                            $skillsText = is_array($participant->skill_categories)
                                ? collect($participant->skill_categories)->filter()->implode(' / ')
                                : trim((string) ($participant->skill_categories ?? ''));
                        @endphp
                        <article class="participant-mobile-card">
                            <div class="pmc-top">
                                <div class="pmc-identity">
                                    <img
                                        src="{{ $participant->profile_photo_url }}"
                                        alt="{{ $participant->full_name }}"
                                        class="pmc-photo shadow-sm"
                                    >

                                    <div class="pmc-meta">
                                        <div class="pmc-name">
                                            {{ $participant->full_name }}
                                            @if(!empty($participant->nick_name))
                                                <span class="pmc-nickname">({{ $participant->nick_name }})</span>
                                            @endif
                                        </div>
                                        <div class="pmc-location">
                                            <span class="badge text-bg-light border font-monospace me-1">{{ $formattedParticipantId }}</span>
                                            <i class="bi bi-geo-alt"></i> {{ $participant->city ?: '—' }} | {{ ucfirst((string) ($participant->league_type ?? 'male')) }}
                                        </div>
                                    </div>
                                </div>

                                <div class="pmc-status-col">
                                    <span class="status-badge {{ $participant->status }}">
                                        {{ ucfirst($participant->status) }}
                                    </span>
                                    @if($participant->category)
                                        <span class="badge bg-success">{{ $participant->category->name }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="pmc-skills">
                                <span class="fw-semibold text-dark">Skills:</span>
                                <span>{{ $skillsText !== '' ? $skillsText : '—' }}</span>
                            </div>

                            <div class="pmc-actions">
                                <button type="button"
                                        class="btn btn-primary btn-sm flex-grow-1 selection-trigger-btn"
                                        data-id="{{ $participant->id }}"
                                        data-display-id="{{ $formattedParticipantId }}"
                                        data-name="{{ $participant->full_name }}"
                                        data-nickname="{{ $participant->nick_name ?? '' }}"
                                        data-photo="{{ $participant->profile_photo_url }}"
                                        data-status="{{ $participant->status }}"
                                        data-category-id="{{ $participant->category_id ?? '' }}"
                                        data-league="{{ ucfirst((string) ($participant->league_type ?? 'male')) }}"
                                        data-skills="{{ is_array($participant->skill_categories) ? implode(', ', $participant->skill_categories) : ($participant->skill_categories ?? '') }}">
                                    <i class="bi bi-person-check me-1"></i> Selection
                                </button>
                                <a href="/admin/participants/{{ $participant->id }}" class="action-btn-small view" title="View Full Details">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <form action="/admin/participants/{{ $participant->id }}" method="POST" style="display: inline;" onsubmit="return confirm('Delete this participant?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-btn-small delete" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>

                <!-- Pagination -->
                @if($participants->hasPages())
                    <div class="d-flex justify-content-center p-3">
                        {{ $participants->onEachSide(1)->links('partials.responsive-pagination') }}
                    </div>
                @endif
            </div>
        @else
            <div class="table-container">
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <h3>No participants found</h3>
                    <p>{{ request('search') || request('status') ? 'Try adjusting your search filters' : 'No participants have submitted the form yet' }}</p>
                </div>
            </div>
        @endif
    </div>

    <!-- Selection Modal -->
    <div class="modal fade" id="selectionModal" tabindex="-1" aria-labelledby="selectionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                    <h5 class="modal-title" id="selectionModalLabel">
                        <i class="bi bi-person-check me-2"></i>Player Selection: <span id="modalPlayerDisplayId"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <form id="approveForm" method="POST" action="">
                    @csrf
                    <div class="modal-body p-4">
                        <!-- Player Summary -->
                        <div class="d-flex align-items-center gap-3 p-3 mb-3 bg-light rounded border">
                            <img id="modalPlayerPhoto" src="" alt="Player Photo" class="rounded border shadow-sm" style="width: 75px; height: 75px; object-fit: cover;">
                            <div id="modalNoPhoto" class="rounded border bg-white d-flex align-items-center justify-content-center text-muted shadow-sm" style="width: 75px; height: 75px; display: none !important;">
                                <i class="bi bi-person text-secondary" style="font-size: 2.2rem;"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h5 class="mb-1 fw-bold text-dark" id="modalPlayerName"></h5>
                                <div class="text-muted small">
                                    <span>Nickname: <strong id="modalPlayerNickname" class="text-dark"></strong></span>
                                    <span class="ms-2">| League: <strong id="modalPlayerLeague" class="text-dark"></strong></span>
                                </div>
                                <div class="small text-muted mt-1" id="modalPlayerSkillsContainer" style="display: none;">
                                    Role / Style: <span id="modalPlayerSkills" class="badge text-bg-secondary"></span>
                                </div>
                                <div class="mt-1">
                                    Current Status: <span id="modalPlayerStatus" class="status-badge"></span>
                                </div>
                            </div>
                        </div>

                        <!-- Category Selection Field -->
                        <div class="mb-3">
                            <label for="modalCategorySelect" class="form-label fw-bold">Select Player Category <span class="text-danger">*</span></label>
                            <select name="category_id" id="modalCategorySelect" class="form-select form-select-lg" required>
                                <option value="">-- Choose Category --</option>
                                @foreach(($categories ?? collect()) as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Assigning a category sets this player's drafting tier upon approval.</div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light d-flex justify-content-between p-3">
                        <button type="button" class="btn btn-outline-danger px-3 fw-bold" id="modalRejectBtn">
                            <i class="bi bi-x-circle me-1"></i> Reject
                        </button>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success px-4 fw-bold shadow-sm" id="modalApproveBtn">
                                <i class="bi bi-check-circle me-1"></i> Approve
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Hidden Separate Form for Rejection -->
                <form id="rejectForm" method="POST" action="" style="display: none;">
                    @csrf
                </form>
            </div>
        </div>
    </div>

    <!-- Import Excel Modal -->
    <div class="modal fade" id="importParticipantsModal" tabindex="-1" aria-labelledby="importParticipantsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                    <h5 class="modal-title" id="importParticipantsModalLabel">
                        <i class="bi bi-file-earmark-excel me-2"></i>Import Participants from Excel / CSV
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" action="{{ route('admin.participants.import') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body p-4">
                        <div class="alert alert-info small mb-3">
                            <ul class="mb-0 ps-3">
                                <li>All imported players start as <strong>Pending</strong> until approved by management.</li>
                                <li>Default profile photo is automatically assigned and CNIC stays blank.</li>
                                <li>Supports <strong>.xlsx</strong> (Excel) and <strong>.csv</strong> files.</li>
                            </ul>
                        </div>

                        <div class="mb-3">
                            <label for="importExcelFile" class="form-label fw-bold">Select Excel / CSV File <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" id="importExcelFile" name="file" accept=".xlsx,.csv" required>
                        </div>

                        <div class="mb-3">
                            <label for="importDefaultLeague" class="form-label fw-bold">Default League (if not specified in sheet)</label>
                            <select name="default_league_type" id="importDefaultLeague" class="form-select">
                                @foreach(($leagues ?? collect()) as $league)
                                    <option value="{{ $league->slug }}" {{ request('league_type') === $league->slug ? 'selected' : '' }}>{{ $league->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <a href="{{ route('admin.participants.import.template') }}" class="btn btn-sm btn-outline-success">
                                <i class="bi bi-download me-1"></i> Download Sample Excel (.xlsx)
                            </a>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-upload me-1"></i> Import Players
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const selectionModalEl = document.getElementById('selectionModal');
            if (!selectionModalEl) return;
            const selectionModal = new bootstrap.Modal(selectionModalEl);

            const approveForm = document.getElementById('approveForm');
            const rejectForm = document.getElementById('rejectForm');
            const modalPlayerDisplayId = document.getElementById('modalPlayerDisplayId');
            const modalPlayerName = document.getElementById('modalPlayerName');
            const modalPlayerNickname = document.getElementById('modalPlayerNickname');
            const modalPlayerLeague = document.getElementById('modalPlayerLeague');
            const modalPlayerPhoto = document.getElementById('modalPlayerPhoto');
            const modalNoPhoto = document.getElementById('modalNoPhoto');
            const modalPlayerStatus = document.getElementById('modalPlayerStatus');
            const modalCategorySelect = document.getElementById('modalCategorySelect');
            const modalPlayerSkillsContainer = document.getElementById('modalPlayerSkillsContainer');
            const modalPlayerSkills = document.getElementById('modalPlayerSkills');
            const modalRejectBtn = document.getElementById('modalRejectBtn');

            document.querySelectorAll('.selection-trigger-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    const id = this.dataset.id;
                    const displayId = this.dataset.displayId;
                    const name = this.dataset.name;
                    const nickname = this.dataset.nickname || 'N/A';
                    const league = this.dataset.league;
                    const photo = this.dataset.photo;
                    const status = this.dataset.status;
                    const categoryId = this.dataset.categoryId;
                    const skills = this.dataset.skills;

                    modalPlayerDisplayId.textContent = `${displayId}`;
                    modalPlayerName.textContent = name;
                    modalPlayerNickname.textContent = nickname;
                    modalPlayerLeague.textContent = league;

                    if (photo) {
                        modalPlayerPhoto.src = photo;
                        modalPlayerPhoto.style.display = 'block';
                        modalNoPhoto.style.setProperty('display', 'none', 'important');
                    } else {
                        modalPlayerPhoto.style.display = 'none';
                        modalNoPhoto.style.setProperty('display', 'flex', 'important');
                    }

                    modalPlayerStatus.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                    modalPlayerStatus.className = `status-badge ${status}`;

                    if (skills) {
                        modalPlayerSkills.textContent = skills;
                        modalPlayerSkillsContainer.style.display = 'block';
                    } else {
                        modalPlayerSkillsContainer.style.display = 'none';
                    }

                    modalCategorySelect.value = categoryId || '';

                    approveForm.action = `/admin/participants/${id}/approve`;
                    rejectForm.action = `/admin/participants/${id}/reject`;

                    selectionModal.show();
                });
            });

            modalRejectBtn.addEventListener('click', function () {
                if (confirm('Are you sure you want to REJECT this participant?')) {
                    rejectForm.submit();
                }
            });
        });
    </script>
</body>
</html>
