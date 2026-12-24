@extends('layouts.app')

@section('title', 'Manager Management')
@section('pretitle', 'Team')

@section('actions')
<a href="{{ route('managers.create') }}" class="btn btn-primary">
    <i class="ti ti-plus me-1"></i> Create New Manager
</a>
@endsection

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('managers.index') }}" class="row g-2 align-items-end">
            <div class="col-md-5">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search by name, phone, email or Manager ID...">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="blocked" {{ request('status') === 'blocked' ? 'selected' : '' }}>Blocked</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('managers.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Manager</th>
                    <th>Phone & Email</th>
                    <th>Panel Access & Permissions</th>
                    <th class="text-center">Agents / Leads</th>
                    <th>Status</th>
                    <th>Last Update</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($managers as $m)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                @if($m->avatar)
                                    <span class="avatar avatar-sm" style="background-image: url({{ asset('storage/' . $m->avatar) }})"></span>
                                @else
                                    <span class="avatar avatar-sm bg-blue-lt">{{ strtoupper(substr($m->name, 0, 2)) }}</span>
                                @endif
                                <div>
                                    <div class="fw-semibold">{{ $m->name }}</div>
                                    <div class="small text-secondary">{{ $m->user_code }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="small">
                            <div>{{ $m->phone }}</div>
                            <div class="text-secondary">{{ $m->email }}</div>
                        </td>
                        <td>
                            @if($m->panel_access)
                                <span class="badge bg-green-lt mb-1">Panel Enabled</span>
                                <div class="small text-secondary">
                                    @foreach($m->permissions ?? [] as $perm)
                                        <span class="badge bg-secondary-lt">{{ $perm === 'manage_agents' ? 'Add/Edit/Block Agent' : 'Add/Edit/Block Manager' }}</span>
                                    @endforeach
                                </div>
                            @else
                                <span class="badge bg-secondary-lt">No Panel Access</span>
                            @endif
                        </td>
                        <td class="text-center small">
                            <span class="badge bg-azure-lt">{{ $m->team_agents_count }} Agents</span>
                            <span class="badge bg-blue-lt">{{ $m->managed_leads_count }} Leads</span>
                        </td>
                        <td>
                            <span class="badge bg-{{ $m->isActive() ? 'green' : 'red' }}-lt">{{ strtoupper($m->status) }}</span>
                        </td>
                        <td class="small text-secondary">{{ $m->updated_at->format('d M Y, H:i') }}</td>
                        <td class="text-end">
                            <div class="btn-list flex-nowrap justify-content-end">
                                <a href="{{ route('managers.edit', $m) }}" class="btn btn-sm btn-outline-primary">EDIT</a>
                                <form method="POST" action="{{ route('managers.toggle-block', $m) }}"
                                      data-confirm="{{ $m->isBlocked() ? 'This manager will regain panel access.' : 'This manager will lose panel access.' }}"
                                      data-confirm-title="{{ $m->isBlocked() ? 'Unblock' : 'Block' }} {{ $m->name }}?"
                                      data-confirm-ok="{{ $m->isBlocked() ? 'Yes, Unblock' : 'Yes, Block' }}"
                                      data-confirm-icon="{{ $m->isBlocked() ? 'question' : 'warning' }}"
                                      data-confirm-color="{{ $m->isBlocked() ? '#2fb344' : '#d63939' }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $m->isBlocked() ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                        {{ $m->isBlocked() ? 'UNBLOCK' : 'BLOCK' }}
                                    </button>
                                </form>
                                {{--
                                <form method="POST" action="{{ route('managers.toggle-block', $m) }}" onsubmit="return confirm('{{ $m->isBlocked() ? 'Unblock' : 'Block' }} manager {{ $m->name }}?')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $m->isBlocked() ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                        {{ $m->isBlocked() ? 'UNBLOCK' : 'BLOCK' }}
                                    </button>
                                </form>
                                --}}
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">No managers found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($managers->hasPages())
        <div class="card-footer">{{ $managers->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/notiflix@3.2.7/dist/notiflix-aio-3.2.7.min.js"></script>
    <script>
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form.matches('form[data-confirm]') || form.dataset.confirmed) return;

        e.preventDefault();
        Notiflix.Confirm.show(
            form.dataset.confirmTitle || 'Are you sure?',
            form.dataset.confirm || '',
            form.dataset.confirmOk || 'Yes',
            'Cancel',
            function () {                       // OK clicked
                form.dataset.confirmed = '1';
                form.submit();
            },
            function () {},                     // Cancel clicked
            {
                width: '340px',
                borderRadius: '12px',
                titleColor: form.dataset.confirmColor || '#B78E2D',
                okButtonBackground: form.dataset.confirmColor || '#B78E2D',
                cancelButtonBackground: '#e9ecef',
                cancelButtonColor: '#333',
                backgroundColor: '#ffffff',
                messageColor: '#555',
            }
        );
    });
    </script>
@endpush
