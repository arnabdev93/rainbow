@extends('layouts.app')

@section('title', 'Ad Sets')
@section('pretitle', 'Meta Ads')

@section('actions')
<div class="btn-list">
    <form method="POST" action="{{ route('adsets.sync') }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-outline-primary" {{ $metaConnected ? '' : 'disabled' }}
                title="{{ $metaConnected ? 'Pull ad sets from your Meta Ad Account' : 'Connect Meta first (Meta Ads & CAPI)' }}">
            <i class="ti ti-refresh me-1"></i> Sync from Meta
        </button>
    </form>
    <a href="{{ route('adsets.create') }}" class="btn btn-primary">
        <i class="ti ti-plus me-1"></i> Add Ad Set
    </a>
</div>
@endsection

@section('content')
<div class="row row-cards mb-3">
    <div class="col-sm-4">
        <div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Total ad sets</div>
            <div class="h2 mb-0">{{ $totalCount }}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Without a manager</div>
            <div class="h2 mb-0 {{ $unassignedCount ? 'text-orange' : '' }}">{{ $unassignedCount }}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Last Meta sync</div>
            <div class="h4 mb-0">{{ $lastSyncedAt ? \Illuminate\Support\Carbon::parse($lastSyncedAt)->timezone(config('app.timezone'))->format('d M Y, H:i') : 'Never' }}</div>
        </div></div>
    </div>
</div>

<div class="alert alert-info py-2 small">
    <i class="ti ti-info-circle me-1"></i>
    New leads coming from an ad set are given to that ad set's manager automatically. Ad sets that are not known yet are created
    automatically when their first lead arrives (with no manager) &mdash; assign one here and all following leads are routed.
</div>

<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('adsets.index') }}" class="row g-2 align-items-end">
            <div class="col-md-4">
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Search ad set, campaign or Meta ID...">
            </div>
            <div class="col-md-3">
                <select name="manager_id" class="form-select form-select-sm">
                    <option value="">All managers</option>
                    <option value="none" {{ request('manager_id') === 'none' ? 'selected' : '' }}>— No manager —</option>
                    @foreach($managers as $m)
                        <option value="{{ $m->id }}" {{ (string) request('manager_id') === (string) $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="source" class="form-select form-select-sm">
                    <option value="">All sources</option>
                    @foreach(['meta' => 'Meta Sync', 'manual' => 'Manual', 'auto' => 'Auto (from leads)'] as $k => $label)
                        <option value="{{ $k }}" {{ request('source') === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">All statuses</option>
                    @foreach(\App\Models\AdSet::STATUSES as $s)
                        <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst(strtolower($s)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Ad Set</th>
                    <th>Campaign</th>
                    <th>Manager</th>
                    <th class="text-center">Leads</th>
                    <th>Auto-assign</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($adSets as $a)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $a->name }}</div>
                            <div class="small text-secondary">
                                <span class="badge bg-secondary-lt">{{ $a->sourceLabel() }}</span>
                                @if($a->meta_adset_id) <span class="ms-1">ID: {{ $a->meta_adset_id }}</span> @endif
                            </div>
                        </td>
                        <td class="small">{{ $a->campaign_name ?: '—' }}</td>
                        <td>
                            @if($a->manager)
                                <div class="fw-semibold">{{ $a->manager->name }}</div>
                                <div class="small text-secondary">
                                    @if($a->agent) <i class="ti ti-user"></i> {{ $a->agent->name }} @else {{ $a->manager->user_code }} &middot; round robin @endif
                                </div>
                            @else
                                <span class="badge bg-orange-lt">Not assigned</span>
                            @endif
                        </td>
                        <td class="text-center small">
                            <span class="badge bg-blue-lt">{{ $a->leads_count }}</span>
                            @if($a->unassigned_leads_count)
                                <div class="text-orange mt-1">{{ $a->unassigned_leads_count }} unassigned</div>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('adsets.toggle-auto-assign', $a) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm {{ $a->is_auto_assign_enabled ? 'btn-success' : 'btn-outline-secondary' }}"
                                        title="Click to turn {{ $a->is_auto_assign_enabled ? 'off' : 'on' }}">
                                    {{ $a->is_auto_assign_enabled ? 'ON' : 'OFF' }}
                                </button>
                            </form>
                        </td>
                        <td><span class="badge bg-{{ $a->statusColor() }}-lt">{{ strtoupper(str_replace('_', ' ', $a->status)) }}</span></td>
                        <td class="text-end">
                            <div class="btn-list flex-nowrap justify-content-end">
                                <button type="button" class="btn btn-sm btn-outline-primary js-assign"
                                        data-bs-toggle="modal" data-bs-target="#assignModal"
                                        data-action="{{ route('adsets.assign', $a) }}"
                                        data-name="{{ $a->name }}"
                                        data-manager="{{ $a->manager_id }}"
                                        data-agent="{{ $a->agent_id }}"
                                        data-unassigned="{{ $a->unassigned_leads_count }}">
                                    ASSIGN
                                </button>
                                <a href="{{ route('adsets.edit', $a) }}" class="btn btn-sm btn-outline-secondary">EDIT</a>
                                {{--
                                <form method="POST" action="{{ route('adsets.destroy', $a) }}"
                                      data-confirm="Leads already received are kept. {{ $a->isMeta() ? 'This ad set will reappear on the next Meta sync.' : '' }}"
                                      data-confirm-title="Delete {{ $a->name }}?"
                                      data-confirm-ok="Yes, Delete"
                                      data-confirm-icon="warning"
                                      data-confirm-color="#d63939">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">DELETE</button>
                                </form>
                                --}}
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">No ad sets yet. Click "Sync from Meta" or "Add Ad Set".</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($adSets->hasPages())
        <div class="card-footer">{{ $adSets->links('pagination::bootstrap-5') }}</div>
    @endif
</div>

{{-- Assign manager modal --}}
<div class="modal modal-blur fade" id="assignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="assignForm" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Assign manager &mdash; <span id="assignAdSetName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Manager</label>
                <select name="manager_id" id="assignManager" class="form-select">
                    <option value="">— No manager —</option>
                    @foreach($managers as $m)
                        <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->user_code }})</option>
                    @endforeach
                </select>
                <label class="form-label mt-3">Agent <span class="text-secondary">(optional)</span></label>
                <select name="agent_id" id="assignAgent" class="form-select">
                    <option value="">— Round robin within the manager's agents —</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" data-manager="{{ $ag->manager_id }}">{{ $ag->name }} ({{ $ag->user_code }})</option>
                    @endforeach
                </select>
                <div class="form-hint mt-1" id="assignHint">Every new lead from this ad set goes to this manager, and to the agent above if one is chosen.</div>

                <label class="form-check mt-3">
                    <input type="checkbox" name="apply_to_existing" value="1" class="form-check-input" checked>
                    <span class="form-check-label">Also give this manager the <strong id="assignUnassigned">0</strong> existing unassigned lead(s) of this ad set</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/notiflix@3.2.7/dist/notiflix-aio-3.2.7.min.js"></script>
