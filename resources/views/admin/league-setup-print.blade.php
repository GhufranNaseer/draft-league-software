<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>League Setup Schedule - Print / PDF</title>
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
            margin-bottom: 6px;
        }

        .print-subtitle {
            font-weight: bold;
            font-size: 14px;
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
            padding: 7px 10px;
            text-align: center;
            vertical-align: middle;
        }

        th {
            font-weight: bold;
            font-size: 12.5px;
            background: #ffffff;
        }

        td.round-col {
            width: 110px;
            font-weight: bold;
        }

        td.category-col {
            width: 160px;
        }

        td.pick-order-col {
            text-align: left;
            line-height: 1.5;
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
            <strong>League Setup Print / PDF Preview</strong> ({{ $leagueRoundConfigs->count() }} {{ $leagueRoundConfigs->count() === 1 ? 'round' : 'rounds' }})
        </div>
        <div class="no-print-actions">
            <a href="{{ route('admin.teams', ['tab' => 'league-setup', 'league' => $activeLeagueType]) }}" class="btn-action btn-back">Back</a>
            <button type="button" class="btn-action btn-print" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>

    <div class="print-meta">
        Printed on: <span id="printedOn">{{ now()->format('D M d Y H:i:s \G\M\TO') }}</span>
    </div>
    <div class="print-subtitle">
        {{ $activeLeagueLabel }} &mdash; Draft Rounds Schedule
    </div>

    <table>
        <thead>
            <tr>
                <th>Round</th>
                <th>Category</th>
                <th>Pick Order (First &rarr; Last)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($leagueRoundConfigs as $config)
                @php
                    $roundCategoryInfo = $roundCategoryMap[(int) $config->round_number] ?? ['category' => null, 'index' => null, 'quota' => null];
                    $mappedCategory = $roundCategoryInfo['category'];
                    $orderedNames = collect($config->team_pick_order)->values()->map(function ($teamId, $pos) use ($teamsById) {
                        $team = $teamsById->get((int) $teamId);
                        $name = $team?->name ?? 'Unknown';
                        return ($pos + 1).'. '.e($name);
                    })->implode(' &rarr; ');
                @endphp
                <tr>
                    <td class="round-col">Round {{ $config->round_number }}</td>
                    <td class="category-col">
                        @if($mappedCategory)
                            <strong>{{ $mappedCategory->name }}</strong>
                            @if($roundCategoryInfo['index'] && $roundCategoryInfo['quota'])
                                <span>({{ $roundCategoryInfo['index'] }}/{{ $roundCategoryInfo['quota'] }})</span>
                            @endif
                        @else
                            <span>Unassigned</span>
                        @endif
                    </td>
                    <td class="pick-order-col">{!! $orderedNames ?: '—' !!}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="empty-row">No rounds planned yet.</td>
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
