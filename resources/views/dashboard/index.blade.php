@extends('layouts.app')

@section('title', 'Dashboard')
@section('pretitle', 'Overview')
{{--
@section('actions')
<div class="btn-list">
    @if(!auth()->user()->isAgent())
        <a href="{{ route('leads.create') }}" class="btn btn-primary">
            <i class="ti ti-plus me-1"></i> Create Lead
        </a>
    @endif
    @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('settings.meta') }}" class="btn btn-outline-primary">
            <i class="ti ti-brand-meta me-1"></i> Meta CAPI
        </a>
    @endif
</div>
@endsection
--}}
@push('styles')
    <style type="text/css">
        :root {
            --litepicker-is-start-color-bg: #B78E2D;               /* start day */
            --litepicker-is-end-color-bg: #B78E2D;                 /* end day */
            --litepicker-is-in-range-color: rgba(183, 142, 45, .18); /* days between */
            --litepicker-day-color-hover: #B78E2D;                 /* hover on a day */
            --litepicker-is-today-color: #9A7420;                  /* today's date */
            --litepicker-button-prev-month-color-hover: #B78E2D;   /* month arrows */
            --litepicker-button-next-month-color-hover: #B78E2D;
        }

        /* Predefined ranges sidebar (Today, Yesterday, Last 7 Days...) */
        .litepicker .container__predefined-ranges button:hover {
            background: #FBF6EA;
            color: #9A7420;
        }

        /* Month/year dropdowns focus */
        .litepicker .month-item-header select:focus {
            outline: none;
            border-color: #B78E2D;
        }
    </style>
@endpush

