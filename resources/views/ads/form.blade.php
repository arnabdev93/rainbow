@extends('layouts.app')

@section('title', $ad->exists ? 'Edit Ad' : 'Add Ad')
@section('pretitle', 'Ads')

@section('actions')
<a href="{{ route('ads.index') }}" class="btn btn-outline-secondary">Back</a>
@endsection

@section('content')
@php($locked = $ad->exists && $ad->isMeta())
<div class="card">
    <div class="card-body">
        @if($locked)
            <div class="alert alert-info py-2 small">
                <i class="ti ti-lock me-1"></i> This ad is synced from Meta, so its name, ID, campaign and status are read-only.
                You can still change the manager, project, notes and auto-assign.
            </div>
        @endif

        <form method="POST" action="{{ $ad->exists ? route('ads.update', $ad) : route('ads.store') }}">
            @csrf
            @if($ad->exists) @method('PUT') @endif

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label required">Ad Name</label>
                    <input type="text" name="name" value="{{ old('name', $ad->name) }}" class="form-control" maxlength="200" {{ $locked ? 'readonly' : 'required' }}>
                    <div class="form-hint">Must match the ad name in Facebook Ads Manager exactly if you do not enter the Meta ID below.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Meta Ad ID <span class="text-secondary">(recommended)</span></label>
                    <input type="text" name="meta_ad_id" value="{{ old('meta_ad_id', $ad->meta_ad_id) }}" class="form-control" maxlength="100" placeholder="e.g. 120210000000000000" {{ $locked ? 'readonly' : '' }}>
                    <div class="form-hint">Matching by ID is exact and survives renames in Ads Manager.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Campaign Name</label>
                    <input type="text" name="campaign_name" value="{{ old('campaign_name', $ad->campaign_name) }}" class="form-control" maxlength="200" {{ $locked ? 'readonly' : '' }}>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Ad Set</label>
                    <select name="ad_set_id" class="form-select" {{ $locked ? 'disabled' : '' }}>
                        <option value="">— None —</option>
                        @foreach($adSets as $as)
                            <option value="{{ $as->id }}" {{ (string) old('ad_set_id', $ad->ad_set_id) === (string) $as->id ? 'selected' : '' }}>{{ $as->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-hint">The ad set this ad belongs to. If the ad has no manager, its ad set's manager is used.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select" {{ $locked ? 'disabled' : '' }}>
                        @foreach(\App\Models\Ad::STATUSES as $s)
                            <option value="{{ $s }}" {{ old('status', $ad->status) === $s ? 'selected' : '' }}>{{ ucfirst(strtolower($s)) }}</option>
                        @endforeach
                        @if($locked && ! in_array($ad->status, \App\Models\Ad::STATUSES, true))
                            <option selected>{{ $ad->status }}</option>
                        @endif
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Assigned Manager</label>
                    <select name="manager_id" id="managerSelect" class="form-select">
                        <option value="">— No manager —</option>
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ (string) old('manager_id', $ad->manager_id) === (string) $m->id ? 'selected' : '' }}>{{ $m->name }} ({{ $m->user_code }})</option>
                        @endforeach
                    </select>
                    <div class="form-hint">All new leads from this ad go to this manager.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Assigned Agent <span class="text-secondary">(optional)</span></label>
                    <select name="agent_id" id="agentSelect" class="form-select" data-selected="{{ old('agent_id', $ad->agent_id) }}">
                        <option value="">— Round robin within the manager's agents —</option>
                        @foreach($agents as $ag)
                            <option value="{{ $ag->id }}" data-manager="{{ $ag->manager_id }}">{{ $ag->name }} ({{ $ag->user_code }})</option>
                        @endforeach
                    </select>
                    <div class="form-hint" id="agentHint">Pick an agent to send every lead of this ad straight to them. Only the selected manager's agents are listed.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Project <span class="text-secondary">(optional)</span></label>
                    <select name="project_id" class="form-select">
                        <option value="">— None —</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" {{ (string) old('project_id', $ad->project_id) === (string) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                    <div class="form-hint">Set on new leads from this ad (overrides the lead form's project).</div>
                </div>

                <div class="col-md-12">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_auto_assign_enabled" value="1" {{ old('is_auto_assign_enabled', $ad->is_auto_assign_enabled) ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Auto-assign new leads to this manager</span>
                    </label>
                </div>

                <div class="col-md-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" rows="3" class="form-control" maxlength="2000">{{ old('notes', $ad->notes) }}</textarea>
                </div>

                <div class="col-md-12">
                    <label class="form-check">
                        <input type="checkbox" name="apply_to_existing" value="1" class="form-check-input">
                        <span class="form-check-label">
                            Also give the manager the existing leads of this ad that have no manager or agent yet
                            @if($ad->exists) ({{ $unassignedLeads }} lead(s)) @endif
                        </span>
                    </label>
                </div>
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="{{ route('ads.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">{{ $ad->exists ? 'Save Changes' : 'Create Ad' }}</button>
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
            : 'Pick an agent to send every lead of this ad straight to them. Leave empty to round-robin within the manager\'s agents.';
    }
    mgr.addEventListener('change', function () { agent.value = ''; refresh(); });
    refresh();
})();
</script>
@endpush
