@extends('layouts.app')

@section('title', 'Lead Management')
@section('pretitle', 'Pipeline')

@section('actions')
<div class="btn-list">
    <div class="btn-group">
        <a href="{{ route('leads.index', array_merge(request()->except('view', 'page'), ['view' => 'list'])) }}"
           class="btn {{ $viewMode === 'list' ? 'btn-primary' : 'btn-outline-secondary' }}">
            <i class="ti ti-list me-1"></i> List
        </a>
        <a href="{{ route('leads.index', array_merge(request()->except('view', 'page'), ['view' => 'board'])) }}"
           class="btn {{ $viewMode === 'board' ? 'btn-primary' : 'btn-outline-secondary' }}">
            <i class="ti ti-layout-kanban me-1"></i> Board
        </a>
    </div>
    @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('reports.export', request()->query()) }}" class="btn btn-outline-success">
            <i class="ti ti-file-spreadsheet me-1"></i> Export Excel
        </a>
        <a href="{{ route('leads.import.index') }}" class="btn btn-outline-primary">
            <i class="ti ti-upload me-1"></i> Bulk Import
        </a>
        <a href="{{ route('user-data.index') }}" class="btn btn-outline-primary">
            <i class="ti ti-upload me-1"></i> Third Party Bulk Import
        </a>
        <a href="{{ route('leads.create') }}" class="btn btn-primary">
            <i class="ti ti-plus me-1"></i> Create New Lead
        </a>
    @endif
