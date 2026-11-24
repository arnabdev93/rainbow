@extends('layouts.app')

@section('title', 'Site Visits')
@section('pretitle', 'Activities')

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('site-visits.index') }}" class="row g-2 align-items-end">
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\SiteVisit::STATUSES as $k => $lbl)
                        <option value="{{ $k }}" {{ request('status') === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="project_id" class="form-select form-select-sm">
                    <option value="">All Projects</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="agent_id" class="form-select form-select-sm">
                    <option value="">All Agents</option>
                    @foreach($agents as $a)
                        <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Go</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>Lead</th>
                    <th>Project</th>
                    <th>Agent</th>
                    <th>Scheduled Date / Time</th>
                    <th>Status</th>
                    <th>Update Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($visits as $v)
                    <tr>
                        <td>
                            <a href="{{ route('leads.show', $v->lead) }}" class="fw-semibold">{{ $v->lead->client_name }}</a>
                            <div class="small text-secondary">{{ $v->lead->phone }}</div>
                        </td>
                        <td>{{ $v->project?->name ?? '—' }}</td>
                        <td>{{ $v->agent?->name ?? '—' }}</td>
                        <td>{{ $v->scheduled_at->format('d M Y, H:i') }}</td>
                        <td>
                            <span class="badge bg-{{ $v->status === 'done' ? 'green' : ($v->status === 'scheduled' ? 'azure' : 'red') }}-lt">
                                {{ strtoupper($v->status) }}
                            </span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('site-visits.update', $v) }}" class="d-flex gap-1">
                                @csrf
                                <select name="status" class="form-select form-select-sm w-auto">
                                    @foreach(\App\Models\SiteVisit::STATUSES as $k => $lbl)
                                        <option value="{{ $k }}" {{ $v->status === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">No site visits scheduled.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($visits->hasPages())
        <div class="card-footer">{{ $visits->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
