<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\LeadStatus;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\LeadInterestForm;
use Illuminate\Support\Facades\DB;

class AgentLeadController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $query = Lead::with(['status', 'leadSource', 'project', 'openFollowUps'])
            // ->where('agent_id', $agent->id);
            ->where('agent_id', $agent->id)
            ->whereHas('status', fn ($q) => $q->whereNotIn('code', ['NOT_INTERESTED', 'LOST']));

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('client_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('lead_code', 'like', "%{$search}%");
            });
        }

        if ($statusId = $request->input('status_id')) {
            $query->where('lead_status_id', $statusId);
        } elseif ($statusCode = $request->input('status')) {
            $query->whereHas('status', fn ($q) => $q->where('code', strtoupper($statusCode)));
        }

        if ($sourceId = $request->input('source_id')) {
            $query->where('lead_source_id', $sourceId);
        } elseif ($source = $request->input('source')) {
            $query->where('source_name', $source);
        }

        if ($projectId = $request->input('project_id')) {
            $query->where('project_id', $projectId);
        }

        if ($date = $request->input('date')) {
            if ($date === 'today') {
                $query->whereDate('created_at', today());
            } elseif ($date === 'past') {
                $query->whereDate('created_at', '<', today());
            } else {
                $query->whereDate('created_at', $date);
            }
        } else {
            if ($dateFrom = $request->input('date_from')) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }
            if ($dateTo = $request->input('date_to')) {
                $query->whereDate('created_at', '<=', $dateTo);
            }
        }

        if ($followUpDue = $request->input('follow_up_due')) {
            if ($followUpDue === 'overdue') {
                $query->whereHas('followUps', fn ($q) => $q->overdue());
            } elseif ($followUpDue === 'today') {
                $query->whereHas('followUps', fn ($q) => $q->dueToday());
            } elseif ($followUpDue === 'any') {
                $query->whereHas('followUps', fn ($q) => $q->open());
            }
        }

        if ($request->filled('pending_update')) {
            $query->where('pending_call_update', $request->boolean('pending_update'));
        }

        $sortBy = in_array($request->input('sort_by'), ['updated_at', 'created_at', 'client_name'], true)
            ? $request->input('sort_by')
            : 'updated_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $paginator = $query->orderBy($sortBy, $sortDir)->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (Lead $lead) => $this->formatLeadSummary($lead))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadOwnership($request->user(), $lead);

        $lead->load([
            'status',
            'leadSource',
            // 'project',// This is not used
            'manager',
            'notes',
            'callLogs.agent',
            'followUps',
            'siteVisits.project',
            'logs',
        ]);

        return response()->json([
            'success' => true,
            'data' => array_merge($this->formatLeadSummary($lead), [
                'email' => $lead->email,
                'tags' => $lead->tags ?? [],
                'project' => null,
                'interest_form' => LeadInterestForm::where('lead_id', $lead->id)->orderBy('id','DESC')->get(),
                'assigned_at' => $lead->assigned_at?->toIso8601String(),
                'first_response_at' => $lead->first_response_at?->toIso8601String(),
                'manager' => $lead->manager ? [
                    'id' => $lead->manager->id,
                    'name' => $lead->manager->name,
                    'phone' => $lead->manager->phone,
                ] : null,
                'meta_details' => $lead->isFromMeta() ? [
                    'meta_lead_id' => $lead->meta_lead_id,
                    'campaign_name' => $lead->campaign_name,
                    'ad_set_name' => $lead->ad_set_name,
                    'ad_name' => $lead->ad_name,
                    'form_name' => $lead->form_name,
                    'form_answers' => $lead->form_answers ?? [],
                ] : null,
                'notes' => $lead->notes->map(fn (LeadNote $n) => [
                    'id' => $n->id,
                    'author_name' => $n->author_name,
                    'body' => $n->body,
                    'created_at' => $n->created_at?->toIso8601String(),
                ])->values(),
                'call_logs' => $lead->callLogs->map(fn ($c) => [
                    'id' => $c->id,
                    'outcome' => $c->outcome,
                    'outcome_label' => $c->outcomeLabel(),
                    'call_time' => $c->call_time?->toIso8601String(),
                    'logged_at' => $c->logged_at?->toIso8601String(),
                    'duration_seconds' => $c->duration_seconds,
                    'note' => $c->note,
                    'provider' => $c->provider,
                    'agent_name' => $c->agent?->name,
                ])->values(),
                'follow_ups' => $lead->followUps->map(fn (FollowUp $f) => [
                    'id' => $f->id,
                    'due_at' => $f->due_at?->toIso8601String(),
                    'status' => $f->status,
                    'is_overdue' => $f->isOverdue(),
                    'note' => $f->note,
                    'tag' => $f->tag,
                    'completed_at' => $f->completed_at?->toIso8601String(),
                    'created_at' => $f->created_at?->toIso8601String(),
                ])->values(),
                'site_visits' => $lead->siteVisits->map(fn ($v) => [
                    'id' => $v->id,
                    // 'project' => $v->project ? [
                    //     'id' => $v->project->id,
                    //     'name' => $v->project->name,
                    //     'location' => $v->project->location,
                    // ] : null,
                    'project' => null,
                    'scheduled_at' => $v->scheduled_at?->toIso8601String(),
                    'status' => $v->status,
                    'notes' => $v->notes,
                    'updated_at' => $v->updated_at?->toIso8601String(),
                ])->values(),
                'timeline' => $lead->logs->map(fn ($l) => [
                    'id' => $l->id,
                    'action_type' => $l->action_type,
                    'action_label' => $l->actionLabel(),
                    'old_value' => $l->old_value,
                    'new_value' => $l->new_value,
                    'note' => $l->note,
                    'performed_by_name' => $l->performed_by_name,
                    'performed_role' => $l->performed_role,
                    'created_at' => $l->created_at?->toIso8601String(),
                ])->values(),
            ]),
        ]);
    }

    public function updateStatus(Request $request, Lead $lead, LeadStatusService $statusService): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        $validated = $request->validate([
            'lead_status_id' => ['required', 'integer', 'exists:lead_statuses,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $newStatus = LeadStatus::where('id', $validated['lead_status_id'])->where('is_active', true)->first();
        if (! $newStatus) {
            return response()->json([
                'success' => false,
                'message' => 'The selected lead status is inactive or invalid.',
            ], 422);
        }

        // $statusService->changeStatus($lead, $newStatus, $agent, $validated['note'] ?? null);
        if ($newStatus->code === 'INTERESTED') {
            return response()->json([
                'success' => false,
                'message' => 'Use the interest form to mark a lead as Interested.',
            ], 422);
        }
        if ($newStatus->code === 'NOT_INTERESTED') {
                $request->validate([
                    'reason' => ['nullable', 'required_without:note', Rule::in(['Low budget', 'Already bought', 'By mistake', 'Wrong number'])],
                    'note'   => ['required_without:reason'],
                ]);
        }
        $reason = $newStatus->code === 'NOT_INTERESTED' ? $request->input('reason') : null;
        $note = collect([$reason, $validated['note'] ?? null])->filter()->implode(' - ') ?: null;
        $statusService->changeStatus($lead, $newStatus, $agent, $note);

        $lead->refresh()->load(['status', 'leadSource', 'project', 'openFollowUps']);
        return response()->json([
            'success' => true,
            'message' => "Lead status updated to {$newStatus->name}.",
            'data' => $this->formatLeadSummary($lead),
        ]);
    }

    public function addNote(Request $request, Lead $lead): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $note = LeadNote::create([
            'lead_id' => $lead->id,
            'user_id' => $agent->id,
            'author_name' => $agent->name,
            'body' => $validated['body'],
        ]);

        LeadLogService::record(
            lead: $lead,
            actionType: 'note_added',
            oldValue: null,
            newValue: null,
            note: $validated['body'],
            actor: $agent,
            alsoAudit: false
        );

        return response()->json([
            'success' => true,
            'message' => 'Note added to lead timeline.',
            'data' => [
                'id' => $note->id,
                'lead_id' => $note->lead_id,
                'author_name' => $note->author_name,
                'body' => $note->body,
                'created_at' => $note->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    protected function authorizeLeadOwnership(User $agent, Lead $lead): void
    {
        // abort_unless((int) $lead->agent_id === (int) $agent->id, 403, 'You do not have access to this lead.');
        $allowed = match (true) {
            $agent->isManager()    => (int) $lead->manager_id === (int) $agent->id,
            $agent->isAgent()      => (int) $lead->agent_id === (int) $agent->id,
            default               => false,
        };

        abort_unless($allowed, 403, 'You do not have access to this lead.');
    }

    protected function formatLeadSummary(Lead $lead): array
    {
        $nextFollowUp = $lead->relationLoaded('openFollowUps') ? $lead->openFollowUps->first() : null;

        return [
            'id' => $lead->id,
            'lead_code' => $lead->lead_code,
            'client_name' => $lead->client_name,
            'phone' => $lead->phone,
            'tel_uri' => 'tel:' . $lead->phone,
            'source_name' => $lead->source_name,
            'budget' => $lead->budget !== null ? (float) $lead->budget : null,
            'budget_text' => $lead->budget_text,
            'formatted_budget' => $lead->formattedBudget(),
            'preferred_location' => $lead->preferred_location,
            'property_type' => $lead->property_type,
            // 'project' => $lead->project ? [
            //     'id' => $lead->project->id,
            //     'name' => $lead->project->name,
            //     'location' => $lead->project->location,
            // ] : null,
            'project' => null,
            'status' => $lead->status ? [
                'id' => $lead->status->id,
                'code' => $lead->status->code,
                'name' => $lead->status->name,
                'type' => $lead->status->type,
                'color' => $lead->status->color,
            ] : null,
            'pending_call_update' => (bool) $lead->pending_call_update,
            'pending_call_at' => $lead->pending_call_at?->toIso8601String(),
            'next_follow_up' => $nextFollowUp ? [
                'id' => $nextFollowUp->id,
                'due_at' => $nextFollowUp->due_at?->toIso8601String(),
                'is_overdue' => $nextFollowUp->isOverdue(),
                'note' => $nextFollowUp->note,
            ] : null,
            'created_at' => $lead->created_at?->toIso8601String(),
            'updated_at' => $lead->updated_at?->toIso8601String(),
        ];
    }
    public function saveInterestForm(Request $request, Lead $lead, LeadStatusService $statusService): JsonResponse
    {
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        // abort_unless(in_array($lead->status?->code, ['CONNECTED', 'INTERESTED']), 422, 'Interest form is not available for this status.');
        if (! in_array($lead->status?->code, ['CONNECTED', 'INTERESTED'])) {
            return response()->json([
                'success' => false,
                'message' => 'Interest form is not available for this status.',
            ], 422);
        }

        $data = $request->validate([
            'purpose'       => ['required', Rule::in(['Investment', 'End use'])],
            'property_type' => ['required', Rule::in(['Villa', 'Town houses', 'Apartment', 'Commercial'])],
            'bedroom_type'  => ['required', Rule::in(['Studio', '1 bed', '2 bed', 'Villa', 'Town houses'])],
            'budget'        => ['required', 'string', 'max:50'],
            'timeline'      => ['required', Rule::in(['Immediately', 'Within 1 month', '1-2 month', '2+ month'])],
        ]);

        DB::transaction(function () use ($lead, $agent, $data,$request) {
            // LeadInterestForm::updateOrCreate(['lead_id' => $lead->id], $data + ['agent_id' => $agent->id]);

            $form = new LeadInterestForm;
            $form->purpose = $request->purpose;
            $form->property_type = $request->property_type;
            $form->bedroom_type = $request->bedroom_type;
            $form->budget = $request->budget;
            $form->timeline = $request->timeline;
            $form->agent_id = $agent->id;
            $form->lead_id = $lead->id;
            $form->save();

            $lead->update(['tags' => array_values(array_unique([...($lead->tags ?? []), 'Qualified']))]);

            LeadLogService::record($lead, 'interest_form_saved', null, json_encode($data), 'Interest form saved', $agent, false);
        });

        $statusService->changeStatus($lead, LeadStatus::byCode('INTERESTED'), $agent);

        return response()->json(['success' => true, 'message' => 'Interest form saved.']);
    }
}
