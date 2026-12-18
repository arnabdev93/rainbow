@extends('layouts.app')

@section('title', $client->name . ' (' . $client->client_code . ')')
@section('pretitle', 'Client Profile')

@section('actions')
<div class="btn-list">
    @if($client->lead)
        <a href="{{ route('leads.show', $client->lead) }}" class="btn btn-outline-primary">Original Lead ({{ $client->lead->lead_code }})</a>
    @endif
    <a href="{{ route('clients.index') }}" class="btn btn-outline-secondary">Back</a>
</div>
@endsection

@section('content')
<div class="row row-cards">
    <!-- Client Details & Documents -->
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">Client Information</h3></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-4 text-secondary">Code</dt><dd class="col-8 fw-semibold">{{ $client->client_code }}</dd>
                    <dt class="col-4 text-secondary">Phone</dt><dd class="col-8">{{ $client->phone }}</dd>
                    <dt class="col-4 text-secondary">Email</dt><dd class="col-8">{{ $client->email ?? '—' }}</dd>
                    <dt class="col-4 text-secondary">Agent</dt><dd class="col-8">{{ $client->agent?->name ?? '—' }}</dd>
                    <dt class="col-4 text-secondary">Manager</dt><dd class="col-8">{{ $client->manager?->name ?? '—' }}</dd>
                    <dt class="col-4 text-secondary">Requirements</dt><dd class="col-8 small">{{ $client->requirements ?? '—' }}</dd>
                </dl>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Client Documents (ID / Booking)</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('clients.documents.store', $client) }}" enctype="multipart/form-data" class="mb-3">
                    @csrf
                    <div class="input-group input-group-sm">
                        <input type="file" name="document" class="form-control" accept=".jpg,.jpeg,.png,.pdf" required>
                        <button type="submit" class="btn btn-primary">Upload</button>
                    </div>
                    <div class="form-hint">JPG, PNG or PDF · Max 10 MB</div>
                </form>

                <div class="list-group list-group-flush">
                    @forelse($client->documents as $doc)
                        <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-medium small">{{ $doc->original_name }}</div>
                                <div class="text-secondary small">{{ strtoupper($doc->file_type) }} · {{ $doc->formattedSize() }} · {{ $doc->created_at->format('d M Y') }}</div>
                            </div>
                            <a href="{{ route('clients.documents.download', $doc) }}" class="btn btn-sm btn-outline-primary">
                                <i class="ti ti-download"></i>
                            </a>
                        </div>
                    @empty
                        <div class="text-secondary small text-center py-2">No documents uploaded yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Deals -->
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">Add New Deal</h3></div>
            <div class="card-body">
                <form method="POST" action="{{ route('clients.deals.store', $client) }}" class="row g-2">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label small required">Property / Unit Title</label>
                        <input type="text" name="property_title" class="form-control form-control-sm" placeholder="e.g. Marina Tower Unit 1402" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Project</label>
                        <select name="project_id" class="form-select form-select-sm">
                            <option value="">Optional Project...</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small required">Deal Value (AED)</label>
                        <input type="number" step="0.01" name="value" class="form-control form-control-sm" placeholder="2500000" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small required">Stage</label>
                        <select name="stage" class="form-select form-select-sm" required>
                            @foreach(\App\Models\Deal::STAGES as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-sm btn-primary w-100">Create Deal</button>
                    </div>
                    <div class="col-12">
                        <div class="form-hint">Marking a deal as <strong>Booked / Closed</strong> automatically updates the linked lead to <code>PROPERTY BOOKED</code> and sends the Meta CAPI <code>Booked</code> event!</div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Client Deals</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Property / Project</th>
                            <th>Value (AED)</th>
                            <th>Stage</th>
                            <th>Update Stage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($client->deals as $deal)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $deal->property_title }}</div>
                                    <div class="small text-secondary">{{ $deal->project?->name ?? '—' }}</div>
                                </td>
                                <td class="fw-semibold">AED {{ number_format((float) $deal->value, 0) }}</td>
                                <td>
                                    <span class="badge bg-{{ $deal->stage === 'booked' ? 'green' : ($deal->stage === 'closed_lost' ? 'red' : 'blue') }}-lt">
                                        {{ $deal->stageLabel() }}
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('clients.deals.stage', $deal) }}" class="d-flex gap-1">
                                        @csrf
                                        <select name="stage" class="form-select form-select-sm w-auto">
                                            @foreach(\App\Models\Deal::STAGES as $k => $lbl)
                                                <option value="{{ $k }}" {{ $deal->stage === $k ? 'selected' : '' }}>{{ $lbl }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline-primary">Save</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-secondary py-4">No deals added yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
