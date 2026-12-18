<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Agent\Concerns\ScopesLeadsByRole;
use App\Models\CallLog;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\LeadStatus;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgentCallController extends Controller
{
    use ScopesLeadsByRole;

    public function index(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $query = CallLog::with(['lead.status', 'agent']);

        if ($agent->isManager()) {
            $query->whereIn('lead_id', $this->scopedLeads($request, null)->select('id'))
                ->when($this->selectedAgentId($request), fn ($q, $id) => $q->where('agent_id', $id));
        } else {
            $query->where('agent_id', $agent->id);
        }

        if ($outcome = $request->input('outcome')) {
            $query->where('outcome', $outcome);
        }
        if ($dateFrom = $request->input('date_from')) {
            $query->whereDate('call_time', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('date_to')) {
            $query->whereDate('call_time', '<=', $dateTo);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('call_time')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (CallLog $c) => [
                'id' => $c->id,
                'lead' => $c->lead ? [
                    'id' => $c->lead->id,
                    'lead_code' => $c->lead->lead_code,
                    'record_type' => $c->lead->record_type,
                    'client_name' => $c->lead->client_name,
                    'phone' => $c->lead->phone,
                    'status' => $c->lead->status?->name,
                ] : null,
                'outcome' => $c->outcome,
                'outcome_label' => $c->outcomeLabel(),
                'call_time' => $c->call_time?->toIso8601String(),
                'logged_at' => $c->logged_at?->toIso8601String(),
                'duration_seconds' => $c->duration_seconds,
                'note' => $c->note,
                'provider' => $c->provider,
                'agent_name' => $c->agent?->name,
            ])->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function leadCalls(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadOwnership($request->user(), $lead);

        $calls = $lead->callLogs()->with('agent')->get()->map(fn (CallLog $c) => [
            'id' => $c->id,
            'outcome' => $c->outcome,
            'outcome_label' => $c->outcomeLabel(),
            'call_time' => $c->call_time?->toIso8601String(),
            'logged_at' => $c->logged_at?->toIso8601String(),
            'duration_seconds' => $c->duration_seconds,
            'note' => $c->note,
            'provider' => $c->provider,
            'agent_name' => $c->agent?->name,
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $calls,
        ]);
    }

    /**
     * APP-FR-16 / APP-FR-20: Called when the agent taps "Call" to open the phone dialer.
     * Marks the lead as pending post-call update until Save Update is submitted.
     */
    public function initiateCall(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadOwnership($request->user(), $lead);

        $lead->update([
            'pending_call_update' => true,
            'pending_call_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Call initiated. Prompt agent for post-call update upon return.',
            'data' => [
                'lead_id' => $lead->id,
                'phone' => $lead->phone,
                'tel_uri' => 'tel:' . $lead->phone,
                'pending_call_update' => true,
                'pending_call_at' => $lead->pending_call_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * APP-FR-20: Explicitly mark lead as skipped so it stays in Pending Updates.
     */
    public function skipPostCall(Request $request, Lead $lead): JsonResponse
    {
        $this->authorizeLeadOwnership($request->user(), $lead);

        $lead->update([
            'pending_call_update' => true,
            'pending_call_at' => $lead->pending_call_at ?? now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lead added to Pending updates.',
            'data' => [
                'lead_id' => $lead->id,
                'pending_call_update' => true,
                'pending_call_at' => $lead->pending_call_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * APP-FR-20: Pending Updates list for the signed-in agent.
     */
    public function pendingUpdates(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $leads = $this->scopedLeads($request, null)
            ->with(['status', 'project'])
            ->where('pending_call_update', true)
            ->orderByDesc('pending_call_at')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $leads->map(fn (Lead $lead) => [
                'id' => $lead->id,
                'lead_code' => $lead->lead_code,
                'record_type' => $lead->record_type,
                'client_name' => $lead->client_name,
                'phone' => $lead->phone,
                'source_name' => $lead->source_name,
                'status' => $lead->status ? [
                    'id' => $lead->status->id,
                    'code' => $lead->status->code,
                    'name' => $lead->status->name,
                    'color' => $lead->status->color,
                ] : null,
                'project_name' => $lead->project?->name,
                'pending_call_at' => $lead->pending_call_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'pending_count' => $leads->count(),
            ],
        ]);
    }

    /**
     * CALL-FR-2 / CALL-FR-3 / CALL-FR-5: Log a call (including manual after-the-fact logging).
     */
    public function storeCall(Request $request, Lead $lead): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        $validated = $request->validate([
            'outcome' => ['required', 'in:connected,not_answered,busy,wrong_number'],
            'call_time' => ['nullable', 'date'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $call = $this->createCallRecord($lead, $agent, $validated);

        return response()->json([
            'success' => true,
            'message' => "Call logged ({$call->outcomeLabel()}).",
            'data' => [
                'id' => $call->id,
                'lead_id' => $call->lead_id,
                'outcome' => $call->outcome,
                'outcome_label' => $call->outcomeLabel(),
                'call_time' => $call->call_time?->toIso8601String(),
                'logged_at' => $call->logged_at?->toIso8601String(),
                'duration_seconds' => $call->duration_seconds,
                'note' => $call->note,
                'provider' => $call->provider,
            ],
        ], 201);
    }

    /**
     * APP-FR-18 / APP-FR-19 / APP-FR-22: Atomic post-call "Save Update" workflow.
     * Outcome is mandatory; status change, note, follow-up reminder, and site visit are optional.
     */
    public function postCallUpdate(Request $request, Lead $lead, LeadStatusService $statusService): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        $validated = $request->validate([
            'outcome' => ['required', 'in:connected,not_answered,busy,wrong_number'],
            'call_time' => ['nullable', 'date'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'call_note' => ['nullable', 'string', 'max:1000'],
            'lead_status_id' => ['nullable', 'integer', 'exists:lead_statuses,id'],
            // 'lead_status_id' => ['prohibited'],
            'note' => ['nullable', 'string', 'max:2000'],
            'follow_up' => ['nullable', 'array'],
            'follow_up.due_at' => ['required_with:follow_up', 'date'],
            'follow_up.note' => ['nullable', 'string', 'max:500'],
            'site_visit' => ['nullable', 'array'],
            'site_visit.scheduled_at' => ['required_with:site_visit', 'date'],
            'site_visit.project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'site_visit.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requestedStatus = null;
        if (! empty($validated['lead_status_id'])) {
            $requestedStatus = LeadStatus::where('id', $validated['lead_status_id'])->where('is_active', true)->first();
            if (! $requestedStatus) {
                return response()->json([
                    'success' => false,
                    'message' => 'The selected lead status is inactive or invalid.',
                ], 422);
            }
        }

        $result = DB::transaction(function () use ($lead, $agent, $validated, $requestedStatus, $statusService) {
            // 1. Create Call Log + clear pending_call_update + set first_response_at
            $call = $this->createCallRecord($lead, $agent, [
                'outcome' => $validated['outcome'],
                'call_time' => $validated['call_time'] ?? null,
                'duration_seconds' => $validated['duration_seconds'] ?? null,
                'note' => $validated['call_note'] ?? null,
            ]);

            // 2. Optional Note
            $noteModel = null;
            if (! empty($validated['note'])) {
                $noteModel = LeadNote::create([
                    'lead_id' => $lead->id,
                    'user_id' => $agent->id,
                    'author_name' => $agent->name,
                    'body' => $validated['note'],
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'note_added',
                    oldValue: null,
                    newValue: null,
                    note: $validated['note'],
                    actor: $agent,
                    alsoAudit: false
                );
            }

            // 3. Optional Follow-up Reminder
            $followUpModel = null;
            if (! empty($validated['follow_up'])) {
                $followUpModel = FollowUp::create([
                    'lead_id' => $lead->id,
                    'agent_id' => $lead->agent_id ?? $agent->id,
                    'created_by' => $agent->id,
                    'due_at' => $validated['follow_up']['due_at'],
                    'status' => FollowUp::STATUS_OPEN,
                    'note' => $validated['follow_up']['note'] ?? null,
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'followup_set',
                    oldValue: null,
                    newValue: $followUpModel->due_at->format('d M Y, h:i A'),
                    note: $followUpModel->note,
                    actor: $agent,
                    alsoAudit: false
                );
            }

            // 4. Optional Site Visit
            $siteVisitModel = null;
            if (! empty($validated['site_visit'])) {
                $siteVisitModel = SiteVisit::create([
                    'lead_id' => $lead->id,
                    'project_id' => $validated['site_visit']['project_id'] ?? $lead->project_id,
                    'agent_id' => $lead->agent_id ?? $agent->id,
                    'scheduled_at' => $validated['site_visit']['scheduled_at'],
                    'status' => SiteVisit::STATUS_SCHEDULED,
                    'notes' => $validated['site_visit']['notes'] ?? null,
                    'created_by' => $agent->id,
                ]);

                LeadLogService::record(
                    lead: $lead,
                    actionType: 'site_visit_scheduled',
                    oldValue: null,
                    newValue: $siteVisitModel->scheduled_at->format('d M Y, h:i A'),
                    note: $siteVisitModel->notes,
                    actor: $agent,
                    alsoAudit: false
                );
            }

            // 5. Status Change (explicit status wins; otherwise scheduling a site visit sets SITE_VISIT_SCHEDULED)
            if ($requestedStatus) {
                $statusService->changeStatus($lead, $requestedStatus, $agent, 'Updated via post-call workflow');
            } elseif ($siteVisitModel && ($svStatus = LeadStatus::byCode('SITE_VISIT_SCHEDULED'))) {
                $statusService->changeStatus($lead, $svStatus, $agent, 'Auto-updated on site visit scheduling');
            }
            /*if ($requestedStatus) {
                $statusService->changeStatus($lead, $requestedStatus, $agent, 'Updated via post-call workflow');
            } elseif (in_array($lead->status?->code, ['NEW', 'NOT_CONNECTED'], true)) {
                $code = $validated['outcome'] === 'connected' ? 'CONNECTED' : 'NOT_CONNECTED';
                $reason = collect([$call->outcomeLabel(), $validated['call_note'] ?? null])->filter()->implode(' - ');

                $statusService->changeStatus($lead, LeadStatus::byCode($code), $agent, $reason);
            }*/

            return compact('call', 'noteModel', 'followUpModel', 'siteVisitModel');
        });

        $lead->refresh()->load('status');

        return response()->json([
            'success' => true,
            'message' => 'Post-call update saved.',
            'data' => [
                'lead_id' => $lead->id,
                'pending_call_update' => (bool) $lead->pending_call_update,
                'status' => $lead->status ? [
                    'id' => $lead->status->id,
                    'code' => $lead->status->code,
                    'name' => $lead->status->name,
                    'color' => $lead->status->color,
                ] : null,
                'call_log' => [
                    'id' => $result['call']->id,
                    'outcome' => $result['call']->outcome,
                    'outcome_label' => $result['call']->outcomeLabel(),
                    'call_time' => $result['call']->call_time?->toIso8601String(),
                    'logged_at' => $result['call']->logged_at?->toIso8601String(),
                ],
                'note' => $result['noteModel'] ? [
                    'id' => $result['noteModel']->id,
                    'body' => $result['noteModel']->body,
                ] : null,
                'follow_up' => $result['followUpModel'] ? [
                    'id' => $result['followUpModel']->id,
                    'due_at' => $result['followUpModel']->due_at?->toIso8601String(),
                    'status' => $result['followUpModel']->status,
                ] : null,
                'site_visit' => $result['siteVisitModel'] ? [
                    'id' => $result['siteVisitModel']->id,
                    'scheduled_at' => $result['siteVisitModel']->scheduled_at?->toIso8601String(),
                    'status' => $result['siteVisitModel']->status,
                ] : null,
            ],
        ], 201);
    }

    protected function createCallRecord(Lead $lead, User $agent, array $data): CallLog
    {
        $callTime = ! empty($data['call_time']) ? $data['call_time'] : now();

        $call = CallLog::create([
            'lead_id' => $lead->id,
            'agent_id' => $agent->id,
            'call_time' => $callTime,
            'logged_at' => now(),
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'outcome' => $data['outcome'],
            'note' => $data['note'] ?? null,
            'provider' => 'phone',
        ]);

        $leadUpdates = [
            'pending_call_update' => false,
            'pending_call_at' => null,
        ];

        if (! $lead->first_response_at) {
            $leadUpdates['first_response_at'] = $call->call_time;
        }

        $lead->update($leadUpdates);

        LeadLogService::record(
            lead: $lead,
            actionType: 'call_logged',
            oldValue: null,
            newValue: $call->outcomeLabel(),
            note: $data['note'] ?? null,
            actor: $agent,
            alsoAudit: false
        );

        return $call;
    }
}
