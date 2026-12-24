@extends('layouts.app')

@section('title', 'Agent Management')
@section('pretitle', 'Team')

@section('actions')
<a href="{{ route('agents.create') }}" class="btn btn-primary">
    <i class="ti ti-plus me-1"></i> Create New Agent
</a>
@endsection

@section('content')
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('agents.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search by name, phone, email or Agent ID...">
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
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="blocked" {{ request('status') === 'blocked' ? 'selected' : '' }}>Blocked</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('agents.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Agent</th>
                    <th>Phone & Email</th>
                    <th>Assigned Manager</th>
                    <!--<th>Panel Access</th>-->
                    <th class="text-center">Open Leads</th>
                    <th class="text-center">Overdue Follow-ups</th>
                    <th>Status</th>
                    <th>Last Update</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($agents as $a)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                @if($a->avatar)
                                    <span class="avatar avatar-sm" style="background-image: url({{ asset('storage/' . $a->avatar) }})"></span>
                                @else
                                    <span class="avatar avatar-sm bg-teal-lt">{{ strtoupper(substr($a->name, 0, 2)) }}</span>
                                @endif
                                <div>
                                    <div class="fw-semibold">{{ $a->name }}</div>
                                    <div class="small text-secondary">{{ $a->user_code }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="small">
                            <div>{{ $a->phone }}</div>
                            <div class="text-secondary">{{ $a->email }}</div>
                        </td>
                        <td>{{ $a->manager?->name ?? '—' }}</td>
                        <!--<td>-->
                        <!--    @if($a->panel_access)-->
                        <!--        <span class="badge bg-green-lt mb-1">Panel Enabled</span>-->
                        <!--    @else-->
                        <!--        <span class="badge bg-secondary-lt">No Panel Access</span>-->
                        <!--    @endif-->
                        <!--</td>-->
                        <td class="text-center"><span class="badge bg-blue-lt">{{ $a->open_leads_count }}</span></td>
                        <td class="text-center">
                            <span class="badge bg-{{ $a->overdue_followups_count > 0 ? 'red' : 'secondary' }}-lt">{{ $a->overdue_followups_count }}</span>
                        </td>
                        <td>
                            <span class="badge bg-{{ $a->isActive() ? 'green' : 'red' }}-lt">{{ strtoupper($a->status) }}</span>
                        </td>
                        <td class="small text-secondary">{{ $a->updated_at->format('d M Y, H:i') }}</td>
                        <td class="text-end">
                            <div class="btn-list flex-nowrap justify-content-end">
                                <a href="{{ route('agents.edit', $a) }}" class="btn btn-sm btn-outline-primary">EDIT</a>
                                <form method="POST" action="{{ route('agents.toggle-block', $a) }}"
                                      data-confirm="{{ $a->isBlocked() ? 'This agent will regain access.' : 'This agent will lose access.' }}"
                                      data-confirm-title="{{ $a->isBlocked() ? 'Unblock' : 'Block' }} {{ $a->name }}?"
                                      data-confirm-ok="{{ $a->isBlocked() ? 'Yes, Unblock' : 'Yes, Block' }}"
                                      data-confirm-icon="{{ $a->isBlocked() ? 'question' : 'warning' }}"
                                      data-confirm-color="{{ $a->isBlocked() ? '#2fb344' : '#d63939' }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $a->isBlocked() ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                        {{ $m->isBlocked() ? 'UNBLOCK' : 'BLOCK' }}
                                    </button>
                                </form>
                                {{--
                                <form method="POST" action="{{ route('agents.toggle-block', $a) }}" onsubmit="return confirm('{{ $a->isBlocked() ? 'Unblock' : 'Block' }} agent {{ $a->name }}?')">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $a->isBlocked() ? 'btn-outline-success' : 'btn-outline-danger' }}">
                                        {{ $a->isBlocked() ? 'UNBLOCK' : 'BLOCK' }}
                                    </button>
                                </form>
                                --}}
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-4">No agents found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($agents->hasPages())
        <div class="card-footer">{{ $agents->links('pagination::bootstrap-5') }}</div>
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
