<?php

namespace App\Http\Controllers;

use App\Models\AdSet;
use App\Models\CrmSetting;
use App\Models\Project;
use App\Models\User;
use App\Services\AdSetService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AdSetController extends Controller
{
    public function __construct(protected AdSetService $adSets) {}

    public function index(Request $request): View
    {
        $query = AdSet::query()
            ->with(['manager', 'agent', 'project'])
            ->withCount([
                'leads',
                'leads as unassigned_leads_count' => fn ($q) => $q->whereNull('manager_id')->whereNull('agent_id'),
            ])
            ->search($request->input('search'));

        if ($request->filled('manager_id')) {
            $request->input('manager_id') === 'none'
                ? $query->whereNull('manager_id')
                : $query->where('manager_id', (int) $request->input('manager_id'));
        }
        if ($request->filled('source')) {
            $query->where('source', $request->input('source'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        return view('adsets.index', [
            'adSets' => $query->orderByDesc('updated_at')->paginate(20)->withQueryString(),
            'managers' => User::managers()->active()->orderBy('name')->get(),
            'agents' => User::agents()->active()->whereNotNull('manager_id')->orderBy('name')->get(['id', 'name', 'user_code', 'manager_id']),
            'totalCount' => AdSet::count(),
            'unassignedCount' => AdSet::whereNull('manager_id')->count(),
            'lastSyncedAt' => CrmSetting::getValue('meta_adsets_last_synced_at'),
            'metaConnected' => trim((string) CrmSetting::getValue('meta_oauth_user_token', '')) !== '',
        ]);
    }

    public function create(): View
    {
        return view('adsets.form', $this->formData(new AdSet([
            'status' => 'ACTIVE',
            'source' => AdSet::SOURCE_MANUAL,
            'is_auto_assign_enabled' => true,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules($request));

        $adSet = AdSet::create([
            'name' => trim($validated['name']),
            'meta_adset_id' => $validated['meta_adset_id'] ?? null,
            'campaign_name' => $validated['campaign_name'] ?? null,
            'status' => $validated['status'],
            'source' => AdSet::SOURCE_MANUAL,
            'manager_id' => $validated['manager_id'] ?? null,
            'agent_id' => $this->agentFor($validated),
            'project_id' => $validated['project_id'] ?? null,
            'is_auto_assign_enabled' => $request->boolean('is_auto_assign_enabled'),
            'notes' => $validated['notes'] ?? null,
        ]);

        // Leads that already arrived from this ad set (matched by Meta id or name) join it.
        $linked = $this->adSets->linkExistingLeads($adSet);
        $assigned = $request->boolean('apply_to_existing') ? $this->adSets->applyManagerToExistingLeads($adSet, $request->user()) : 0;

        AuditService::record('AdSet', $adSet->id, $adSet->name, 'created', null, $adSet->only(['name', 'meta_adset_id', 'manager_id', 'project_id', 'is_auto_assign_enabled']));

        return redirect()->route('adsets.index')->with('success', $this->summary("Ad Set '{$adSet->name}' created.", $linked, $assigned));
    }

    public function edit(AdSet $adSet): View
    {
        return view('adsets.form', $this->formData($adSet));
    }

    public function update(Request $request, AdSet $adSet): RedirectResponse
    {
        $validated = $request->validate($this->rules($request, $adSet));
        $old = $adSet->only(['name', 'meta_adset_id', 'campaign_name', 'status', 'manager_id', 'agent_id', 'project_id', 'is_auto_assign_enabled', 'notes']);

        $data = [
            'manager_id' => $validated['manager_id'] ?? null,
            'agent_id' => $this->agentFor($validated),
            'project_id' => $validated['project_id'] ?? null,
            'is_auto_assign_enabled' => $request->boolean('is_auto_assign_enabled'),
            'notes' => $validated['notes'] ?? null,
        ];

        // Identity fields of ad sets pulled from Meta are owned by Meta (the next sync would overwrite them).
        if (! $adSet->isMeta()) {
            $data += [
                'name' => trim($validated['name']),
                'meta_adset_id' => $validated['meta_adset_id'] ?? null,
                'campaign_name' => $validated['campaign_name'] ?? null,
                'status' => $validated['status'],
            ];
        }

        $adSet->update($data);

        $linked = $this->adSets->linkExistingLeads($adSet);
        $assigned = $request->boolean('apply_to_existing') ? $this->adSets->applyManagerToExistingLeads($adSet, $request->user()) : 0;

        AuditService::record('AdSet', $adSet->id, $adSet->name, 'updated', $old, $adSet->only(array_keys($old)));

        return redirect()->route('adsets.index')->with('success', $this->summary("Ad Set '{$adSet->name}' updated.", $linked, $assigned));
    }

    /** Quick "assign manager" action from the list. */
    public function assign(Request $request, AdSet $adSet): RedirectResponse
    {
        $validated = $request->validate([
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)->where('status', User::STATUS_ACTIVE)],
            'agent_id' => $this->agentRule($request),
        ]);

        $oldManager = $adSet->manager_id;
        $oldAgent = $adSet->agent_id;
        $adSet->update(['manager_id' => $validated['manager_id'] ?? null, 'agent_id' => $this->agentFor($validated)]);

        $assigned = $request->boolean('apply_to_existing') ? $this->adSets->applyManagerToExistingLeads($adSet, $request->user()) : 0;

        AuditService::record('AdSet', $adSet->id, $adSet->name, 'manager_assigned', ['manager_id' => $oldManager, 'agent_id' => $oldAgent], ['manager_id' => $adSet->manager_id, 'agent_id' => $adSet->agent_id]);

        $who = $adSet->manager?->name;
        $agentName = $adSet->agent?->name;
        $msg = $who
            ? "Ad Set '{$adSet->name}' assigned to {$who}" . ($agentName ? " / agent {$agentName}. New leads from it go to {$agentName}." : ". New leads from it go to {$who}'s team.")
            : "Manager removed from Ad Set '{$adSet->name}'.";

        return back()->with('success', $this->summary($msg, 0, $assigned));
    }

    public function toggleAutoAssign(AdSet $adSet): RedirectResponse
    {
        $adSet->update(['is_auto_assign_enabled' => ! $adSet->is_auto_assign_enabled]);

        AuditService::record('AdSet', $adSet->id, $adSet->name, $adSet->is_auto_assign_enabled ? 'auto_assign_enabled' : 'auto_assign_disabled');

        return back()->with('success', "Auto-assign " . ($adSet->is_auto_assign_enabled ? 'enabled' : 'disabled') . " for '{$adSet->name}'.");
    }

    public function destroy(AdSet $adSet): RedirectResponse
    {
        $name = $adSet->name;
        $wasMeta = $adSet->isMeta();

        // leads.ad_set_id is nullOnDelete: leads are kept (with their stored ad_set_name text).
        $adSet->delete();

        AuditService::record('AdSet', $adSet->id, $name, 'deleted');

        return redirect()->route('adsets.index')->with('success', "Ad Set '{$name}' deleted." . ($wasMeta ? ' It will reappear on the next Meta sync or lead.' : ''));
    }

    public function sync(): RedirectResponse
    {
        try {
            $result = $this->adSets->syncFromMeta();
        } catch (Throwable $e) {
            return back()->withErrors(['adsets' => 'Ad Set sync failed: ' . $e->getMessage()]);
        }

        AuditService::record('AdSet', null, 'Meta Ad Set Sync', 'synced', null, $result);

        return back()->with('success', "Meta sync complete: {$result['created']} new, {$result['updated']} updated ({$result['total']} ad sets fetched).");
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

    protected function rules(Request $request, ?AdSet $adSet = null): array
    {
        return [
            'name' => [Rule::requiredIf(! $adSet?->isMeta()), 'nullable', 'string', 'max:200'],
            'meta_adset_id' => ['nullable', 'string', 'max:100', Rule::unique('ad_sets', 'meta_adset_id')->ignore($adSet?->id)],
            'campaign_name' => ['nullable', 'string', 'max:200'],
            'status' => [Rule::requiredIf(! $adSet?->isMeta()), 'nullable', Rule::in(AdSet::STATUSES)],
            'manager_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::ROLE_MANAGER)->where('status', User::STATUS_ACTIVE)],
            'agent_id' => $this->agentRule($request),
            'project_id' => ['nullable', 'exists:projects,id'],
            'is_auto_assign_enabled' => ['nullable', 'boolean'],
            'apply_to_existing' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function formData(AdSet $adSet): array
    {
        return [
            'adSet' => $adSet,
            'managers' => User::managers()->active()->orderBy('name')->get(),
            'agents' => User::agents()->active()->whereNotNull('manager_id')->orderBy('name')->get(['id', 'name', 'user_code', 'manager_id']),
            'projects' => Project::orderBy('name')->get(),
            'unassignedLeads' => $adSet->exists ? $this->adSets->unassignedLeadsCount($adSet) : 0,
        ];
    }

    protected function summary(string $base, int $linked, int $assigned): string
    {
        $parts = [$base];
        if ($linked > 0) {
            $parts[] = "{$linked} existing lead(s) linked to this ad set.";
        }
        if ($assigned > 0) {
            $parts[] = "{$assigned} unassigned lead(s) given to the manager.";
        }

        return implode(' ', $parts);
    }
}
