<?php

namespace App\Http\Controllers;

use App\Models\CrmSetting;
use App\Services\AuditService;
use App\Services\MetaLeadService;
use App\Services\MetaOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class MetaOAuthController extends Controller
{
    public function __construct(
        protected MetaOAuthService $oauthService
    ) {}

    public function saveAppCredentials(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'meta_app_id' => ['required', 'string', 'max:100'],
            'meta_app_secret' => ['nullable', 'string', 'max:200'],
            'meta_graph_version' => ['nullable', 'string', 'max:20'],
        ]);

        CrmSetting::setValue('meta_app_id', trim($validated['meta_app_id']), 'meta');
        if (! empty($validated['meta_app_secret'])) {
            CrmSetting::setValue('meta_app_secret', trim($validated['meta_app_secret']), 'meta');
        }
        if (! empty($validated['meta_graph_version'])) {
            CrmSetting::setValue('meta_graph_version', trim($validated['meta_graph_version']), 'meta');
        }

        AuditService::record('Settings', null, 'Meta App Credentials', 'updated');

        return back()->with('success', 'Meta App credentials saved. You can now click "Connect with Meta".');
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (! $this->oauthService->isAppConfigured()) {
            return redirect()->route('settings.meta')
                ->withErrors(['meta' => 'Please enter your Meta App ID and App Secret first (or set META_APP_ID and META_APP_SECRET in .env).']);
        }

        $state = Str::random(40);
        $isPopup = $request->boolean('popup');
        $request->session()->put('meta_oauth_state', $state);
        $request->session()->put('meta_oauth_popup', $isPopup);

        return redirect()->away($this->oauthService->buildAuthorizationUrl($state, $isPopup));
    }

    public function callback(Request $request): RedirectResponse|\Illuminate\View\View
    {
        $isPopup = (bool) $request->session()->pull('meta_oauth_popup', false);

        if ($request->filled('error')) {
            $reason = (string) ($request->query('error_description') ?? $request->query('error'));
            if ($isPopup) {
                return view('settings.meta-popup-callback', [
                    'payload' => [
                        'type' => 'META_OAUTH_COMPLETE',
                        'success' => false,
                        'error' => "Meta login was canceled or denied: {$reason}",
                    ],
                ]);
            }

            return redirect()->route('settings.meta')
                ->withErrors(['meta' => "Meta login was canceled or denied: {$reason}"]);
        }

        $expectedState = $request->session()->pull('meta_oauth_state');
        if (! $expectedState || ! hash_equals((string) $expectedState, (string) $request->query('state'))) {
            if ($isPopup) {
                return view('settings.meta-popup-callback', [
                    'payload' => [
                        'type' => 'META_OAUTH_COMPLETE',
                        'success' => false,
                        'error' => 'Invalid Meta OAuth state. Please try connecting again.',
                    ],
                ]);
            }

            return redirect()->route('settings.meta')
                ->withErrors(['meta' => 'Invalid Meta OAuth state. Please try connecting again.']);
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            if ($isPopup) {
                return view('settings.meta-popup-callback', [
                    'payload' => [
                        'type' => 'META_OAUTH_COMPLETE',
                        'success' => false,
                        'error' => 'Meta did not return an authorization code.',
                    ],
                ]);
            }

            return redirect()->route('settings.meta')
                ->withErrors(['meta' => 'Meta did not return an authorization code.']);
        }

        try {
            $tokenData = $this->oauthService->exchangeCodeForLongLivedToken($code);
            $summary = $this->oauthService->discoverAndStoreAssets($tokenData['access_token']);

            AuditService::record('Settings', null, 'Meta OAuth Connection', 'connected', null, [
                'meta_user' => $summary['user']['name'] ?? 'Unknown',
                'pages' => $summary['pages_count'],
                'ad_accounts' => $summary['ad_accounts_count'],
                'pixels' => $summary['pixels_count'],
            ]);

            if ($isPopup) {
                return view('settings.meta-popup-callback', [
                    'payload' => [
                        'type' => 'META_OAUTH_COMPLETE',
                        'success' => true,
                        'user_name' => $summary['user']['name'] ?? 'Meta Business User',
                        'pages' => CrmSetting::getJson('meta_discovered_pages', []),
                        'ad_accounts' => CrmSetting::getJson('meta_discovered_ad_accounts', []),
                        'pixels' => CrmSetting::getJson('meta_discovered_pixels', []),
                        'selected_page_id' => CrmSetting::getValue('meta_page_id', ''),
                        'selected_ad_account_id' => CrmSetting::getValue('meta_ad_account_id', ''),
                        'selected_pixel_id' => CrmSetting::getValue('meta_pixel_id', ''),
                    ],
                ]);
            }

            return redirect()->route('settings.meta')->with(
                'success',
                "Connected with Meta as {$summary['user']['name']}! Discovered {$summary['pages_count']} Page(s), {$summary['ad_accounts_count']} Ad Account(s), and {$summary['pixels_count']} Pixel(s)."
            );
        } catch (Throwable $e) {
            CrmSetting::setValue('meta_last_error', $e->getMessage(), 'meta');

            if ($isPopup) {
                return view('settings.meta-popup-callback', [
                    'payload' => [
                        'type' => 'META_OAUTH_COMPLETE',
                        'success' => false,
                        'error' => 'Meta connection failed: ' . $e->getMessage(),
                    ],
                ]);
            }

            return redirect()->route('settings.meta')
                ->withErrors(['meta' => 'Meta connection failed: ' . $e->getMessage()]);
        }
    }

    public function selectAssets(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'meta_page_id' => ['nullable', 'string', 'max:100'],
            'meta_ad_account_id' => ['nullable', 'string', 'max:100'],
            'meta_pixel_id' => ['nullable', 'string', 'max:100'],
            'meta_test_event_code' => ['nullable', 'string', 'max:100'],
        ]);

        $pages = CrmSetting::getJson('meta_discovered_pages', []);
        $selectedPage = collect($pages)->firstWhere('id', $validated['meta_page_id'] ?? '');

        $subscribed = false;
        if ($selectedPage) {
            $subscribed = $this->oauthService->selectPageAndSubscribe($selectedPage);
        } elseif (! empty($validated['meta_page_id'])) {
            CrmSetting::setValue('meta_page_id', $validated['meta_page_id'], 'meta');
        }

        CrmSetting::setValue('meta_ad_account_id', $validated['meta_ad_account_id'] ?? '', 'meta');
        CrmSetting::setValue('meta_pixel_id', $validated['meta_pixel_id'] ?? '', 'meta');
        CrmSetting::setValue('meta_test_event_code', $validated['meta_test_event_code'] ?? '', 'meta');
        CrmSetting::setValue('meta_capi_enabled', $request->boolean('meta_capi_enabled') ? '1' : '0', 'meta');

        AuditService::record('Settings', null, 'Meta Assets Selected', 'updated', null, [
            'page_id' => $validated['meta_page_id'] ?? '',
            'ad_account_id' => $validated['meta_ad_account_id'] ?? '',
            'pixel_id' => $validated['meta_pixel_id'] ?? '',
            'webhook_subscribed' => $subscribed,
        ]);

        $msg = 'Meta Page, Ad Account & Pixel saved.';
        if ($selectedPage) {
            $msg .= $subscribed ? ' Facebook Page automatically subscribed to Lead Ads webhook!' : ' (Webhook subscription needs HTTPS callback verified in Meta App Dashboard.)';
        }

        return back()->with('success', $msg);
    }

    public function syncMissedLeads(Request $request, MetaLeadService $metaLeadService): RedirectResponse
    {
        try {
            $count = $this->oauthService->syncMissedLeads($metaLeadService, $request->input('form_id'));

            AuditService::record('Settings', null, 'Meta Missed Leads Sync', 'synced', null, ['imported' => $count]);

            return back()->with('success', "Meta sync completed. Imported {$count} new/missed lead(s).");
        } catch (Throwable $e) {
            return back()->withErrors(['meta' => 'Sync failed: ' . $e->getMessage()]);
        }
    }

    public function updateFormConfig(Request $request, \App\Models\MetaForm $metaForm): RedirectResponse
    {
        $validated = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'field_mapping' => ['nullable', 'array'],
        ]);

        $old = $metaForm->only(['is_sync_enabled', 'project_id', 'manager_id', 'field_mapping']);

        $metaForm->update([
            'is_sync_enabled' => $request->boolean('is_sync_enabled'),
            'project_id' => $validated['project_id'] ?: null,
            'manager_id' => $validated['manager_id'] ?: null,
            'field_mapping' => $validated['field_mapping'] ?? null,
        ]);

        AuditService::record(
            'MetaForm',
            $metaForm->id,
            $metaForm->name,
            'updated',
            $old,
            $metaForm->only(['is_sync_enabled', 'project_id', 'manager_id', 'field_mapping'])
        );

        return back()->with('success', "Form '{$metaForm->name}' routing and field mapping saved.");
    }

    public function disconnect(): RedirectResponse
    {
        $this->oauthService->disconnect();
        AuditService::record('Settings', null, 'Meta OAuth Connection', 'disconnected');

        return back()->with('success', 'Disconnected from Meta Business.');
    }
}
