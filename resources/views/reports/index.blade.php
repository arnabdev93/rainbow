@extends('layouts.app')

@section('title', 'Reports & Analytics')
@section('pretitle', 'Insights')

@section('actions')
<a href="{{ route('reports.export', request()->query()) }}" class="btn btn-success">
    <i class="ti ti-file-spreadsheet me-1"></i> Download Excel Report (.xlsx)
</a>
@endsection

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('reports.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Agents (multi-select)</label>
                <select name="agent_ids[]" class="form-select form-select-sm" multiple size="2">
                    @foreach($agents as $a)
                        <option value="{{ $a->id }}" {{ in_array($a->id, (array) request('agent_ids', [])) ? 'selected' : '' }}>{{ $a->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Lead Source</label>
                <select name="lead_source_id" class="form-select form-select-sm">
                    <option value="">All Sources</option>
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
            </div>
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
            <div class="card-header"><h3 class="card-title">Leads by Source</h3></div>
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
            <div class="card-header"><h3 class="card-title">Top Meta Campaigns</h3></div>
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
