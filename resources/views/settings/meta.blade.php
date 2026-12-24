@extends('layouts.app')

@section('title', 'Meta Lead Ads & Conversions API (CAPI)')
@section('pretitle', 'Admin Configuration')

@section('content')
<div class="row row-cards">
    <!-- Left: Automatic Login via Meta (OAuth 2.0) -->
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title"><i class="ti ti-brand-meta text-primary me-1"></i> Connect with Meta Business (Automatic Setup)</h3>
                @if($meta['is_connected'])
                    <span class="badge bg-green-lt ms-auto"><i class="ti ti-check me-1"></i>CONNECTED</span>
                @elseif($meta['is_app_configured'])
                    <span class="badge bg-azure-lt ms-auto">READY TO CONNECT</span>
                @else
                    <span class="badge bg-yellow-lt ms-auto">APP ID NEEDED</span>
                @endif
            </div>
            <div class="card-body">
                @if($meta['last_error'])
                    <div class="alert alert-danger small py-2 mb-3">
                        <strong>Last Meta Error:</strong> {{ $meta['last_error'] }}
                    </div>
                @endif

                @if(! $meta['is_connected'])
                    <!-- Step 1: One-time Meta App ID & Secret (only if not yet set in .env) -->
                    <div class="mb-3">
                        <p class="small text-secondary mb-2">
                            Sign in with your Facebook / Meta Business account to <strong>automatically</strong> fetch your Facebook Pages, Ad Accounts, Meta Pixels (CAPI), Lead Forms, and subscribe your Page to real-time Lead Ads webhooks — no manual token copying required.
                        </p>

                        @if($meta['is_app_configured'])
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                <button type="button" class="btn btn-primary btn-lg" onclick="openMetaLoginPopup()">
                                    <i class="ti ti-brand-facebook me-2"></i> Login &amp; Connect with Meta
                                </button>
                                <span class="text-secondary small">App ID: <code>{{ $meta['app_id'] }}</code></span>
                            </div>
                            <div id="metaPopupWaiting" class="alert alert-info small py-2 d-none">
                                <span class="spinner-border spinner-border-sm me-2"></span>
                                Waiting for Meta login popup to complete...
                            </div>
                            <div id="metaPopupError" class="alert alert-danger small py-2 d-none"></div>
                        @else
                            <div class="alert alert-warning small py-2 mb-3">
                                Enter your <strong>Meta App ID</strong> and <strong>Meta App Secret</strong> once below (or set <code>META_APP_ID</code> &amp; <code>META_APP_SECRET</code> in <code>.env</code>) to activate the <strong>Login with Meta</strong> button.
                            </div>
                        @endif

                        <div class="border rounded p-3 bg-light">
                            <div class="fw-semibold small mb-2">One-Time Meta App Setup</div>
                            <form method="POST" action="{{ route('settings.meta.app-credentials') }}" class="row g-2">
                                @csrf
                                <div class="col-md-5">
                                    <label class="form-label small mb-1">Meta App ID</label>
                                    <input type="text" name="meta_app_id" value="{{ $meta['app_id'] }}" class="form-control form-control-sm" placeholder="e.g. 123456789012345" required>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small mb-1">Meta App Secret</label>
                                    <input type="password" name="meta_app_secret" class="form-control form-control-sm" placeholder="{{ $meta['has_app_secret'] ? '•••••••• (saved)' : 'Paste Meta App Secret' }}">
                                </div>
                                <div class="col-md-2 d-flex align-items-end">
                                    <button type="submit" class="btn btn-sm btn-outline-primary w-100">Save</button>
                                </div>
                                <div class="col-12 small text-secondary mt-2">
                                    <div><strong>Valid OAuth Redirect URI (add in Meta App → Facebook Login):</strong> <code>{{ $oauthRedirectUri }}</code></div>
                                    <div><strong>Webhook Callback URL:</strong> <code>{{ $webhookUrl }}</code> · <strong>Verify Token:</strong> <code>{{ $meta['verify_token'] }}</code></div>
                                </div>
                            </form>
                        </div>
                    </div>
                @else
                    <!-- Connected State: Auto-discovered Pages, Ad Accounts & Pixels -->
                    <div class="alert alert-success py-2 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small">
                            <div><i class="ti ti-circle-check me-1"></i> Connected as <strong>{{ $meta['oauth_user_name'] }}</strong></div>
                            <div class="text-secondary">
                                Connected {{ $meta['oauth_connected_at'] ? \Illuminate\Support\Carbon::parse($meta['oauth_connected_at'])->diffForHumans() : '' }}
                                · Page Webhook:
                                @if($meta['webhook_subscribed'])
                                    <span class="badge bg-green text-white">AUTO-SUBSCRIBED</span>
                                @else
                                    <span class="badge bg-warning-lt">Pending HTTPS Verification</span>
                                @endif
                            </div>
                        </div>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="openMetaLoginPopup()">
                                <i class="ti ti-refresh me-1"></i> Refresh via Meta Popup
                            </button>
                            {{-- <form method="POST" action="{{ route('settings.meta.oauth.disconnect') }}" onsubmit="return confirm('Disconnect Meta Business account?')"> --}}
                            <form method="POST" action="{{ route('settings.meta.oauth.disconnect') }}"
                                  data-confirm="Meta lead sync and CAPI events will stop until you reconnect."
                                  data-confirm-title="Disconnect Meta Business account?"
                                  data-confirm-ok="Yes, Disconnect"
                                  data-confirm-color="#d63939">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-danger">Disconnect</button>
                            </form>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('settings.meta.select-assets') }}" class="row g-3">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Facebook Page (Lead Ads Source)</label>
                            <select name="meta_page_id" class="form-select form-select-sm">
                                <option value="">Select Facebook Page...</option>
                                @foreach($meta['discovered_pages'] as $page)
                                    <option value="{{ $page['id'] }}" {{ $meta['page_id'] == $page['id'] ? 'selected' : '' }}>
                                        {{ $page['name'] }} ({{ $page['id'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Meta Ad Account</label>
                            <select name="meta_ad_account_id" class="form-select form-select-sm">
                                <option value="">Select Ad Account...</option>
                                @foreach($meta['discovered_ad_accounts'] as $acct)
                                    <option value="{{ $acct['id'] }}" {{ $meta['ad_account_id'] == $acct['id'] ? 'selected' : '' }}>
                                        {{ $acct['name'] ?? $acct['id'] }} ({{ $acct['id'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-7">
                            <label class="form-label small fw-semibold">Meta Pixel / Dataset (for CAPI Ad Optimization)</label>
                            <select name="meta_pixel_id" class="form-select form-select-sm">
                                <option value="">Select Meta Pixel / Dataset...</option>
                                @foreach($meta['discovered_pixels'] as $px)
                                    <option value="{{ $px['id'] }}" {{ $meta['pixel_id'] == $px['id'] ? 'selected' : '' }}>
                                        {{ $px['name'] }} ({{ $px['id'] }}) — {{ $px['ad_account_name'] ?? '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label small">Test Event Code (Optional)</label>
                            <input type="text" name="meta_test_event_code" value="{{ $meta['test_event_code'] }}" class="form-control form-control-sm" placeholder="TEST12345">
                        </div>

                        <div class="col-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="meta_capi_enabled" value="1" {{ $meta['capi_enabled'] ? 'checked' : '' }}>
                                <span class="form-check-label fw-semibold small">Enable Automatic Meta Conversions API (CAPI) Feedback on Status Change</span>
                            </label>
                        </div>

                        <div class="col-12 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="ti ti-check me-1"></i> Save Selection & Auto-Subscribe Page Webhook
                            </button>
                        </div>
                    </form>

                    <!-- Discovered Lead Forms: Per-Form Routing, Sync Toggle & Field Mapping -->
                    @if($metaForms->isNotEmpty())
                        <hr class="my-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="fw-semibold small">Connected Page Lead Forms — Per-Form Routing &amp; Mapping ({{ $metaForms->count() }})</div>
                            <form method="POST" action="{{ route('settings.meta.sync-leads') }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-success">
                                    <i class="ti ti-cloud-download me-1"></i> Sync All Enabled Forms
                                </button>
                            </form>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-vcenter table-bordered mb-0">
                                <thead>
                                    <tr>
                                        <th>Form Name</th>
                                        <th>Auto-Routing</th>
                                        <th class="text-center">Sync</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($metaForms as $f)
                                        <tr>
                                            <td class="small">
                                                <div class="fw-semibold">{{ $f->name }}</div>
                                                <div class="text-secondary">ID: <code>{{ $f->meta_form_id }}</code> · {{ $f->leads_count }} leads</div>
                                            </td>
                                            <td class="small">
                                                <div>Project: <strong>{{ $f->project?->name ?? 'None' }}</strong></div>
                                                <div>Manager: <strong>{{ $f->manager?->name ?? 'Global Round-Robin' }}</strong></div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-{{ $f->is_sync_enabled ? 'green' : 'secondary' }}-lt">
                                                    {{ $f->is_sync_enabled ? 'ON' : 'OFF' }}
                                                </span>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-primary"
                                                        onclick="openMetaFormConfig({{ json_encode($f) }})">
                                                    Configure
                                                </button>
                                                <form method="POST" action="{{ route('settings.meta.sync-leads') }}" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="form_id" value="{{ $f->meta_form_id }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Fetch</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endif

                <!-- Collapsible Advanced / Field Mapping & Manual Override -->
                <div class="accordion mt-3" id="metaAdvancedAcc">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed py-2 small fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAdvanced">
                                <i class="ti ti-adjustments me-2"></i> Form Field Mapping &amp; Manual Token Override (Advanced)
                            </button>
                        </h2>
                        <div id="collapseAdvanced" class="accordion-collapse collapse" data-bs-parent="#metaAdvancedAcc">
                            <div class="accordion-body">
                                <form method="POST" action="{{ route('settings.meta.update') }}">
                                    @csrf
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Facebook Page ID</label>
                                            <input type="text" name="meta_page_id" value="{{ $meta['page_id'] }}" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Ad Account ID</label>
                                            <input type="text" name="meta_ad_account_id" value="{{ $meta['ad_account_id'] }}" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Meta Pixel / Dataset ID</label>
                                            <input type="text" name="meta_pixel_id" value="{{ $meta['pixel_id'] }}" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Webhook Verify Token</label>
                                            <input type="text" name="meta_verify_token" value="{{ $meta['verify_token'] }}" class="form-control form-control-sm" required>
                                        </div>
                                        <div class="col-md-8">
                                            <label class="form-label small mb-1">Manual System User Access Token (Optional override)</label>
                                            <input type="password" name="meta_access_token" class="form-control form-control-sm" placeholder="{{ $meta['access_token'] ? '•••••••• (saved — leave blank to keep)' : 'Optional manual token' }}">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Graph Version</label>
                                            <input type="text" name="meta_graph_version" value="{{ $meta['graph_version'] }}" class="form-control form-control-sm" required>
                                        </div>

                                        <div class="col-12 mt-2">
                                            <div class="fw-semibold small mb-1">Meta Lead Form Field Mapping (META-FR-7)</div>
                                            <div class="row g-2">
                                                @foreach(['client_name' => 'Client Name', 'phone' => 'Phone', 'email' => 'Email', 'budget_text' => 'Budget', 'preferred_location' => 'Preferred Location', 'property_type' => 'Property Type'] as $crmKey => $label)
                                                    <div class="col-md-4">
                                                        <label class="form-label small mb-0">{{ $label }}</label>
                                                        <input type="text" name="field_mapping[{{ $crmKey }}]" value="{{ $meta['field_mapping'][$crmKey] ?? '' }}" class="form-control form-control-sm">
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                        <input type="hidden" name="meta_capi_enabled" value="{{ $meta['capi_enabled'] ? '1' : '0' }}">
                                    </div>
                                    <div class="mt-3">
                                        <button type="submit" class="btn btn-sm btn-primary">Save Advanced Settings</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right: Simulate Incoming Meta Lead + Status-to-CAPI Mapping -->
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
                        <input type="text" name="campaign_name" class="form-control form-control-sm" value="Rainbow Properties Q4 Meta Property Leads" placeholder="Campaign Name">
                    </div>
                    <div class="col-6">
                        <input type="text" name="ad_set_name" class="form-control form-control-sm" value="UAE Property Buyers" placeholder="Adset Name">
                    </div>
                    <div class="col-6">
                        <input type="text" name="ad_name" class="form-control form-control-sm" value="Luxury Residences Reel" placeholder="Ad Name">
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
                {{-- <div class="card-actions"><a href="{{ route('settings.statuses.index') }}" class="small">Edit Mapping</a></div> --}}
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
        <span class="small text-secondary ms-auto">All phone &amp; email data is SHA-256 hashed before transmission</span>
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

<!-- Meta Asset Selection Modal (auto-opens right after Meta Login Popup finishes) -->
<div class="modal modal-blur fade" id="metaAssetPickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('settings.meta.select-assets') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-brand-meta text-primary me-1"></i> Select Your Meta Page, Ad Account &amp; Pixel</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-success py-2 small mb-3">
                        Connected as <strong id="modalMetaUser">Meta Business User</strong>. Choose the assets you want Rainbow Properties CRM to sync with:
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold required">Facebook Page (Auto-subscribes Lead Ads Webhook)</label>
                        <select name="meta_page_id" id="modalPageSelect" class="form-select" required></select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Meta Ad Account</label>
                        <select name="meta_ad_account_id" id="modalAdAccountSelect" class="form-select"></select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Meta Pixel / Dataset (for CAPI Ad Optimization)</label>
                        <select name="meta_pixel_id" id="modalPixelSelect" class="form-select"></select>
                    </div>

                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="meta_capi_enabled" value="1" checked>
                        <span class="form-check-label small fw-semibold">Enable Automatic Meta CAPI Feedback on Status Change</span>
                    </label>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="ti ti-check me-1"></i> Connect Selected &amp; Subscribe Webhook
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- Per-Form Routing & Field Mapping Modal -->
<div class="modal modal-blur fade" id="metaFormConfigModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="metaFormConfigForm" action="">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-forms text-primary me-1"></i> Configure Form: <span id="cfgFormName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_sync_enabled" value="1" id="cfgSyncEnabled">
                                <span class="form-check-label fw-semibold">Enable Lead Sync for this Form (turn OFF to ignore leads from this form)</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Auto-Link to CRM Project</label>
                            <select name="project_id" id="cfgProjectId" class="form-select form-select-sm">
                                <option value="">None</option>
                                @foreach($projects as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Route Leads to Manager / Team</label>
                            <select name="manager_id" id="cfgManagerId" class="form-select form-select-sm">
                                <option value="">Global Round-Robin / Unassigned</option>
                                @foreach($managers as $m)
                                    <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->user_code }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <hr class="my-2">
                    <div class="fw-semibold small mb-2">Per-Form Field Mapping (leave blank to use global default)</div>
                    <div id="cfgQuestionsHint" class="small text-secondary mb-2"></div>
                    <div class="row g-2">
                        @foreach(['client_name' => 'Client Name', 'phone' => 'Phone', 'email' => 'Email', 'budget_text' => 'Budget', 'preferred_location' => 'Preferred Location', 'property_type' => 'Property Type'] as $crmKey => $label)
                            <div class="col-md-4">
                                <label class="form-label small mb-0">{{ $label }}</label>
                                <input type="text" name="field_mapping[{{ $crmKey }}]" id="cfgMap_{{ $crmKey }}" list="cfgQuestionKeysList" class="form-control form-control-sm" placeholder="Meta question key...">
                            </div>
                        @endforeach
                    </div>
                    <datalist id="cfgQuestionKeysList"></datalist>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Form Rules</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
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
function openMetaFormConfig(form) {
    document.getElementById('cfgFormName').textContent = form.name;
    document.getElementById('metaFormConfigForm').action = '/settings/meta/forms/' + form.id;
    document.getElementById('cfgSyncEnabled').checked = !!form.is_sync_enabled;
    document.getElementById('cfgProjectId').value = form.project_id || '';
    document.getElementById('cfgManagerId').value = form.manager_id || '';

    const map = form.field_mapping || {};
    ['client_name', 'phone', 'email', 'budget_text', 'preferred_location', 'property_type'].forEach(k => {
        document.getElementById('cfgMap_' + k).value = map[k] || '';
    });

    const dl = document.getElementById('cfgQuestionKeysList');
    dl.innerHTML = '';
    const qs = form.questions || [];
    if (qs.length > 0) {
        const keys = qs.map(q => q.key || q.label).filter(Boolean);
        document.getElementById('cfgQuestionsHint').textContent = 'Detected Meta form questions: ' + keys.join(', ');
        keys.forEach(key => {
            const opt = document.createElement('option');
            opt.value = key;
            dl.appendChild(opt);
        });
    } else {
        document.getElementById('cfgQuestionsHint').textContent = 'Enter the Meta form question key (e.g. full_name, phone_number, what_is_your_budget).';
    }

    new bootstrap.Modal(document.getElementById('metaFormConfigModal')).show();
}

function openMetaLoginPopup() {
    const url = @json(route('settings.meta.oauth.redirect', ['popup' => 1]));
    const w = 640, h = 740;
    const left = Math.max(0, Math.round((window.screen.width - w) / 2));
    const top = Math.max(0, Math.round((window.screen.height - h) / 2));

    const popup = window.open(
        url,
        'tpd_meta_oauth_popup',
        `width=${w},height=${h},left=${left},top=${top},scrollbars=yes,resizable=yes`
    );

    if (!popup || popup.closed || typeof popup.closed === 'undefined') {
        // Fallback to full-page redirect if browser blocked the popup
        window.location.href = @json(route('settings.meta.oauth.redirect'));
        return;
    }

    const waitBox = document.getElementById('metaPopupWaiting');
    const errBox = document.getElementById('metaPopupError');
    if (waitBox) waitBox.classList.remove('d-none');
    if (errBox) errBox.classList.add('d-none');
    popup.focus();
}

window.addEventListener('message', function (event) {
    if (event.origin !== window.location.origin) return;
    const data = event.data;
    if (!data || data.type !== 'META_OAUTH_COMPLETE') return;

    const waitBox = document.getElementById('metaPopupWaiting');
    const errBox = document.getElementById('metaPopupError');
    if (waitBox) waitBox.classList.add('d-none');

    if (!data.success) {
        if (errBox) {
            errBox.textContent = data.error || 'Meta connection failed.';
            errBox.classList.remove('d-none');
        } else {
            alert(data.error || 'Meta connection failed.');
        }
        return;
    }

    // Populate the Asset Selection Modal with freshly fetched Meta assets
    document.getElementById('modalMetaUser').textContent = data.user_name || 'Meta Business User';

    const pageSel = document.getElementById('modalPageSelect');
    pageSel.innerHTML = '';
    if ((data.pages || []).length === 0) {
        pageSel.innerHTML = '<option value="">No Facebook Pages found</option>';
    } else {
        data.pages.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p.id;
            opt.textContent = `${p.name} (${p.id})`;
            if (p.id === data.selected_page_id) opt.selected = true;
            pageSel.appendChild(opt);
        });
    }

    const adSel = document.getElementById('modalAdAccountSelect');
    adSel.innerHTML = '<option value="">Select Ad Account...</option>';
    (data.ad_accounts || []).forEach(a => {
        const opt = document.createElement('option');
        opt.value = a.id;
        opt.textContent = `${a.name || a.id} (${a.id})`;
        if (a.id === data.selected_ad_account_id) opt.selected = true;
        adSel.appendChild(opt);
    });

    const pxSel = document.getElementById('modalPixelSelect');
    pxSel.innerHTML = '<option value="">Select Meta Pixel / Dataset...</option>';
    (data.pixels || []).forEach(px => {
        const opt = document.createElement('option');
        opt.value = px.id;
        opt.textContent = `${px.name} (${px.id})${px.ad_account_name ? ' — ' + px.ad_account_name : ''}`;
        if (px.id === data.selected_pixel_id) opt.selected = true;
        pxSel.appendChild(opt);
    });

    const modalEl = document.getElementById('metaAssetPickerModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
});
</script>
@endpush
