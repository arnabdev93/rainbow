@extends('layouts.app')

@section('title', 'Dashboard')
@section('pretitle', 'Overview')

@section('actions')
<div class="btn-list">
    @if(!auth()->user()->isAgent())
        <a href="{{ route('leads.create') }}" class="btn btn-primary">
            <i class="ti ti-plus me-1"></i> Create Lead
        </a>
    @endif
    @if(auth()->user()->isSuperAdmin())
        <a href="{{ route('settings.meta') }}" class="btn btn-outline-primary">
            <i class="ti ti-brand-meta me-1"></i> Meta CAPI
        </a>
    @endif
</div>
@endsection

@section('content')
<!-- Filters -->
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" action="{{ route('dashboard') }}" class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small mb-1">Date Range</label>
                <select name="date_preset" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="all" {{ $datePreset === 'all' ? 'selected' : '' }}>All Time</option>
                    <option value="today" {{ $datePreset === 'today' ? 'selected' : '' }}>Today</option>
                    <option value="7days" {{ $datePreset === '7days' ? 'selected' : '' }}>Last 7 Days</option>
                    <option value="30days" {{ $datePreset === '30days' ? 'selected' : '' }}>Last 30 Days</option>
                </select>
            </div>

            @if(auth()->user()->isSuperAdmin())
                <div class="col-md-2">
                    <label class="form-label small mb-1">Manager</label>
                    <select name="manager_id" class="form-select form-select-sm" onchange="this.form.submit()">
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
                    <select name="agent_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Agents</option>
                        @foreach($agents as $a)
                            <option value="{{ $a->id }}" {{ request('agent_id') == $a->id ? 'selected' : '' }}>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="col-md-2">
                <label class="form-label small mb-1">Lead Source</label>
                <select name="lead_source_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Sources</option>
                    @foreach($sources as $s)
                        <option value="{{ $s->id }}" {{ request('lead_source_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small mb-1">Project</label>
                <select name="project_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Projects</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" {{ request('project_id') == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100">Apply</button>
                <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- 5 Clickable Analytics Cards (DASH-FR-1 & DASH-FR-2) -->
<div class="row row-deck row-cards mb-3">
    @php
        $cards = [
            ['key' => 'new_leads', 'label' => 'New Leads', 'icon' => 'ti-sparkles', 'color' => 'bg-blue'],
            ['key' => 'contacted', 'label' => 'Contacted', 'icon' => 'ti-phone-call', 'color' => 'bg-azure'],
            ['key' => 'follow_up', 'label' => 'Follow-up', 'icon' => 'ti-calendar-time', 'color' => 'bg-yellow'],
            ['key' => 'site_visit', 'label' => 'Site Visit', 'icon' => 'ti-building-estate', 'color' => 'bg-teal'],
            ['key' => 'booked', 'label' => 'Booked', 'icon' => 'ti-trophy', 'color' => 'bg-green'],
        ];
    @endphp
    @foreach($cards as $c)
        <div class="col-sm-6 col-lg">
            <a href="{{ route('leads.index', ['card' => $c['key']]) }}" class="card clickable-card">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <span class="avatar {{ $c['color'] }} text-white me-3"><i class="ti {{ $c['icon'] }}"></i></span>
                        <div>
                            <div class="text-secondary small text-uppercase fw-semibold">{{ $c['label'] }}</div>
                            <div class="h1 mb-0">{{ $cardCounts[$c['key']] ?? 0 }}</div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<!-- Secondary KPI Strip (DASH-FR-12) -->
<div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Calls Logged</div>
                <div class="h2 mb-0">{{ $callsTodayCount }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Leads Contacted %</div>
                <div class="h2 mb-0">{{ $leadsContactedPct }}%</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Avg 1st Response</div>
                <div class="h2 mb-0">{{ $avgFirstResponseMins !== null ? $avgFirstResponseMins . 'm' : '—' }}</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <div class="card card-sm">
            <div class="card-body">
                <div class="text-secondary small">Follow-ups Done</div>
                <div class="h2 mb-0">{{ $followUpsDonePct }}%</div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="{{ route('follow-ups.index', ['filter' => 'overdue']) }}" class="card card-sm clickable-card">
            <div class="card-body">
                <div class="text-secondary small">Due / Overdue</div>
                <div class="h2 mb-0">
                    <span>{{ $dueTodayFollowUps }}</span>
                    <span class="text-danger fs-4">/ {{ $overdueFollowUps }}</span>
                </div>
            </div>
        </a>
    </div>
    <div class="col-sm-6 col-lg-2">
        <a href="{{ route('leads.index', ['unassigned' => 1]) }}" class="card card-sm clickable-card">
            <div class="card-body">
                <div class="text-secondary small">Unassigned Leads</div>
                <div class="h2 mb-0 {{ $unassignedCount > 0 ? 'text-warning' : '' }}">{{ $unassignedCount }}</div>
            </div>
        </a>
    </div>
</div>

<div class="row row-cards mb-3">
    <!-- Lead Funnel (DASH-FR-13) -->
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Lead Conversion Funnel</h3>
                <div class="card-actions text-secondary small">Total: {{ $totalLeads }} leads</div>
            </div>
            <div class="card-body">
                @forelse($funnel as $step)
                    <div class="mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="fw-medium">{{ $step['name'] }}</span>
                            <span class="text-secondary small">{{ $step['count'] }} ({{ $step['percent'] }}%)</span>
                        </div>
                        <div class="progress progress-sm">
                            <div class="progress-bar" style="width: {{ max(2, $step['percent']) }}%; background-color: {{ $step['color'] }}"></div>
                        </div>
                    </div>
                @empty
                    <div class="text-secondary text-center py-4">No active pipeline statuses found.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Call Outcome Split (DASH-FR-16) & Recent Meta CAPI -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Call Outcome Split</h3>
            </div>
            <div class="card-body">
                <div class="row text-center g-2">
                    <div class="col-6">
                        <div class="p-2 rounded bg-green-lt">
                            <div class="h2 mb-0 text-green">{{ $callOutcomeSplit['connected'] }}</div>
                            <div class="small">Connected</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-yellow-lt">
                            <div class="h2 mb-0 text-yellow">{{ $callOutcomeSplit['not_answered'] }}</div>
                            <div class="small">Not Answered</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-orange-lt">
                            <div class="h2 mb-0 text-orange">{{ $callOutcomeSplit['busy'] }}</div>
                            <div class="small">Busy</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 rounded bg-red-lt">
                            <div class="h2 mb-0 text-red">{{ $callOutcomeSplit['wrong_number'] }}</div>
                            <div class="small">Wrong Number</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()->isSuperAdmin())
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-brand-meta text-primary me-1"></i> Recent Meta CAPI Feedback</h3>
                    <div class="card-actions"><a href="{{ route('settings.meta') }}" class="small">View all</a></div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse($recentCapiEvents as $ev)
                        <div class="list-group-item py-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="fw-semibold">{{ $ev->event_name }}</span>
                                    <span class="text-secondary small">· {{ $ev->lead?->lead_code }}</span>
                                </div>
                                <span class="badge bg-{{ $ev->delivery_status === 'sent' ? 'green' : ($ev->delivery_status === 'simulated' ? 'azure' : 'red') }}-lt">
                                    {{ strtoupper($ev->delivery_status) }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary small text-center py-3">No CAPI events sent yet.</div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Agent Productivity Leaderboard (DASH-FR-8/9/15) -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">Agent Productivity Leaderboard</h3>
        <div class="card-actions text-secondary small">Ranked by Booked Leads, then Calls</div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Agent</th>
                    <th>Manager</th>
                    <th class="text-center">Total Calls</th>
                    <th class="text-center">Connected</th>
                    <th class="text-center">Not Connected</th>
                    <th class="text-center">Leads Contacted</th>
                    <th class="text-center">Booked Leads</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leaderboard as $idx => $row)
                    <tr>
                        <td class="text-secondary">{{ $idx + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $row['agent']->name }}</div>
                            <div class="text-secondary small">{{ $row['agent']->user_code }}</div>
                        </td>
                        <td>{{ $row['agent']->manager?->name ?? '—' }}</td>
                        <td class="text-center fw-semibold">{{ $row['total_calls'] }}</td>
                        <td class="text-center text-green">{{ $row['connected_calls'] }}</td>
                        <td class="text-center text-secondary">{{ $row['not_connected_calls'] }}</td>
                        <td class="text-center">{{ $row['leads_contacted'] }}</td>
                        <td class="text-center">
                            <span class="badge bg-green-lt fs-6">{{ $row['booked_leads'] }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-secondary py-4">No agent activity data for the selected filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
