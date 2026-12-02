<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\CapiEventLog;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        // $datePreset = $request->input('date_preset', 'all');
        // $datePreset = $request->input('date_preset', 'today');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', 'today');
        $managerId = $user->isSuperAdmin() ? $request->input('manager_id') : ($user->isManager() ? $user->id : null);
        $agentId = $user->isAgent() ? $user->id : $request->input('agent_id');
        $sourceId = $request->input('lead_source_id');
        $projectId = $request->input('project_id');

        [$start, $end] = $this->resolveDateRange($datePreset, $dateFrom, $dateTo);
        /*
        $baseLeadQuery = Lead::visibleTo($user);
        if ($start && $end) {
            $baseLeadQuery->whereBetween('created_at', [$start, $end]);
        }
        if ($managerId && $user->isSuperAdmin()) {
            $baseLeadQuery->where('manager_id', $managerId);
        }
        if ($agentId) {
            $baseLeadQuery->where('agent_id', $agentId);
        }
        if ($sourceId) {
            $baseLeadQuery->where('lead_source_id', $sourceId);
        }
        if ($projectId) {
            $baseLeadQuery->where('project_id', $projectId);
        }
        */
        $baseLeadQuery = $this->scopedLeadQuery($request, $user, $start, $end);
        // 5 Analytics Cards mapped dynamically from lead_statuses.dashboard_card
        $statuses = LeadStatus::ordered()->get();
        $cardCounts = [];
        foreach (array_keys(LeadStatus::DASHBOARD_CARDS) as $cardKey) {
            $statusIds = $statuses->where('dashboard_card', $cardKey)->pluck('id')->all();
            $q = (clone $baseLeadQuery);
            if ($cardKey === 'follow_up') {
                $q->where(function ($sub) use ($statusIds) {
                    $sub->whereIn('lead_status_id', $statusIds)
                        ->orWhereHas('openFollowUps');
                });
            } else {
                $q->whereIn('lead_status_id', $statusIds);
            }
            $cardCounts[$cardKey] = $q->count();
        }

        $totalLeads = (clone $baseLeadQuery)->count();
        $unassignedCount = (clone $baseLeadQuery)->whereNull('agent_id')->count();

        // Lead Funnel (Open & Won active statuses in list order)
        $funnelStatuses = $statuses->where('is_active', true)->whereIn('type', ['open', 'won']);
        $funnel = [];
        foreach ($funnelStatuses as $st) {
            $count = (clone $baseLeadQuery)->where('lead_status_id', $st->id)->count();
            $funnel[] = [
                'id' => $st->id,
                'name' => $st->name,
                'color' => $st->color,
                'count' => $count,
                'percent' => $totalLeads > 0 ? round(($count / $totalLeads) * 100, 1) : 0,
            ];
        }

        // Call metrics
        $leadIdsScope = (clone $baseLeadQuery)->pluck('id');
        $callQuery = CallLog::whereIn('lead_id', $leadIdsScope);
        if ($start && $end) {
            $callQuery->whereBetween('call_time', [$start, $end]);
        }
        $callsTodayCount = (clone $callQuery)->count();
        $callOutcomeSplit = [
            'connected' => (clone $callQuery)->where('outcome', 'connected')->count(),
            'not_answered' => (clone $callQuery)->where('outcome', 'not_answered')->count(),
            'busy' => (clone $callQuery)->where('outcome', 'busy')->count(),
            'wrong_number' => (clone $callQuery)->where('outcome', 'wrong_number')->count(),
        ];

        $contactedLeadsCount = (clone $baseLeadQuery)->whereNotNull('first_response_at')->count();
        $leadsContactedPct = $totalLeads > 0 ? round(($contactedLeadsCount / $totalLeads) * 100, 1) : 0;

        $responseTimes = (clone $baseLeadQuery)
            ->whereNotNull('assigned_at')
            ->whereNotNull('first_response_at')
            ->get(['assigned_at', 'first_response_at'])
            ->map(fn ($l) => max(0, $l->assigned_at->diffInMinutes($l->first_response_at)));
        $avgFirstResponseMins = $responseTimes->count() > 0 ? round($responseTimes->avg(), 1) : null;

        // Follow-up metrics
        $followUpBase = FollowUp::whereIn('lead_id', $leadIdsScope);
        $totalFollowUps = (clone $followUpBase)->count();
        $doneFollowUps = (clone $followUpBase)->where('status', FollowUp::STATUS_DONE)->count();
        $followUpsDonePct = $totalFollowUps > 0 ? round(($doneFollowUps / $totalFollowUps) * 100, 1) : 0;
        $dueTodayFollowUps = (clone $followUpBase)->dueToday()->count();
        $overdueFollowUps = (clone $followUpBase)->overdue()->count();

        // Agent Productivity Leaderboard (DASH-FR-8/9/15)
        $agentsQuery = User::agents()->with('manager');
        if ($user->isManager()) {
            $agentsQuery->where('manager_id', $user->id);
        } elseif ($user->isAgent()) {
            $agentsQuery->where('id', $user->id);
        } elseif ($managerId) {
            $agentsQuery->where('manager_id', $managerId);
        }
        if ($agentId) {
            $agentsQuery->where('id', $agentId);
        }

        $bookedStatusIds = $statuses->where('dashboard_card', 'booked')->pluck('id')->all();
        $leaderboard = $agentsQuery->get()->map(function (User $agent) use ($leadIdsScope, $start, $end, $bookedStatusIds) {
            $agentCalls = CallLog::where('agent_id', $agent->id)->whereIn('lead_id', $leadIdsScope);
            if ($start && $end) {
                $agentCalls->whereBetween('call_time', [$start, $end]);
            }
            $totalCalls = (clone $agentCalls)->count();
            $connectedCalls = (clone $agentCalls)->where('outcome', 'connected')->count();
            $notConnectedCalls = $totalCalls - $connectedCalls;

            $agentLeads = Lead::where('agent_id', $agent->id)->whereIn('id', $leadIdsScope);
            $leadsContacted = (clone $agentLeads)->whereNotNull('first_response_at')->count();
            $bookedLeads = (clone $agentLeads)->whereIn('lead_status_id', $bookedStatusIds)->count();

            return [
                'agent' => $agent,
                'total_calls' => $totalCalls,
                'connected_calls' => $connectedCalls,
                'not_connected_calls' => $notConnectedCalls,
                'leads_contacted' => $leadsContacted,
                'booked_leads' => $bookedLeads,
            ];
        })->sortByDesc(fn ($row) => [$row['booked_leads'], $row['total_calls']])->values();

        // Recent CAPI events (for Super Admin)
        $recentCapiEvents = $user->isSuperAdmin()
            ? CapiEventLog::with('lead')->latest()->limit(6)->get()
            : collect();

        // Filter dropdown data
        $managers = $user->isSuperAdmin() ? User::managers()->orderBy('name')->get() : collect();
        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isSuperAdmin() && $managerId, fn ($q) => $q->where('manager_id', $managerId))
            ->orderBy('name')
            ->get();
        $sources = LeadSource::active()->ordered()->get();
        $projects = Project::active()->orderBy('name')->get();

        return view('dashboard.index', compact(
            'cardCounts',
            'totalLeads',
            'unassignedCount',
            'funnel',
            'callsTodayCount',
            'callOutcomeSplit',
            'leadsContactedPct',
            'avgFirstResponseMins',
            'followUpsDonePct',
            'dueTodayFollowUps',
            'overdueFollowUps',
            'leaderboard',
            'recentCapiEvents',
            'managers',
            'agents',
            'sources',
            'projects',
            'datePreset',
            'dateFrom',
            'dateTo'
        ));
    }
    protected function resolveDateRange(string $preset, ?string $from, ?string $to): array
    {
        try {
            return match ($preset) {
                'today' => [now()->startOfDay(), now()->endOfDay()],
                '7days' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
                '30days' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
                'custom' => [
                    $from ? Carbon::parse($from)->startOfDay() : null,
                    $to ? Carbon::parse($to)->endOfDay() : null,
                ],
                default => [null, null],
            };
        } catch (\Throwable $e) {
            return [now()->startOfDay(), now()->endOfDay()];
        }
    }
    protected function scopedLeadQuery(Request $request, User $user, ?Carbon $start, ?Carbon $end)
    {
        $managerId = $user->isSuperAdmin() ? $request->input('manager_id') : null;
        $agentId   = $user->isAgent() ? $user->id : $request->input('agent_id');

        return Lead::visibleTo($user)
            ->when($start && $end, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
            ->when($managerId, fn ($q) => $q->where('manager_id', $managerId))
            ->when($agentId, fn ($q) => $q->where('agent_id', $agentId))
            ->when($request->input('lead_source_id'), fn ($q, $v) => $q->where('lead_source_id', $v))
            ->when($request->input('project_id'), fn ($q, $v) => $q->where('project_id', $v));
    }
    public function agentCalls(Request $request, User $agent): View
    {
        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin()
            || ($user->isManager() && $agent->manager_id === $user->id)
            || ($user->isAgent() && $agent->id === $user->id),
            403
        );

        $dateFrom   = $request->input('date_from');
        $dateTo     = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo) ? 'custom' : $request->input('date_preset', 'today');
        [$start, $end] = $this->resolveDateRange($datePreset, $dateFrom, $dateTo);

        $leadIds = $this->scopedLeadQuery($request, $user, $start, $end)->pluck('id');

        $callsBase = CallLog::where('agent_id', $agent->id)->whereIn('lead_id', $leadIds);
        if ($start && $end) {
            $callsBase->whereBetween('call_time', [$start, $end]);
        }

        $outcomeCounts = [
            'all'          => (clone $callsBase)->count(),
            'connected'    => (clone $callsBase)->where('outcome', 'connected')->count(),
            'not_answered' => (clone $callsBase)->where('outcome', 'not_answered')->count(),
            'busy'         => (clone $callsBase)->where('outcome', 'busy')->count(),
            'wrong_number' => (clone $callsBase)->where('outcome', 'wrong_number')->count(),
        ];
        $totalDuration = (clone $callsBase)->sum('duration_seconds');

        $outcome = $request->input('outcome');
        $calls = (clone $callsBase)
            ->with('lead')
            ->when(array_key_exists((string) $outcome, $outcomeCounts) && $outcome !== 'all',
                fn ($q) => $q->where('outcome', $outcome))
            ->orderByDesc('call_time')
            ->paginate(25)
            ->withQueryString();

        $agent->load('manager');

        return view('dashboard.agent-calls', compact(
            'agent', 'calls', 'outcomeCounts', 'outcome', 'totalDuration', 'datePreset', 'dateFrom', 'dateTo'
        ));
    }
}
