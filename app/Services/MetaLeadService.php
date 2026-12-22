<?php

namespace App\Services;

use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class MetaLeadService
{
    public function __construct(
        protected LeadAssignmentService $assignmentService,
        protected MetaCapiService $capiService,
        protected AdSetService $adSetService,
        protected AdService $adService
    ) {}

    public function processWebhookPayload(array $payload): array
    {
        $createdLeads = [];
        $entries = $payload['entry'] ?? [];

        foreach ($entries as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? '') !== 'leadgen') {
                    continue;
                }

                $value = $change['value'] ?? [];
                $leadgenId = (string) ($value['leadgen_id'] ?? '');
                if ($leadgenId === '') {
                    continue;
                }

                $leadData = $this->fetchLeadFromGraphApi($leadgenId, $value);
                if ($leadData) {
                    $lead = $this->ingestMetaLead($leadData);
                    if ($lead) {
                        $createdLeads[] = $lead;
                    }
                }
            }
        }

        CrmSetting::setValue('meta_last_lead_received_at', now()->toIso8601String(), 'meta');

        return $createdLeads;
    }

    public function fetchLeadFromGraphApi(string $leadgenId, array $webhookValue = []): ?array
    {
        $accessToken = trim((string) (CrmSetting::getValue('meta_page_access_token') ?: CrmSetting::getValue('meta_access_token', '')));
        $apiVersion = CrmSetting::getValue('meta_graph_version', 'v21.0') ?: 'v21.0';

        // Allow direct field_data in simulated or forwarded webhook payloads
        if (! empty($webhookValue['field_data'])) {
            return $this->normalizeGraphPayload($leadgenId, $webhookValue);
        }

        if ($accessToken === '') {
            CrmSetting::setValue('meta_last_error', "Lead {$leadgenId} received via webhook, but Meta Access Token is not configured.", 'meta');
            Log::warning('Meta webhook received leadgen_id without access token configured', ['leadgen_id' => $leadgenId]);

            return null;
        }

        try {
            $response = Http::timeout(15)->get("https://graph.facebook.com/{$apiVersion}/{$leadgenId}", [
                'access_token' => $accessToken,
                'fields' => 'id,created_time,ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,form_id,field_data',
            ]);

            if (! $response->successful()) {
                $err = "Graph API failed for lead {$leadgenId}: HTTP {$response->status()} {$response->body()}";
                CrmSetting::setValue('meta_last_error', $err, 'meta');
                Log::error($err);

                return null;
            }

            return $this->normalizeGraphPayload($leadgenId, $response->json());
        } catch (Throwable $e) {
            CrmSetting::setValue('meta_last_error', "Graph API exception for lead {$leadgenId}: {$e->getMessage()}", 'meta');
            Log::error('Meta Graph API exception', ['leadgen_id' => $leadgenId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    protected function normalizeGraphPayload(string $leadgenId, array $data): array
    {
        $formId = (string) ($data['form_id'] ?? '');
        $metaForm = $formId !== '' ? \App\Models\MetaForm::where('meta_form_id', $formId)->first() : null;

        $globalFieldMap = CrmSetting::getJson('meta_field_mapping', [
            'client_name' => 'full_name',
            'phone' => 'phone_number',
            'email' => 'email',
            'budget_text' => 'budget',
            'preferred_location' => 'preferred_location',
            'property_type' => 'property_type',
        ]);

        // Per-form field mapping overrides global defaults
        $perFormMap = array_filter($metaForm?->field_mapping ?? [], fn ($v) => trim((string) $v) !== '');
        $fieldMap = array_merge($globalFieldMap, $perFormMap);

        $answers = [];
        foreach ($data['field_data'] ?? [] as $field) {
            $key = strtolower(trim((string) ($field['name'] ?? '')));
            $vals = $field['values'] ?? [];
            if ($key !== '') {
                $answers[$key] = count($vals) === 1 ? $vals[0] : implode(', ', $vals);
            }
        }

        $getMapped = function (string $crmField, array $fallbacks = []) use ($fieldMap, $answers): ?string {
            $mappedKey = strtolower(trim((string) ($fieldMap[$crmField] ?? '')));
            if ($mappedKey !== '' && isset($answers[$mappedKey]) && $answers[$mappedKey] !== '') {
                return (string) $answers[$mappedKey];
            }
            foreach ($fallbacks as $fb) {
                if (isset($answers[$fb]) && $answers[$fb] !== '') {
                    return (string) $answers[$fb];
                }
            }

            return null;
        };

        $budgetRaw = $getMapped('budget_text', ['budget', 'your_budget', 'price_range']);
        $numericBudget = null;
        if ($budgetRaw && preg_match('/[\d,\.]+/', $budgetRaw, $m)) {
            $cleaned = (float) str_replace(',', '', $m[0]);
            if ($cleaned > 0) {
                $numericBudget = $cleaned;
            }
        }

        return [
            'meta_lead_id' => $leadgenId,
            'meta_form_id' => $formId ?: null,
            'client_name' => $getMapped('client_name', ['full_name', 'name', 'first_name']) ?? 'Meta Lead',
            'phone' => $getMapped('phone', ['phone_number', 'phone', 'mobile']) ?? '',
            'email' => $getMapped('email', ['email', 'email_address']),
            'budget' => $numericBudget,
            'budget_text' => $budgetRaw,
            'preferred_location' => $getMapped('preferred_location', ['preferred_location', 'location', 'city', 'area']),
            'property_type' => $getMapped('property_type', ['property_type', 'unit_type', 'bedrooms']),
            'project_id' => $metaForm?->project_id,
            'manager_id' => $metaForm?->manager_id,
            'meta_campaign_id' => isset($data['campaign_id']) ? (string) $data['campaign_id'] : null,
            'meta_adset_id' => isset($data['adset_id']) ? (string) $data['adset_id'] : null,
            'meta_ad_id' => isset($data['ad_id']) ? (string) $data['ad_id'] : null,
            'campaign_name' => $data['campaign_name'] ?? ($data['campaign_id'] ?? null),
            'ad_set_name' => $data['adset_name'] ?? ($data['adset_id'] ?? null),
            'ad_name' => $data['ad_name'] ?? ($data['ad_id'] ?? null),
            'form_name' => $metaForm?->name ?? ($data['form_name'] ?? ($data['form_id'] ?? null)),
            'form_answers' => $answers,
        ];
    }

    public function ingestMetaLead(array $data, ?User $actor = null): ?Lead
    {
        // Respect Per-Form Sync ON/OFF switch
        $metaFormId = (string) ($data['meta_form_id'] ?? '');
        if ($metaFormId !== '') {
            $metaForm = \App\Models\MetaForm::where('meta_form_id', $metaFormId)->first();
            if ($metaForm && ! $metaForm->is_sync_enabled) {
                return null;
            }
        }

        $metaLeadId = (string) ($data['meta_lead_id'] ?? '');
        if ($metaLeadId !== '' && Lead::where('meta_lead_id', $metaLeadId)->exists()) {
            return Lead::where('meta_lead_id', $metaLeadId)->first();
        }

        // Resolve the Ad Set this lead came from (auto-creates it if new) and the manager it routes to.
        $adSet = $this->adSetService->resolveForIncoming(
            $data['meta_adset_id'] ?? null,
            $data['ad_set_name'] ?? null,
            $data['meta_campaign_id'] ?? null,
            $data['campaign_name'] ?? null
        );
        $adSetManager = $this->adSetService->routingManager($adSet);

        $adSetName = $data['ad_set_name'] ?? null;
        if ($adSet && (! $adSetName || $adSetName === ($data['meta_adset_id'] ?? null))) {
            $adSetName = $adSet->name; // prefer the real name over a bare id
        }

        // Resolve the Ad (auto-creates it if new). Routing priority: Ad > Ad Set > lead form default.
        $ad = $this->adService->resolveForIncoming(
            $data['meta_ad_id'] ?? null,
            $data['ad_name'] ?? null,
            $adSet,
            $data['meta_campaign_id'] ?? null,
            $data['campaign_name'] ?? null
        );
        $adManager = $this->adService->routingManager($ad);

        if ($adManager) {
            $routeManager = $adManager;
            $routeAgent = $this->adService->routingAgent($ad, $adManager);
            $routeSource = "Ad \"{$ad->name}\"";
        } else {
            $routeManager = $adSetManager;
            $routeAgent = $this->adSetService->routingAgent($adSet, $adSetManager);
            $routeSource = $adSetManager ? "Ad Set \"{$adSet->name}\"" : null;
        }

        $adName = $data['ad_name'] ?? null;
        if ($ad && (! $adName || $adName === ($data['meta_ad_id'] ?? null))) {
            $adName = $ad->name; // prefer the real name over a bare id
        }

        $normalizedPhone = PhoneNormalizer::normalize($data['phone'] ?? '');
        $duplicateRule = CrmSetting::getValue('duplicate_phone_rule', 'flag'); // skip, update, flag

        $existingByPhone = $normalizedPhone !== '' ? Lead::leadsOnly()->where('phone', $normalizedPhone)->first() : null;
        $isDuplicateFlagged = false;

        if ($existingByPhone) {
            if ($duplicateRule === 'skip') {
                return $existingByPhone;
            }
            if ($duplicateRule === 'update') {
                $existingByPhone->update([
                    'meta_lead_id' => $existingByPhone->meta_lead_id ?: $metaLeadId,
                    'campaign_name' => $data['campaign_name'] ?? $existingByPhone->campaign_name,
                    'ad_set_name' => $adSetName ?? $existingByPhone->ad_set_name,
                    'ad_set_id' => $adSet?->id ?? $existingByPhone->ad_set_id,
                    'meta_adset_id' => $data['meta_adset_id'] ?? $existingByPhone->meta_adset_id,
                    'ad_name' => $adName ?? $existingByPhone->ad_name,
                    'ad_id' => $ad?->id ?? $existingByPhone->ad_id,
                    'meta_ad_id' => $data['meta_ad_id'] ?? $existingByPhone->meta_ad_id,
                    'form_name' => $data['form_name'] ?? $existingByPhone->form_name,
                    'form_answers' => $data['form_answers'] ?? $existingByPhone->form_answers,
                ]);
                LeadLogService::record($existingByPhone, 'meta_captured', null, 'Updated existing lead from Meta Lead Ad', null, $actor);

                return $existingByPhone;
            }
            $isDuplicateFlagged = true;
        }

        $metaSource = LeadSource::firstOrCreate(
            ['name' => 'Meta'],
            ['sort_order' => 1, 'is_active' => true, 'auto_assign_enabled' => true]
        );
        $defaultStatus = LeadStatus::defaultStatus();

        $lead = Lead::create([
            'lead_code' => Lead::generateCode(),
            'client_name' => $data['client_name'] ?: 'Meta Lead',
            'phone' => $normalizedPhone ?: ($data['phone'] ?? ''),
            'email' => $data['email'] ?? null,
            'lead_source_id' => $metaSource->id,
            'source_name' => 'Meta',
            'budget' => $data['budget'] ?? null,
            'budget_text' => $data['budget_text'] ?? null,
            'preferred_location' => $data['preferred_location'] ?? null,
            'property_type' => $data['property_type'] ?? null,
            // Ad routing wins over Ad Set routing, which wins over the form-level default manager/project.
            'project_id' => $ad?->project_id ?? $adSet?->project_id ?? $data['project_id'] ?? null,
            'manager_id' => $routeManager?->id ?? $data['manager_id'] ?? null,
            'lead_status_id' => $defaultStatus->id,
            'meta_lead_id' => $metaLeadId ?: null,
            'campaign_name' => $data['campaign_name'] ?? null,
            'ad_set_name' => $adSetName,
            'ad_set_id' => $adSet?->id,
            'meta_adset_id' => $data['meta_adset_id'] ?? null,
            'ad_name' => $adName,
            'ad_id' => $ad?->id,
            'meta_ad_id' => $data['meta_ad_id'] ?? null,
            'form_name' => $data['form_name'] ?? null,
            'form_answers' => $data['form_answers'] ?? null,
            'is_duplicate_flagged' => $isDuplicateFlagged,
            'created_by' => $actor?->id,
        ]);

        LeadLogService::record(
            lead: $lead,
            actionType: 'meta_captured',
            oldValue: null,
            newValue: $defaultStatus->name,
            note: "Captured automatically from Meta Lead Ads (Campaign: " . ($lead->campaign_name ?? 'N/A') . ", Ad Set: " . ($lead->ad_set_name ?? 'N/A') . ", Ad: " . ($lead->ad_name ?? 'N/A') . ")"
                . ($routeManager ? ". Routed to manager {$routeManager->name} via {$routeSource}." : '.'),
            actor: $actor
        );

        // An agent fixed on the Ad (or, failing that, the Ad Set) wins; otherwise optional Round Robin (within the manager's agents)
        if ($routeAgent) {
            $this->assignmentService->assign(
                lead: $lead,
                manager: $routeManager,
                agent: $routeAgent,
                actor: null,
                note: "Assigned to {$routeAgent->name} via {$routeSource}"
            );
        } else {
            $this->assignmentService->autoAssignIfEnabled($lead);
        }

        // Send initial CAPI Lead event if NEW status is mapped to Lead
        $this->capiService->sendForStatus($lead, $defaultStatus, $actor);

        CrmSetting::setValue('meta_last_lead_received_at', now()->toIso8601String(), 'meta');

        return $lead->fresh(['status', 'manager', 'agent']);
    }
}
