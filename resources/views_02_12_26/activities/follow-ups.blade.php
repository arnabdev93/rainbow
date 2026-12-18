@extends('layouts.app')

@section('title', 'Follow-Up Reminders')
@section('pretitle', 'Activities')

@section('content')
<div class="row row-cards mb-3">
    <div class="col-sm-4">
        <a href="{{ route('follow-ups.index', ['filter' => 'overdue']) }}" class="card clickable-card {{ $filter === 'overdue' ? 'border-danger' : '' }}">
            <div class="card-body py-3">
                <div class="text-danger small fw-semibold">Overdue Follow-ups</div>
                <div class="h1 mb-0 text-danger">{{ $overdueCount }}</div>
            </div>
        </a>
    </div>
    <div class="col-sm-4">
        <a href="{{ route('follow-ups.index', ['filter' => 'today']) }}" class="card clickable-card {{ $filter === 'today' ? 'border-warning' : '' }}">
            <div class="card-body py-3">
                <div class="text-warning small fw-semibold">Due Today</div>
                <div class="h1 mb-0">{{ $dueTodayCount }}</div>
            </div>
        </a>
    </div>
    <div class="col-sm-4">
        <div class="card">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('follow-ups.index') }}" class="row g-2">
                    <div class="col-6">
                        <select name="filter" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="open" {{ $filter === 'open' ? 'selected' : '' }}>All Open</option>
                            <option value="overdue" {{ $filter === 'overdue' ? 'selected' : '' }}>Overdue</option>
                            <option value="today" {{ $filter === 'today' ? 'selected' : '' }}>Due Today</option>
                            <option value="done" {{ $filter === 'done' ? 'selected' : '' }}>Completed</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <select name="agent_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All Agents</option>
                            @foreach($agents as $a)
                                <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>Lead</th>
                    <th>Assigned Agent</th>
                    <th>Due Date / Time</th>
                    <th>Note</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($followUps as $f)
                    <tr>
                        <td>
                            <a href="{{ route('leads.show', $f->lead) }}" class="fw-semibold">{{ $f->lead->client_name }}</a>
                            <div class="small text-secondary">{{ $f->lead->phone }} · {{ $f->lead->lead_code }}</div>
                        </td>
                        <td>{{ $f->agent?->name ?? '—' }}</td>
                        <td class="{{ $f->isOverdue() ? 'text-danger fw-semibold' : '' }}">
                            {{ $f->due_at->format('d M Y, H:i') }}
                            @if($f->isOverdue()) <span class="badge bg-red-lt ms-1">OVERDUE</span> @endif
                        </td>
                        <td class="small">{{ $f->note ?? '—' }}</td>
                        <td><span class="badge bg-{{ $f->status === 'done' ? 'green' : 'yellow' }}-lt">{{ strtoupper($f->status) }}</span></td>
                        <td class="text-end">
                            @if($f->status !== 'done')
                                <form method="POST" action="{{ route('follow-ups.update', $f) }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="action" value="done">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Mark Done</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-secondary py-4">No follow-ups found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($followUps->hasPages())
        <div class="card-footer">{{ $followUps->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
