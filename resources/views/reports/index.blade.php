@extends('layouts.app')

@section('title', 'Reports & Analytics')
@section('pretitle', 'Insights')

@section('actions')
<a href="{{ route('reports.export', request()->query()) }}" class="btn btn-success">
    <i class="ti ti-file-spreadsheet me-1"></i> Download Excel Report (.xlsx)
</a>
@endsection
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
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('reports.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Agents (multi-select)</label>
                <select name="agent_ids[]" class="js-select" multiple size="2">
                    @foreach($agents as $a)
                        <option value="{{ $a->id }}" {{ in_array($a->id, (array) request('agent_ids', [])) ? 'selected' : '' }}>{{ $a->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Lead Source</label>
                <select name="lead_source_id" class="js-select">
                    <option value="">All Sources</option>
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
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
            {{--
            <div class="col-md-2">
                <label class="form-label small mb-1">Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
            </div>
            --}}
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Apply Filters</button>
                <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="row row-cards mb-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Leads by Source</h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt fs-4">Total: @if($bySource->isNotEmpty()) {{ number_format($bySource->sum('total')) }} @else 0 @endif</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Source</th><th class="text-end">Leads</th></tr></thead>
                    <tbody>
                        @forelse($bySource as $row)
                            <tr>
                                <td class="fw-medium">{{ $row->source_name }}</td>
                                <td class="text-end fw-bold">{{ $row->total }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-secondary py-3">No data</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Top Meta Campaigns</h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt fs-4">Total: @if($byCampaign->isNotEmpty()) {{ number_format($byCampaign->sum('total')) }} @else 0 @endif</span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead><tr><th>Campaign</th><th class="text-end">Leads</th></tr></thead>
                    <tbody>
                        @forelse($byCampaign as $row)
                            <tr>
                                <td class="small fw-medium">{{ $row->campaign_name }}</td>
                                <td class="text-end fw-bold">{{ $row->total }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="text-center text-secondary py-3">No Meta campaigns yet</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h3 class="card-title">Leads by Status</h3></div>
            <div class="card-body">
                @foreach($byStatus as $st)
                    <div class="d-flex justify-content-between small mb-1">
                        <span><span class="badge me-1" style="background: {{ $st['color'] }}">&nbsp;</span>{{ $st['name'] }}</span>
                        <span><strong>{{ $st['count'] }}</strong> ({{ $st['pct'] }}%)</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3 class="card-title">Agent Performance Summary</h3></div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>Agent</th>
                    <th class="text-center">Leads Assigned</th>
                    <th class="text-center">Contacted</th>
                    <th class="text-center">Booked</th>
                    <th class="text-center">Total Calls</th>
                    <th class="text-center">Connected Calls</th>
                </tr>
            </thead>
            <tbody>
                @forelse($agentSummary as $row)
                    <tr>
                        <td class="fw-semibold">{{ $row['agent']->name }}</td>
                        <td class="text-center">{{ $row['assigned'] }}</td>
                        <td class="text-center">{{ $row['contacted'] }}</td>
                        <td class="text-center"><span class="badge bg-green-lt">{{ $row['booked'] }}</span></td>
                        <td class="text-center">{{ $row['total_calls'] }}</td>
                        <td class="text-center">{{ $row['connected_calls'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">No agents found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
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
@endpush