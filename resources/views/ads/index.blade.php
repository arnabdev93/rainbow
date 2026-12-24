@extends('layouts.app')

@section('title', 'Ads')
@section('pretitle', 'Meta Ads')

@section('actions')
@if($canManage)
<div class="btn-list">
    <form method="POST" action="{{ route('ads.sync') }}" class="d-inline">
        @csrf
        <button type="submit" class="btn btn-outline-primary" {{ $metaConnected ? '' : 'disabled' }}
                title="{{ $metaConnected ? 'Pull ads from your Meta Ad Account' : 'Connect Meta first (Meta Ads & CAPI)' }}">
            <i class="ti ti-refresh me-1"></i> Sync from Meta
        </button>
    </form>
    {{--
    <a href="{{ route('ads.create') }}" class="btn btn-primary">
        <i class="ti ti-plus me-1"></i> Add Ad
    </a>
    --}}
</div>
@endif
@endsection

@push('styles')
<style type="text/css">
    :root {
        --litepicker-is-start-color-bg: #B78E2D;
        --litepicker-is-end-color-bg: #B78E2D;
        --litepicker-is-in-range-color: rgba(183, 142, 45, .18);
        --litepicker-day-color-hover: #B78E2D;
        --litepicker-is-today-color: #9A7420;
        --litepicker-button-prev-month-color-hover: #B78E2D;
        --litepicker-button-next-month-color-hover: #B78E2D;
    }
    .litepicker .container__predefined-ranges button:hover { background: #FBF6EA; color: #9A7420; }
    .litepicker .month-item-header select:focus { outline: none; border-color: #B78E2D; }
</style>
@endpush

@section('content')
<div class="row row-cards mb-3">
    <div class="col-sm-4">
        <div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">Total ads</div>
            <div class="h2 mb-0">{{ $totalCount }}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card card-sm"><div class="card-body">
            <div class="text-secondary small">{{ $isAdmin ? 'Without a manager' : 'Without an agent' }}</div>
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
{{--
@if($canManage)
<div class="alert alert-info py-2 small">
    <i class="ti ti-info-circle me-1"></i>
    Routing priority for new Meta leads: <strong>Ad</strong> &rarr; <strong>Ad Set</strong> &rarr; lead form default. An ad with a manager (and optionally an agent)
    sends its leads there; an ad without a manager falls back to its Ad Set. Ads that are not known yet are created automatically
    when their first lead arrives (with no manager).
</div>
@endif
--}}
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('ads.index') }}" class="row g-2 align-items-end">
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Ad, campaign or Meta ID...">
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Campaign</label>
                <select name="campaign" id="filterCampaign" class="js-select">
                    <option value="">All Campaigns</option>
                    @foreach($campaignGroups as $group => $names)
                        <optgroup label="{{ $group }} ({{ count($names) }})">
                            @foreach($names as $c)
                                <option value="{{ $c }}" {{ request('campaign') === $c ? 'selected' : '' }}>{{ $c }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Ad Set</label>
                <select name="ad_set_id" id="filterAdSet" class="js-select">
                    <option value="">All Ad Sets</option>
                    @foreach($adSets as $as)
                        <option value="{{ $as->id }}" data-campaigns="{{ $as->campaigns->toJson() }}" {{ (string) request('ad_set_id') === (string) $as->id ? 'selected' : '' }}>{{ $as->name }}</option>
                    @endforeach
                </select>
            </div>
            @if($isAdmin)
                <div class="col-lg-3 col-md-6">
                    <label class="form-label small mb-1">Manager</label>
                    <select name="manager_id" id="filterManager" class="js-select">
                        <option value="">All Managers</option>
                        <!-- <option value="none" {{ request('manager_id') === 'none' ? 'selected' : '' }}>— No manager —</option> -->
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ (string) request('manager_id') === (string) $m->id ? 'selected' : '' }}>{{ $m->name }} ({{ $m->user_code }})</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if(! $isAgent)
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Agent</label>
                <select name="agent_id" id="filterAgent" class="js-select">
                    <option value="">All Agents</option>
                    @foreach($agents as $ag)
                        <option value="{{ $ag->id }}" data-manager="{{ $ag->manager_id }}" {{ (string) request('agent_id') === (string) $ag->id ? 'selected' : '' }}>{{ $ag->name }} ({{ $ag->user_code }})</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Source</label>
                <select name="source" class="form-select form-select-sm">
                    <option value="">All Sources</option>
                    @foreach(['meta' => 'Meta Sync', 'manual' => 'Manual', 'auto' => 'Auto (from leads)'] as $k => $label)
                        <option value="{{ $k }}" {{ request('source') === $k ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    @foreach(\App\Models\Ad::STATUSES as $st)
                        <option value="{{ $st }}" {{ request('status') === $st ? 'selected' : '' }}>{{ ucfirst(strtolower($st)) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-3 col-md-6">
                <label class="form-label small mb-1">Date Range <span class="text-secondary">(ad added)</span></label>
                <div class="input-icon">
                    <span class="input-icon-addon"><i class="ti ti-calendar"></i></span>
                    <input type="text" id="dateRangeInput" class="form-control form-control-sm" placeholder="All Time" readonly autocomplete="off">
                </div>
                <input type="hidden" name="date_preset" id="datePresetInput" value="{{ $datePreset }}">
                <input type="hidden" name="date_from" id="dateFromInput" value="{{ $dateFrom }}">
                <input type="hidden" name="date_to" id="dateToInput" value="{{ $dateTo }}">
            </div>
            <div class="col-12 d-flex gap-2 justify-content-end">
                <!-- <a href="{{ route('ads.index', ['date_preset' => 'all']) }}" class="btn btn-sm btn-outline-secondary">All Time</a> -->
                
                <button type="submit" class="btn btn-sm btn-primary px-6">Filter</button>
                <a href="{{ route('ads.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>Ad</th>
                    <th>Ad Set</th>
                    <th>Campaign</th>
                    <th>{{ $isAdmin ? 'Manager' : 'Agent' }}</th>
                    <th class="text-center">Leads</th>
                    <th>Auto-assign</th>
                    <th>Status</th>
                    @if($canManage)<th class="text-end">Actions</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($ads as $a)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $a->name }}</div>
                            <div class="small text-secondary">
                                <span class="badge bg-secondary-lt">{{ $a->sourceLabel() }}</span>
                                @if($a->meta_ad_id) <span class="ms-1">ID: {{ $a->meta_ad_id }}</span> @endif
                            </div>
                        </td>
                        <td class="small">{{ $a->adSet?->name ?: '—' }}</td>
                        <td class="small">{{ $a->campaign_name ?: '—' }}</td>
                        <td>
                            @if($isAdmin)
                                @if($a->manager)
                                    <div class="fw-semibold">{{ $a->manager->name }}</div>
                                    <div class="small text-secondary">
                                        @if($a->agent) <i class="ti ti-user"></i> {{ $a->agent->name }} @else {{ $a->manager->user_code }} &middot; round robin @endif
                                    </div>
                                @else
                                    <span class="badge bg-orange-lt">Not assigned</span>
                                @endif
                            @else
                                @if($a->agent)
                                    <i class="ti ti-user"></i> {{ $a->agent->name }}
                                @else
                                    <span class="text-secondary small">Round robin</span>
                                @endif
                            @endif
                        </td>
                        <td class="text-center small">
                            <span class="badge bg-blue-lt">{{ $a->leads_count }}</span>
                            @if($a->unassigned_leads_count)
                                <div class="text-orange mt-1">{{ $a->unassigned_leads_count }} unassigned</div>
                            @endif
                        </td>
                        <td>
                            @if($canManage)
                                <form method="POST" action="{{ route('ads.toggle-auto-assign', $a) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $a->is_auto_assign_enabled ? 'btn-success' : 'btn-outline-secondary' }}"
                                            title="Click to turn {{ $a->is_auto_assign_enabled ? 'off' : 'on' }}">
                                        {{ $a->is_auto_assign_enabled ? 'ON' : 'OFF' }}
                                    </button>
                                </form>
                            @else
                                <span class="badge {{ $a->is_auto_assign_enabled ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $a->is_auto_assign_enabled ? 'ON' : 'OFF' }}</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge bg-{{ $a->statusColor() }}-lt">{{ strtoupper(str_replace('_', ' ', $a->status)) }}</span>
                            <div class="small text-secondary">
                                <span class="ms-1">Last Synced At: {{ $a->last_synced_at?->format('d M Y, H:i:s') ?? '—' }}</span>
                            </div>
                        </td>
                        @if($canManage)
                        <td class="text-end">
                            <div class="btn-list flex-nowrap justify-content-end">
                                <button type="button" class="btn btn-sm btn-outline-primary js-assign"
                                        data-bs-toggle="modal" data-bs-target="#assignModal"
                                        data-action="{{ route('ads.assign', $a) }}"
                                        data-name="{{ $a->name }}"
                                        data-manager="{{ $a->manager_id }}"
                                        data-agent="{{ $a->agent_id }}"
                                        data-unassigned="{{ $a->unassigned_leads_count }}">
                                    ASSIGN
                                </button>
                                {{--
                                    <a href="{{ route('ads.edit', $a) }}" class="btn btn-sm btn-outline-secondary">EDIT</a>
                                    <form method="POST" action="{{ route('ads.destroy', $a) }}"
                                          data-confirm="Leads already received are kept. {{ $a->isMeta() ? 'This ad will reappear on the next Meta sync.' : '' }}"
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
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-4">No ads found for these filters. Try "All Time" or reset the filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($ads->hasPages())
        <div class="card-footer">{{ $ads->links('pagination::bootstrap-5') }}</div>
    @endif
</div>

{{-- Assign manager modal --}}
@if($canManage)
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
                <div class="form-hint mt-1" id="assignHint">Every new lead from this ad goes to this manager, and to the agent above if one is chosen.</div>

                <label class="form-check mt-3">
                    <input type="checkbox" name="apply_to_existing" value="1" class="form-check-input" checked>
                    <span class="form-check-label">Also give this manager the <strong id="assignUnassigned">0</strong> existing unassigned lead(s) of this ad</span>
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>
@endif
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
const assignMgr = document.getElementById('assignManager');
if (assignMgr) assignMgr.addEventListener('change', function () { filterAgents(''); });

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
<script src="https://cdn.jsdelivr.net/npm/litepicker/dist/litepicker.js"></script>
<script src="https://cdn.jsdelivr.net/npm/litepicker/dist/plugins/ranges.js"></script>
<script>
// Ad Set filter depends on the selected campaign.
(function () {
    const campaign = document.getElementById('filterCampaign');
    const adSet = document.getElementById('filterAdSet');
    if (!campaign || !adSet) return;

    const all = @json($adSets->map(fn ($a) => ['value' => (string) $a->id, 'text' => $a->name, 'campaigns' => $a->campaigns])->values());
    const ts = adSet.tomselect;

    function refresh() {
        const c = campaign.value;
        const list = all.filter(a => c == '' || a.campaigns.includes(c));
        const keep = list.some(a => a.value == adSet.value) ? adSet.value : '';
        
        if (ts) {
            ts.clear(true);
            ts.clearOptions();
            ts.addOption({ value: '', text: 'All Ad Sets' });
            ts.addOptions(list);
            ts.refreshOptions(false);
            ts.setValue(keep, true);
        } else {
            adSet.replaceChildren(new Option('All Ad Sets', ''), ...list.map(a => new Option(a.text, a.value)));
            adSet.value = keep;
        }
    }
    campaign.addEventListener('change', refresh);
    refresh();
})();
// Agent filter depends on the selected manager (Super Admin). A manager only ever gets his own agents.
(function () {
    const mgr = document.getElementById('filterManager');
    const agent = document.getElementById('filterAgent');
    if (!mgr || !agent) return;

    const all = {{ \Illuminate\Support\Js::from($agents->map(fn ($a) => [
        'value'   => (string) $a->id,
        'text'    => $a->name . ' (' . $a->user_code . ')',
        'manager' => (string) $a->manager_id,
    ])->values()) }};
    const ts = agent.tomselect;

    function refresh() {
        const m = mgr.value;
        const list = all.filter(a => m === '' || a.manager === m);
        const keep = list.some(a => a.value === agent.value) ? agent.value : '';

        if (ts) {
            ts.clear(true);
            ts.clearOptions();
            ts.addOption({ value: '', text: 'All Agents' });
            ts.addOptions(list);
            ts.refreshOptions(false);
            ts.setValue(keep, true);
        } else {
            agent.replaceChildren(new Option('All Agents', ''), ...list.map(a => new Option(a.text, a.value)));
            agent.value = keep;
        }
    }
    mgr.addEventListener('change', refresh);
    refresh();
})();

document.addEventListener('DOMContentLoaded', function () {
    const input  = document.getElementById('dateRangeInput');
    const preset = document.getElementById('datePresetInput');
    const fromEl = document.getElementById('dateFromInput');
    const toEl   = document.getElementById('dateToInput');
    const form   = input.closest('form');

    const today = new Date();
    const daysAgo = n => { const d = new Date(); d.setDate(d.getDate() - n); return d; };
    const monthStart = new Date(today.getFullYear(), today.getMonth(), 1);
    const lastMonthStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
    const lastMonthEnd = new Date(today.getFullYear(), today.getMonth(), 0);

    const presetDates = { today: [today, today], '7days': [daysAgo(6), today], '30days': [daysAgo(29), today] };
    let startDate = null, endDate = null;
    if (fromEl.value && toEl.value) {
        startDate = new Date(fromEl.value + 'T00:00:00');
        endDate   = new Date(toEl.value + 'T00:00:00');
    } else if (presetDates[preset.value]) {
        [startDate, endDate] = presetDates[preset.value];
    }

    new Litepicker({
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

    if (!startDate) input.value = ''; // "All Time" shows the placeholder
});
</script>
@endpush
