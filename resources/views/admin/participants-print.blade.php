<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Participants List - Print / PDF</title>
    @include('partials.head-favicon')
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 18px 20px;
            background: #ffffff;
            color: #000000;
            font-family: "Times New Roman", Times, serif;
            font-size: 12px;
        }

        .no-print {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 14px;
            margin-bottom: 16px;
            background: #f4f6f8;
            border: 1px solid #d0d7de;
            border-radius: 6px;
            font-family: system-ui, -apple-system, sans-serif;
        }

        .no-print-actions {
            display: flex;
            gap: 8px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border: 1px solid transparent;
            border-radius: 5px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-print {
            background: #dc3545;
            color: #ffffff;
        }

        .btn-back {
            background: #ffffff;
            color: #333333;
            border-color: #cccccc;
        }

        .print-meta {
            font-weight: bold;
            font-size: 13px;
            margin-bottom: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        th,
        td {
            border: 1px solid #444444;
            padding: 6px 8px;
            text-align: center;
            vertical-align: middle;
        }

        th {
            font-weight: bold;
            font-size: 12.5px;
            background: #ffffff;
        }

        td.photo-cell {
            width: 84px;
            padding: 3px;
        }

        .participant-photo {
            width: 72px;
            height: 76px;
            object-fit: cover;
            display: block;
            margin: 0 auto;
        }

        .empty-row {
            padding: 20px;
            color: #666666;
        }

        @media print {
            body {
                padding: 0;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div>
            <strong>Participants Print / PDF Preview</strong> ({{ $participants->count() }} {{ $participants->count() === 1 ? 'record' : 'records' }})
        </div>
        <div class="no-print-actions">
            <a href="{{ route('admin.participants', request()->query()) }}" class="btn-action btn-back">Back</a>
            <button type="button" class="btn-action btn-print" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>

    <div class="print-meta">
        Printed on: <span id="printedOn">{{ now()->format('D M d Y H:i:s \G\M\TO') }}</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Photo</th>
                <th>Nickname</th>
                <th>Name</th>
                <th>Skills</th>
                <th>City</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($participants as $participant)
                @php
                    $formattedParticipantId = $displayIdMap[$participant->id] ?? str_pad($participant->id, 4, '0', STR_PAD_LEFT);
                    $skillsText = is_array($participant->skill_categories)
                        ? collect($participant->skill_categories)->filter()->implode(' / ')
                        : trim((string) ($participant->skill_categories ?? ''));
                @endphp
                <tr>
                    <td>{{ $formattedParticipantId }}</td>
                    <td class="photo-cell">
                        @if($participant->passport_picture)
                            <img
                                src="{{ asset('storage/' . ltrim($participant->passport_picture, '/')) }}"
                                alt="{{ $participant->full_name }}"
                                class="participant-photo"
                            >
                        @else
                            <span>—</span>
                        @endif
                    </td>
                    <td>{{ $participant->nick_name ?: '—' }}</td>
                    <td>{{ $participant->full_name }}</td>
                    <td>{{ $skillsText !== '' ? $skillsText : '—' }}</td>
                    <td>{{ $participant->city ?: '—' }}</td>
                    <td>
                        {{ ucfirst($participant->status) }}
                        @if($participant->category)
                            <br><small>({{ $participant->category->name }})</small>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="empty-row">No participants found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <script>
        document.getElementById('printedOn').textContent = new Date().toString();

        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 150);
        });
    </script>
</body>
</html>
