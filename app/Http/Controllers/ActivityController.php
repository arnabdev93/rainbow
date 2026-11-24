<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function storeCall(Request $request, Lead $lead): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $lead->id)->exists(), 403);

        $validated = $request->validate([
            'outcome' => ['required', 'in:connected,not_answered,busy,wrong_number'],
            'call_time' => ['nullable', 'date'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:36000'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $callTime = ! empty($validated['call_time']) ? $validated['call_time'] : now();

        $call = CallLog::create([
            'lead_id' => $lead->id,
            'agent_id' => $user->isAgent() ? $user->id : ($lead->agent_id ?? $user->id),
            'call_time' => $callTime,
            'logged_at' => now(),
            'duration_seconds' => $validated['duration_seconds'] ?? null,
            'outcome' => $validated['outcome'],
            'note' => $validated['note'] ?? null,
            'provider' => 'phone',
        ]);

        // CALL-FR-6: First call sets lead's first_response_at
        if (! $lead->first_response_at) {
            $lead->update(['first_response_at' => $call->call_time]);
        }

        LeadLogService::record(
            lead: $lead,
            actionType: 'call_logged',
            oldValue: null,
            newValue: $call->outcomeLabel(),
            note: $validated['note'] ?? null,
            actor: $user,
            alsoAudit: false
        );

        return back()->with('success', "Call logged ({$call->outcomeLabel()}).");
    }

    public function followUps(Request $request): View
    {
        $user = $request->user();
        $visibleLeadIds = Lead::visibleTo($user)->pluck('id');

        $query = FollowUp::with(['lead.status', 'agent'])
            ->whereIn('lead_id', $visibleLeadIds);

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

        if ($agentId = $request->input('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        $followUps = $query->orderBy('due_at')->paginate(25)->withQueryString();
        $overdueCount = FollowUp::whereIn('lead_id', $visibleLeadIds)->overdue()->count();
        $dueTodayCount = FollowUp::whereIn('lead_id', $visibleLeadIds)->dueToday()->count();

        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isAgent(), fn ($q) => $q->where('id', $user->id))
            ->orderBy('name')
            ->get();

        return view('activities.follow-ups', compact('followUps', 'filter', 'overdueCount', 'dueTodayCount', 'agents'));
    }

    public function storeFollowUp(Request $request, Lead $lead): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $lead->id)->exists(), 403);

        $validated = $request->validate([
            'due_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $followUp = FollowUp::create([
            'lead_id' => $lead->id,
            'agent_id' => $lead->agent_id ?? $user->id,
            'created_by' => $user->id,
            'due_at' => $validated['due_at'],
            'status' => FollowUp::STATUS_OPEN,
            'note' => $validated['note'] ?? null,
        ]);

        LeadLogService::record(
            lead: $lead,
            actionType: 'followup_set',
            oldValue: null,
            newValue: $followUp->due_at->format('d M Y, h:i A'),
            note: $validated['note'] ?? null,
            actor: $user,
            alsoAudit: false
        );

        return back()->with('success', 'Follow-up reminder scheduled.');
    }

    public function updateFollowUp(Request $request, FollowUp $followUp): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $followUp->lead_id)->exists(), 403);

        $action = $request->input('action');

        if ($action === 'done') {
            $followUp->update([
                'status' => FollowUp::STATUS_DONE,
                'completed_at' => now(),
            ]);
            LeadLogService::record($followUp->lead, 'followup_done', 'Open', 'Done', $followUp->note, $user, false);

            return back()->with('success', 'Follow-up marked as done.');
        }

        $validated = $request->validate([
            'due_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $oldDue = $followUp->due_at->format('d M Y, h:i A');
        $followUp->update([
            'due_at' => $validated['due_at'],
            'status' => FollowUp::STATUS_OPEN,
            'note' => $validated['note'] ?? $followUp->note,
        ]);

        LeadLogService::record(
            $followUp->lead,
            'followup_rescheduled',
            $oldDue,
            $followUp->fresh()->due_at->format('d M Y, h:i A'),
            $validated['note'] ?? null,
            $user,
            false
        );

        return back()->with('success', 'Follow-up rescheduled.');
    }

    public function siteVisits(Request $request): View
    {
        $user = $request->user();
        $visibleLeadIds = Lead::visibleTo($user)->pluck('id');

        $query = SiteVisit::with(['lead', 'project', 'agent'])
            ->whereIn('lead_id', $visibleLeadIds);

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($projectId = $request->input('project_id')) {
            $query->where('project_id', $projectId);
        }
        if ($agentId = $request->input('agent_id')) {
            $query->where('agent_id', $agentId);
        }
        if ($date = $request->input('date')) {
            $query->whereDate('scheduled_at', $date);
        }

        $visits = $query->orderByDesc('scheduled_at')->paginate(25)->withQueryString();
        $projects = Project::active()->orderBy('name')->get();
        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isAgent(), fn ($q) => $q->where('id', $user->id))
            ->orderBy('name')
            ->get();

        return view('activities.site-visits', compact('visits', 'projects', 'agents'));
    }

    public function storeSiteVisit(Request $request, Lead $lead, LeadStatusService $statusService): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $lead->id)->exists(), 403);

        $validated = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $visit = SiteVisit::create([
            'lead_id' => $lead->id,
            'project_id' => $validated['project_id'] ?? $lead->project_id,
            'agent_id' => $lead->agent_id ?? $user->id,
            'scheduled_at' => $validated['scheduled_at'],
            'status' => SiteVisit::STATUS_SCHEDULED,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        LeadLogService::record(
            $lead,
            'site_visit_scheduled',
            null,
            $visit->scheduled_at->format('d M Y, h:i A'),
            $validated['notes'] ?? null,
            $user,
            false
        );

        // SV-FR-2: Scheduling a visit sets lead status to SITE VISIT SCHEDULED
        if ($st = LeadStatus::byCode('SITE_VISIT_SCHEDULED')) {
            $statusService->changeStatus($lead, $st, $user, 'Auto-updated on site visit scheduling');
        }

        return back()->with('success', 'Site visit scheduled and lead status updated.');
    }

    public function updateSiteVisit(Request $request, SiteVisit $siteVisit, LeadStatusService $statusService): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $siteVisit->lead_id)->exists(), 403);

        $validated = $request->validate([
            'status' => ['required', 'in:scheduled,done,missed,canceled'],
            'scheduled_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $oldStatus = $siteVisit->status;
        $siteVisit->update([
            'status' => $validated['status'],
            'scheduled_at' => ! empty($validated['scheduled_at']) ? $validated['scheduled_at'] : $siteVisit->scheduled_at,
            'notes' => $validated['notes'] ?? $siteVisit->notes,
        ]);

        $lead = $siteVisit->lead;
        LeadLogService::record(
            $lead,
            'site_visit_' . $validated['status'],
            ucfirst($oldStatus),
            ucfirst($validated['status']),
            $validated['notes'] ?? null,
            $user,
            false
        );

        // SV-FR-2: Sync lead status & trigger CAPI (e.g., SITE VISIT DONE -> Site Visit CAPI event)
        if ($validated['status'] === SiteVisit::STATUS_DONE && ($st = LeadStatus::byCode('SITE_VISIT_DONE'))) {
            $statusService->changeStatus($lead, $st, $user, 'Auto-updated when site visit marked done');
        } elseif ($validated['status'] === SiteVisit::STATUS_CANCELED && ($st = LeadStatus::byCode('SITE_VISIT_CANCELED'))) {
            $statusService->changeStatus($lead, $st, $user, 'Auto-updated when site visit canceled');
        } elseif ($validated['status'] === SiteVisit::STATUS_SCHEDULED && ($st = LeadStatus::byCode('SITE_VISIT_SCHEDULED'))) {
            $statusService->changeStatus($lead, $st, $user, 'Site visit rescheduled');
        }

        return back()->with('success', 'Site visit updated.');
    }
}
