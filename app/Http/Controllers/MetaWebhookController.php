<?php

namespace App\Http\Controllers;

use App\Models\CapiEventLog;
use App\Models\CrmSetting;
use App\Services\MetaCapiService;
use App\Services\MetaLeadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class MetaWebhookController extends Controller
{
    /**
     * META-FR-2: Webhook verification handshake (GET /webhooks/meta-leads).
     */
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        $expectedToken = CrmSetting::getValue('meta_verify_token', 'tpd_meta_verify_2026');

        if ($mode === 'subscribe' && hash_equals((string) $expectedToken, (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /**
     * META-FR-2: Receive Meta Lead Ads webhook push (POST /webhooks/meta-leads).
     */
    public function handle(Request $request, MetaLeadService $metaLeadService): JsonResponse
    {
        $appSecret = trim((string) CrmSetting::getValue('meta_app_secret', ''));
        if ($appSecret !== '') {
            $signature = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $appSecret);
            if (! hash_equals($expected, $signature)) {
                Log::warning('Meta webhook rejected due to invalid X-Hub-Signature-256');

                return response()->json(['error' => 'Invalid signature'], 403);
            }
        }
        \Log::info("WebhookHandle::processWebhookPayload::");
        $leads = $metaLeadService->processWebhookPayload($request->all());
        \Log::info("WebhookHandle::",[
            'status' => 'ok',
            'ingested' => count($leads),
        ]);
        return response()->json([
            'status' => 'ok',
            'ingested' => count($leads),
        ]);
    }

    /**
     * Super Admin tool to simulate a real-time Meta Lead Ad submission end-to-end.
     */
    public function simulateLead(Request $request, MetaLeadService $metaLeadService): RedirectResponse
    {
        $validated = $request->validate([
            'client_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'budget' => ['nullable', 'string', 'max:80'],
            'preferred_location' => ['nullable', 'string', 'max:120'],
            'property_type' => ['nullable', 'string', 'max:80'],
            'campaign_name' => ['nullable', 'string', 'max:150'],
            'ad_set_name' => ['nullable', 'string', 'max:150'],
            'ad_name' => ['nullable', 'string', 'max:150'],
        ]);

        $leadgenId = 'meta_sim_' . now()->format('YmdHis') . '_' . random_int(100, 999);

        $payload = [
            'entry' => [[
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => [
                        'leadgen_id' => $leadgenId,
                        'campaign_name' => $validated['campaign_name'] ?: 'Rainbow Properties Meta Live Campaign',
                        'adset_name' => $validated['ad_set_name'] ?: 'UAE Property Buyers',
                        'ad_name' => $validated['ad_name'] ?: 'Luxury Residences Reel',
                        'form_name' => 'Rainbow Properties Instant Property Form',
                        'field_data' => [
                            ['name' => 'full_name', 'values' => [$validated['client_name']]],
                            ['name' => 'phone_number', 'values' => [$validated['phone']]],
                            ['name' => 'email', 'values' => [$validated['email'] ?? '']],
                            ['name' => 'budget', 'values' => [$validated['budget'] ?? '2500000']],
                            ['name' => 'preferred_location', 'values' => [$validated['preferred_location'] ?? 'Dubai Marina']],
                            ['name' => 'property_type', 'values' => [$validated['property_type'] ?? 'Apartment']],
                        ],
                    ],
                ]],
            ]],
        ];

        $leads = $metaLeadService->processWebhookPayload($payload);

        if (empty($leads)) {
            return back()->with('warning', 'Simulated lead was skipped (check duplicate phone rules).');
        }

        return redirect()->route('leads.show', $leads[0])
            ->with('success', "Simulated Meta Lead {$leads[0]->lead_code} captured automatically! Initial Meta CAPI 'Lead' event logged.");
    }

    public function retryCapi(Request $request, CapiEventLog $capiEventLog, MetaCapiService $capiService): RedirectResponse
    {
        $capiService->retry($capiEventLog, $request->user());

        return back()->with('success', "Retry executed for CAPI event {$capiEventLog->event_name} (status: {$capiEventLog->fresh()->delivery_status}).");
    }
}
