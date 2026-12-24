@extends('layouts.app')

@section('title', 'System Audit Trail')
@section('pretitle', 'Compliance & History')

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('audit.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search entity, actor name, description...">
            </div>
            <div class="col-md-3">
                <select name="entity_type" class="form-select form-select-sm">
                    <option value="">All Entities</option>
                    @foreach($entityTypes as $et)
                        <option value="{{ $et }}" {{ request('entity_type') === $et ? 'selected' : '' }}>{{ $et }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
            <div class="col-md-3 text-end small text-secondary">
                <i class="ti ti-lock me-1"></i> Read-Only Append-Only Audit Log
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-sm">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Performed By</th>
                    <th>Entity</th>
                    <th>Action</th>
                    <th>Changes / Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td class="small text-secondary text-nowrap">{{ $entry->created_at->format('d M Y, H:i:s') }}</td>
                        <td>
                            <div class="fw-semibold small">{{ $entry->performed_by_name }}</div>
                            <div class="text-secondary small">{{ $entry->performed_role }}</div>
                        </td>
                        <td class="small">
                            <span class="badge bg-secondary-lt">{{ $entry->entity_type }}</span>
                            <div>{{ $entry->entity_label }}</div>
                        </td>
                        <td><span class="badge bg-primary-lt">{{ strtoupper(str_replace('_', ' ', $entry->action)) }}</span></td>
                        <td class="small">
                            @if($entry->old_values || $entry->new_values)
                                @if($entry->old_values)
                                    <span class="text-secondary">Old:</span> <code>{{ json_encode($entry->old_values) }}</code>
                                @endif
                                @if($entry->new_values)
                                    <span class="text-secondary ms-1">New:</span> <code>{{ json_encode($entry->new_values) }}</code>
                                @endif
                            @endif
                            @if($entry->description)
                                <div class="text-dark mt-1">{{ $entry->description }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-secondary py-4">No audit records yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($entries->hasPages())
        <div class="card-footer">{{ $entries->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
