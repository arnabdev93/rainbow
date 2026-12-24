<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\AdSet;
use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AdService
{
    public function __construct(
        protected LeadAssignmentService $assignmentService,
        protected AdSetService $adSetService
    ) {}

    /**
     * Find (or create) the Ad that an incoming Meta lead belongs to.
     * Match order: Meta ad id -> ad name (case-insensitive). Unknown ads are created unassigned so they
     * show up in the CRM and can be given a manager / agent.
     */
    public function resolveForIncoming(?string $metaAdId, ?string $name, ?AdSet $adSet = null, ?string $metaCampaignId = null, ?string $campaignName = null): ?Ad
    {
        $metaAdId = trim((string) $metaAdId) ?: null;
        $name = trim((string) $name) ?: null;

        if (! $metaAdId && ! $name) {
            return null;
        }

        $ad = $metaAdId ? Ad::where('meta_ad_id', $metaAdId)->first() : null;

        // A manually created ad (no Meta id yet) can be matched by name, then gets linked to the Meta id.
        if (! $ad && $name) {
            $ad = Ad::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($metaAdId, fn ($q) => $q->whereNull('meta_ad_id'))
                ->orderBy('id')
                ->first();
        }

        if ($ad) {
            $updates = [];
            if ($metaAdId && ! $ad->meta_ad_id) {
                $updates['meta_ad_id'] = $metaAdId;
            }
            if ($name && $name !== $metaAdId && ($ad->name === $ad->meta_ad_id || $ad->name === $metaAdId)) {
                $updates['name'] = $name; // upgrade a placeholder (id-as-name) to the real name
            }
            if ($adSet && ! $ad->ad_set_id) {
                $updates['ad_set_id'] = $adSet->id;
                $updates['meta_adset_id'] = $adSet->meta_adset_id;
            }
            if ($campaignName && ! $ad->campaign_name) {
                $updates['campaign_name'] = $campaignName;
            }
            if ($metaCampaignId && ! $ad->meta_campaign_id) {
                $updates['meta_campaign_id'] = $metaCampaignId;
            }
            if ($updates) {
                $ad->update($updates);
            }

            return $ad;
        }

        $attributes = [
            'name' => $name ?? $metaAdId,
            'ad_set_id' => $adSet?->id,
            'meta_adset_id' => $adSet?->meta_adset_id,
            'meta_campaign_id' => $metaCampaignId,
            'campaign_name' => $campaignName,
            'status' => 'ACTIVE',
            'source' => Ad::SOURCE_AUTO,
            'is_auto_assign_enabled' => true,
        ];

        if ($metaAdId) {
            return Ad::firstOrCreate(['meta_ad_id' => $metaAdId], $attributes);
        }

        return Ad::create($attributes);
    }

    /**
     * The manager a new lead from this ad must be routed to (null = this ad does not route; the Ad Set decides).
     * Blocked/inactive managers are ignored so leads never get stuck with someone who cannot work them.
     */
    public function routingManager(?Ad $ad): ?User
    {
        if (! $ad || ! $ad->is_auto_assign_enabled || ! $ad->manager_id) {
            return null;
        }

        return User::managers()->active()->find($ad->manager_id) ?: null;
    }

    /**
     * The agent a new lead must go to directly (skips round robin). Only valid when the agent is
     * active and still belongs to the routing manager; otherwise null and round robin applies.
     */
    public function routingAgent(?Ad $ad, ?User $manager): ?User
    {
        if (! $ad || ! $manager || ! $ad->agent_id) {
            return null;
        }

        return User::agents()->active()->where('manager_id', $manager->id)->find($ad->agent_id);
    }

    /** Attach existing leads (not linked to any ad yet) to this ad by Meta id or name. */
    public function linkExistingLeads(Ad $ad): int
    {
        return Lead::whereNull('ad_id')
            ->where(function ($q) use ($ad) {
                $q->whereRaw('LOWER(ad_name) = ?', [mb_strtolower($ad->name)]);
                if ($ad->meta_ad_id) {
                    $q->orWhere('meta_ad_id', $ad->meta_ad_id);
                }
            })
            ->update(['ad_id' => $ad->id]);
    }

    /**
     * Give the ad's manager (and agent, if set) every lead of this ad that has no manager and no agent yet.
     * Leads already owned by someone are never touched.
     */
    public function applyToExistingLeads(Ad $ad, ?User $actor = null): int
    {
        $manager = $this->routingManager($ad);
        if (! $manager) {
            return 0;
        }

        $agent = $this->routingAgent($ad, $manager);

        $count = 0;
        Lead::where('ad_id', $ad->id)
            ->whereNull('manager_id')
            ->whereNull('agent_id')
            ->each(function (Lead $lead) use ($manager, $agent, $ad, $actor, &$count) {
                $this->assignmentService->assign($lead, $manager, $agent, $actor, "Assigned via Ad \"{$ad->name}\"");
                $count++;
            });

        return $count;
    }

    public function unassignedLeadsCount(Ad $ad): int
    {
        return Lead::where('ad_id', $ad->id)->whereNull('manager_id')->whereNull('agent_id')->count();
    }

    /**
     * Pull ads from the Meta Marketing API (selected ad account, or all discovered ones).
     * Manager / agent / project / notes set in the CRM are never overwritten. Parent ad sets are
     * created (unassigned) when missing so every ad is linked to its ad set.
     *
     * @return array{created:int, updated:int, total:int}
     */
    public function syncFromMeta(): array
    {
        $token = trim((string) (CrmSetting::getValue('meta_oauth_user_token') ?: CrmSetting::getValue('meta_access_token', '')));
        if ($token === '') {
            throw new RuntimeException('Meta is not connected. Connect with Meta first (Meta Ads & CAPI page).');
        }

        $accountIds = [];
        $selected = trim((string) CrmSetting::getValue('meta_ad_account_id', ''));
        if ($selected !== '') {
            $accountIds[] = $selected;
        } else {
            foreach (CrmSetting::getJson('meta_discovered_ad_accounts', []) as $acct) {
                if (! empty($acct['id'])) {
                    $accountIds[] = (string) $acct['id'];
                }
            }
        }

        $accountIds = array_values(array_unique(array_map(
            fn ($id) => str_starts_with($id, 'act_') ? $id : 'act_' . $id,
            $accountIds
        )));

        if (empty($accountIds)) {
            throw new RuntimeException('No Meta Ad Account selected. Select an Ad Account on the Meta Ads & CAPI page.');
        }

        $version = trim((string) (CrmSetting::getValue('meta_graph_version') ?: config('services.meta.graph_version', 'v21.0'))) ?: 'v21.0';

        $created = 0;
        $updated = 0;
        $total = 0;

        foreach ($accountIds as $accountId) {
            $url = "https://graph.facebook.com/{$version}/{$accountId}/ads";
            $params = [
                'fields' => 'id,name,status,effective_status,adset_id,adset{name},campaign_id,campaign{name}',
                'limit' => 200,
                'effective_status' => json_encode(['ACTIVE']),// Only pull ads that are actually running (Meta's effective_status = ACTIVE)
                'access_token' => $token,
            ];

            for ($page = 0; $page < 50 && $url; $page++) {
                $res = Http::timeout(30)->get($url, $page === 0 ? $params : []);

                if (! $res->successful()) {
                    throw new RuntimeException("Meta API error for {$accountId}: " . ($res->json('error.message') ?? $res->body()));
                }
                foreach ($res->json('data') ?? [] as $row) {
                    if (empty($row['id'])) {
                        continue;
                    }
                    if (strtoupper((string) ($row['effective_status'] ?? $row['status'] ?? 'ACTIVE')) !== 'ACTIVE') {
                        continue;
                    }
                    $total++;
                    $this->upsertFromMeta($row, $accountId) ? $created++ : $updated++;
                }

                $url = $res->json('paging.next');
            }
        }

        CrmSetting::setValue('meta_ads_last_synced_at', now()->toIso8601String(), 'meta');

        return ['created' => $created, 'updated' => $updated, 'total' => $total];
    }

    /** @return bool true when a new Ad row was created */
    protected function upsertFromMeta(array $row, string $accountId): bool
    {
        $metaId = (string) $row['id'];
        $name = trim((string) ($row['name'] ?? '')) ?: $metaId;

        $adSet = $this->adSetService->resolveForIncoming(
            $row['adset_id'] ?? null,
            $row['adset']['name'] ?? null,
            $row['campaign_id'] ?? null,
            $row['campaign']['name'] ?? null
        );

        $data = [
            'name' => $name,
            'ad_set_id' => $adSet?->id,
            'meta_adset_id' => $row['adset_id'] ?? null,
            'meta_campaign_id' => $row['campaign_id'] ?? ($row['campaign']['id'] ?? null),
            'campaign_name' => $row['campaign']['name'] ?? null,
            'ad_account_id' => $accountId,
            'status' => strtoupper((string) ($row['effective_status'] ?? $row['status'] ?? 'ACTIVE')),
            'source' => Ad::SOURCE_META,
            'last_synced_at' => now(),
        ];

        $ad = Ad::where('meta_ad_id', $metaId)->first();

        // Link a manually created / auto-created ad that has the same name but no Meta id yet.
        if (! $ad) {
            $ad = Ad::whereNull('meta_ad_id')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orderBy('id')
                ->first();
        }

        if ($ad) {
            // Keep CRM-side values when Meta did not return them.
            $data['campaign_name'] = $data['campaign_name'] ?? $ad->campaign_name;
            $data['ad_set_id'] = $data['ad_set_id'] ?? $ad->ad_set_id;
            $ad->update($data + ['meta_ad_id' => $metaId]);
            $this->linkExistingLeads($ad);

            return false;
        }

        $ad = Ad::create($data + ['meta_ad_id' => $metaId, 'is_auto_assign_enabled' => true]);
        $this->linkExistingLeads($ad);

        return true;
    }
}
