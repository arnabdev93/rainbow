<?php

namespace App\Services;

use App\Models\CrmSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MetaOAuthService
{
    public function appId(): string
    {
        return trim((string) (CrmSetting::getValue('meta_app_id') ?: config('services.meta.app_id', '')));
    }

    public function appSecret(): string
    {
        return trim((string) (CrmSetting::getValue('meta_app_secret') ?: config('services.meta.app_secret', '')));
    }

    public function graphVersion(): string
    {
        return trim((string) (CrmSetting::getValue('meta_graph_version') ?: config('services.meta.graph_version', 'v21.0')));
    }

    public function isAppConfigured(): bool
    {
        return $this->appId() !== '' && $this->appSecret() !== '';
    }

    public function isConnected(): bool
    {
        return trim((string) CrmSetting::getValue('meta_oauth_user_token', '')) !== '';
    }

    public function redirectUri(): string
    {
        return route('settings.meta.oauth.callback');
    }

    public function buildAuthorizationUrl(string $state, bool $popup = false): string
    {
        $scopes = [
            'pages_show_list',
            'pages_read_engagement',
            'pages_manage_metadata',
            'leads_retrieval',
            'ads_read',
            'business_management',
        ];

        $params = [
            'client_id' => $this->appId(),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'scope' => implode(',', $scopes),
            'response_type' => 'code',
        ];

        if ($popup) {
            $params['display'] = 'popup';
        }

        $query = http_build_query($params);

        return "https://www.facebook.com/{$this->graphVersion()}/dialog/oauth?{$query}";
    }

    public function exchangeCodeForLongLivedToken(string $code): array
    {
        $version = $this->graphVersion();

        // Step 1: Exchange authorization code for short-lived token
        $shortRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'client_id' => $this->appId(),
            'client_secret' => $this->appSecret(),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]);

        if (! $shortRes->successful() || empty($shortRes->json('access_token'))) {
            throw new RuntimeException('Meta OAuth token exchange failed: ' . ($shortRes->json('error.message') ?? $shortRes->body()));
        }

        $shortToken = (string) $shortRes->json('access_token');

        // Step 2: Upgrade to Long-Lived User Token (~60 days)
        $longRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->appId(),
            'client_secret' => $this->appSecret(),
            'fb_exchange_token' => $shortToken,
        ]);

        if ($longRes->successful() && ! empty($longRes->json('access_token'))) {
            return [
                'access_token' => (string) $longRes->json('access_token'),
                'expires_in' => (int) ($longRes->json('expires_in') ?? 5184000),
            ];
        }

        return [
            'access_token' => $shortToken,
            'expires_in' => (int) ($shortRes->json('expires_in') ?? 3600),
        ];
    }

    public function discoverAndStoreAssets(string $userAccessToken): array
    {
        $version = $this->graphVersion();

        // 1. Profile info
        $me = Http::timeout(15)->get("https://graph.facebook.com/{$version}/me", [
            'fields' => 'id,name',
            'access_token' => $userAccessToken,
        ])->json() ?? [];

        // 2. Facebook Pages (with non-expiring Page Access Tokens)
        $pagesRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/me/accounts", [
            'fields' => 'id,name,category,access_token',
            'limit' => 100,
            'access_token' => $userAccessToken,
        ]);
        $pages = $pagesRes->successful() ? ($pagesRes->json('data') ?? []) : [];

        // 3. Ad Accounts
        $adAccountsRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/me/adaccounts", [
            'fields' => 'id,account_id,name,account_status',
            'limit' => 100,
            'access_token' => $userAccessToken,
        ]);
        $adAccounts = $adAccountsRes->successful() ? ($adAccountsRes->json('data') ?? []) : [];

        // 4. Pixels / Datasets across discovered Ad Accounts
        $pixels = [];
        foreach (array_slice($adAccounts, 0, 10) as $acct) {
            $acctId = $acct['id'] ?? null;
            if (! $acctId) {
                continue;
            }
            $pxRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/{$acctId}/adspixels", [
                'fields' => 'id,name',
                'limit' => 50,
                'access_token' => $userAccessToken,
            ]);
            if ($pxRes->successful()) {
                foreach ($pxRes->json('data') ?? [] as $px) {
                    $pixels[$px['id']] = [
                        'id' => $px['id'],
                        'name' => $px['name'] ?? ('Pixel ' . $px['id']),
                        'ad_account_id' => $acctId,
                        'ad_account_name' => $acct['name'] ?? $acctId,
                    ];
                }
            }
        }
        $pixels = array_values($pixels);

        // Save discovered assets
        CrmSetting::setValue('meta_oauth_user_id', $me['id'] ?? '', 'meta');
        CrmSetting::setValue('meta_oauth_user_name', $me['name'] ?? 'Meta Business User', 'meta');
        CrmSetting::setValue('meta_oauth_user_token', $userAccessToken, 'meta');
        CrmSetting::setValue('meta_access_token', $userAccessToken, 'meta');
        CrmSetting::setValue('meta_oauth_connected_at', now()->toIso8601String(), 'meta');
        CrmSetting::setValue('meta_discovered_pages', $pages, 'meta');
        CrmSetting::setValue('meta_discovered_ad_accounts', $adAccounts, 'meta');
        CrmSetting::setValue('meta_discovered_pixels', $pixels, 'meta');
        CrmSetting::setValue('meta_last_error', '', 'meta');

        // Auto-select first Page, Ad Account, and Pixel if not already selected
        $selectedPage = $pages[0] ?? null;
        if ($selectedPage) {
            $this->selectPageAndSubscribe($selectedPage);
        }

        if (! empty($adAccounts[0]['id'])) {
            CrmSetting::setValue('meta_ad_account_id', $adAccounts[0]['id'], 'meta');
        }

        if (! empty($pixels[0]['id'])) {
            CrmSetting::setValue('meta_pixel_id', $pixels[0]['id'], 'meta');
        }

        return [
            'user' => $me,
            'pages_count' => count($pages),
            'ad_accounts_count' => count($adAccounts),
            'pixels_count' => count($pixels),
        ];
    }

    public function selectPageAndSubscribe(array $page): bool
    {
        $pageId = (string) ($page['id'] ?? '');
        $pageToken = (string) ($page['access_token'] ?? '');
        $pageName = (string) ($page['name'] ?? '');

        if ($pageId === '') {
            return false;
        }

        CrmSetting::setValue('meta_page_id', $pageId, 'meta');
        CrmSetting::setValue('meta_page_name', $pageName, 'meta');
        if ($pageToken !== '') {
            CrmSetting::setValue('meta_page_access_token', $pageToken, 'meta');
        }

        $subscribed = false;
        if ($pageToken !== '') {
            $version = $this->graphVersion();
            $subRes = Http::timeout(15)->post("https://graph.facebook.com/{$version}/{$pageId}/subscribed_apps", [
                'subscribed_fields' => 'leadgen',
                'access_token' => $pageToken,
            ]);

            $subscribed = $subRes->successful() && (bool) $subRes->json('success', false);
            CrmSetting::setValue('meta_webhook_subscribed', $subscribed ? '1' : '0', 'meta');

            if (! $subscribed) {
                CrmSetting::setValue('meta_last_error', 'Page webhook subscription failed: ' . ($subRes->json('error.message') ?? $subRes->body()), 'meta');
            }

            // Fetch leadgen forms (including exact form questions for per-form mapping)
            $formsRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/{$pageId}/leadgen_forms", [
                'fields' => 'id,name,status,leads_count,questions',
                'limit' => 50,
                'access_token' => $pageToken,
            ]);
            if ($formsRes->successful()) {
                $formsData = $formsRes->json('data') ?? [];
                CrmSetting::setValue('meta_lead_forms', $formsData, 'meta');

                foreach ($formsData as $f) {
                    if (empty($f['id'])) {
                        continue;
                    }
                    \App\Models\MetaForm::updateOrCreate(
                        ['meta_form_id' => (string) $f['id']],
                        [
                            'meta_page_id' => $pageId,
                            'name' => (string) ($f['name'] ?? $f['id']),
                            'status' => (string) ($f['status'] ?? 'ACTIVE'),
                            'leads_count' => (int) ($f['leads_count'] ?? 0),
                            'questions' => $f['questions'] ?? null,
                        ]
                    );
                }
            }
        }

        return $subscribed;
    }

    public function syncMissedLeads(MetaLeadService $metaLeadService, ?string $formId = null): int
    {
        $pageToken = trim((string) CrmSetting::getValue('meta_page_access_token', ''));
        if ($pageToken === '') {
            throw new RuntimeException('No connected Facebook Page access token found. Connect with Meta first.');
        }

        $targetForms = \App\Models\MetaForm::query()
            ->when($formId, fn ($q) => $q->where('meta_form_id', $formId))
            ->when(! $formId, fn ($q) => $q->where('is_sync_enabled', true))
            ->get();

        $version = $this->graphVersion();
        $imported = 0;

        foreach ($targetForms as $form) {
            if (! $form->is_sync_enabled && ! $formId) {
                continue;
            }

            $fId = $form->meta_form_id;
            $res = Http::timeout(20)->get("https://graph.facebook.com/{$version}/{$fId}/leads", [
                'fields' => 'id,created_time,ad_id,ad_name,adset_id,adset_name,campaign_id,campaign_name,form_id,field_data',
                'limit' => 50,
                'access_token' => $pageToken,
            ]);

            if (! $res->successful()) {
                continue;
            }

            foreach ($res->json('data') ?? [] as $rawLead) {
                $rawLead['form_id'] = $fId;
                $rawLead['form_name'] = $form->name;
                $leadgenId = (string) ($rawLead['id'] ?? '');
                if ($leadgenId === '') {
                    continue;
                }

                $normalized = $metaLeadService->fetchLeadFromGraphApi($leadgenId, $rawLead);
                if ($normalized) {
                    $before = \App\Models\Lead::where('meta_lead_id', $leadgenId)->exists();
                    $lead = $metaLeadService->ingestMetaLead($normalized);
                    if ($lead && ! $before) {
                        $imported++;
                    }
                }
            }

            $form->update(['last_synced_at' => now()]);
        }

        return $imported;
    }

    public function disconnect(): void
    {
        foreach ([
            'meta_oauth_user_id',
            'meta_oauth_user_name',
            'meta_oauth_user_token',
            'meta_oauth_connected_at',
            'meta_page_id',
            'meta_page_name',
            'meta_page_access_token',
            'meta_ad_account_id',
            'meta_pixel_id',
            'meta_access_token',
            'meta_webhook_subscribed',
            'meta_discovered_pages',
            'meta_discovered_ad_accounts',
            'meta_discovered_pixels',
            'meta_lead_forms',
        ] as $key) {
            CrmSetting::setValue($key, '', 'meta');
        }
    }
}
