@extends('layouts.app')

@section('title', $adSet->exists ? 'Edit Ad Set' : 'Add Ad Set')
@section('pretitle', 'Ad Sets')

@section('actions')
<a href="{{ route('adsets.index') }}" class="btn btn-outline-secondary">Back</a>
@endsection

@section('content')
@php($locked = $adSet->exists && $adSet->isMeta())
<div class="card">
    <div class="card-body">
        @if($locked)
            <div class="alert alert-info py-2 small">
                <i class="ti ti-lock me-1"></i> This ad set is synced from Meta, so its name, ID, campaign and status are read-only.
                You can still change the manager, project, notes and auto-assign.
            </div>
        @endif

        <form method="POST" action="{{ $adSet->exists ? route('adsets.update', $adSet) : route('adsets.store') }}">
            @csrf
            @if($adSet->exists) @method('PUT') @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label required">Ad Set Name</label>
                    <input type="text" name="name" value="{{ old('name', $adSet->name) }}" class="form-control" maxlength="200" {{ $locked ? 'readonly' : 'required' }}>
                    <div class="form-hint">Must match the ad set name in Facebook Ads Manager exactly if you do not enter the Meta ID below.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Meta Ad Set ID <span class="text-secondary">(recommended)</span></label>
                    <input type="text" name="meta_adset_id" value="{{ old('meta_adset_id', $adSet->meta_adset_id) }}" class="form-control" maxlength="100" placeholder="e.g. 120210000000000000" {{ $locked ? 'readonly' : '' }}>
                    <div class="form-hint">Matching by ID is exact and survives renames in Ads Manager.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Campaign Name</label>
                    <input type="text" name="campaign_name" value="{{ old('campaign_name', $adSet->campaign_name) }}" class="form-control" maxlength="200" {{ $locked ? 'readonly' : '' }}>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" {{ $locked ? 'disabled' : '' }}>
                        @foreach(\App\Models\AdSet::STATUSES as $s)
                            <option value="{{ $s }}" {{ old('status', $adSet->status) === $s ? 'selected' : '' }}>{{ ucfirst(strtolower($s)) }}</option>
                        @endforeach
                        @if($locked && ! in_array($adSet->status, \App\Models\AdSet::STATUSES, true))
                            <option selected>{{ $adSet->status }}</option>
                        @endif
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Assigned Manager</label>
                    <select name="manager_id" id="managerSelect" class="form-select">
                        <option value="">— No manager —</option>
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ (string) old('manager_id', $adSet->manager_id) === (string) $m->id ? 'selected' : '' }}>{{ $m->name }} ({{ $m->user_code }})</option>
                        @endforeach
                    </select>
                    <div class="form-hint">All new leads from this ad set go to this manager.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Assigned Agent <span class="text-secondary">(optional)</span></label>
                    <select name="agent_id" id="agentSelect" class="form-select" data-selected="{{ old('agent_id', $adSet->agent_id) }}">
                        <option value="">— Round robin within the manager's agents —</option>
                        @foreach($agents as $ag)
                            <option value="{{ $ag->id }}" data-manager="{{ $ag->manager_id }}">{{ $ag->name }} ({{ $ag->user_code }})</option>
                        @endforeach
                    </select>
                    <div class="form-hint" id="agentHint">Pick an agent to send every lead of this ad set straight to them. Only the selected manager's agents are listed.</div>
                </div>
                <!--<div class="col-md-6">-->
                <!--    <label class="form-label">Project <span class="text-secondary">(optional)</span></label>-->
                <!--    <select name="project_id" class="form-select">-->
                <!--        <option value="">— None —</option>-->
                <!--        @foreach($projects as $p)-->
                <!--            <option value="{{ $p->id }}" {{ (string) old('project_id', $adSet->project_id) === (string) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>-->
                <!--        @endforeach-->
                <!--    </select>-->
                <!--    <div class="form-hint">Set on new leads from this ad set (overrides the lead form's project).</div>-->
                <!--</div>-->

                <div class="col-md-12">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_auto_assign_enabled" value="1" {{ old('is_auto_assign_enabled', $adSet->is_auto_assign_enabled) ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Auto-assign new leads to this manager</span>
                    </label>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="3" class="form-control" maxlength="2000">{{ old('notes', $adSet->notes) }}</textarea>
                </div>

                <div class="col-md-12">
                    <label class="form-check">
                        <input type="checkbox" name="apply_to_existing" value="1" class="form-check-input">
                        <span class="form-check-label">
                            Also give the manager the existing leads of this ad set that have no manager or agent yet
                            @if($adSet->exists) ({{ $unassignedLeads }} lead(s)) @endif
                        </span>
                    </label>
                </div>
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="{{ route('adsets.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $adSet->exists ? 'Save Changes' : 'Create Ad Set' }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const mgr = document.getElementById('managerSelect');
    const agent = document.getElementById('agentSelect');
    const hint = document.getElementById('agentHint');
    let selected = agent.dataset.selected || '';

    function refresh() {
        const m = mgr.value;
        let visible = 0;
        Array.from(agent.options).forEach(function (o) {
            if (!o.value) return;
            const show = m && o.dataset.manager === m;
            o.hidden = !show;
            o.disabled = !show;
            if (show) visible++;
        });
        if (agent.selectedOptions[0] && agent.selectedOptions[0].disabled) agent.value = '';
        if (selected && agent.querySelector('option[value="' + selected + '"]:not([disabled])')) agent.value = selected;
        selected = '';
        agent.disabled = !m || visible === 0;
        hint.textContent = !m ? 'Select a manager first.'
            : visible === 0 ? 'This manager has no active agents yet; leads go to the manager only.'
            : 'Pick an agent to send every lead of this ad set straight to them. Leave empty to round-robin within the manager\'s agents.';
    }
    mgr.addEventListener('change', function () { agent.value = ''; refresh(); });
    refresh();
})();
</script>
@endpush
