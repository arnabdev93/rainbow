<?php

namespace App\Services;

use App\Models\AdSet;
use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AdSetService
{
    public function __construct(protected LeadAssignmentService $assignmentService) {}

    /**
     * Find (or create) the AdSet that an incoming Meta lead belongs to.
     * Match order: Meta ad set id -> ad set name (case-insensitive). Unknown ad sets are created
     * unassigned so they show up in the CRM and can be given a manager.
     */
    public function resolveForIncoming(?string $metaAdsetId, ?string $name, ?string $metaCampaignId = null, ?string $campaignName = null): ?AdSet
    {
        $metaAdsetId = trim((string) $metaAdsetId) ?: null;
        $name = trim((string) $name) ?: null;

        if (! $metaAdsetId && ! $name) {
            return null;
        }

        $adSet = $metaAdsetId ? AdSet::where('meta_adset_id', $metaAdsetId)->first() : null;

        // A manually created ad set (no Meta id yet) can be matched by name, then gets linked to the Meta id.
        if (! $adSet && $name) {
            $adSet = AdSet::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($metaAdsetId, fn ($q) => $q->whereNull('meta_adset_id'))
                ->orderBy('id')
                ->first();
        }

        if ($adSet) {
            $updates = [];
            if ($metaAdsetId && ! $adSet->meta_adset_id) {
                $updates['meta_adset_id'] = $metaAdsetId;
            }
            if ($name && $name !== $metaAdsetId && ($adSet->name === $adSet->meta_adset_id || $adSet->name === $metaAdsetId)) {
                $updates['name'] = $name; // upgrade a placeholder (id-as-name) to the real name
            }
            if ($campaignName && ! $adSet->campaign_name) {
                $updates['campaign_name'] = $campaignName;
            }
            if ($metaCampaignId && ! $adSet->meta_campaign_id) {
                $updates['meta_campaign_id'] = $metaCampaignId;
            }
            if ($updates) {
                $adSet->update($updates);
            }

            return $adSet;
        }

        $attributes = [
            'name' => $name ?? $metaAdsetId,
            'meta_campaign_id' => $metaCampaignId,
            'campaign_name' => $campaignName,
            'status' => 'ACTIVE',
            'source' => AdSet::SOURCE_AUTO,
            'is_auto_assign_enabled' => true,
        ];

        if ($metaAdsetId) {
            return AdSet::firstOrCreate(['meta_adset_id' => $metaAdsetId], $attributes);
        }

        return AdSet::create($attributes);
    }

    /**
     * The manager a new lead from this ad set must be routed to (null = no routing).
     * Blocked/inactive managers are ignored so leads never get stuck with someone who cannot work them.
     */
    public function routingManager(?AdSet $adSet): ?User
    {
        if (! $adSet || ! $adSet->is_auto_assign_enabled || ! $adSet->manager_id) {
            return null;
        }

        $manager = User::managers()->active()->find($adSet->manager_id);

        return $manager ?: null;
    }

    /**
     * The agent a new lead must go to directly (skips round robin). Only valid when the agent is
     * active and still belongs to the routing manager; otherwise null and round robin applies.
     */
    public function routingAgent(?AdSet $adSet, ?User $manager): ?User
    {
        if (! $adSet || ! $manager || ! $adSet->agent_id) {
            return null;
        }

        return User::agents()->active()->where('manager_id', $manager->id)->find($adSet->agent_id);
    }

    /**
     * Attach existing leads (that are not linked to any ad set yet) to this ad set by Meta id or name.
     */
    public function linkExistingLeads(AdSet $adSet): int
    {
        return Lead::whereNull('ad_set_id')
            ->where(function ($q) use ($adSet) {
                $q->whereRaw('LOWER(ad_set_name) = ?', [mb_strtolower($adSet->name)]);
                if ($adSet->meta_adset_id) {
                    $q->orWhere('meta_adset_id', $adSet->meta_adset_id);
                }
            })
            ->update(['ad_set_id' => $adSet->id]);
    }

    /**
     * Give the ad set's manager every lead of this ad set that has no manager and no agent yet.
     * Leads already owned by someone are never touched.
     */
    public function applyManagerToExistingLeads(AdSet $adSet, ?User $actor = null): int
    {
        $manager = $this->routingManager($adSet);
        if (! $manager) {
            return 0;
        }

        $agent = $this->routingAgent($adSet, $manager);

        $count = 0;
        Lead::where('ad_set_id', $adSet->id)
            ->whereNull('manager_id')
            ->whereNull('agent_id')
            ->each(function (Lead $lead) use ($manager, $agent, $adSet, $actor, &$count) {
                $this->assignmentService->assign($lead, $manager, $agent, $actor, "Assigned via Ad Set \"{$adSet->name}\"");
                $count++;
            });

        return $count;
    }

    public function unassignedLeadsCount(AdSet $adSet): int
    {
        return Lead::where('ad_set_id', $adSet->id)->whereNull('manager_id')->whereNull('agent_id')->count();
    }

    /**
     * Pull ad sets from the Meta Marketing API (selected ad account, or all discovered ones).
     * Manager / project / notes set in the CRM are never overwritten.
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
            $url = "https://graph.facebook.com/{$version}/{$accountId}/adsets";
            $params = [
                'fields' => 'id,name,status,effective_status,campaign_id,campaign{name}',
                'limit' => 200,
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
                    $total++;
                    $this->upsertFromMeta($row, $accountId) ? $created++ : $updated++;
                }

                $url = $res->json('paging.next');
            }
        }

        CrmSetting::setValue('meta_adsets_last_synced_at', now()->toIso8601String(), 'meta');

        return ['created' => $created, 'updated' => $updated, 'total' => $total];
    }

    /** @return bool true when a new AdSet row was created */
    protected function upsertFromMeta(array $row, string $accountId): bool
    {
        $metaId = (string) $row['id'];
        $name = trim((string) ($row['name'] ?? '')) ?: $metaId;

        $data = [
            'name' => $name,
            'meta_campaign_id' => $row['campaign_id'] ?? ($row['campaign']['id'] ?? null),
            'campaign_name' => $row['campaign']['name'] ?? null,
            'ad_account_id' => $accountId,
            'status' => strtoupper((string) ($row['effective_status'] ?? $row['status'] ?? 'ACTIVE')),
            'source' => AdSet::SOURCE_META,
            'last_synced_at' => now(),
        ];

        $adSet = AdSet::where('meta_adset_id', $metaId)->first();

        // Link a manually created / auto-created ad set that has the same name but no Meta id yet.
        if (! $adSet) {
            $adSet = AdSet::whereNull('meta_adset_id')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orderBy('id')
                ->first();
        }

        if ($adSet) {
            // Keep CRM-side campaign name if Meta did not return one.
            $data['campaign_name'] = $data['campaign_name'] ?? $adSet->campaign_name;
            $adSet->update($data + ['meta_adset_id' => $metaId]);
            $this->linkExistingLeads($adSet);

            return false;
        }

        $adSet = AdSet::create($data + ['meta_adset_id' => $metaId, 'is_auto_assign_enabled' => true]);
        $this->linkExistingLeads($adSet);

        return true;
    }
}
