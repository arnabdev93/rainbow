<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\CapiEventLog;
use App\Models\CrmSetting;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $settings = [
            'company_name' => CrmSetting::getValue('company_name', 'Rainbow Properties'),
            'currency' => CrmSetting::getValue('currency', 'AED'),
            'manager_team_only' => CrmSetting::getBool('manager_team_only', true),
            'duplicate_phone_rule' => CrmSetting::getValue('duplicate_phone_rule', 'flag'),
            'round_robin_agent_ids' => CrmSetting::getJson('round_robin_agent_ids', []),
        ];
        // echo "<pre>";
        // print_r($settings);exit();
        $sources = LeadSource::ordered()->withCount('leads')->get();
        $projects = Project::orderBy('name')->withCount('leads')->get();
        $activeAgents = User::agents()->active()->with('manager')->orderBy('name')->get();

        return view('settings.general', compact('settings', 'sources', 'projects', 'activeAgents'));
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:100'],
            'duplicate_phone_rule' => ['required', 'in:flag,skip,update'],
            'round_robin_agent_ids' => ['nullable', 'array'],
            'round_robin_agent_ids.*' => ['integer'],
        ]);

        CrmSetting::setValue('company_name', $validated['company_name'], 'general');
        CrmSetting::setValue('manager_team_only', $request->boolean('manager_team_only') ? '1' : '0', 'general');
        CrmSetting::setValue('duplicate_phone_rule', $validated['duplicate_phone_rule'], 'general');
        CrmSetting::setValue('round_robin_agent_ids', array_map('intval', $validated['round_robin_agent_ids'] ?? []), 'assignment');

        AuditService::record('Settings', null, 'General Settings', 'updated', null, $validated);

        return back()->with('success', 'General & assignment settings saved.');
    }

    public function storeSource(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:lead_sources,name'],
        ]);

        $source = LeadSource::create([
            'name' => $validated['name'],
            'sort_order' => (int) LeadSource::max('sort_order') + 1,
            'is_active' => true,
            'auto_assign_enabled' => $request->boolean('auto_assign_enabled'),
        ]);

        AuditService::record('LeadSource', $source->id, $source->name, 'created');

        return back()->with('success', "Lead source '{$source->name}' added.");
    }

    public function toggleSource(Request $request, LeadSource $source): RedirectResponse
    {
        if ($request->input('field') === 'auto_assign') {
            $source->update(['auto_assign_enabled' => ! $source->auto_assign_enabled]);
            AuditService::record('LeadSource', $source->id, $source->name, 'auto_assign_toggled', null, ['auto_assign_enabled' => $source->auto_assign_enabled]);
        } else {
            $source->update(['is_active' => ! $source->is_active]);
            AuditService::record('LeadSource', $source->id, $source->name, 'status_toggled', null, ['is_active' => $source->is_active]);
        }

        return back()->with('success', "Lead source '{$source->name}' updated.");
    }

    public function storeProject(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:projects,name'],
            'location' => ['nullable', 'string', 'max:150'],
        ]);

        $project = Project::create(array_merge($validated, ['is_active' => true]));
        AuditService::record('Project', $project->id, $project->name, 'created');

        return back()->with('success', "Project '{$project->name}' added.");
    }

    public function toggleProject(Project $project): RedirectResponse
    {
        $project->update(['is_active' => ! $project->is_active]);
        AuditService::record('Project', $project->id, $project->name, 'status_toggled', null, ['is_active' => $project->is_active]);

        return back()->with('success', "Project '{$project->name}' updated.");
    }

    public function meta(\App\Services\MetaOAuthService $oauthService): View
    {
        $meta = [
            'app_id' => $oauthService->appId(),
            'has_app_secret' => $oauthService->appSecret() !== '',
            'is_app_configured' => $oauthService->isAppConfigured(),
            'is_connected' => $oauthService->isConnected(),
            'oauth_user_name' => CrmSetting::getValue('meta_oauth_user_name', ''),
            'oauth_connected_at' => CrmSetting::getValue('meta_oauth_connected_at', ''),
            'webhook_subscribed' => CrmSetting::getBool('meta_webhook_subscribed', false),
            'page_id' => CrmSetting::getValue('meta_page_id', ''),
            'page_name' => CrmSetting::getValue('meta_page_name', ''),
            'ad_account_id' => CrmSetting::getValue('meta_ad_account_id', ''),
            'pixel_id' => CrmSetting::getValue('meta_pixel_id', ''),
            'access_token' => CrmSetting::getValue('meta_access_token', ''),
            'app_secret' => CrmSetting::getValue('meta_app_secret', ''),
            'verify_token' => CrmSetting::getValue('meta_verify_token', 'tpd_meta_verify_2026'),
            'test_event_code' => CrmSetting::getValue('meta_test_event_code', ''),
            'graph_version' => $oauthService->graphVersion(),
            'capi_enabled' => CrmSetting::getBool('meta_capi_enabled', true),
            'last_lead_received_at' => CrmSetting::getValue('meta_last_lead_received_at'),
            'last_error' => CrmSetting::getValue('meta_last_error'),
            'discovered_pages' => CrmSetting::getJson('meta_discovered_pages', []),
            'discovered_ad_accounts' => CrmSetting::getJson('meta_discovered_ad_accounts', []),
            'discovered_pixels' => CrmSetting::getJson('meta_discovered_pixels', []),
            'lead_forms' => CrmSetting::getJson('meta_lead_forms', []),
            'field_mapping' => CrmSetting::getJson('meta_field_mapping', [
                'client_name' => 'full_name',
                'phone' => 'phone_number',
                'email' => 'email',
                'budget_text' => 'budget',
                'preferred_location' => 'preferred_location',
                'property_type' => 'property_type',
            ]),
        ];

        $statuses = LeadStatus::ordered()->get();
        $capiLogs = CapiEventLog::with('lead')->latest()->paginate(20);
        $webhookUrl = url('/webhooks/meta-leads');
        $oauthRedirectUri = $oauthService->redirectUri();
        $metaForms = \App\Models\MetaForm::with(['project', 'manager'])->orderByDesc('is_sync_enabled')->orderBy('name')->get();
        $projects = Project::active()->orderBy('name')->get();
        $managers = User::managers()->active()->orderBy('name')->get();

        return view('settings.meta', compact('meta', 'statuses', 'capiLogs', 'webhookUrl', 'oauthRedirectUri', 'metaForms', 'projects', 'managers'));
    }

    public function updateMeta(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'meta_page_id' => ['nullable', 'string', 'max:100'],
            'meta_ad_account_id' => ['nullable', 'string', 'max:100'],
            'meta_pixel_id' => ['nullable', 'string', 'max:100'],
            'meta_access_token' => ['nullable', 'string', 'max:1000'],
            'meta_app_secret' => ['nullable', 'string', 'max:200'],
            'meta_verify_token' => ['required', 'string', 'max:100'],
            'meta_test_event_code' => ['nullable', 'string', 'max:100'],
            'meta_graph_version' => ['required', 'string', 'max:20'],
            'field_mapping' => ['nullable', 'array'],
        ]);

        foreach (['meta_page_id', 'meta_ad_account_id', 'meta_pixel_id', 'meta_verify_token', 'meta_test_event_code', 'meta_graph_version'] as $key) {
            CrmSetting::setValue($key, $validated[$key] ?? '', 'meta');
        }

        if (! empty($validated['meta_access_token'])) {
            CrmSetting::setValue('meta_access_token', $validated['meta_access_token'], 'meta');
        }
        if (! empty($validated['meta_app_secret'])) {
            CrmSetting::setValue('meta_app_secret', $validated['meta_app_secret'], 'meta');
        }

        CrmSetting::setValue('meta_capi_enabled', $request->boolean('meta_capi_enabled') ? '1' : '0', 'meta');

        if (! empty($validated['field_mapping'])) {
            CrmSetting::setValue('meta_field_mapping', $validated['field_mapping'], 'meta');
        }

        AuditService::record('Settings', null, 'Meta Lead Ads & CAPI', 'updated', null, [
            'pixel_id' => $validated['meta_pixel_id'] ?? '',
            'capi_enabled' => $request->boolean('meta_capi_enabled'),
        ]);

        return back()->with('success', 'Meta Lead Ads & CAPI settings saved.');
    }

    public function auditTrail(Request $request): View
    {
        $user = $request->user();
        $query = AuditEntry::query();

        if ($user->isManager()) {
            $teamIds = array_merge([$user->id], $user->teamAgents()->pluck('id')->all());
            $query->whereIn('performed_by', $teamIds);
        }

        if ($entity = $request->input('entity_type')) {
            $query->where('entity_type', $entity);
        }
        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('entity_label', 'like', "%{$search}%")
                    ->orWhere('performed_by_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $entries = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(30)->withQueryString();
        $entityTypes = AuditEntry::distinct()->pluck('entity_type');

        return view('settings.audit', compact('entries', 'entityTypes'));
    }
}
