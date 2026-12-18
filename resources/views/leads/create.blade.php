@extends('layouts.app')

@section('title', 'Create New Lead')
@section('pretitle', 'Lead Management')

@section('actions')
<a href="{{ route('leads.index') }}" class="btn btn-outline-secondary">
    <i class="ti ti-arrow-left me-1"></i> Back to Leads
</a>
@endsection

@section('content')
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('leads.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required">Client Name</label>
                    <input type="text" name="client_name" value="{{ old('client_name') }}" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Phone Number</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" class="form-control" placeholder="+971501234567" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control">
                </div>

                <div class="col-md-4">
                    <label class="form-label required">Lead Source</label>
                    <select name="lead_source_id" class="form-select" required>
                        <option value="">Select Source...</option>
                        @foreach($sources as $s)
                            <option value="{{ $s->id }}" {{ old('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Budget (AED)</label>
                    <input type="number" step="0.01" name="budget" value="{{ old('budget') }}" class="form-control" placeholder="e.g. 2500000">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Or Budget Range Text</label>
                    <input type="text" name="budget_text" value="{{ old('budget_text') }}" class="form-control" placeholder="e.g. 2M - 3M AED">
                </div>

                <div class="col-md-4">
                    <label class="form-label required">Preferred Location</label>
                    <input type="text" name="preferred_location" value="{{ old('preferred_location') }}" class="form-control" placeholder="e.g. Dubai Marina" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Property Type</label>
                    <select name="property_type" class="form-select" required>
                        <option value="">Select Property Type...</option>
                        @foreach(\App\Models\Lead::PROPERTY_TYPES as $type)
                            <option value="{{ $type }}" {{ old('property_type') === $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <!--<div class="col-md-4">-->
                <!--    <label class="form-label">Project</label>-->
                <!--    <select name="project_id" class="form-select">-->
                <!--        <option value="">Optional Project...</option>-->
                <!--        @foreach($projects as $p)-->
                <!--            <option value="{{ $p->id }}" {{ old('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>-->
                <!--        @endforeach-->
                <!--    </select>-->
                <!--</div>-->

                <div class="col-md-4">
                    <label class="form-label">Assign Manager</label>
                    <select name="manager_id" id="managerSelect" class="form-select" {{ auth()->user()->isManager() ? 'readonly' : '' }}>
                        @if(auth()->user()->isSuperAdmin())
                            <option value="">Select Manager...</option>
                        @endif
                        @foreach($managers as $m)
                            <option value="{{ $m->id }}" {{ (old('manager_id') ?? (auth()->user()->isManager() ? auth()->id() : '')) == $m->id ? 'selected' : '' }}>
                                {{ $m->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Assign Agent</label>
                    <select name="agent_id" id="agentSelect" class="form-select">
                        <option value="">Unassigned (or Auto-Assign)</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}" data-manager="{{ $a->manager_id }}" {{ old('agent_id') == $a->id ? 'selected' : '' }}>
                                {{ $a->name }} ({{ $a->user_code }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label required">Lead Status</label>
                    <select name="lead_status_id" class="form-select" required>
                        @foreach($statuses as $st)
                            <option value="{{ $st->id }}" {{ (old('lead_status_id') ?? $defaultStatus?->id) == $st->id ? 'selected' : '' }}>
                                {{ $st->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!--<div class="col-md-12">-->
                <!--    <label class="form-label">Tags (comma-separated)</label>-->
                <!--    <input type="text" name="tags" value="{{ old('tags') }}" class="form-control" placeholder="Hot Lead, Cash Buyer, Investor">-->
                <!--</div>-->
            </div>

            <div class="mt-4 d-flex justify-content-end gap-2">
                <a href="{{ route('leads.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="ti ti-check me-1"></i> Create New Lead
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
const managerSel = document.getElementById('managerSelect');
const agentSel = document.getElementById('agentSelect');
if (managerSel && agentSel) {
    function filterAgents() {
        const mid = managerSel.value;
        Array.from(agentSel.options).forEach(opt => {
            if (!opt.value) return;
            opt.hidden = mid !== '' && opt.dataset.manager !== mid;
            if (opt.hidden && opt.selected) agentSel.value = '';
        });
    }
    managerSel.addEventListener('change', filterAgents);
    filterAgents();
}
</script>
@endpush
