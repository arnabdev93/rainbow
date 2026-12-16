@extends('layouts.app')

@section('title', 'General, Sources & Projects')
@section('pretitle', 'Admin Configuration')

@section('content')
<div class="row row-cards">
    <!-- General & Auto-Assign Rules -->
    <div class="col-lg-12">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">General CRM & Auto-Assignment Settings</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('settings.general.update') }}" class="row g-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label small required">Company / Brand Name</label>
                        <input type="text" name="company_name" value="{{ $settings['company_name'] }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small required">Duplicate Phone Rule</label>
                        <select name="duplicate_phone_rule" class="form-select form-select-sm">
                            <option value="flag" {{ $settings['duplicate_phone_rule'] === 'flag' ? 'selected' : '' }}>Import & Flag as Duplicate</option>
                            <option value="skip" {{ $settings['duplicate_phone_rule'] === 'skip' ? 'selected' : '' }}>Block / Skip Duplicate</option>
                            <option value="update" {{ $settings['duplicate_phone_rule'] === 'update' ? 'selected' : '' }}>Update Existing Lead</option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <label class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="manager_team_only" value="1" {{ $settings['manager_team_only'] ? 'checked' : '' }}>
                            <span class="form-check-label small">Managers see only their own team's leads</span>
                        </label>
                    </div>

                    <div class="col-12">
                        <label class="form-label small">Round-Robin Auto-Assign Agent Pool (skips blocked agents automatically)</label>
                        <div class="d-flex flex-wrap gap-3">
                            @foreach($activeAgents as $a)
                                <label class="form-check">
                                    <input type="checkbox" name="round_robin_agent_ids[]" value="{{ $a->id }}" class="form-check-input"
                                        {{ in_array($a->id, $settings['round_robin_agent_ids'], true) ? 'checked' : '' }}>
                                    <span class="form-check-label small">{{ $a->name }} ({{ $a->manager?->name ?? 'No Mgr' }})</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary btn-sm">Save General Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Lead Sources -->
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Lead Sources & Per-Source Round Robin</h3></div>
            <div class="card-body pb-2">
                <form method="POST" action="{{ route('settings.sources.store') }}" class="d-flex gap-2 mb-3">
                    @csrf
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="New source name..." required>
                    <button type="submit" class="btn btn-sm btn-primary">Add</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-vcenter card-table">
                    <thead><tr><th>Source</th><th class="text-center">Leads</th><th class="text-center">Round Robin</th><th class="text-end">Active</th></tr></thead>
                    <tbody>
                        @foreach($sources as $src)
                            <tr>
                                <td class="fw-medium">{{ $src->name }}</td>
                                <td class="text-center">{{ $src->leads_count }}</td>
                                <td class="text-center">
                                    <form method="POST" action="{{ route('settings.sources.toggle', $src) }}">
                                        @csrf
                                        <input type="hidden" name="field" value="auto_assign">
                                        <button type="submit" class="btn btn-sm {{ $src->auto_assign_enabled ? 'btn-success' : 'btn-outline-secondary' }}">
                                            {{ $src->auto_assign_enabled ? 'ON' : 'OFF' }}
                                        </button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('settings.sources.toggle', $src) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $src->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                            {{ $src->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    {{--
    <!-- Projects -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Property Projects</h3></div>
            <div class="card-body pb-2">
                <form method="POST" action="{{ route('settings.projects.store') }}" class="row g-2 mb-3">
                    @csrf
                    <div class="col-5"><input type="text" name="name" class="form-control form-control-sm" placeholder="Project name..." required></div>
                    <div class="col-5"><input type="text" name="location" class="form-control form-control-sm" placeholder="Location..."></div>
                    <div class="col-2"><button type="submit" class="btn btn-sm btn-primary w-100">Add</button></div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-vcenter card-table">
                    <thead><tr><th>Project</th><th>Location</th><th class="text-center">Leads</th><th class="text-end">State</th></tr></thead>
                    <tbody>
                        @foreach($projects as $p)
                            <tr>
                                <td class="fw-medium">{{ $p->name }}</td>
                                <td class="small text-secondary">{{ $p->location ?? '—' }}</td>
                                <td class="text-center">{{ $p->leads_count }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('settings.projects.toggle', $p) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $p->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                            {{ $p->is_active ? 'Disable' : 'Enable' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    --}}
</div>
@endsection