</div>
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
<!-- Filters Card -->
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('leads.index') }}" class="row g-2 align-items-end">
            <input type="hidden" name="view" value="{{ $viewMode }}">
            <div class="col-md-3">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Name, phone, ID, email...">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Status</label>
                <select name="lead_status_id" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach($statuses as $st)
                        <option value="{{ $st->id }}" {{ request('lead_status_id') == $st->id ? 'selected' : '' }}>{{ $st->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Source</label>
                <select name="lead_source_id" class="form-select form-select-sm">
                    <option value="">All Sources</option>
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            @if(auth()->user()->isSuperAdmin())
                <div class="col-md-2">
                    <label class="form-label small mb-1">Manager</label>
                    <select name="manager_id" class="form-select form-select-sm">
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
                    <select name="agent_id" class="form-select form-select-sm">
                        <option value="">All Agents</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            {{--
            <div class="col-md-2">
                <label class="form-label small mb-1">Project</label>
                <select name="project_id" class="form-select form-select-sm">
                    <option value="">All Projects</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            --}}
            <div class="col-md-2">
                <label class="form-label small mb-1">Meta Campaign</label>
                <select name="campaign_name" class="form-select form-select-sm">
                    <option value="">All Campaigns</option>
                    @foreach($campaigns as $camp)
                        <option value="{{ $camp }}" {{ request('campaign_name') == $camp ? 'selected' : '' }}>{{ $camp }}</option>
                    @endforeach
                </select>
            </div>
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
            {{-- <div class="col-md-2">
                <label class="form-label small mb-1">Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control form-control-sm">
            </div> --}}
            <div class="col-md-2">
                <label class="form-check mt-3">
                    <input type="checkbox" name="unassigned" value="1" class="form-check-input" {{ request()->boolean('unassigned') ? 'checked' : '' }}>
                    <span class="form-check-label small">Unassigned only</span>
                </label>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Filter</button>
                <a href="{{ route('leads.index', ['view' => $viewMode]) }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

@if($viewMode === 'board')
    <!-- Kanban Board View (LEAD-FR-26 & CFG-FR-19) -->
    <div class="alert alert-info py-2 small mb-3">
        <i class="ti ti-arrows-move me-1"></i>
        Drag and drop any lead card to change its status. Every move is recorded in the Lead Log and automatically triggers <strong>Meta CAPI</strong> feedback for Meta-sourced leads.
    </div>

    <div class="kanban-board">
        @foreach($activeStatuses as $status)
            @php
                $colLeads = $boardLeads->get($status->id, collect());
                $colTotal = (int) ($boardTotals[$status->id] ?? 0);
            @endphp
            <div class="kanban-col">
                <div class="kanban-col-header d-flex justify-content-between align-items-center" style="border-top: 3px solid {{ $status->color }}">
                    <div>
                        <span class="fw-bold small">{{ $status->name }}</span>
                        @if($status->capi_event)
                            <span class="badge bg-primary-lt ms-1" title="Triggers Meta CAPI event">CAPI: {{ $status->capi_event }}</span>
                        @endif
                    </div>
                    <span class="badge bg-secondary-lt" id="col-count-{{ $status->id }}">
                        {{ $colLeads->count() < $colTotal ? $colLeads->count() . ' / ' . $colTotal : $colTotal }}
                    </span>
                </div>
                <div class="kanban-cards" data-status-id="{{ $status->id }}" data-status-name="{{ $status->name }}"
                     data-total="{{ $colTotal }}" data-loaded="{{ $colLeads->count() }}">
                    @foreach($colLeads as $lead)
                        @include('leads.board-card', ['lead' => $lead])
                    @endforeach
                </div>
            </div>
        @endforeach
        {{--
        @foreach($activeStatuses as $status)
            @php($colLeads = $boardLeads->get($status->id, collect()))
            <div class="kanban-col">
                <div class="kanban-col-header d-flex justify-content-between align-items-center" style="border-top: 3px solid {{ $status->color }}">
                    <div>
                        <span class="fw-bold small">{{ $status->name }}</span>
                        @if($status->capi_event)
                            <span class="badge bg-primary-lt ms-1" title="Triggers Meta CAPI event">CAPI: {{ $status->capi_event }}</span>
                        @endif
                    </div>
                    <span class="badge bg-secondary-lt" id="col-count-{{ $status->id }}">{{ $colLeads->count() }}</span>
                </div>
                <div class="kanban-cards" data-status-id="{{ $status->id }}" data-status-name="{{ $status->name }}">
                    @foreach($colLeads as $lead)
                        <div class="card mb-2 kanban-card" data-lead-id="{{ $lead->id }}">
                            <div class="card-body p-2">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <a href="{{ route('leads.show', $lead) }}" class="fw-semibold text-reset text-decoration-none">
                                        {{ $lead->client_name }}
                                    </a>
                                    @if($lead->isFromMeta())
                                        <span class="badge bg-blue-lt" title="Meta Lead Ad"><i class="ti ti-brand-meta"></i></span>
                                    @endif
                                </div>
                                <div class="small text-secondary mb-1">
                                    <i class="ti ti-phone me-1"></i>{{ $lead->phone }}
                                </div>
                                <div class="small text-secondary mb-1">
                                    {{ $lead->property_type ?? 'Property' }} · {{ $lead->formattedBudget() }}
                                </div>
                                <div class="d-flex justify-content-between align-items-center mt-2 pt-1 border-top">
                                    <span class="small text-secondary">{{ $lead->agent?->name ?? 'Unassigned' }}</span>
                                    <span class="small text-muted">{{ $lead->updated_at->diffForHumans(null, true) }}</span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
        --}}
    </div>
@else
    <!-- List View with Bulk Actions (LEAD-FR-1 & LEAD-FR-28) -->
    @if(!auth()->user()->isAgent())
        {{-- <form method="POST" action="{{ route('leads.bulk-action') }}" id="bulkForm"> --}}
        <form method="POST" action="{{ route('leads.bulk-action') }}" id="bulkForm"
          data-confirm="Apply this bulk action to all selected leads?"
          data-confirm-title="Apply bulk action?"
          data-confirm-ok="Yes, Apply">
            @csrf
            <div class="card mb-2 bg-light border-dashed" id="bulkBar" style="display:none;">
                <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-semibold small"><span id="selectedCount">0</span> selected:</span>
                    <select name="action" id="bulkActionSelect" class="form-select form-select-sm w-auto" required>
                        <option value="">Choose bulk action...</option>
                        <option value="assign_agent">Assign / Reassign Agent</option>
                        <option value="change_status">Change Lead Status</option>
                        <option value="add_tag">Add Tag</option>
                    </select>
                    <select name="agent_id" id="bulkAgent" class="form-select form-select-sm w-auto d-none">
                        <option value="">Select Agent...</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}">{{ $a->name }}</option>
                        @endforeach
                    </select>
                    <select name="lead_status_id" id="bulkStatus" class="form-select form-select-sm w-auto d-none">
                        <option value="">Select Status...</option>
                        @foreach($activeStatuses as $st)
                            <option value="{{ $st->id }}">{{ $st->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="tag" id="bulkTag" class="form-control form-control-sm w-auto d-none" placeholder="Tag name...">
                    <button type="submit" class="btn btn-sm btn-primary">Apply</button>
                    {{-- <button type="submit" class="btn btn-sm btn-primary" onclick="return confirm('Apply bulk action to selected leads?')">Apply</button> --}}
                </div>
            </div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-hover">
                <thead>
                    <tr>
                        @if(!auth()->user()->isAgent())
                            <th class="w-1"><input class="form-check-input" type="checkbox" id="selectAll"></th>
                        @endif
                        <th>Client</th>
                        <th>Source / Campaign</th>
                        <th>Budget & Requirement</th>
                        <th>Manager / Agent</th>
                        <th>Status</th>
                        <th>Last Update</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($leads as $lead)
                        <tr>
                            @if(!auth()->user()->isAgent())
                                <td><input class="form-check-input lead-check" type="checkbox" name="lead_ids[]" value="{{ $lead->id }}"></td>
                            @endif
                            <td>
                                <div class="d-flex align-items-center gap-1">
                                    <a href="{{ route('leads.show', $lead) }}" class="fw-semibold text-reset">{{ $lead->client_name }}</a>
                                    @if($lead->is_duplicate_flagged)
                                        <span class="badge bg-warning-lt" title="Duplicate phone flagged">DUP</span>
                                    @endif
                                </div>
                                <div class="small text-secondary">
                                    <a href="tel:{{ $lead->phone }}" class="text-secondary text-decoration-none"><i class="ti ti-phone me-1"></i>{{ $lead->phone }}</a>
                                    · <span class="text-muted">{{ $lead->lead_code }}</span>
                                </div>
                            </td>
                            <td>
                                <div>
                                    @if($lead->isFromMeta())
                                        <span class="badge bg-blue-lt"><i class="ti ti-brand-meta me-1"></i>{{ $lead->source_name }}</span>
                                    @else
                                        <span class="badge bg-secondary-lt">{{ $lead->source_name }}</span>
                                    @endif
                                </div>
                                @if($lead->campaign_name)
                                    <div class="small text-secondary text-truncate" style="max-width: 180px;" title="{{ $lead->campaign_name }}">
                                        {{ $lead->campaign_name }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-medium">{{ $lead->formattedBudget() }}</div>
                                <div class="small text-secondary">{{ $lead->property_type ?? '—' }} · {{ $lead->preferred_location ?? '—' }}</div>
                            </td>
                            <td>
                                <div class="small">{{ $lead->manager?->name ?? '—' }}</div>
                                @if($lead->agent)
                                    <div class="fw-medium small">{{ $lead->agent->name }}</div>
                                @else
                                    <button type="button" class="btn btn-link btn-sm p-0 fw-medium text-warning"
                                            data-bs-toggle="modal" data-bs-target="#leadAssignModal"
                                            data-action="{{ route('leads.assignment', $lead) }}"
                                            data-name="{{ $lead->client_name }}"
                                            data-manager="{{ $lead->manager_id }}">
                                        Unassigned
                                    </button>
                                @endif
                                {{--
                                <div class="fw-medium small {{ $lead->agent ? '' : 'text-warning' }}">
                                    {{ $lead->agent?->name ?? 'Unassigned' }}
                                </div>
                                --}}
                            </td>
                            <td>
                                <span class="status-pill" style="background-color: {{ $lead->status?->color ?? '#626976' }}">
                                    {{ $lead->status?->name ?? '—' }}
                                </span>
                            </td>
                            <td class="small text-secondary">
                                {{ $lead->updated_at->format('d M Y, H:i') }}
                            </td>
                            <td>
                                <a href="{{ route('leads.show', $lead) }}" class="btn btn-sm btn-outline-primary">Details</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-secondary py-5">No leads found matching your filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($leads->hasPages())
            <div class="card-footer d-flex align-items-center justify-content-between">
                <div class="small text-secondary">
                    Showing {{ $leads->firstItem() }}–{{ $leads->lastItem() }} of {{ $leads->total() }} leads
                </div>
                <div>{{ $leads->links('pagination::bootstrap-5') }}</div>
            </div>
        @endif
    </div>

    @if(!auth()->user()->isAgent())
        </form>
    @endif

    <div class="modal modal-blur fade" id="leadAssignModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" id="leadAssignForm" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Assign lead: <span id="leadAssignName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Manager <span class="text-danger">*</span></label>
                    @if(auth()->user()->isSuperAdmin())
                        <select name="manager_id" id="leadAssignManager" class="js-select" required>
                            <option value="">Select manager...</option>
                            @foreach($managers->where('status', \App\Models\User::STATUS_ACTIVE) as $m)
                                <option value="{{ $m->id }}">{{ $m->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <!-- <input type="text" class="form-control" value="{{ auth()->user()->name }}" disabled> -->
                        <input type="hidden" name="manager_id" id="leadAssignManager" value="{{ auth()->id() }}">
                    @endif

                    <label class="form-label mt-3">Agent <span class="text-secondary">(optional)</span></label>
                    <select name="agent_id" id="leadAssignAgent" class="js-select"></select>

                    <label class="form-label mt-3">Note <span class="text-secondary">(optional)</span></label>
                    <textarea name="note" class="form-control" rows="2" maxlength="300"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Assignment</button>
                </div>
            </form>
        </div>
    </div>
        
@endif
@endsection

@push('scripts')
@if($viewMode === 'board')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
const COLUMN_URL = @json(route('leads.board-column'));

function updateCount(col) {
    const loaded = parseInt(col.dataset.loaded), total = parseInt(col.dataset.total);
    document.getElementById('col-count-' + col.dataset.statusId).textContent =
        loaded < total ? loaded + ' / ' + total : total;
}

async function loadMore(col) {
    if (col.dataset.busy === '1') return;
    if (parseInt(col.dataset.loaded) >= parseInt(col.dataset.total)) return;
    col.dataset.busy = '1';

    const loader = document.createElement('div');
    loader.className = 'text-center text-secondary small py-2';
    loader.textContent = 'Loading...';
    col.appendChild(loader);

    try {
        const params = new URLSearchParams(location.search);
        params.set('status_id', col.dataset.statusId);
        params.set('offset', col.dataset.loaded);

        const res  = await fetch(COLUMN_URL + '?' + params.toString(), { headers: { 'Accept': 'application/json' } });
        const data = await res.json();

        loader.remove();
        const tmp = document.createElement('div');
        tmp.innerHTML = data.html;
        tmp.querySelectorAll('.kanban-card').forEach(card => {
            // skip cards already in the column (e.g. dropped there by the user)
            if (!col.querySelector('[data-lead-id="' + card.dataset.leadId + '"]')) col.appendChild(card);
        });

        col.dataset.loaded = parseInt(col.dataset.loaded) + data.count;
        col.dataset.total  = data.total;
        updateCount(col);
    } catch (e) {
        loader.remove();
    } finally {
        col.dataset.busy = '0';
    }
}

document.querySelectorAll('.kanban-cards').forEach(col => {
    col.addEventListener('scroll', () => {
        if (col.scrollTop + col.clientHeight >= col.scrollHeight - 80) loadMore(col);
    });

    new Sortable(col, {
        group: 'leads-kanban',
        animation: 150,
        onEnd: function (evt) {
            if (evt.from === evt.to) return;
            const leadId = evt.item.dataset.leadId;
            const newStatusId = evt.to.dataset.statusId;

            fetch(`/leads/${leadId}/status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ lead_status_id: newStatusId, note: 'Moved on Kanban Board' })
            }).then(r => r.json()).then(data => {
                if (data.ok) {
                    [[evt.from, -1], [evt.to, 1]].forEach(([c, d]) => {
                        c.dataset.loaded = parseInt(c.dataset.loaded) + d;
                        c.dataset.total  = parseInt(c.dataset.total) + d;
                        updateCount(c);
                    });
                } else {
                    alert('Failed to update status.');
                    location.reload();
                }
            }).catch(() => location.reload());
        }
    });

    // if the first page doesn't fill the column, there is nothing to scroll: load more now
    if (col.scrollHeight <= col.clientHeight) loadMore(col);
});
</script>
<!-- <script>
document.querySelectorAll('.kanban-cards').forEach(col => {
    new Sortable(col, {
        group: 'leads-kanban',
        animation: 150,
        onEnd: function (evt) {
            if (evt.from === evt.to) return;
            const leadId = evt.item.dataset.leadId;
            const newStatusId = evt.to.dataset.statusId;
            const newStatusName = evt.to.dataset.statusName;

            fetch(`/leads/${leadId}/status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                },
                body: JSON.stringify({ lead_status_id: newStatusId, note: 'Moved on Kanban Board' })
            }).then(r => r.json()).then(data => {
                if (data.ok) {
                    const fromId = evt.from.dataset.statusId;
                    document.getElementById('col-count-' + fromId).textContent = evt.from.children.length;
                    document.getElementById('col-count-' + newStatusId).textContent = evt.to.children.length;
                } else {
                    alert('Failed to update status.');
                    location.reload();
                }
            }).catch(() => location.reload());
        }
    });
});
</script> -->
@else
<script>
const selectAll = document.getElementById('selectAll');
const checks = document.querySelectorAll('.lead-check');
const bulkBar = document.getElementById('bulkBar');
const selectedCount = document.getElementById('selectedCount');
const actionSelect = document.getElementById('bulkActionSelect');

function refreshBulk() {
    const cnt = document.querySelectorAll('.lead-check:checked').length;
    if (selectedCount) selectedCount.textContent = cnt;
    if (bulkBar) bulkBar.style.display = cnt > 0 ? 'block' : 'none';
}

if (selectAll) {
    selectAll.addEventListener('change', () => {
        checks.forEach(c => c.checked = selectAll.checked);
        refreshBulk();
    });
}
checks.forEach(c => c.addEventListener('change', refreshBulk));

if (actionSelect) {
    actionSelect.addEventListener('change', () => {
        document.getElementById('bulkAgent').classList.toggle('d-none', actionSelect.value !== 'assign_agent');
        document.getElementById('bulkStatus').classList.toggle('d-none', actionSelect.value !== 'change_status');
        document.getElementById('bulkTag').classList.toggle('d-none', actionSelect.value !== 'add_tag');
    });
}
</script>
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
<script>
(function () {
    const modal = document.getElementById('leadAssignModal');
    if (!modal) return;
    const form = document.getElementById('leadAssignForm');
    const manager = document.getElementById('leadAssignManager');
    const agent = document.getElementById('leadAssignAgent');
    const AGENTS_URL = "{{ route('ajax.manager-agents', '__ID__') }}";

    // Manager is a hidden input for a logged-in manager, so only a <select> gets search.
    function makeSearchable(el, options = {}) {
        if (el.tomselect) el.tomselect.destroy();
        return new TomSelect(el, { maxOptions: null, plugins: ['dropdown_input'], ...options });
    }

    const managerTs = manager.tagName === 'SELECT' ? makeSearchable(manager) : null;
    const agentTs = makeSearchable(agent, { allowEmptyOption: true });

    function setAgents(list) {
        agentTs.clear(true);
        agentTs.clearOptions();
        agentTs.addOption({ value: '', text: 'Unassigned' });
        agentTs.addOptions(list.map(a => ({ value: String(a.id), text: `${a.name} (${a.user_code})` })));
        agentTs.refreshOptions(false);
        agentTs.setValue('', true);
    }

    function loadAgents() {
        const id = manager.value;
        setAgents([]);
        if (!id) return;
        fetch(AGENTS_URL.replace('__ID__', id), { headers: { 'Accept': 'application/json' } })
            .then(r => r.ok ? r.json() : Promise.reject(r.status))
            .then(list => { if (manager.value === id) setAgents(list); })
            .catch(() => alert('Could not load agents. Please try again.'));
    }

    modal.addEventListener('show.bs.modal', e => {
        const btn = e.relatedTarget;
        form.reset();
        form.action = btn.dataset.action;
        document.getElementById('leadAssignName').textContent = btn.dataset.name;
        if (managerTs) {
            managerTs.clear(true);
            managerTs.setValue(btn.dataset.manager || '', true);
        }
        loadAgents();
    });
    manager.addEventListener('change', loadAgents);
})();
</script>
@endif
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