<script>
document.querySelectorAll('.js-assign').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById('assignForm').action = btn.dataset.action;
        document.getElementById('assignAdSetName').textContent = btn.dataset.name;
        document.getElementById('assignManager').value = btn.dataset.manager || '';
        document.getElementById('assignUnassigned').textContent = btn.dataset.unassigned || '0';
        filterAgents(btn.dataset.agent || '');
    });
});

function filterAgents(selected) {
    const m = document.getElementById('assignManager').value;
    const agent = document.getElementById('assignAgent');
    let visible = 0;
    Array.from(agent.options).forEach(function (o) {
        if (!o.value) return;
        const show = m && o.dataset.manager === m;
        o.hidden = !show; o.disabled = !show;
        if (show) visible++;
    });
    agent.value = (selected && agent.querySelector('option[value="' + selected + '"]:not([disabled])')) ? selected : '';
    agent.disabled = !m || visible === 0;
}
document.getElementById('assignManager').addEventListener('change', function () { filterAgents(''); });

document.addEventListener('submit', function (e) {
    const form = e.target;
    if (!form.matches('form[data-confirm]') || form.dataset.confirmed) return;

    e.preventDefault();
    Notiflix.Confirm.show(
        form.dataset.confirmTitle || 'Are you sure?',
        form.dataset.confirm || '',
        form.dataset.confirmOk || 'Yes',
        'Cancel',
        function () { form.dataset.confirmed = '1'; form.submit(); },
        function () {},
        { width: '340px', borderRadius: '12px', titleColor: form.dataset.confirmColor || '#B78E2D', okButtonBackground: form.dataset.confirmColor || '#B78E2D', cancelButtonBackground: '#e9ecef', cancelButtonColor: '#333', backgroundColor: '#ffffff', messageColor: '#555' }
    );
});
</script>
@endpush
