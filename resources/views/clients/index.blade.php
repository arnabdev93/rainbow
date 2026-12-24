@extends('layouts.app')

@section('title', 'Clients & Deals')
@section('pretitle', 'Conversions')

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('clients.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search name, phone, client code...">
            </div>
            @if(auth()->user()->isSuperAdmin())
                <div class="col-md-3">
                    <select name="manager_id" class="form-select form-select-sm">
                        <option value="">All Managers</option>
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ request('manager_id') == $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if(!auth()->user()->isAgent())
                <div class="col-md-3">
                    <select name="agent_id" class="form-select form-select-sm">
                        <option value="">All Agents</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('clients.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Client</th>
                    <th>Phone & Email</th>
                    <th>Assigned Team</th>
                    <th class="text-center">Deals</th>
                    <th class="text-center">Documents</th>
                    <th>Converted On</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($clients as $c)
                    <tr>
                        <td>
                            <a href="{{ route('clients.show', $c) }}" class="fw-semibold">{{ $c->name }}</a>
                            <div class="small text-secondary">{{ $c->client_code }}</div>
                        </td>
                        <td class="small">
                            <div>{{ $c->phone }}</div>
                            <div class="text-secondary">{{ $c->email ?? '—' }}</div>
                        </td>
                        <td class="small">
                            <div>{{ $c->agent?->name ?? 'Unassigned' }}</div>
                            <div class="text-secondary">{{ $c->manager?->name ?? '—' }}</div>
                        </td>
                        <td class="text-center"><span class="badge bg-blue-lt">{{ $c->deals_count }}</span></td>
                        <td class="text-center"><span class="badge bg-azure-lt">{{ $c->documents_count }}</span></td>
                        <td class="small text-secondary">{{ $c->created_at->format('d M Y') }}</td>
                        <td class="text-end">
                            <a href="{{ route('clients.show', $c) }}" class="btn btn-sm btn-outline-primary">Open Profile</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-5">No clients converted yet. Convert any qualified lead from its details screen.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($clients->hasPages())
        <div class="card-footer">{{ $clients->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
