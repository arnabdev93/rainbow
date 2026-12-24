<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdSet;
use App\Models\CrmSetting;
use App\Models\Project;
use App\Models\User;
use App\Services\AdService;
use App\Services\AuditService;
use App\Services\DateRanger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdController extends Controller
{
    public function __construct(protected AdService $ads) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->isSuperAdmin();
        $isAgent = $user->isAgent();

        // Super Admin sees every ad; a Manager the ads assigned to him; an Agent the ads assigned to him.
        $visible = fn () => Ad::query()->when(! $isAdmin, fn ($q) => $isAgent
            ? $q->where('agent_id', $user->id)
            : $q->where('manager_id', $user->id));

        $query = $visible()
            ->with(['adSet', 'manager', 'agent', 'project'])
            ->withCount([
                'leads',
                'leads as unassigned_leads_count' => fn ($q) => $q->whereNull('manager_id')->whereNull('agent_id'),
            ])
            ->search($request->input('search'));

        if ($isAdmin && $request->filled('manager_id')) {
            $request->input('manager_id') === 'none'
                ? $query->whereNull('manager_id')
                : $query->where('manager_id', (int) $request->input('manager_id'));
        }
        if ($request->filled('agent_id')) {
            $query->where('agent_id', (int) $request->input('agent_id'));
        }
        if ($request->filled('campaign')) {
            $query->where('campaign_name', $request->input('campaign'));
        }
        if ($request->filled('ad_set_id')) {
            $query->where('ad_set_id', (int) $request->input('ad_set_id'));
        }
        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Date range (ads added to the CRM in that period). Defaults to the last 30 days; preset "all" = no limit.
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo) ? 'custom' : $request->input('date_preset', '30days');
        [$start, $end] = DateRanger::resolveDateRange($datePreset, $dateFrom, $dateTo);
        if ($start) {
            $query->where('created_at', '>=', $start);
        }
        if ($end) {
            $query->where('created_at', '<=', $end);
        }

        $agents = User::agents()->active()->whereNotNull('manager_id')
            ->when($isAgent, fn ($q) => $q->where('id', $user->id))
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->orderBy('name')->get(['id', 'name', 'user_code', 'manager_id']);

        // Campaign status is derived from its ads: Active if any ad is active, else Paused if any is paused.
        $campaignGroups = ['Active' => [], 'Paused' => [], 'Others' => []];
        $visible()->whereNotNull('campaign_name')->where('campaign_name', '!=', '')
            ->orderBy('campaign_name')->get(['campaign_name', 'status'])
            ->groupBy('campaign_name')
            ->each(function ($rows, $name) use (&$campaignGroups) {
                $statuses = $rows->map(fn ($ad) => strtoupper((string) $ad->status));
                $group = $statuses->contains('ACTIVE') ? 'Active'
                    : ($statuses->contains(fn ($s) => str_contains($s, 'PAUSED')) ? 'Paused' : 'Others');
                $campaignGroups[$group][] = (string) $name;
            });

        $adSets = $isAdmin
            ? AdSet::orderBy('name')->get(['id', 'name', 'campaign_name'])
            : AdSet::whereIn('id', $visible()->whereNotNull('ad_set_id')->select('ad_set_id'))->orderBy('name')->get(['id', 'name', 'campaign_name']);

        // Campaigns each ad set belongs to, so the Ad Set filter can follow the Campaign filter.
        $adSetCampaigns = $visible()->whereNotNull('ad_set_id')->whereNotNull('campaign_name')
            ->get(['ad_set_id', 'campaign_name'])
            ->groupBy('ad_set_id')
            ->map(fn ($rows) => $rows->pluck('campaign_name'));

        foreach ($adSets as $adSet) {
            $adSet->campaigns = collect($adSetCampaigns->get($adSet->id))
                ->push($adSet->campaign_name)->filter()->unique()->values();
        }

        return view('ads.index', [
            'ads' => $query->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'canManage' => true, // every role may manage ads
            'isAdmin' => $isAdmin,
            'isAgent' => $isAgent,
            'managers' => $isAdmin ? User::managers()->active()->orderBy('name')->get(['id','name','user_code']) : collect(),
            'agents' => $agents,
            'campaignGroups' => array_filter($campaignGroups),
            'adSets' => $adSets,
            'totalCount' => $visible()->count(),
            'unassignedCount' => $isAdmin ? $visible()->whereNull('manager_id')->count() : $visible()->whereNull('agent_id')->count(),
            'lastSyncedAt' => CrmSetting::getValue('meta_ads_last_synced_at'),
            'metaConnected' => trim((string) CrmSetting::getValue('meta_oauth_user_token', '')) !== '',
            'datePreset' => $datePreset,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
        ]);
    }

    public function create(): View
    {
        return view('ads.form', $this->formData(new Ad([
            'status' => 'ACTIVE',
            'source' => Ad::SOURCE_MANUAL,
            'is_auto_assign_enabled' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules($request));

        $adSet = ! empty($validated['ad_set_id']) ? AdSet::find($validated['ad_set_id']) : null;

        $ad = Ad::create([
            'name' => trim($validated['name']),
            'meta_ad_id' => $validated['meta_ad_id'] ?? null,
            'ad_set_id' => $adSet?->id,
            'meta_adset_id' => $adSet?->meta_adset_id,
            'campaign_name' => $validated['campaign_name'] ?? $adSet?->campaign_name,
            'status' => $validated['status'],
            'source' => Ad::SOURCE_MANUAL,
            'manager_id' => $validated['manager_id'] ?? null,
            'agent_id' => $this->agentFor($validated),
            'project_id' => $validated['project_id'] ?? null,
            'is_auto_assign_enabled' => $request->boolean('is_auto_assign_enabled'),
            'notes' => $validated['notes'] ?? null,
        ]);

        // Leads that already arrived from this ad (matched by Meta id or name) join it.
        $linked = $this->ads->linkExistingLeads($ad);
        $assigned = $request->boolean('apply_to_existing') ? $this->ads->applyToExistingLeads($ad, $request->user()) : 0;

        AuditService::record('Ad', $ad->id, $ad->name, 'created', null, $ad->only(['name', 'meta_ad_id', 'ad_set_id', 'manager_id', 'agent_id', 'project_id', 'is_auto_assign_enabled']));

        return redirect()->route('ads.index')->with('success', $this->summary("Ad '{$ad->name}' created.", $linked, $assigned));
    }

    public function edit(Ad $ad): View
    {
        return view('ads.form', $this->formData($ad));
    }

    public function update(Request $request, Ad $ad): RedirectResponse
    {
        $validated = $request->validate($this->rules($request, $ad));
        $old = $ad->only(['name', 'meta_ad_id', 'ad_set_id', 'campaign_name', 'status', 'manager_id', 'agent_id', 'project_id', 'is_auto_assign_enabled', 'notes']);

        $data = [
            'manager_id' => $validated['manager_id'] ?? null,
            'agent_id' => $this->agentFor($validated),
            'project_id' => $validated['project_id'] ?? null,
            'is_auto_assign_enabled' => $request->boolean('is_auto_assign_enabled'),
            'notes' => $validated['notes'] ?? null,
        ];

        // Identity fields of ads pulled from Meta are owned by Meta (the next sync would overwrite them).
        if (! $ad->isMeta()) {
            $adSet = ! empty($validated['ad_set_id']) ? AdSet::find($validated['ad_set_id']) : null;
            $data += [
                'name' => trim($validated['name']),
                'meta_ad_id' => $validated['meta_ad_id'] ?? null,
                'ad_set_id' => $adSet?->id,
                'meta_adset_id' => $adSet?->meta_adset_id,
                'campaign_name' => $validated['campaign_name'] ?? null,
                'status' => $validated['status'],
            ];
        }

        $ad->update($data);

        $linked = $this->ads->linkExistingLeads($ad);
        $assigned = $request->boolean('apply_to_existing') ? $this->ads->applyToExistingLeads($ad, $request->user()) : 0;

        AuditService::record('Ad', $ad->id, $ad->name, 'updated', $old, $ad->only(array_keys($old)));

        return redirect()->route('ads.index')->with('success', $this->summary("Ad '{$ad->name}' updated.", $linked, $assigned));
    }

    /** Quick "assign manager / agent" action from the list. */
    public function assign(Request $request, Ad $ad): RedirectResponse
    {
        $validated = $request->validate([
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)->where('status', User::STATUS_ACTIVE)],
            'agent_id' => $this->agentRule($request),
        ]);

        $oldManager = $ad->manager_id;
        $oldAgent = $ad->agent_id;
        $ad->update(['manager_id' => $validated['manager_id'] ?? null, 'agent_id' => $this->agentFor($validated)]);

        $assigned = $request->boolean('apply_to_existing') ? $this->ads->applyToExistingLeads($ad, $request->user()) : 0;

        AuditService::record('Ad', $ad->id, $ad->name, 'manager_assigned', ['manager_id' => $oldManager, 'agent_id' => $oldAgent], ['manager_id' => $ad->manager_id, 'agent_id' => $ad->agent_id]);

        $who = $ad->manager?->name;
        $agentName = $ad->agent?->name;
        $msg = $who
            ? "Ad '{$ad->name}' assigned to {$who}" . ($agentName ? " / agent {$agentName}. New leads from it go to {$agentName}." : ". New leads from it go to {$who}'s team.")
            : "Manager removed from Ad '{$ad->name}'. Its Ad Set (if assigned) decides routing.";

        return back()->with('success', $this->summary($msg, 0, $assigned));
    }

    public function toggleAutoAssign(Ad $ad): RedirectResponse
    {
        $ad->update(['is_auto_assign_enabled' => ! $ad->is_auto_assign_enabled]);

        AuditService::record('Ad', $ad->id, $ad->name, $ad->is_auto_assign_enabled ? 'auto_assign_enabled' : 'auto_assign_disabled');

        return back()->with('success', "Auto-assign " . ($ad->is_auto_assign_enabled ? 'enabled' : 'disabled') . " for '{$ad->name}'.");
    }

    public function destroy(Ad $ad): RedirectResponse
    {
        $name = $ad->name;
        $wasMeta = $ad->isMeta();

        // leads.ad_id is nullOnDelete: leads are kept (with their stored ad_name text).
        $ad->delete();

        AuditService::record('Ad', $ad->id, $name, 'deleted');

        return redirect()->route('ads.index')->with('success', "Ad '{$name}' deleted." . ($wasMeta ? ' It will reappear on the next Meta sync or lead.' : ''));
    }

    public function sync(): RedirectResponse
    {
        try {
            $result = $this->ads->syncFromMeta();
        } catch (Throwable $e) {
            return back()->withErrors(['ads' => 'Ad sync failed: ' . $e->getMessage()]);
        }

        AuditService::record('Ad', null, 'Meta Ad Sync', 'synced', null, $result);

        return back()->with('success', "Meta sync complete: {$result['created']} new, {$result['updated']} updated ({$result['total']} ads fetched).");
    }

    /** Agent must be active and report to the manager chosen in the same request. */
    protected function agentRule(Request $request): array
    {
        $managerId = $request->input('manager_id');

        return [
            'nullable',
            Rule::exists('users', 'id')
                ->where('role', User::ROLE_AGENT)
                ->where('status', User::STATUS_ACTIVE)
                ->where('manager_id', $managerId ?: 0),
        ];
    }

    /** An agent only makes sense together with a manager. */
    protected function agentFor(array $validated): ?int
    {
        return ! empty($validated['manager_id']) && ! empty($validated['agent_id']) ? (int) $validated['agent_id'] : null;
    }

    protected function rules(Request $request, ?Ad $ad = null): array
    {
        return [
            'name' => [Rule::requiredIf(! $ad?->isMeta()), 'nullable', 'string', 'max:200'],
            'meta_ad_id' => ['nullable', 'string', 'max:100', Rule::unique('ads', 'meta_ad_id')->ignore($ad?->id)],
            'ad_set_id' => ['nullable', 'exists:ad_sets,id'],
            'campaign_name' => ['nullable', 'string', 'max:200'],
            'status' => [Rule::requiredIf(! $ad?->isMeta()), 'nullable', Rule::in(Ad::STATUSES)],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)->where('status', User::STATUS_ACTIVE)],
            'agent_id' => $this->agentRule($request),
            'project_id' => ['nullable', 'exists:projects,id'],
            'is_auto_assign_enabled' => ['nullable', 'boolean'],
            'apply_to_existing' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function formData(Ad $ad): array
    {
        return [
            'ad' => $ad,
            'managers' => User::managers()->active()->orderBy('name')->get(),
            'agents' => User::agents()->active()->whereNotNull('manager_id')->orderBy('name')->get(['id', 'name', 'user_code', 'manager_id']),
            'adSets' => AdSet::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(),
            'unassignedLeads' => $ad->exists ? $this->ads->unassignedLeadsCount($ad) : 0,
        ];
    }

    protected function summary(string $base, int $linked, int $assigned): string
    {
        $parts = [$base];
        if ($linked > 0) {
            $parts[] = "{$linked} existing lead(s) linked to this ad.";
        }
        if ($assigned > 0) {
            $parts[] = "{$assigned} unassigned lead(s) given to the manager" . ' / agent.';
        }

        return implode(' ', $parts);
    }
}
