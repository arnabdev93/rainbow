@extends('layouts.app')

@section('title', $lead->client_name . ' (' . $lead->lead_code . ')')
@section('pretitle', 'Lead Details')

@section('actions')
<div class="btn-list">
    <!-- <a href="tel:{{ $lead->phone }}" class="btn btn-success">
        <i class="ti ti-phone-call me-1"></i> Tap to Call
    </a> -->
    @if($lead->client)
        <a href="{{ route('clients.show', $lead->client) }}" class="btn btn-outline-primary">
            <i class="ti ti-briefcase me-1"></i> View Client ({{ $lead->client->client_code }})
        </a>
    @else
        {{-- <form method="POST" action="{{ route('leads.convert', $lead) }}" onsubmit="return confirm('Convert this lead to a Client profile?')"> --}}
        <form method="POST" action="{{ route('leads.convert', $lead) }}"
              data-confirm="This lead will be converted into a Client profile."
              data-confirm-title="Convert to Client profile?"
              data-confirm-ok="Yes, Convert">
            @csrf
            <!-- <button type="submit" class="btn btn-outline-primary">
                <i class="ti ti-user-check me-1"></i> Convert to Client
            </button> -->
        </form>
    @endif
    <!-- <a href="{{ route('leads.index') }}" class="btn btn-outline-secondary">
        <i class="ti ti-arrow-left me-1"></i> Back
    </a> -->
    <a href="{{ session('leads.index_url', route('leads.index')) }}" class="btn btn-outline-secondary">
        <i class="ti ti-arrow-left me-1"></i> Back
    </a>
