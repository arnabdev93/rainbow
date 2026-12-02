@extends('layouts.app')

@section('title', 'Lead Status Management')
@section('pretitle', 'Admin Configuration')

@section('content')
<div class="row row-cards">
    <!-- Status List with Drag-and-Drop Reordering (CFG-FR-7 to CFG-FR-19) -->
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Pipeline Statuses (Drag rows to reorder)</h3>
                <span class="small text-secondary ms-auto">Order controls dropdowns, Kanban columns & funnel</span>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th class="w-1"></th>
                            <th>Status</th>
                            <th>Type</th>
                            <th>Dashboard Card</th>
                            <th>Meta CAPI Event</th>
                            <th class="text-center">Leads</th>
                            <th>State</th>
                            {{-- <th class="text-end">Actions</th> --}}
                        </tr>
                    </thead>
                    <tbody id="statusSortable">
                        @foreach($statuses as $st)
                            <tr data-id="{{ $st->id }}">
                                <td class="text-secondary" style="cursor: grab;"><i class="ti ti-grip-vertical"></i></td>
                                <td>
                                    <span class="status-pill" style="background-color: {{ $st->color }}">{{ $st->name }}</span>
                                    @if($st->is_default) <span class="badge bg-primary-lt ms-1">DEFAULT</span> @endif
                                    @if($st->is_system) <span class="badge bg-secondary-lt ms-1">SYSTEM</span> @endif
                                </td>
                                <td class="text-uppercase small">{{ $st->type }}</td>
                                <td class="small">{{ $st->dashboard_card ? \App\Models\LeadStatus::DASHBOARD_CARDS[$st->dashboard_card] : '—' }}</td>
                                <td>
                                    @if($st->capi_event)
                                        <span class="badge bg-blue-lt">{{ $st->capi_event }}</span>
                                    @else
                                        <span class="text-secondary small">—</span>
                                    @endif
                                </td>
                                <td class="text-center">{{ $st->leads_count }}</td>
                                <td>
                                    <span class="badge bg-{{ $st->is_active ? 'green' : 'secondary' }}-lt">{{ $st->is_active ? 'ACTIVE' : 'INACTIVE' }}</span>
                                </td>
                                {{--
                                <td class="text-end">
                                    <div class="btn-list flex-nowrap justify-content-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                onclick="openEditStatus({{ json_encode($st) }})">EDIT</button>
                                        @if(!$st->is_system)
                                            <form method="POST" action="{{ route('settings.statuses.toggle', $st) }}"
                                                  onsubmit="return confirm('{{ $st->is_active ? 'Deactivate' : 'Activate' }} status {{ $st->name }}? ({{ $st->leads_count }} leads currently hold this status)')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm {{ $st->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                                    {{ $st->is_active ? 'OFF' : 'ON' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                                --}}
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Create / Edit Status Form -->
    {{--
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title" id="statusFormTitle">Create New Status</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('settings.statuses.store') }}" id="statusForm">
                    @csrf
                    <input type="hidden" name="_method" id="statusFormMethod" value="POST">

                    <div class="mb-2">
                        <label class="form-label small required">Status Name</label>
                        <input type="text" name="name" id="stName" class="form-control form-control-sm" required minlength="2" maxlength="50">
                    </div>

                    <div class="mb-2">
                        <label class="form-label small required">Status Type</label>
                        <select name="type" id="stType" class="form-select form-select-sm" required>
                            <option value="open">Open</option>
                            <option value="won">Won</option>
                            <option value="lost">Lost</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small required">Badge Colour</label>
                        <select name="color" id="stColor" class="form-select form-select-sm" required>
                            @foreach(\App\Models\LeadStatus::PRESET_COLORS as $hex => $label)
                                <option value="{{ $hex }}">{{ $label }} ({{ $hex }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small">Dashboard Card</label>
                        <select name="dashboard_card" id="stCard" class="form-select form-select-sm">
                            <option value="">None</option>
                            @foreach(\App\Models\LeadStatus::DASHBOARD_CARDS as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small">Meta CAPI Event</label>
                        <select name="capi_event" id="stCapi" class="form-select form-select-sm">
                            <option value="">None (Do not send to Meta)</option>
                            @foreach(\App\Models\LeadStatus::CAPI_EVENTS as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small">Description</label>
                        <input type="text" name="description" id="stDesc" class="form-control form-control-sm" maxlength="200">
                    </div>

                    <div class="mb-3">
                        <label class="form-check">
                            <input type="checkbox" name="is_default" value="1" id="stDefault" class="form-check-input">
                            <span class="form-check-label small">Set as default for new leads</span>
                        </label>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100" id="statusSubmitBtn">Create Status</button>
                        <button type="button" class="btn btn-outline-secondary d-none" id="statusCancelBtn" onclick="resetStatusForm()">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    --}}
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
new Sortable(document.getElementById('statusSortable'), {
    animation: 150,
    onEnd: function () {
        const order = Array.from(document.querySelectorAll('#statusSortable tr')).map(tr => parseInt(tr.dataset.id));
        fetch('{{ route('settings.statuses.reorder') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ order })
        });
    }
});

function openEditStatus(st) {
    document.getElementById('statusFormTitle').textContent = 'Edit Status: ' + st.name;
    // document.getElementById('statusForm').action = '/settings/statuses/' + st.id;
    document.getElementById('statusForm').action = @json(route('settings.statuses.update', ['leadStatus' => '__ID__'])).replace('__ID__', st.id);
    document.getElementById('statusFormMethod').value = 'PUT';
    document.getElementById('stName').value = st.name;
    document.getElementById('stType').value = st.type;
    document.getElementById('stColor').value = st.color;
    document.getElementById('stCard').value = st.dashboard_card || '';
    document.getElementById('stCapi').value = st.capi_event || '';
    document.getElementById('stDesc').value = st.description || '';
    document.getElementById('stDefault').checked = !!st.is_default;
    document.getElementById('statusSubmitBtn').textContent = 'Save Changes';
    document.getElementById('statusCancelBtn').classList.remove('d-none');
}

function resetStatusForm() {
    document.getElementById('statusFormTitle').textContent = 'Create New Status';
    document.getElementById('statusForm').action = '{{ route('settings.statuses.store') }}';
    document.getElementById('statusFormMethod').value = 'POST';
    document.getElementById('statusForm').reset();
    document.getElementById('statusSubmitBtn').textContent = 'Create Status';
    document.getElementById('statusCancelBtn').classList.add('d-none');
}
</script>
@endpush