@section('content')
<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-end">
            {{--
            <div class="col-md-2">
                <label class="form-label small mb-1">Date Range</label>
                <select name="date_preset" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" {{ $datePreset === 'all' ? 'selected' : '' }}>All Time</option>
                    <option value="today" {{ $datePreset === 'today' ? 'selected' : '' }}>Today</option>
                    <option value="7days" {{ $datePreset === '7days' ? 'selected' : '' }}>Last 7 Days</option>
                    <option value="30days" {{ $datePreset === '30days' ? 'selected' : '' }}>Last 30 Days</option>
                </select>
            </div>
            --}}
            <div class="col-md-2">
                <label class="form-label small mb-1">Date Range</label>
                <div class="input-icon">
                    <span class="input-icon-addon"><i class="ti ti-calendar"></i></span>
                    <input type="text" id="dateRangeInput" class="form-control form-control-sm"
                           placeholder="All Time" readonly autocomplete="off">
                </div>
                <input type="hidden" name="date_preset" id="datePresetInput" value="{{ $datePreset }}">
                <input type="hidden" name="date_from" id="dateFromInput" value="{{ $dateFrom }}">
                <input type="hidden" name="date_to" id="dateToInput" value="{{ $dateTo }}">
            </div>
            @if(auth()->user()->isSuperAdmin())
                <div class="col-md-2">
                    <label class="form-label small mb-1">Manager</label>
                    <select name="manager_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Managers</option>
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ request('manager_id') == $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if(!auth()->user()->isAgent())
                <div class="col-md-2">
                    <label class="form-label small mb-1">Agent</label>
                    <select name="agent_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Agents</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="col-md-2">
                <label class="form-label small mb-1">Lead Source</label>
                <select name="lead_source_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Sources</option>
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            {{--
            <div class="col-md-2">
                <label class="form-label small mb-1">Project</label>
                <select name="project_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Projects</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            --}}
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Apply</button>
                <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- 5 Clickable Analytics Cards (DASH-FR-1 & DASH-FR-2) -->
<div class="row row-deck row-cards mb-3">
    @php
        $cards = [
            ['key' => 'new_leads', 'label' => 'New Leads', 'icon' => 'ti-sparkles', 'color' => 'bg-blue'],
            ['key' => 'contacted', 'label' => 'Contacted', 'icon' => 'ti-phone-call', 'color' => 'bg-azure'],
            ['key' => 'follow_up', 'label' => 'Follow-up', 'icon' => 'ti-calendar-time', 'color' => 'bg-yellow'],
            ['key' => 'meeting', 'label' => 'Meeting', 'icon' => 'ti-building-estate', 'color' => 'bg-teal'],
            ['key' => 'booked', 'label' => 'Booked', 'icon' => 'ti-trophy', 'color' => 'bg-green'],
        ];
    @endphp
    @foreach($cards as $c)
        <div class="col-sm-6 col-lg">
            <a href="{{ route('leads.index', ['card' => $c['key']]) }}" class="card clickable-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar {{ $c['color'] }} text-white me-3"><i class="ti {{ $c['icon'] }}"></i></span>
                        <div>
                            <div class="text-secondary small text-uppercase fw-semibold">{{ $c['label'] }}</div>
                            <div class="h1 mb-0">{{ $cardCounts[$c['key']] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<!-- Secondary KPI Strip (DASH-FR-12) -->
<div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Calls Logged</div>
                <div class="h2 mb-0">{{ $callsTodayCount }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Leads Contacted %</div>
                <div class="h2 mb-0">{{ $leadsContactedPct }}%</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Avg 1st Response</div>
                <div class="h2 mb-0">{{ $avgFirstResponseMins !== null ? $avgFirstResponseMins . 'm' : '—' }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Follow-ups Done</div>
                <div class="h2 mb-0">{{ $followUpsDonePct }}%</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="{{ route('follow-ups.index', ['filter' => 'overdue']) }}" class="card card-sm clickable-card">
            <div class="card-body">
                <div class="text-secondary small">Due / Overdue</div>
                <div class="h2 mb-0">
                    <span>{{ $dueTodayFollowUps }}</span>
                    <span class="text-danger fs-4">/ {{ $overdueFollowUps }}</span>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="{{ route('leads.index', ['unassigned' => 1]) }}" class="card card-sm clickable-card">
            <div class="card-body">
                <div class="text-secondary small">Unassigned Leads</div>
                <div class="h2 mb-0 {{ $unassignedCount > 0 ? 'text-warning' : '' }}">{{ $unassignedCount }}</div>
            </div>
        </a>
    </div>
</div>

<div class="row row-cards mb-3">
    <!-- Lead Funnel (DASH-FR-13) -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Lead Conversion Funnel</h3>
                <div class="card-actions text-secondary small">Total: {{ $totalLeads }} leads</div>
            </div>
            <div class="card-body">
                @forelse($funnel as $step)
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="fw-medium">{{ $step['name'] }}</span>
                            <span class="text-secondary small">{{ $step['count'] }} ({{ $step['percent'] }}%)</span>
                        </div>
                        <div class="progress progress-sm">
                            <div class="progress-bar" style="width: {{ max(2, $step['percent']) }}%; background-color: {{ $step['color'] }}"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-secondary text-center py-4">No active pipeline statuses found.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Call Outcome Split (DASH-FR-16) & Recent Meta CAPI -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Call Outcome Split</h3>
            </div>
            <div class="card-body">
                <div class="row text-center g-2">
                    <div class="col-6">
                        <div class="p-2 rounded bg-green-lt">
                            <div class="h2 mb-0 text-green">{{ $callOutcomeSplit['connected'] }}</div>
                            <div class="small">Connected</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-yellow-lt">
                            <div class="h2 mb-0 text-yellow">{{ $callOutcomeSplit['not_answered'] }}</div>
                            <div class="small">Not Answered</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-orange-lt">
                            <div class="h2 mb-0 text-orange">{{ $callOutcomeSplit['busy'] }}</div>
                            <div class="small">Busy</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-red-lt">
                            <div class="h2 mb-0 text-red">{{ $callOutcomeSplit['wrong_number'] }}</div>
                            <div class="small">Wrong Number</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()->isSuperAdmin())
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-brand-meta text-primary me-1"></i> Recent Meta CAPI Feedback</h3>
                    <div class="card-actions"><a href="{{ route('settings.meta') }}" class="small">View all</a></div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse($recentCapiEvents as $ev)
                        <div class="list-group-item py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="fw-semibold">{{ $ev->event_name }}</span>
                                    <span class="text-secondary small">· {{ $ev->lead?->lead_code }}</span>
                                </div>
                                <span class="badge bg-{{ $ev->delivery_status === 'sent' ? 'green' : ($ev->delivery_status === 'simulated' ? 'azure' : 'red') }}-lt">
                                    {{ strtoupper($ev->delivery_status) }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary small text-center py-3">No CAPI events sent yet.</div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Agent Productivity Leaderboard (DASH-FR-8/9/15) -->
@php
    $drill = array_filter([
        'date_preset'    => $datePreset,
        'date_from'      => $dateFrom,
        'date_to'        => $dateTo,
        'manager_id'     => request('manager_id'),
        'agent_id'       => request('agent_id'),
        'lead_source_id' => request('lead_source_id'),
        'project_id'     => request('project_id'),
    ]);
@endphp
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Agent Productivity Leaderboard</h3>
        <div class="card-actions text-secondary small">Ranked by Booked Leads, then Calls</div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover" id="leaderboardTable">
            <thead>
                <tr>
                    <th data-sort>#</th>
                    <th data-sort>Agent</th>
                    <th data-sort>Manager</th>
                    <th data-sort class="text-center">Total Calls</th>
                    <th data-sort class="text-center">Connected</th>
                    <th data-sort class="text-center">Not Connected</th>
                    <th data-sort class="text-center">Leads Contacted</th>
                    <th data-sort class="text-center">Booked Leads</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leaderboard as $idx => $row)
                    <tr data-row>
                        <td class="text-secondary" data-value="{{ $idx + 1 }}">{{ $idx + 1 }}</td>
                        <td data-value="{{ $row['agent']->name }}">
                            <a href="{{ route('dashboard.agent-calls', ['agent' => $row['agent']->id] + $drill) }}"
                               class="text-reset text-decoration-none d-block" title="View call log">
                                <div class="fw-semibold">{{ $row['agent']->name }} <i class="ti ti-chevron-right small text-secondary"></i></div>
                                <div class="text-secondary small">{{ $row['agent']->user_code }}</div>
                            </a>
                        </td>
                        <td>{{ $row['agent']->manager?->name ?? '—' }}</td>
                        <td class="text-center fw-semibold">{{ $row['total_calls'] }}</td>
                        <td class="text-center text-green">{{ $row['connected_calls'] }}</td>
                        <td class="text-center text-secondary">{{ $row['not_connected_calls'] }}</td>
                        <td class="text-center">{{ $row['leads_contacted'] }}</td>
                        <td class="text-center"><span class="badge bg-green-lt fs-6">{{ $row['booked_leads'] }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-4">No agent activity data for the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
{{--
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Agent Productivity Leaderboard</h3>
        <div class="card-actions text-secondary small">Ranked by Booked Leads, then Calls</div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Agent</th>
                    <th>Manager</th>
                    <th class="text-center">Total Calls</th>
                    <th class="text-center">Connected</th>
                    <th class="text-center">Not Connected</th>
                    <th class="text-center">Leads Contacted</th>
                    <th class="text-center">Booked Leads</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leaderboard as $idx => $row)
                    <tr>
                        <td class="text-secondary">{{ $idx + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $row['agent']->name }}</div>
                            <div class="text-secondary small">{{ $row['agent']->user_code }}</div>
                        </td>
                        <td>{{ $row['agent']->manager?->name ?? '—' }}</td>
                        <td class="text-center fw-semibold">{{ $row['total_calls'] }}</td>
                        <td class="text-center text-green">{{ $row['connected_calls'] }}</td>
                        <td class="text-center text-secondary">{{ $row['not_connected_calls'] }}</td>
                        <td class="text-center">{{ $row['leads_contacted'] }}</td>
                        <td class="text-center">
                            <span class="badge bg-green-lt fs-6">{{ $row['booked_leads'] }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-4">No agent activity data for the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
--}}
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/litepicker/dist/litepicker.js"></script>
<script src="https://cdn.jsdelivr.net/npm/litepicker/dist/plugins/ranges.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input   = document.getElementById('dateRangeInput');
    const preset  = document.getElementById('datePresetInput');
    const fromEl  = document.getElementById('dateFromInput');
    const toEl    = document.getElementById('dateToInput');
    const form    = input.closest('form');

    const today = new Date();
    const daysAgo = n => { const d = new Date(); d.setDate(d.getDate() - n); return d; };
    const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
    const lastMonthStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
    const lastMonthEnd = new Date(today.getFullYear(), today.getMonth(), 0);

    // Map the server-side preset to initial dates so the input shows something meaningful
    const presetDates = {
        today:  [today, today],
        '7days':  [daysAgo(6), today],
        '30days': [daysAgo(29), today],
    };
    let startDate = null, endDate = null;
    if (fromEl.value && toEl.value) {
        startDate = new Date(fromEl.value + 'T00:00:00');
        endDate   = new Date(toEl.value + 'T00:00:00');
    } else if (presetDates[preset.value]) {
        [startDate, endDate] = presetDates[preset.value];
    }

    const picker = new Litepicker({
        element: input,
        singleMode: false,
        numberOfMonths: 2,
        numberOfColumns: 2,
        autoApply: true,
        format: 'DD MMM YYYY',
        delimiter: ' – ',
        maxDate: today,
        startDate: startDate,
        endDate: endDate,
        dropdowns: { minYear: 2020, maxYear: null, months: true, years: true },
        plugins: ['ranges'],
        ranges: {
            position: 'left',
            force: false,
            customRanges: {
                'Today': [today, today],
                'Yesterday': [daysAgo(1), daysAgo(1)],
                'Last 7 Days': [daysAgo(6), today],
                'Last 30 Days': [daysAgo(29), today],
                'This Month': [monthStart, today],
                'Last Month': [lastMonthStart, lastMonthEnd],
            },
        },
        setup: (p) => {
            p.on('selected', (d1, d2) => {
                fromEl.value = d1.format('YYYY-MM-DD');
                toEl.value   = d2.format('YYYY-MM-DD');
                preset.value = 'custom';
                form.submit();
            });
        },
    });

    if (!startDate) input.value = ''; // "All Time" state shows the placeholder
});
</script>
<script>
(function () {
    const table = document.getElementById('leaderboardTable');
    if (!table) return;
    const tbody = table.tBodies[0];

    table.querySelectorAll('th[data-sort]').forEach(th => {
        th.style.cursor = 'pointer';
        th.addEventListener('click', () => {
            const idx = th.cellIndex;
            const dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
            table.querySelectorAll('th').forEach(h => { delete h.dataset.dir; h.querySelector('.sort-ind')?.remove(); });
            th.dataset.dir = dir;

            const val = r => (r.cells[idx].dataset.value ?? r.cells[idx].textContent).trim();
            const rows = Array.from(tbody.querySelectorAll('tr[data-row]')).sort((a, b) => {
                const x = val(a), y = val(b), nx = parseFloat(x), ny = parseFloat(y);
                const cmp = (!isNaN(nx) && !isNaN(ny)) ? nx - ny : x.localeCompare(y);
                return dir === 'asc' ? cmp : -cmp;
            });
            rows.forEach(r => tbody.appendChild(r));
            th.insertAdjacentHTML('beforeend', ' <span class="sort-ind">' + (dir === 'asc' ? '▲' : '▼') + '</span>');
        });
    });
})();
</script>
@endpush