</div>
@endsection
@push('styles')
<style type="text/css">
    .min-w-0 { min-width: 0; }
    .timeline-item { overflow-wrap: anywhere; }
    .log-chips { display: flex; flex-wrap: wrap; gap: .25rem; }
    .log-chip {
        background: #FBF6EA; color: #5c4a1a;
        border: 1px solid #E5D29F; border-radius: 4px;
        padding: .05rem .4rem; font-size: .75rem;
    }
    /* Interest for pairs  */
    .interest-list { max-height: 380px; overflow-y: auto; }
    .if-pair { display: flex; gap: .5rem; align-items: baseline; }
    .if-label { color: #6c7a91; flex: 0 0 4.2rem; }
    .if-value { font-weight: 500; min-width: 0; overflow-wrap: anywhere; }

    /* For Collapsible - START*/
        [data-collapse] > .card-header { cursor: pointer; user-select: none; }
        .collapse-icon { transition: transform .2s; }
        .is-collapsed .collapse-icon { transform: rotate(-90deg); }
        .is-collapsed > :not(.card-header) { display: none !important; }
    /* For Collapsible - END*/
</style>
@endpush
@section('content')
<div class="row row-cards">
    <!-- Left Column: Lead Info, Status, Assignment, Meta Details -->
    <div class="col-lg-5">
        <!-- Lead Information -->
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Lead Information</h3>
                <div class="card-actions">
                    <span class="status-pill" style="background-color: {{ $lead->status?->color ?? '#626976' }}">
                        {{ $lead->status?->name }}
                    </span>
                </div>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary">Lead ID</dt>
                    <dd class="col-7 fw-semibold">{{ $lead->lead_code }}</dd>

                    <dt class="col-5 text-secondary">Phone</dt>
                    <dd class="col-7"><a href="tel:{{ $lead->phone }}">{{ $lead->phone }}</a></dd>

                    <dt class="col-5 text-secondary">Email</dt>
                    <dd class="col-7">{{ $lead->email ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Source</dt>
                    <dd class="col-7">
                        @if($lead->isFromMeta())
                            <span class="badge bg-blue-lt"><i class="ti ti-brand-meta me-1"></i>{{ $lead->source_name }}</span>
                        @else
                            <span class="badge bg-secondary-lt">{{ $lead->source_name }}</span>
                        @endif
                    </dd>

                    @if($lead->isMyData())
                        <dt class="col-5 text-secondary">Record Type</dt>
                        <dd class="col-7"><span class="badge bg-azure-lt">My Data</span></dd>
                    @endif
                    @if($lead->import_job_id && $lead->importJob)
                        <dt class="col-5 text-secondary">Imported From</dt>
                        <dd class="col-7 small">{{ $lead->importJob->file_name }}<div class="text-secondary">{{ $lead->importJob->created_at->format('d M Y, H:i') }}</div></dd>
                    @endif

                    <dt class="col-5 text-secondary">Budget</dt>
                    <dd class="col-7 fw-semibold">{{ $lead->formattedBudget() }}</dd>

                    <dt class="col-5 text-secondary">Preferred Location</dt>
                    <dd class="col-7">{{ $lead->preferred_location ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Property Type</dt>
                    <dd class="col-7">{{ $lead->property_type ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Project</dt>
                    <dd class="col-7">{{ $lead->project?->name ?? '—' }}</dd>

                    <dt class="col-5 text-secondary">Created</dt>
                    <dd class="col-7 small">{{ $lead->created_at->format('d M Y, H:i') }}</dd>

                    <dt class="col-5 text-secondary">Last Updated</dt>
                    <dd class="col-7 small">{{ $lead->updated_at->format('d M Y, H:i') }}</dd>
                </dl>

                <hr class="my-3">
                <form method="POST" action="{{ route('leads.tags', $lead) }}" class="d-flex gap-2">
                    @csrf
                    <input type="text" name="tags" value="{{ implode(', ', $lead->tags ?? []) }}" class="form-control form-control-sm" placeholder="Tags (comma-separated)">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Save Tags</button>
                </form>
            </div>
        </div>

        <!-- Update Lead Status (Triggers Meta CAPI automatically!) -->
        <!-- <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Update Status</h3>
                @if($lead->isFromMeta())
                    <span class="badge bg-primary-lt ms-auto">Meta CAPI Auto-Sync</span>
                @endif
            </div>
            <div class="card-body">
                {{-- <form method="POST" action="{{ route('leads.status', $lead) }}" onsubmit="return confirm('Confirm status change? This will be logged in the immutable audit trail.')"> --}}
                    <form method="POST" action="{{ route('leads.status', $lead) }}"
                      data-confirm="This change will be logged in the immutable audit trail."
                      data-confirm-title="Confirm status change?"
                      data-confirm-ok="Yes, Update">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small">New Lead Status</label>
                        <select name="lead_status_id" class="form-select" required>
                            @foreach($statuses as $st)
                                <option value="{{ $st->id }}" {{ $lead->lead_status_id == $st->id ? 'selected' : '' }}>
                                    {{ $st->name }} @if($lead->isFromMeta() && $st->capi_event) (→ Meta CAPI: {{ $st->capi_event }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Optional reason / remark...">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="ti ti-refresh me-1"></i> Update Status
                    </button>
                </form>
            </div>
        </div> -->
        <!-- Update Lead Status (Triggers Meta CAPI automatically!) -->
        <div class="card mb-3" data-collapse>
            <div class="card-header">
                <h3 class="card-title">Update Status</h3>
                @if($lead->isFromMeta())
                    <span class="badge bg-primary-lt ms-auto">Meta CAPI Auto-Sync</span>
                @endif
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('leads.status', $lead) }}"
                    data-confirm="This change will be logged in the immutable audit trail."
                    data-confirm-title="Confirm status change?"
                    data-confirm-ok="Yes, Update">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small">New Lead Status</label>
                        <select name="lead_status_id" class="form-select" required>
                            @foreach($statuses as $st)
                                <option value="{{ $st->id }}" {{ $lead->lead_status_id == $st->id ? 'selected' : '' }}>
                                    {{ $st->name }} @if($lead->isFromMeta() && $st->capi_event) (→ Meta CAPI: {{ $st->capi_event }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <input type="text" name="note" class="form-control form-control-sm" placeholder="Optional reason / remark...">
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="ti ti-refresh me-1"></i> Update Status
                    </button>
                </form>
            </div>
        </div>
        <!-- Assignment (Super Admin / Manager) -->
        <div class="card mb-3" data-collapse>
            <div class="card-header"><h3 class="card-title">Lead Assignment</h3></div>
            <div class="card-body">
                @if(auth()->user()->isAgent())
                    <div class="small text-secondary">Manager: <strong>{{ $lead->manager?->name ?? '—' }}</strong></div>
                    <div class="small text-secondary">Assigned Agent: <strong>{{ $lead->agent?->name ?? 'Unassigned' }}</strong></div>
                @else
                    {{-- <form method="POST" action="{{ route('leads.assignment', $lead) }}" onsubmit="return confirm('Confirm lead reassignment?')"> --}}
                    <form method="POST" action="{{ route('leads.assignment', $lead) }}"
                          data-confirm="The lead's assignment will be updated."
                          data-confirm-title="Confirm lead reassignment?"
                          data-confirm-ok="Yes, Reassign">
                        @csrf
                        @if(auth()->user()->isSuperAdmin())
                            <div class="mb-2">
                                <label class="form-label small">Manager</label>
                                <select name="manager_id" id="assignManager" class="form-select form-select-sm">
                                    <option value="">Unassigned</option>
                                    @foreach($managers as $m)
                                        <option value="{{ $m->id }}" {{ $lead->manager_id == $m->id ? 'selected' : '' }}>{{ $m->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="mb-2">
                            <label class="form-label small">Assigned Agent</label>
                            <select name="agent_id" id="assignAgent" class="form-select form-select-sm">
                                <option value="">Unassigned</option>
                                @foreach($agents as $a)
                                    <option value="{{ $a->id }}" {{ $lead->agent_id == $a->id ? 'selected' : '' }}>{{ $a->name }} ({{ $a->user_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="note" class="form-control form-control-sm" placeholder="Optional reassignment note...">
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-primary w-100">Save Assignment</button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Meta Ad Details & CAPI Delivery Log -->
        @if($lead->isFromMeta())
            <div class="card mb-3" data-collapse>
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-brand-meta text-primary me-1"></i> Meta Lead Ad Attribution</h3>
                </div>
                <div class="card-body small">
                    <div><strong>Meta Lead ID:</strong> <code>{{ $lead->meta_lead_id }}</code></div>
                    <div><strong>Campaign:</strong> {{ $lead->campaign_name ?? '—' }}</div>
                    <div><strong>Ad Set:</strong> {{ $lead->ad_set_name ?? '—' }}</div>
                    <div><strong>Ad:</strong> {{ $lead->ad_name ?? '—' }}</div>
                    <div><strong>Form:</strong> {{ $lead->form_name ?? '—' }}</div>

                    @if(!empty($lead->form_answers))
                        <hr class="my-2">
                        <div class="fw-semibold mb-1">Form Answers:</div>
                        @foreach($lead->form_answers as $k => $v)
                            <div><span class="text-secondary">{{ ucwords(str_replace('_', ' ', $k)) }}:</span> {{ is_array($v) ? implode(', ', $v) : $v }}</div>
                        @endforeach
                    @endif

                    @if($lead->capiEvents->isNotEmpty())
                        <hr class="my-2">
                        <div class="fw-semibold mb-1">Meta CAPI Events Sent:</div>
                        @foreach($lead->capiEvents as $ev)
                            <div class="d-flex justify-content-between align-items-center py-1">
                                <span>{{ $ev->event_name }} <span class="text-secondary">({{ $ev->sent_at?->format('d M H:i') ?? 'Pending' }})</span></span>
                                <span class="badge bg-{{ $ev->delivery_status === 'sent' ? 'green' : ($ev->delivery_status === 'simulated' ? 'azure' : 'red') }}-lt">
                                    {{ strtoupper($ev->delivery_status) }}
                                </span>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
        @endif
        @if($interestForm->isNotEmpty())
            <div class="card mb-3" data-collapse>
                <div class="card-header">
                    <h3 class="card-title">Interest Forms</h3>
                    <span class="badge bg-primary-lt ms-auto">Total: {{ $interestForm->count() }}</span>
                </div>
                <div class="list-group list-group-flush interest-list">
                    @foreach($interestForm as $form)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-lt">{{ $form->purpose }}</span>
                                    @if($loop->first)
                                        <span class="badge bg-green-lt">Latest</span>
                                    @endif
                                </div>
                                <span class="small text-secondary text-nowrap">{{ $form->created_at?->format('d M Y, H:i') }}</span>
                            </div>

                            <div class="row g-2 small">
                                <div class="col-6 if-pair">
                                    <span class="if-label">Property</span>
                                    <span class="if-value">{{ $form->property_type }}</span>
                                </div>
                                <div class="col-6 if-pair">
                                    <span class="if-label">Bedrooms</span>
                                    <span class="if-value">{{ $form->bedroom_type }}</span>
                                </div>
                                <div class="col-6 if-pair">
                                    <span class="if-label">Budget</span>
                                    <span class="if-value">{{ $form->budget }}</span>
                                </div>
                                <div class="col-6 if-pair">
                                    <span class="if-label">Timeline</span>
                                    <span class="if-value">{{ $form->timeline }}</span>
                                </div>
                            </div>

                            @if($form->agent)
                                <div class="small text-secondary mt-2">
                                    <i class="ti ti-user me-1"></i>{{ $form->agent->name }}
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
        @if($lead->documents->isNotEmpty())
            <div class="card mb-3"  data-collapse>
                <div class="card-header">
                    <h3 class="card-title">Documents</h3>
                    <span class="badge bg-primary-lt ms-auto">Total: {{ $lead->documents->count() }}</span>
                </div>
                <div class="list-group list-group-flush interest-list">
                    @foreach($lead->documents->sortByDesc('id') as $doc)
                        <div class="list-group-item">
                            @if($doc->status)
                                <div class="mb-1">
                                    <span class="status-pill" style="background-color: {{ $doc->status->color ?? '#626976' }}">
                                        {{ $doc->status->name }}
                                    </span>
                                </div>
                            @endif
                            <div class="d-flex justify-content-between align-items-center gap-2">
                                <a href="{{ route('leads.documents.download', [$lead, $doc]) }}" class="text-reset fw-semibold text-break min-w-0">
                                    <i class="ti ti-file me-1"></i>{{ $doc->original_name }}
                                </a>
                                <a href="{{ route('leads.documents.download', [$lead, $doc]) }}" class="btn btn-sm btn-outline-primary flex-shrink-0" title="Download">
                                    <i class="ti ti-download"></i>
                                </a>
                            </div>
                            <div class="small text-secondary">
                                {{ $doc->created_at?->format('d M Y, H:i') }}
                                · {{ number_format($doc->file_size / 1024, 1) }} KB
                                @if($doc->uploader)
                                    · {{ $doc->uploader->name }}
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <!-- Right Column: Quick Actions (Call, Note, Follow-Up, Site Visit) + Read-Only Timeline -->
    <div class="col-lg-7">
        <!-- Action Tabs -->
        {{--
        <div class="card mb-3">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs">
                    <li class="nav-item"><a href="#tab-call" class="nav-link active" data-bs-toggle="tab"><i class="ti ti-phone me-1"></i>Log Call</a></li>
                    <li class="nav-item"><a href="#tab-note" class="nav-link" data-bs-toggle="tab"><i class="ti ti-note me-1"></i>Add Note</a></li>
                    <li class="nav-item"><a href="#tab-followup" class="nav-link" data-bs-toggle="tab"><i class="ti ti-bell me-1"></i>Set Follow-Up</a></li>
                    <li class="nav-item"><a href="#tab-visit" class="nav-link" data-bs-toggle="tab"><i class="ti ti-building-estate me-1"></i>Site Visit</a></li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content">
                    <!-- Log Call -->
                    <div class="tab-pane active show" id="tab-call">
                        <form method="POST" action="{{ route('leads.calls.store', $lead) }}" class="row g-2">
                            @csrf
                            <div class="col-md-4">
                                <label class="form-label small required">Call Outcome</label>
                                <select name="outcome" class="form-select form-select-sm" required>
                                    @foreach(\App\Models\CallLog::OUTCOMES as $k => $lbl)
                                        <option value="{{ $k }}">{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Call Time (optional)</label>
                                <input type="datetime-local" name="call_time" class="form-control form-control-sm" value="{{ now()->format('Y-m-d\TH:i') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Duration (seconds)</label>
                                <input type="number" name="duration_seconds" class="form-control form-control-sm" placeholder="e.g. 180">
                            </div>
                            <div class="col-12">
                                <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="Call summary or client feedback..."></textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-phone-check me-1"></i> Save Call Log</button>
                            </div>
                        </form>
                    </div>

                    <!-- Add Note -->
                    <div class="tab-pane" id="tab-note">
                        <form method="POST" action="{{ route('leads.notes', $lead) }}">
                            @csrf
                            <div class="mb-2">
                                <textarea name="body" rows="3" class="form-control form-control-sm" placeholder="Write a note about this lead..." required></textarea>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-plus me-1"></i> Add Note</button>
                        </form>
                    </div>

                    <!-- Set Follow-Up -->
                    <div class="tab-pane" id="tab-followup">
                        <form method="POST" action="{{ route('leads.follow-ups.store', $lead) }}" class="row g-2">
                            @csrf
                            <div class="col-md-5">
                                <label class="form-label small required">Due Date & Time</label>
                                <input type="datetime-local" name="due_at" class="form-control form-control-sm" value="{{ now()->addDay()->format('Y-m-d\T10:00') }}" required>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small">Reminder Note</label>
                                <input type="text" name="note" class="form-control form-control-sm" placeholder="e.g. Call back with payment plan">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-bell-plus me-1"></i> Schedule Follow-Up</button>
                            </div>
                        </form>
                    </div>

                    <!-- Schedule Site Visit -->
                    <div class="tab-pane" id="tab-visit">
                        <form method="POST" action="{{ route('leads.site-visits.store', $lead) }}" class="row g-2">
                            @csrf
                            <div class="col-md-6">
                                <label class="form-label small">Project</label>
                                <select name="project_id" class="form-select form-select-sm">
                                    <option value="">Select Project...</option>
                                    @foreach($projects as $p)
                                        <option value="{{ $p->id }}" {{ $lead->project_id == $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small required">Visit Date & Time</label>
                                <input type="datetime-local" name="scheduled_at" class="form-control form-control-sm" value="{{ now()->addDays(2)->format('Y-m-d\T11:00') }}" required>
                            </div>
                            <div class="col-12">
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Site visit notes...">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-calendar-event me-1"></i> Schedule Visit (Sets SITE VISIT SCHEDULED)</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        --}}
        @if($lead->followUps->count()>0)
        <div class="card mb-3" data-collapse>
            <div class="card-header">
                <h3 class="card-title">Follow-Ups</h3>
                <div class="ms-auto d-flex gap-2">
                    @php
                        $overdue = $lead->followUps->filter->isOverdue()->count();
                    @endphp
                    <span class="badge {{ $overdue ? 'bg-red-lt' : 'bg-secondary-lt' }}">Overdue: {{ $overdue }}</span>
                    <span class="badge bg-primary-lt">Total: {{ $lead->followUps->count() }}</span>
                </div>
            </div>
            <div class="list-group list-group-flush interest-list">
                @forelse($lead->followUps as $f)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between">
                            <span class="fw-semibold">{{ $f->due_at->format('d M Y, h:i A') }}</span>
                            <span>
                                @if($f->tag)
                                    <span class="badge bg-primary-lt">{{ $f->tag }}</span>
                                @endif
                                <span class="badge bg-secondary-lt">{{ ucfirst($f->status) }}</span>
                            </span>
                        </div>
                        <div class="small text-secondary">{{ $f->note }}</div>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No follow-ups yet.</div>
                @endforelse
            </div>
        </div>
        @endif

        @if($lead->notes->count()>0)
        <!-- Lead Logs Section -->
        <div class="card mb-3" data-collapse>
            <div class="card-header">
                <h3 class="card-title">Lead Notes</h3>
                <span class="badge bg-primary-lt ms-auto">Total: {{ $lead->notes->count() }}</span>
            </div>
            <div class="list-group list-group-flush interest-list">
                @forelse($lead->notes as $note)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-2">
                            <span class="fw-semibold">{{ $note->author_name }}</span>
                            <span class="small text-secondary text-nowrap">{{ $note->created_at?->format('d M Y, H:i') }}</span>
                        </div>
                        <div class="small text-break">{{ $note->body }}</div>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No notes yet.</div>
                @endforelse
            </div>
        </div>
        @endif
        <!-- Complete Read-Only Chronological Lead Log / Audit Trail (LEAD-FR-22, LEAD-FR-23, LEAD-FR-31) -->
        <div class="card"  data-collapse>
            <div class="card-header">
                <h3 class="card-title"><i class="ti ti-history me-1"></i> Lead Activity Log & Status Trail</h3>
                <span class="badge bg-secondary-lt ms-auto">Read-Only Immutable Trail</span>
            </div>
            <div class="card-body">
                @forelse($lead->logs as $log)
                    @php
                        $decode = function ($v) {
                            if (!is_string($v) || !str_starts_with(trim($v), '{')) return null;
                            $d = json_decode($v, true);
                            return is_array($d) ? $d : null;
                        };
                        $oldArr = $decode($log->old_value);
                        $newArr = $decode($log->new_value);
                    @endphp
                    <div class="timeline-item">
                        <span class="timeline-dot" style="background: {{ str_contains($log->action_type, 'capi') ? '#0ca678' : (str_contains($log->action_type, 'status') ? '#f59f00' : '#206bc4') }}"></span>

                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div class="min-w-0 flex-grow-1">
                                <span class="fw-semibold">{{ $log->actionLabel() }}</span>
                                @if(!$oldArr && !$newArr && ($log->old_value || $log->new_value))
                                    <span class="ms-1 small">
                                        @if($log->old_value)
                                            <span class="badge bg-secondary-lt">{{ $log->old_value }}</span> →
                                        @endif
                                        @if($log->new_value)
                                            <span class="badge bg-primary-lt">{{ $log->new_value }}</span>
                                        @endif
                                    </span>
                                @endif
                            </div>
                            <span class="small text-secondary text-nowrap flex-shrink-0">{{ $log->created_at->format('d M Y, H:i:s') }}</span>
                        </div>

                        @if($newArr)
                            <div class="log-chips mt-1">
                                @foreach($newArr as $k => $v)
                                    <span class="log-chip">
                                        <span class="text-secondary">{{ ucwords(str_replace('_', ' ', $k)) }}:</span>
                                        {{ is_array($v) ? implode(', ', $v) : $v }}
                                    </span>
                                @endforeach
                            </div>
                        @endif

                        @if($log->note)
                            <div class="small text-dark mt-1">{{ $log->note }}</div>
                        @endif
                        @if($log->document_path)
                            <div class="mt-1">
                                <a href="{{ route('leads.logs.document', [$lead, $log]) }}" class="btn btn-sm btn-outline-primary">
                                    Download {{ $log->document_name }}
                                </a>
                            </div>
                        @endif
                        <div class="small text-secondary mt-1">
                            Performed by <strong>{{ $log->performed_by_name }}</strong> ({{ $log->performed_role }})
                        </div>
                    </div>
                @empty
                    <div class="text-secondary text-center py-3">No log entries recorded yet.</div>
                @endforelse
                {{--
                @forelse($lead->logs as $log)
                    <div class="timeline-item">
                        <span class="timeline-dot" style="background: {{ str_contains($log->action_type, 'capi') ? '#0ca678' : (str_contains($log->action_type, 'status') ? '#f59f00' : '#206bc4') }}"></span>
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <span class="fw-semibold">{{ $log->actionLabel() }}</span>
                                @if($log->old_value || $log->new_value)
                                    <span class="ms-1 small">
                                        @if($log->old_value)
                                            <span class="badge bg-secondary-lt">{{ $log->old_value }}</span> →
                                        @endif
                                        @if($log->new_value)
                                            <span class="badge bg-primary-lt">{{ $log->new_value }}</span>
                                        @endif
                                    </span>
                                @endif
                            </div>
                            <span class="small text-secondary">{{ $log->created_at->format('d M Y, H:i:s') }}</span>
                        </div>
                        @if($log->note)
                            <div class="small text-dark mt-1">{{ $log->note }}</div>
                        @endif
                        <div class="small text-secondary mt-1">
                            Performed by <strong>{{ $log->performed_by_name }}</strong> ({{ $log->performed_role }})
                        </div>
                    </div>
                @empty
                    <div class="text-secondary text-center py-3">No log entries recorded yet.</div>
                @endforelse
                --}}
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const assignMgr = document.getElementById('assignManager');
const assignAgt = document.getElementById('assignAgent');
if (assignMgr && assignAgt) {
    assignMgr.addEventListener('change', () => {
        const mid = assignMgr.value;
        if (!mid) return;
        fetch(`/ajax/managers/${mid}/agents`)
            .then(r => r.json())
            .then(list => {
                assignAgt.innerHTML = '<option value="">Unassigned</option>';
                list.forEach(a => {
                    const opt = document.createElement('option');
                    opt.value = a.id;
                    opt.textContent = `${a.name} (${a.user_code})`;
                    assignAgt.appendChild(opt);
                });
            });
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
document.querySelectorAll('[data-collapse]').forEach(card => {
    const header = card.querySelector(':scope > .card-header');
    const icon = document.createElement('i');
    icon.className = 'ti ti-chevron-down collapse-icon ' + (header.querySelector('.ms-auto') ? 'ms-2' : 'ms-auto');
    header.appendChild(icon);
    header.tabIndex = 0;
    header.setAttribute('role', 'button');
    header.setAttribute('aria-expanded', 'true');

    const toggle = () => header.setAttribute('aria-expanded', !card.classList.toggle('is-collapsed'));
    header.addEventListener('click', toggle);
    header.addEventListener('keydown', e => {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); }
    });
});
</script>
@endpush
