@extends('layouts.app')

@section('title', 'Meta Lead Ads & Conversions API (CAPI)')
@section('pretitle', 'Admin Configuration')

@section('content')
<div class="row row-cards">
    <!-- Connection & CAPI Settings -->
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="ti ti-brand-meta text-primary me-1"></i> Meta Business Connection & CAPI</h3>
                <span class="badge bg-{{ $meta['pixel_id'] && $meta['access_token'] ? 'green' : 'yellow' }}-lt ms-auto">
                    {{ $meta['pixel_id'] && $meta['access_token'] ? 'LIVE CONFIGURED' : 'SIMULATION / READY FOR KEYS' }}
                </span>
            </div>
            <div class="card-body">
                <div class="alert alert-info small py-2">
                    <div><strong>Meta Webhook Callback URL:</strong> <code>{{ $webhookUrl }}</code></div>
                    <div><strong>Verify Token:</strong> <code>{{ $meta['verify_token'] }}</code></div>
                    @if($meta['last_lead_received_at'])
                        <div class="mt-1"><strong>Last Meta Lead Received:</strong> {{ \Illuminate\Support\Carbon::parse($meta['last_lead_received_at'])->format('d M Y, H:i:s') }}</div>
                    @endif
                    @if($meta['last_error'])
                        <div class="mt-1 text-danger"><strong>Last Error:</strong> {{ $meta['last_error'] }}</div>
                    @endif
                </div>

                <form method="POST" action="{{ route('settings.meta.update') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small">Facebook Page ID</label>
                            <input type="text" name="meta_page_id" value="{{ $meta['page_id'] }}" class="form-control form-control-sm" placeholder="e.g. 102938475612345">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Ad Account ID</label>
                            <input type="text" name="meta_ad_account_id" value="{{ $meta['ad_account_id'] }}" class="form-control form-control-sm" placeholder="e.g. act_1234567890">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Meta Pixel / Dataset ID (CAPI)</label>
                            <input type="text" name="meta_pixel_id" value="{{ $meta['pixel_id'] }}" class="form-control form-control-sm" placeholder="e.g. 987654321098765">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Webhook Verify Token</label>
                            <input type="text" name="meta_verify_token" value="{{ $meta['verify_token'] }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label small">Meta System User Access Token (Graph API + CAPI)</label>
                            <input type="password" name="meta_access_token" class="form-control form-control-sm" placeholder="{{ $meta['access_token'] ? '•••••••• (saved — leave blank to keep)' : 'Paste Meta System User Access Token...' }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Meta App Secret (for Webhook Signature)</label>
                            <input type="password" name="meta_app_secret" class="form-control form-control-sm" placeholder="{{ $meta['app_secret'] ? '•••••••• (saved)' : 'Optional App Secret' }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Test Event Code</label>
                            <input type="text" name="meta_test_event_code" value="{{ $meta['test_event_code'] }}" class="form-control form-control-sm" placeholder="TEST12345">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Graph Version</label>
                            <input type="text" name="meta_graph_version" value="{{ $meta['graph_version'] }}" class="form-control form-control-sm" required>
                        </div>

                        <div class="col-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="meta_capi_enabled" value="1" {{ $meta['capi_enabled'] ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold">Enable Automatic Meta Conversions API (CAPI) Feedback on Status Change</span>
                            </label>
                        </div>

                        <div class="col-12">
                            <hr class="my-1">
                            <div class="fw-semibold small mb-2">Meta Lead Form Field Mapping (META-FR-7)</div>
                            <div class="row g-2">
                                @foreach(['client_name' => 'Client Name', 'phone' => 'Phone', 'email' => 'Email', 'budget_text' => 'Budget', 'preferred_location' => 'Preferred Location', 'property_type' => 'Property Type'] as $crmKey => $label)
                                    <div class="col-md-4">
                                        <label class="form-label small mb-0">{{ $label }}</label>
                                        <input type="text" name="field_mapping[{{ $crmKey }}]" value="{{ $meta['field_mapping'][$crmKey] ?? '' }}" class="form-control form-control-sm">
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <button type="submit" class="btn btn-primary">
                            <i class="ti ti-device-floppy me-1"></i> Save Meta Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Simulate Incoming Meta Lead + Current Status-to-CAPI Mapping -->
    <div class="col-lg-5">
        <div class="card mb-3 border-primary">
            <div class="card-header">
                <h3 class="card-title"><i class="ti ti-bolt text-primary me-1"></i> Test Meta Lead Webhook (Live Simulator)</h3>
            </div>
            <div class="card-body">
                <p class="small text-secondary mb-2">
                    Simulate an instant Facebook/Instagram Lead Ad submission to test automatic CRM ingestion, Round-Robin assignment, Lead Log, and Meta CAPI feedback.
                </p>
                <form method="POST" action="{{ route('settings.meta.simulate') }}" class="row g-2">
                    @csrf
                    <div class="col-md-6">
                        <input type="text" name="client_name" class="form-control form-control-sm" value="Zayed Al-Nahyan" placeholder="Client Name" required>
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="phone" class="form-control form-control-sm" value="+97150{{ random_int(1000000, 9999999) }}" placeholder="Phone" required>
                    </div>
                    <div class="col-md-6">
                        <input type="email" name="email" class="form-control form-control-sm" value="zayed.buyer@example.com" placeholder="Email">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="budget" class="form-control form-control-sm" value="3500000" placeholder="Budget (AED)">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="preferred_location" class="form-control form-control-sm" value="Dubai Marina" placeholder="Preferred Location">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="property_type" class="form-control form-control-sm" value="Villa" placeholder="Property Type">
                    </div>
                    <div class="col-12">
                        <input type="text" name="campaign_name" class="form-control form-control-sm" value="TPD Q4 Meta Property Leads" placeholder="Campaign Name">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-sm btn-primary w-100">
                            <i class="ti ti-send me-1"></i> Simulate Incoming Meta Lead Ad
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Status → Meta CAPI Event Mapping</h3>
                <div class="card-actions"><a href="{{ route('settings.statuses.index') }}" class="small">Edit Mapping</a></div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-vcenter card-table">
                    <thead><tr><th>CRM Lead Status</th><th>Meta CAPI Event</th></tr></thead>
                    <tbody>
                        @foreach($statuses->whereNotNull('capi_event') as $st)
                            <tr>
                                <td><span class="status-pill" style="background: {{ $st->color }}">{{ $st->name }}</span></td>
                                <td><span class="badge bg-primary-lt">{{ $st->capi_event }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- CAPI Event Delivery Log -->
<div class="card mt-3">
    <div class="card-header">
        <h3 class="card-title">Meta CAPI Event Delivery Log</h3>
        <span class="small text-secondary ms-auto">All phone & email data is SHA-256 hashed before transmission</span>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>Lead</th>
                    <th>Meta Event</th>
                    <th>Event ID (Dedup)</th>
                    <th>Status</th>
                    <th>Attempts</th>
                    <th>Sent At</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($capiLogs as $log)
                    <tr>
                        <td>
                            @if($log->lead)
                                <a href="{{ route('leads.show', $log->lead) }}" class="fw-semibold">{{ $log->lead->lead_code }}</a>
                                <div class="small text-secondary">{{ $log->lead->client_name }}</div>
                            @else — @endif
                        </td>
                        <td><span class="badge bg-blue-lt">{{ $log->event_name }}</span></td>
                        <td><code class="small">{{ $log->event_id }}</code></td>
                        <td>
                            <span class="badge bg-{{ $log->delivery_status === 'sent' ? 'green' : ($log->delivery_status === 'simulated' ? 'azure' : 'red') }}-lt">
                                {{ strtoupper($log->delivery_status) }}
                            </span>
                        </td>
                        <td>{{ $log->attempts }}</td>
                        <td class="small text-secondary">{{ $log->sent_at?->format('d M Y, H:i:s') ?? '—' }}</td>
                        <td class="text-end">
                            @if(in_array($log->delivery_status, ['failed', 'simulated', 'pending'], true))
                                <form method="POST" action="{{ route('settings.meta.capi.retry', $log) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary">Retry</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary py-4">No Meta CAPI events logged yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($capiLogs->hasPages())
        <div class="card-footer">{{ $capiLogs->links('pagination::bootstrap-5') }}</div>
    @endif
</div>
@endsection
