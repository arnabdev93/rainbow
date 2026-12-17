<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgentActivityController extends Controller
{
    public function followUps(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        // $agentLeadIds = Lead::where('agent_id', $agent->id)->pluck('id');
        $agentLeadIds = Lead::where('agent_id', $agent->id)
            ->whereHas('status', fn ($q) => $q->whereNotIn('code', ['NOT_INTERESTED', 'LOST']))
            ->pluck('id');

        $query = FollowUp::with(['lead.status'])
            ->whereIn('lead_id', $agentLeadIds);

        $filter = $request->input('filter', 'open');
        if ($filter === 'overdue') {
            $query->overdue();
        } elseif ($filter === 'today') {
            $query->dueToday();
        } elseif ($filter === 'done') {
            $query->where('status', FollowUp::STATUS_DONE);
        } elseif ($filter === 'open') {
            $query->where('status', FollowUp::STATUS_OPEN);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $query->orderBy('due_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (FollowUp $f) => $this->formatFollowUp($f))->values(),
            'counts' => [
                'today' => FollowUp::whereIn('lead_id', $agentLeadIds)->dueToday()->count(),
                'overdue' => FollowUp::whereIn('lead_id', $agentLeadIds)->overdue()->count(),
                'open' => FollowUp::whereIn('lead_id', $agentLeadIds)->open()->count(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeFollowUp(Request $request, Lead $lead): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        abort_unless((int) $lead->agent_id === (int) $agent->id, 403, 'You do not have access to this lead.');
        // abort_unless($this->canAccessLead($agent, $lead), 403, 'You do not have access to this lead.');
        // jodi manager login koreu follow up korte chai

        $validated = $request->validate([
            'due_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
            'tag' => ['nullable', Rule::in(['Hot', 'Warm', 'Cold', 'Agent'])],
        ]);
        $followUp = FollowUp::create([
            'lead_id' => $lead->id,
            'agent_id' => $agent->id,
            'created_by' => $agent->id,
            'due_at' => $validated['due_at'],
            'status' => FollowUp::STATUS_OPEN,
            'note' => $validated['note'] ?? null,
            'tag' => $validated['tag'] ?? null,
        ]);

        LeadLogService::record(
            lead: $lead,
            actionType: 'followup_set',
            oldValue: null,
            newValue: $followUp->due_at->format('d M Y, h:i A'),
            note: $validated['note'] ?? null,
            actor: $agent,
            alsoAudit: false
        );

        $followUp->load('lead.status');

        return response()->json([
            'success' => true,
            'message' => 'Follow-up reminder scheduled.',
            'data' => $this->formatFollowUp($followUp),
        ], 201);
    }

    public function updateFollowUp(Request $request, FollowUp $followUp): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $lead = $followUp->lead;
        abort_unless($lead && (int) $lead->agent_id === (int) $agent->id, 403, 'You do not have access to this follow-up.');
        // abort_unless($this->canAccessLead($agent, $lead), 403, 'You do not have access to this follow-up.');
        // jodi manager login koreu follow up korte chai


        $validated = $request->validate([
            'action' => ['required', 'in:done,reschedule'],
            'due_at' => ['required_if:action,reschedule', 'nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['action'] === 'done') {
            $followUp->update([
                'status' => FollowUp::STATUS_DONE,
                'completed_at' => now(),
                'note' => $validated['note'] ?? $followUp->note,
            ]);

            LeadLogService::record($lead, 'followup_done', 'Open', 'Done', $followUp->note, $agent, false);

            return response()->json([
                'success' => true,
                'message' => 'Follow-up marked as done.',
                'data' => $this->formatFollowUp($followUp->fresh('lead.status')),
            ]);
        }

        $oldDue = $followUp->due_at->format('d M Y, h:i A');
        $followUp->update([
            'due_at' => $validated['due_at'],
            'status' => FollowUp::STATUS_OPEN,
            'completed_at' => null,
            'note' => $validated['note'] ?? $followUp->note,
        ]);
        //new
        $followUp->forceFill(['reminder_sent_at' => null])->save();
        //
        $fresh = $followUp->fresh('lead.status');

        LeadLogService::record(
            $lead,
            'followup_rescheduled',
            $oldDue,
            $fresh->due_at->format('d M Y, h:i A'),
            $validated['note'] ?? null,
            $agent,
            false
        );

        return response()->json([
            'success' => true,
            'message' => 'Follow-up rescheduled.',
            'data' => $this->formatFollowUp($fresh),
        ]);
    }

    public function siteVisits(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        // $agentLeadIds = Lead::where('agent_id', $agent->id)->pluck('id');
        $agentLeadIds = Lead::where('agent_id', $agent->id)
        ->whereHas('status', fn ($q) => $q->whereNotIn('code', ['NOT_INTERESTED', 'LOST']))
        ->pluck('id');

        $query = SiteVisit::with(['lead.status', 'project'])
            ->whereIn('lead_id', $agentLeadIds);

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($projectId = $request->input('project_id')) {
            $query->where('project_id', $projectId);
        }
        if ($date = $request->input('date')) {
            $query->whereDate('scheduled_at', $date);
        }
        if ($scope = $request->input('scope')) {
            if ($scope === 'upcoming') {
                $query->where('scheduled_at', '>=', now())->where('status', SiteVisit::STATUS_SCHEDULED);
            } elseif ($scope === 'past') {
                $query->where(function ($q) {
                    $q->where('scheduled_at', '<', now())
                        ->orWhereIn('status', [SiteVisit::STATUS_DONE, SiteVisit::STATUS_MISSED, SiteVisit::STATUS_CANCELED]);
                });
            }
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $paginator = $query->orderByDesc('scheduled_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (SiteVisit $v) => $this->formatSiteVisit($v))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeSiteVisit(Request $request, Lead $lead, LeadStatusService $statusService): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        abort_unless((int) $lead->agent_id === (int) $agent->id, 403, 'You do not have access to this lead.');
        // abort_unless($this->canAccessLead($agent, $lead), 403, 'You do not have access to this lead.');
        // jodi manager login koreu meeting create korte chai


        $validated = $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $visit = SiteVisit::create([
            'lead_id' => $lead->id,
            'project_id' => $validated['project_id'] ?? $lead->project_id,
            'agent_id' => $agent->id,
            'scheduled_at' => $validated['scheduled_at'],
            'status' => SiteVisit::STATUS_SCHEDULED,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $agent->id,
        ]);

        LeadLogService::record(
            $lead,
            'site_visit_scheduled',
            null,
            $visit->scheduled_at->format('d M Y, h:i A'),
            $validated['notes'] ?? null,
            $agent,
            false
        );

        if ($st = LeadStatus::byCode('SITE_VISIT_SCHEDULED')) {
            $statusService->changeStatus($lead, $st, $agent, 'Auto-updated on site visit scheduling');
        }

        return response()->json([
            'success' => true,
            'message' => 'Site visit scheduled.',
            'data' => $this->formatSiteVisit($visit->load(['lead.status', 'project'])),
        ], 201);
    }

    public function updateSiteVisit(Request $request, SiteVisit $siteVisit, LeadStatusService $statusService): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $lead = $siteVisit->lead;
        abort_unless($lead && (int) $lead->agent_id === (int) $agent->id, 403, 'You do not have access to this site visit.');
        // abort_unless($this->canAccessLead($agent, $lead), 403, 'You do not have access to this site visit.');
        //jodi manager login koreu meeting create korte chai

        $validated = $request->validate([
            'status' => ['required', 'in:scheduled,done,missed,canceled'],
            'scheduled_at' => ['nullable', 'date'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $oldStatus = $siteVisit->status;
        $siteVisit->update([
            'status' => $validated['status'],
            'scheduled_at' => ! empty($validated['scheduled_at']) ? $validated['scheduled_at'] : $siteVisit->scheduled_at,
            'project_id' => array_key_exists('project_id', $validated) && $validated['project_id'] !== null
                ? $validated['project_id']
                : $siteVisit->project_id,
            'notes' => $validated['notes'] ?? $siteVisit->notes,
        ]);
        if ($siteVisit->wasChanged('scheduled_at')) {
            $siteVisit->forceFill(['reminder_sent_at' => null])->save();
        }
        LeadLogService::record(
            $lead,
            'site_visit_' . $validated['status'],
            ucfirst($oldStatus),
            ucfirst($validated['status']),
            $validated['notes'] ?? null,
            $agent,
            false
        );

        // SV-FR-2: Sync lead status & trigger CAPI
        if ($validated['status'] === SiteVisit::STATUS_DONE && ($st = LeadStatus::byCode('SITE_VISIT_DONE'))) {
            $statusService->changeStatus($lead, $st, $agent, 'Auto-updated when site visit marked done');
        } elseif ($validated['status'] === SiteVisit::STATUS_CANCELED && ($st = LeadStatus::byCode('SITE_VISIT_CANCELED'))) {
            $statusService->changeStatus($lead, $st, $agent, 'Auto-updated when site visit canceled');
        } elseif ($validated['status'] === SiteVisit::STATUS_SCHEDULED && ($st = LeadStatus::byCode('SITE_VISIT_SCHEDULED'))) {
            $statusService->changeStatus($lead, $st, $agent, 'Site visit rescheduled');
        }

        return response()->json([
            'success' => true,
            'message' => 'Site visit updated.',
            'data' => $this->formatSiteVisit($siteVisit->fresh(['lead.status', 'project'])),
        ]);
    }

    /**
     * APP-FR-25: My Performance screen metrics for a selected period.
     */
    public function performance(Request $request): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();

        $period = $request->input('period', 'today');
        [$start, $end] = $this->resolvePeriodRange($period, $request->input('date_from'), $request->input('date_to'));

        $callsQuery = CallLog::where('agent_id', $agent->id)->whereBetween('call_time', [$start, $end]);
        $callsLogged = (clone $callsQuery)->count();
        $connectedCalls = (clone $callsQuery)->where('outcome', 'connected')->count();
        $outcomeCounts = [
            'connected' => $connectedCalls,
            'not_answered' => (clone $callsQuery)->where('outcome', 'not_answered')->count(),
            'busy' => (clone $callsQuery)->where('outcome', 'busy')->count(),
            'wrong_number' => (clone $callsQuery)->where('outcome', 'wrong_number')->count(),
        ];

        $agentLeadIds = Lead::where('agent_id', $agent->id)->pluck('id');

        $followUpsDone = FollowUp::whereIn('lead_id', $agentLeadIds)
            ->where('status', FollowUp::STATUS_DONE)
            ->whereBetween('completed_at', [$start, $end])
            ->count();

        $followUpsOverdue = FollowUp::whereIn('lead_id', $agentLeadIds)->overdue()->count();
        $followUpsDueToday = FollowUp::whereIn('lead_id', $agentLeadIds)->dueToday()->count();

        $leadsAssigned = Lead::where('agent_id', $agent->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $leadsContacted = CallLog::where('agent_id', $agent->id)
            ->whereBetween('call_time', [$start, $end])
            ->distinct('lead_id')
            ->count('lead_id');

        $wonStatusIds = LeadStatus::where('type', LeadStatus::TYPE_WON)->pluck('id');
        $conversionsBooked = Lead::where('agent_id', $agent->id)
            ->whereIn('lead_status_id', $wonStatusIds)
            ->whereBetween('updated_at', [$start, $end])
            ->count();

        $siteVisitsScheduled = SiteVisit::whereIn('lead_id', $agentLeadIds)
            ->where('status', SiteVisit::STATUS_SCHEDULED)
            ->whereBetween('scheduled_at', [$start, $end])
            ->count();

        $siteVisitsDone = SiteVisit::whereIn('lead_id', $agentLeadIds)
            ->where('status', SiteVisit::STATUS_DONE)
            ->whereBetween('updated_at', [$start, $end])
            ->count();

        $pendingCallUpdates = Lead::where('agent_id', $agent->id)
            ->where('pending_call_update', true)
            ->count();

        $statusBreakdown = LeadStatus::active()->ordered()->get()->map(fn (LeadStatus $s) => [
            'status_id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'color' => $s->color,
            'count' => Lead::where('agent_id', $agent->id)->where('lead_status_id', $s->id)->count(),
        ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'date_from' => $start->toIso8601String(),
                'date_to' => $end->toIso8601String(),
                'calls_logged' => $callsLogged,
                'connected_calls' => $connectedCalls,
                'not_connected_calls' => max(0, $callsLogged - $connectedCalls),
                'call_outcomes' => $outcomeCounts,
                'follow_ups_done' => $followUpsDone,
                'follow_ups_overdue' => $followUpsOverdue,
                'follow_ups_due_today' => $followUpsDueToday,
                'leads_assigned' => $leadsAssigned,
                'leads_contacted' => $leadsContacted,
                'conversions_booked' => $conversionsBooked,
                'site_visits_scheduled' => $siteVisitsScheduled,
                'site_visits_done' => $siteVisitsDone,
                'pending_call_updates' => $pendingCallUpdates,
                'status_breakdown' => $statusBreakdown,
            ],
        ]);
    }

    protected function resolvePeriodRange(string $period, ?string $dateFrom, ?string $dateTo): array
    {
        return match ($period) {
            'week' => [now()->startOfWeek(), now()->endOfWeek()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            'all' => [Carbon::create(2020, 1, 1)->startOfDay(), now()->endOfDay()],
            'custom' => [
                $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : now()->startOfMonth(),
                $dateTo ? Carbon::parse($dateTo)->endOfDay() : now()->endOfDay(),
            ],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }

    protected function formatFollowUp(FollowUp $followUp): array
    {
        return [
            'id' => $followUp->id,
            'lead' => $followUp->lead ? [
                'id' => $followUp->lead->id,
                'lead_code' => $followUp->lead->lead_code,
                'client_name' => $followUp->lead->client_name,
                'phone' => $followUp->lead->phone,
                'status' => $followUp->lead->status?->name,
            ] : null,
            'due_at' => $followUp->due_at?->toIso8601String(),
            'status' => $followUp->status,
            'tag' => $followUp->tag,
            'is_overdue' => $followUp->isOverdue(),
            'note' => $followUp->note,
            'completed_at' => $followUp->completed_at?->toIso8601String(),
            'created_at' => $followUp->created_at?->toIso8601String(),
        ];
    }

    protected function formatSiteVisit(SiteVisit $visit): array
    {
        return [
            'id' => $visit->id,
            'lead' => $visit->lead ? [
                'id' => $visit->lead->id,
                'lead_code' => $visit->lead->lead_code,
                'client_name' => $visit->lead->client_name,
                'phone' => $visit->lead->phone,
                'status' => $visit->lead->status?->name,
            ] : null,
            'project' => $visit->project ? [
                'id' => $visit->project->id,
                'name' => $visit->project->name,
                'location' => $visit->project->location,
            ] : null,
            'scheduled_at' => $visit->scheduled_at?->toIso8601String(),
            'status' => $visit->status,
            'notes' => $visit->notes,
            'created_at' => $visit->created_at?->toIso8601String(),
            'updated_at' => $visit->updated_at?->toIso8601String(),
        ];
    }
    // jodi manager login koreu f0llowsup/ meeting create korte chai
    // protected function canAccessLead(User $user, ?Lead $lead): bool
    // {
    //     return $lead && Lead::visibleTo($user)->whereKey($lead->id)->exists();
    // }
}
