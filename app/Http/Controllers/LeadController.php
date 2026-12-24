<?php

namespace App\Http\Controllers;

use App\Models\CrmSetting;
use App\Models\Lead;
use App\Models\LeadLog;
use App\Models\LeadNote;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\LeadAssignmentService;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use App\Services\PhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Models\LeadInterestForm;
use Illuminate\Support\Carbon;
use App\Services\DateRanger;
use Illuminate\Support\Facades\Storage;
use App\Helpers\FirebasePushHelper;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Models\LeadDocument;
class LeadController extends Controller
{
    private const BOARD_PAGE_SIZE = 25;
    public function index(Request $request): View
    {
        $user = $request->user();
        $viewMode = $request->input('view', 'list'); // list or board

        $query = Lead::visibleTo($user)->with(['status', 'manager', 'agent', 'project', 'leadSource']);

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', '7days');

        $this->applyFilters($query, $request);

        $statuses = LeadStatus::ordered()->get();
        $activeStatuses = $statuses->where('is_active', true);

        $managers = $user->isSuperAdmin() ? User::managers()->orderBy('name')->get() : collect();
        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isSuperAdmin() && $request->filled('manager_id'), fn ($q) => $q->where('manager_id', $request->input('manager_id')))
            ->orderBy('name')
            ->get();
        $sources = LeadSource::active()->ordered()->get();
        $projects = Project::active()->orderBy('name')->get();
        $campaigns = Lead::visibleTo($user)->whereNotNull('campaign_name')->distinct()->pluck('campaign_name');

