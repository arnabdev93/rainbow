<?php

namespace App\Services;

use App\Models\CapiEventLog;
use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Throwable;

class MetaCapiService
{
    public function sendForStatus(Lead $lead, LeadStatus $status, ?User $actor = null): ?CapiEventLog
    {
        if (! $lead->isFromMeta()) {
            return null;
        }

        $eventName = $status->capi_event;
        if (! $eventName) {
            return null;
        }

        $eventId = sprintf('tpd_%d_%s', $lead->id, strtolower(preg_replace('/\s+/', '_', $eventName)));

        // CAPI-FR-4: Each event is sent once per lead and event type
        $existing = CapiEventLog::where('event_id', $eventId)->first();
        if ($existing && in_array($existing->delivery_status, [CapiEventLog::STATUS_SENT, CapiEventLog::STATUS_SIMULATED], true)) {
            return $existing;
        }

        $pixelId = trim((string) CrmSetting::getValue('meta_pixel_id', ''));
        $accessToken = trim((string) CrmSetting::getValue('meta_access_token', ''));
        $testEventCode = trim((string) CrmSetting::getValue('meta_test_event_code', ''));
        $capiEnabled = CrmSetting::getBool('meta_capi_enabled', true);

        if (! $capiEnabled) {
            return null;
        }

        $payload = $this->buildPayload($lead, $eventName, $eventId, $testEventCode);

        $eventLog = $existing ?? CapiEventLog::create([
            'lead_id' => $lead->id,
            'lead_status_id' => $status->id,
            'event_id' => $eventId,
            'event_name' => $eventName,
            'pixel_id' => $pixelId ?: 'TEST_PIXEL_NOT_CONFIGURED',
            'payload' => $payload,
            'delivery_status' => CapiEventLog::STATUS_PENDING,
            'attempts' => 0,
        ]);

        return $this->dispatchEvent($eventLog, $lead, $pixelId, $accessToken, $actor);
    }

    public function retry(CapiEventLog $eventLog, ?User $actor = null): CapiEventLog
    {
        $pixelId = trim((string) CrmSetting::getValue('meta_pixel_id', ''));
        $accessToken = trim((string) CrmSetting::getValue('meta_access_token', ''));

        return $this->dispatchEvent($eventLog, $eventLog->lead, $pixelId, $accessToken, $actor);
    }

    protected function dispatchEvent(
        CapiEventLog $eventLog,
        Lead $lead,
        string $pixelId,
        string $accessToken,
        ?User $actor = null
    ): CapiEventLog {
        $eventLog->attempts = $eventLog->attempts + 1;

        if ($pixelId === '' || $accessToken === '') {
            $eventLog->update([
                'delivery_status' => CapiEventLog::STATUS_SIMULATED,
                'http_status' => 200,
                'response_body' => json_encode([
                    'mode' => 'simulated',
                    'message' => 'Meta Pixel ID / Access Token not yet configured. Payload hashed and logged locally for verification.',
                ]),
                'sent_at' => now(),
            ]);

            LeadLogService::record(
                lead: $lead,
                actionType: 'capi_event_sent',
                oldValue: null,
                newValue: $eventLog->event_name,
                note: "CAPI event '{$eventLog->event_name}' queued/simulated (configure Meta Pixel ID & Access Token in Settings to send live).",
                actor: $actor,
                alsoAudit: false
            );

            return $eventLog->fresh();
        }

        try {
            $apiVersion = CrmSetting::getValue('meta_graph_version', 'v21.0') ?: 'v21.0';
            $url = "https://graph.facebook.com/{$apiVersion}/{$pixelId}/events";

            $response = Http::timeout(15)
                ->withQueryParameters(['access_token' => $accessToken])
                ->post($url, $eventLog->payload);

            if ($response->successful()) {
                $eventLog->update([
                    'delivery_status' => CapiEventLog::STATUS_SENT,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                    'sent_at' => now(),
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'capi_event_sent',
                    oldValue: null,
                    newValue: $eventLog->event_name,
                    note: "Meta CAPI event '{$eventLog->event_name}' delivered successfully (HTTP {$response->status()}).",
                    actor: $actor,
                    alsoAudit: false
                );
            } else {
                $eventLog->update([
                    'delivery_status' => CapiEventLog::STATUS_FAILED,
                    'http_status' => $response->status(),
                    'response_body' => $response->body(),
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'capi_event_failed',
                    oldValue: null,
                    newValue: $eventLog->event_name,
                    note: "Meta CAPI event '{$eventLog->event_name}' failed (HTTP {$response->status()}). Retry available in CAPI logs.",
                    actor: $actor,
                    alsoAudit: false
                );
            }
        } catch (Throwable $e) {
            $eventLog->update([
                'delivery_status' => CapiEventLog::STATUS_FAILED,
                'http_status' => 0,
                'response_body' => $e->getMessage(),
            ]);

            LeadLogService::record(
                lead: $lead,
                actionType: 'capi_event_failed',
                oldValue: null,
                newValue: $eventLog->event_name,
                note: "Meta CAPI network error: {$e->getMessage()}",
                actor: $actor,
                alsoAudit: false
            );
        }

        return $eventLog->fresh();
    }

    /**
     * CAPI-FR-3 & CAPI-FR-7: Hash personal data (SHA-256) before leaving the system.
     */
    protected function buildPayload(Lead $lead, string $eventName, string $eventId, string $testEventCode = ''): array
    {
        $userData = [
            'lead_id' => $lead->meta_lead_id,
        ];

        $digitsPhone = PhoneNormalizer::digitsOnly($lead->phone);
        if ($digitsPhone !== '') {
            $userData['ph'] = [hash('sha256', $digitsPhone)];
        }

        if ($lead->email) {
            $normalizedEmail = strtolower(trim($lead->email));
            $userData['em'] = [hash('sha256', $normalizedEmail)];
        }

        $event = [
            'event_name' => $eventName,
            'event_time' => now()->timestamp,
            'event_id' => $eventId,
            'action_source' => 'system_generated',
            'user_data' => $userData,
            'custom_data' => [
                'event_source' => 'crm',
                'lead_event_source' => 'Rainbow Properties CRM',
                'currency' => 'AED',
                'value' => $lead->budget ? (float) $lead->budget : 0,
                'property_type' => $lead->property_type,
                'preferred_location' => $lead->preferred_location,
            ],
        ];

        $payload = ['data' => [$event]];

        if ($testEventCode !== '') {
            $payload['test_event_code'] = $testEventCode;
        }

        return $payload;
    }
}
