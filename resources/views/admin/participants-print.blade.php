<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $draftTitle ?? ('PTPL Draft ' . now()->format('Y')) }} - {{ $reportSubtitle ?? 'Players List' }}</title>
    @include('partials.head-favicon')
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm 12mm 16mm 12mm;
            @bottom-left {
                content: "{{ now()->format('d/m/Y | H:i:s') }}";
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
                color: #111111;
            }
            @bottom-right {
                content: "Pg. " counter(page) " of " counter(pages);
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
                color: #111111;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 18px 24px 28px;
            background: #ffffff;
            color: #111111;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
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

        .report-header {
            text-align: center;
            margin-bottom: 10px;
        }

        .report-title {
            margin: 0;
            font-size: 22px;
            font-weight: 700;
            color: #000000;
            line-height: 1.2;
        }

        .report-subtitle {
            margin-top: 2px;
            font-size: 15px;
            font-weight: 500;
            color: #111111;
        }

        .header-band {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 12px;
        }

        .stats-box {
            width: 320px;
            max-width: 100%;
            flex-shrink: 0;
            font-size: 11.5px;
        }

        .stats-title {
            background: #e5e7eb;
            color: #111111;
            padding: 4px 8px;
            font-weight: 500;
        }

        .stats-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 2px 14px 2px 4px;
            font-weight: 700;
            color: #000000;
            line-height: 1.35;
        }

        .stats-row-empty {
            color: #6b7280;
            font-weight: 400;
        }

        .team-logos-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            flex: 1;
            padding-bottom: 4px;
        }

        .team-logo-img {
            max-height: 62px;
            max-width: 96px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
        }

        table.players-table {
            width: 100%;
            border-collapse: collapse;
            border-top: 1px solid #9ca3af;
            border-bottom: 1px solid #9ca3af;
        }

        table.players-table thead {
            display: table-header-group;
        }

        table.players-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.players-table thead th {
            background: #c8c8c8;
            color: #000000;
            font-weight: 700;
            font-size: 11.5px;
            text-align: left;
            padding: 6px 8px;
            border: none;
            border-bottom: 1px solid #9ca3af;
            white-space: nowrap;
        }

        table.players-table tbody td {
            padding: 5px 8px;
            text-align: left;
            vertical-align: middle;
            font-size: 11.5px;
            color: #111111;
            border: none;
            border-bottom: 1px solid #e5e7eb;
        }

        table.players-table tbody tr:nth-child(even) {
            background-color: #f3f4f6;
        }

        .col-pid {
            width: 95px;
            white-space: nowrap;
        }

        .col-category {
            width: 110px;
            white-space: nowrap;
        }

        .col-mobile,
        .col-cnic,
        .col-shirt-size,
        .col-shirt-number {
            white-space: nowrap;
        }

        .empty-row {
            padding: 20px;
            text-align: center !important;
            color: #6b7280;
        }

        .screen-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 14px;
            font-size: 11px;
            color: #111111;
        }

        @media print {
            body {
                padding: 0;
            }

            .no-print,
            .screen-footer {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div>
            <strong>{{ !empty($isDetailed) ? 'Participants Detailed Print / PDF Preview' : 'Participants Print / PDF Preview' }}</strong> ({{ $participants->count() }} {{ $participants->count() === 1 ? 'record' : 'records' }})
        </div>
        <div class="no-print-actions">
            <a href="{{ route('admin.participants', collect(request()->query())->except('detailed')->all()) }}" class="btn-action btn-back">Back</a>
            <button type="button" class="btn-action btn-print" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>

    <div class="report-header">
        <h1 class="report-title">{{ $draftTitle ?? ('PTPL Draft ' . now()->format('Y')) }}</h1>
        <div class="report-subtitle">{{ $reportSubtitle ?? 'All Players List' }}</div>
    </div>

    <div class="header-band">
        <div class="stats-box">
            <div class="stats-title">Player Statistics:</div>
            @forelse(($playerStats ?? []) as $stat)
                <div class="stats-row">
                    <span>{{ $stat['label'] }}</span>
                    <span>{{ $stat['count'] }}</span>
                </div>
            @empty
                <div class="stats-row stats-row-empty">
                    <span>No categories</span>
                    <span>0</span>
                </div>
            @endforelse
        </div>

        @if(($teamsWithLogos ?? collect())->isNotEmpty())
            <div class="team-logos-strip">
                @foreach($teamsWithLogos as $teamLogoItem)
                    <img
                        src="{{ asset('storage/' . ltrim($teamLogoItem->logo, '/')) }}"
                        alt="{{ $teamLogoItem->name }}"
                        title="{{ $teamLogoItem->name }}"
                        class="team-logo-img"
                    >
                @endforeach
            </div>
        @endif
    </div>

    <table class="players-table">
        <thead>
            <tr>
                <th class="col-pid">PID</th>
                <th>Name</th>
                <th>Nick Name</th>
                @if(!empty($isDetailed))
                    <th class="col-mobile">Phone Number</th>
                    <th class="col-cnic">CNIC</th>
                @endif
                <th>Skill Category</th>
                <th>City</th>
                <th class="col-category">Category</th>
                @if(!empty($isDetailed))
                    <th class="col-shirt-size">Shirt Size</th>
                    <th class="col-shirt-number">Shirt Number</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($participants as $participant)
                @php
                    $formattedParticipantId = $displayIdMap[$participant->id] ?? str_pad($participant->id, 4, '0', STR_PAD_LEFT);
                    $skillsText = is_array($participant->skill_categories)
                        ? collect($participant->skill_categories)->filter()->implode(', ')
                        : trim((string) ($participant->skill_categories ?? ''));
                    $shirtSizeLabels = [
                        'small' => 'Small',
                        'medium' => 'Medium',
                        'large' => 'Large',
                        'xl' => 'XL',
                        'xxl' => 'XXL',
                    ];
                    $kitSizeKey = strtolower(trim((string) ($participant->kit_size ?? '')));
                    $shirtSize = $shirtSizeLabels[$kitSizeKey] ?? ($kitSizeKey !== '' ? ucfirst($kitSizeKey) : '—');
                    $shirtNumber = trim((string) ($participant->shirt_number ?? ''));
                @endphp
                <tr>
                    <td class="col-pid">PID-{{ $formattedParticipantId }}</td>
                    <td>{{ $participant->full_name }}</td>
                    <td>{{ $participant->nick_name ?: '—' }}</td>
                    @if(!empty($isDetailed))
                        <td class="col-mobile">{{ $participant->mobile ?: '—' }}</td>
                        <td class="col-cnic">{{ $participant->identity ?: '—' }}</td>
                    @endif
                    <td>{{ $skillsText !== '' ? $skillsText : '—' }}</td>
                    <td>{{ $participant->city ?: '—' }}</td>
                    <td class="col-category">{{ $participant->category?->name ?: 'Uncategorized' }}</td>
                    @if(!empty($isDetailed))
                        <td class="col-shirt-size">{{ $shirtSize }}</td>
                        <td class="col-shirt-number">{{ $shirtNumber !== '' ? $shirtNumber : '—' }}</td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ !empty($isDetailed) ? 10 : 6 }}" class="empty-row">No participants found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="screen-footer">
        <span id="printedOn">{{ now()->format('d/m/Y | H:i:s') }}</span>
        <span>Pg. 1 of 1</span>
    </div>

    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 150);
        });
    </script>
</body>
</html>