        if ($viewMode === 'board') {
            // $boardLeads = $query->orderByDesc('updated_at')->limit(300)->get()->groupBy('lead_status_id');
            // 1) true totals per status, one query
            $boardTotals = (clone $query)->reorder()
                ->select('lead_status_id', \DB::raw('COUNT(*) as total'))
                ->groupBy('lead_status_id')
                ->pluck('total', 'lead_status_id');

            // 2) first page of every column, one UNION ALL query
            $union = null;
            foreach ($activeStatuses as $st) {
                $q = (clone $query)->reorder()
                    ->where('lead_status_id', $st->id)
                    ->orderByDesc('updated_at')->orderByDesc('id')
                    ->limit(self::BOARD_PAGE_SIZE);

                $union = $union ? $union->unionAll($q) : $q;
            }

            $boardLeads = $union ? $union->get()->groupBy('lead_status_id') : collect();
            $leads = null;
        } else {
            $perPage = in_array((int) $request->input('per_page', 25), [25, 50, 100], true) ? (int) $request->input('per_page', 25) : 25;
            $leads = $query->orderByDesc('updated_at')->paginate($perPage)->withQueryString();
            $boardLeads = collect();
            $boardTotals = collect();
        }
        // \Log::info('Query: ' . $query->toRawSql());
        session(['leads.index_url' => $request->fullUrl()]);
        return view('leads.index', compact(
            'viewMode',
            'leads',
            'boardLeads',
            'statuses',
            'activeStatuses',
            'managers',
            'agents',
            'sources',
            'projects',
            'campaigns',
            'datePreset','dateFrom','dateTo','boardTotals'
        ));
    }
    public function boardColumn(Request $request)
    {
        $query = Lead::visibleTo($request->user())->with(['status', 'manager', 'agent']);
        $this->applyFilters($query, $request);
        $query->where('lead_status_id', (int) $request->input('status_id'));

        $total = (clone $query)->count();
        $leads = $query->orderByDesc('updated_at')->orderByDesc('id')
            ->offset(max(0, (int) $request->input('offset', 0)))
            ->limit(self::BOARD_PAGE_SIZE)
            ->get();

        return response()->json([
            'html'  => $leads->map(fn ($l) => view('leads.board-card', ['lead' => $l])->render())->implode(''),
            'count' => $leads->count(),
            'total' => $total,
        ]);
    }
    public function boardIndex(Request $request): View
    {
        $user = $request->user();
        $viewMode = $request->input('view', 'list'); // list or board

        $query = Lead::visibleTo($user)->with(['status', 'manager', 'agent', 'project', 'leadSource']);

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', '7days');

        $this->applyFilters($query, $request);

        $statuses = LeadStatus::ordered()->get();
        $activeStatuses = $statuses->where('is_active', true);

        $managers = $user->isSuperAdmin() ? User::managers()->orderBy('name')->get() : collect();
        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isSuperAdmin() && $request->filled('manager_id'), fn ($q) => $q->where('manager_id', $request->input('manager_id')))
            ->orderBy('name')
            ->get();
        $sources = LeadSource::active()->ordered()->get();
        $projects = Project::active()->orderBy('name')->get();
        $campaigns = Lead::visibleTo($user)->whereNotNull('campaign_name')->distinct()->pluck('campaign_name');

        if ($viewMode === 'board') {
            // $boardLeads = $query->orderByDesc('updated_at')->limit(300)->get()->groupBy('lead_status_id');
            // 1) true totals per status, one query
            $boardTotals = (clone $query)->reorder()
                ->select('lead_status_id', \DB::raw('COUNT(*) as total'))
                ->groupBy('lead_status_id')
                ->pluck('total', 'lead_status_id');

            // 2) first page of every column, one UNION ALL query
            $union = null;
            foreach ($activeStatuses as $st) {
                $q = (clone $query)->reorder()
                    ->where('lead_status_id', $st->id)
                    ->orderByDesc('updated_at')->orderByDesc('id')
                    ->limit(self::BOARD_PAGE_SIZE);

                $union = $union ? $union->unionAll($q) : $q;
            }

            $boardLeads = $union ? $union->get()->groupBy('lead_status_id') : collect();
            $leads = null;
        } else {
            $perPage = in_array((int) $request->input('per_page', 25), [25, 50, 100], true) ? (int) $request->input('per_page', 25) : 25;
            $leads = $query->orderByDesc('updated_at')->paginate($perPage)->withQueryString();
            $boardLeads = collect();
            $boardTotals = collect();
        }
        // \Log::info('Query: ' . $query->toRawSql());
        return view('leads.board-index', compact(
            'viewMode',
            'leads',
            'boardLeads',
            'statuses',
            'activeStatuses',
            'managers',
            'agents',
            'sources',
            'projects',
            'campaigns',
            'datePreset','dateFrom','dateTo','boardTotals'
        ));
    }
    public function create(Request $request): View
    {
        $user = $request->user();
        abort_if($user->isAgent(), 403, 'Agents cannot create leads directly.');

        $managers = $user->isManager()
            ? collect([$user])
            : User::managers()->active()->orderBy('name')->get();
        $agents = User::agents()->active()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->orderBy('name')
            ->get();
        $sources = LeadSource::active()->ordered()->get();
        $projects = Project::active()->orderBy('name')->get();
        $statuses = LeadStatus::active()->ordered()->get();
        $defaultStatus = LeadStatus::defaultStatus();

        return view('leads.create', compact('managers', 'agents', 'sources', 'projects', 'statuses', 'defaultStatus'));
    }

    // public function store(Request $request, LeadAssignmentService $assignmentService): RedirectResponse
    public function store(Request $request, LeadAssignmentService $assignmentService, FirebasePushHelper $push): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isAgent(), 403);

        $phone = PhoneNormalizer::normalize($request->input('phone'));
        $request->merge(['phone' => $phone]);

        $validated = $request->validate([
            'client_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'lead_source_id' => ['required', 'exists:lead_sources,id'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'budget_text' => ['nullable', 'string', 'max:100'],
            'preferred_location' => ['required', 'string', 'max:150'],
            'property_type' => ['required', 'string', 'max:80'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'manager_id' => ['nullable', 'exists:users,id'],
            'agent_id' => ['nullable', 'exists:users,id'],
            'lead_status_id' => ['required', 'exists:lead_statuses,id'],
            'tags' => ['nullable', 'string', 'max:255'],
        ]);

        // LEAD-FR-29 Duplicate phone check
        $duplicateRule = CrmSetting::getValue('duplicate_phone_rule', 'flag');
        $existing = Lead::leadsOnly()->where('phone', $phone)->first();
        $isDuplicateFlagged = false;
        if ($existing) {
            if ($duplicateRule === 'block' || $duplicateRule === 'skip') {
                return back()->withInput()->withErrors(['phone' => "A lead with phone {$phone} already exists ({$existing->lead_code})."]);
            }
            $isDuplicateFlagged = true;
        }

        $source = LeadSource::findOrFail($validated['lead_source_id']);
        $managerId = $user->isManager() ? $user->id : ($validated['manager_id'] ?? null);
        $agentId = $validated['agent_id'] ?? null;

        if ($agentId) {
            $agent = User::agents()->active()->find($agentId);
            if (! $agent || ($user->isManager() && $agent->manager_id !== $user->id)) {
                return back()->withInput()->withErrors(['agent_id' => 'Selected agent is invalid for this manager.']);
            }
            $managerId = $agent->manager_id;
        }

        $tags = collect(explode(',', (string) ($validated['tags'] ?? '')))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $lead = Lead::create([
            'lead_code' => Lead::generateCode(),
            'client_name' => $validated['client_name'],
            'phone' => $phone,
            'email' => $validated['email'] ?? null,
            'lead_source_id' => $source->id,
            'source_name' => $source->name,
            'budget' => $validated['budget'] ?? null,
            'budget_text' => $validated['budget_text'] ?? null,
            'preferred_location' => $validated['preferred_location'],
            'property_type' => $validated['property_type'],
            'project_id' => $validated['project_id'] ?? null,
            'manager_id' => $managerId,
            'agent_id' => $agentId,
            'lead_status_id' => $validated['lead_status_id'],
            'tags' => $tags,
            'assigned_at' => $agentId ? now() : null,
            'is_duplicate_flagged' => $isDuplicateFlagged,
            'created_by' => $user->id,
        ]);

        $status = LeadStatus::find($validated['lead_status_id']);
        $assignNote = $lead->agent ? "Assigned to {$lead->agent->name}" : 'Unassigned';

        LeadLogService::record(
            lead: $lead,
            actionType: 'created',
            oldValue: null,
            newValue: $status?->name ?? 'NEW',
            note: "Lead created manually. {$assignNote}.",
            actor: $user
        );

        if (! $agentId) {
            $assignmentService->autoAssignIfEnabled($lead);
        }
        $this->notifyNewLead($lead, $push);

        return redirect()->route('leads.show', $lead)
            ->with('success', "Lead {$lead->lead_code} created successfully." . ($isDuplicateFlagged ? ' (Flagged as duplicate phone)' : ''));
    }

    public function show(Request $request, Lead $lead): View
    {
        $user = $request->user();
        $this->authorizeLeadAccess($user, $lead);

        $lead->load([
            'status',
            'manager',
            'agent',
            'project',
            'leadSource',
            'creator',
            'logs',
            'notes',
            'callLogs.agent',
            'followUps.agent',
            'siteVisits.project',
            'siteVisits.agent',
            'client',
            'capiEvents',
            'documents.uploader',
            'documents.status',
        ]);

        $statuses = LeadStatus::active()->ordered()->get();
        $managers = $user->isSuperAdmin() ? User::managers()->active()->orderBy('name')->get() : collect();
        $agents = User::agents()->active()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isSuperAdmin() && $lead->manager_id, fn ($q) => $q->where('manager_id', $lead->manager_id))
            ->orderBy('name')
            ->get();
        $projects = Project::active()->orderBy('name')->get();
        $interestForm = LeadInterestForm::where('lead_id', $lead->id)->orderBy('id','DESC')->get();
        return view('leads.show', compact('lead', 'statuses', 'managers', 'agents', 'projects','interestForm'));
    }
    public function downloadDocument(Request $request, Lead $lead, LeadDocument $document): StreamedResponse
    {
        $this->authorizeLeadAccess($request->user(), $lead);
        abort_unless((int) $document->lead_id === (int) $lead->id, 404);

        return Storage::disk('local')->download($document->storage_path, $document->original_name);
    }

    public function updateStatus(Request $request, Lead $lead, LeadStatusService $statusService): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $this->authorizeLeadAccess($user, $lead);

        $validated = $request->validate([
            'lead_status_id' => ['required', 'exists:lead_statuses,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $newStatus = LeadStatus::findOrFail($validated['lead_status_id']);
        $statusService->changeStatus($lead, $newStatus, $user, $validated['note'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'status_name' => $newStatus->name,
                'capi_event' => $lead->isFromMeta() ? $newStatus->capi_event : null,
            ]);
        }

        $msg = "Lead status updated to {$newStatus->name}.";
        if ($lead->isFromMeta() && $newStatus->capi_event) {
            $msg .= " Meta CAPI '{$newStatus->capi_event}' event triggered.";
        }

        return back()->with('success', $msg);
    }

    public function updateAssignment(Request $request, Lead $lead, LeadAssignmentService $assignmentService): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->isAgent(), 403, 'Agents cannot reassign leads.');
        $this->authorizeLeadAccess($user, $lead);

        $validated = $request->validate([
            'manager_id' => ['nullable', 'exists:users,id'],
            'agent_id' => ['nullable', 'exists:users,id'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $manager = $user->isManager()
            ? $user
            : (! empty($validated['manager_id']) ? User::managers()->find($validated['manager_id']) : null);

        $agent = ! empty($validated['agent_id']) ? User::agents()->active()->find($validated['agent_id']) : null;

        if ($agent && $user->isManager() && $agent->manager_id !== $user->id) {
            abort(403, 'Managers can only assign leads to their own team agents.');
        }

        $before = [$lead->manager_id, $lead->agent_id];

        $assignmentService->assign($lead, $manager, $agent, $user, $validated['note'] ?? null);

        // Nothing changed, but a note was written: save it as a lead note.
        if (! empty($validated['note']) && $before == [$lead->manager_id, $lead->agent_id]) {
            LeadNote::create([
                'lead_id' => $lead->id,
                'user_id' => $user->id,
                'author_name' => $user->name,
                'body' => $validated['note'],
            ]);
            LeadLogService::record($lead, 'note_added', null, null, $validated['note'], $user, false);
        }
        return back()->with('success', 'Lead assignment updated and recorded in the audit trail.');
    }

    public function addNote(Request $request, Lead $lead): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeLeadAccess($user, $lead);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        LeadNote::create([
            'lead_id' => $lead->id,
            'user_id' => $user->id,
            'author_name' => $user->name,
            'body' => $validated['body'],
        ]);

        LeadLogService::record($lead, 'note_added', null, null, $validated['body'], $user, false);

        return back()->with('success', 'Note added to lead timeline.');
    }

    public function updateTags(Request $request, Lead $lead): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeLeadAccess($user, $lead);

        $tags = collect(explode(',', (string) $request->input('tags', '')))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $old = implode(', ', $lead->tags ?? []);
        $lead->update(['tags' => $tags]);
        LeadLogService::record($lead, 'tags_updated', $old ?: 'None', implode(', ', $tags) ?: 'None', null, $user, false);

        return back()->with('success', 'Lead tags updated.');
    }

    public function bulkAction(
        Request $request,
        LeadAssignmentService $assignmentService,
        LeadStatusService $statusService
    ): RedirectResponse {
        $user = $request->user();
        abort_if($user->isAgent(), 403);

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1'],
            'lead_ids.*' => ['integer'],
            'action' => ['required', 'in:assign_agent,change_status,add_tag'],
            'agent_id' => ['nullable', 'exists:users,id'],
            'lead_status_id' => ['nullable', 'exists:lead_statuses,id'],
            'tag' => ['nullable', 'string', 'max:50'],
        ]);

        $leads = Lead::visibleTo($user)->whereIn('id', $validated['lead_ids'])->get();
        if ($leads->isEmpty()) {
            return back()->with('warning', 'No accessible leads selected.');
        }

        $count = 0;

        if ($validated['action'] === 'assign_agent' && ! empty($validated['agent_id'])) {
            $agent = User::agents()->active()->findOrFail($validated['agent_id']);
            if ($user->isManager() && $agent->manager_id !== $user->id) {
                abort(403);
            }
            foreach ($leads as $lead) {
                $assignmentService->assign($lead, $agent->manager, $agent, $user, 'Bulk assignment');
                $count++;
            }
        } elseif ($validated['action'] === 'change_status' && ! empty($validated['lead_status_id'])) {
            $newStatus = LeadStatus::findOrFail($validated['lead_status_id']);
            foreach ($leads as $lead) {
                $statusService->changeStatus($lead, $newStatus, $user, 'Bulk status update');
                $count++;
            }
        } elseif ($validated['action'] === 'add_tag' && ! empty($validated['tag'])) {
            $tag = trim($validated['tag']);
            foreach ($leads as $lead) {
                $tags = $lead->tags ?? [];
                if (! in_array($tag, $tags, true)) {
                    $tags[] = $tag;
                    $lead->update(['tags' => $tags]);
                    LeadLogService::record($lead, 'tags_updated', null, $tag, "Bulk added tag '{$tag}'", $user, false);
                    $count++;
                }
            }
        }

        return back()->with('success', "Bulk action applied to {$count} lead(s).");
    }

    public function agentsByManager(Request $request, User $manager): JsonResponse
    {
        $agents = User::agents()->active()
            ->where('manager_id', $manager->id)
            ->orderBy('name')
            ->get(['id', 'name', 'user_code']);

        return response()->json($agents);
    }

    protected function applyFilters($query, Request $request): void
    {
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('client_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('lead_code', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($statusId = $request->input('lead_status_id')) {
            $query->where('lead_status_id', $statusId);
        }

        if ($card = $request->input('card')) {
            $statusIds = LeadStatus::where('dashboard_card', $card)->pluck('id')->all();
            if ($card === 'follow_up') {
                $query->where(function ($q) use ($statusIds) {
                    $q->whereIn('lead_status_id', $statusIds)->orWhereHas('openFollowUps');
                });
            } else {
                $query->whereIn('lead_status_id', $statusIds);
            }
        }

        if ($managerId = $request->input('manager_id')) {
            $query->where('manager_id', $managerId);
        }

        if ($agentId = $request->input('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($request->boolean('unassigned')) {
            $query->whereNull('agent_id');
        }

        if ($sourceId = $request->input('lead_source_id')) {
            $query->where('lead_source_id', $sourceId);
        }

        if ($projectId = $request->input('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($campaign = $request->input('campaign_name')) {
            $query->where('campaign_name', $campaign);
        }

        if ($tag = trim((string) $request->input('tag'))) {
            $query->whereJsonContains('tags', $tag);
        }
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', '7days');
        [$start, $end] = DateRanger::resolveDateRange($datePreset, $dateFrom, $dateTo);
        if($start && $end){
            // $query->whereDate('created_at', '>=', $start);
            $query->whereBetween('updated_at', [$start, $end]);
        }
        // if ($end) {
        //     $query->whereDate('created_at', '<=', $end);
        // }
        /*if ($request->input('date_preset') === 'today') {
            $query->whereDate('created_at', today());
        } else {
            if ($from = $request->input('date_from')) {
                $query->whereDate('created_at', '>=', $from);
            }
            if ($to = $request->input('date_to')) {
                $query->whereDate('created_at', '<=', $to);
            }
        }
        */

    }
    protected function notifyNewLead(Lead $lead, FirebasePushHelper $push): void
    {
        $lead = $lead->fresh(['agent', 'manager']);

        $receiver = $lead->agent ?? $lead->manager;
        if (! $receiver) {
            return;
        }

        $push->send(
            $receiver->device_push_token,
            '🔔 New Lead Assigned',
            "{$lead->client_name} ({$lead->lead_code})\n{$lead->property_type} - {$lead->preferred_location}",
            ['type' => 'new_lead', 'lead_id' => $lead->id]
        );
    }
    public function downloadLogDocument(Request $request, Lead $lead, LeadLog $log): StreamedResponse
    {
        $this->authorizeLeadAccess($request->user(), $lead);
        abort_unless((int) $log->lead_id === (int) $lead->id && $log->document_path, 404);
        abort_unless(Storage::disk('local')->exists($log->document_path), 404, 'File not found.');

        return Storage::disk('local')->download($log->document_path, $log->document_name);
    }
    protected function authorizeLeadAccess(User $user, Lead $lead): void
    {
        $canSee = Lead::visibleTo($user)->where('id', $lead->id)->exists();
        abort_unless($canSee, 403, 'You do not have permission to view or modify this lead.');
    }
}
