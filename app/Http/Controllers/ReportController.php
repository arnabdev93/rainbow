<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\DateRanger;
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->when($user->isAgent(), fn ($q) => $q->where('id', $user->id))
            ->orderBy('name')
            ->get();

        $sources = LeadSource::ordered()->get();
        $statuses = LeadStatus::ordered()->get();
        
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', '30days');

        $leadQuery = $this->buildFilteredQuery($request);
        $totalLeads = (clone $leadQuery)->count();

        // Leads by Source
        $bySource = (clone $leadQuery)
            ->selectRaw('source_name, COUNT(*) as total')
            ->groupBy('source_name')
            ->orderByDesc('total')
            ->get();

        // Leads by Meta Campaign
        $byCampaign = (clone $leadQuery)
            ->whereNotNull('campaign_name')
            ->selectRaw('campaign_name, COUNT(*) as total')
            ->groupBy('campaign_name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // Leads by Status
        $byStatus = $statuses->map(function ($st) use ($leadQuery, $totalLeads) {
            $cnt = (clone $leadQuery)->where('lead_status_id', $st->id)->count();

            return [
                'name' => $st->name,
                'color' => $st->color,
                'count' => $cnt,
                'pct' => $totalLeads > 0 ? round(($cnt / $totalLeads) * 100, 1) : 0,
            ];
        });

        // Agent summary
        $bookedIds = $statuses->where('dashboard_card', 'booked')->pluck('id')->all();
        $agentSummary = $agents->map(function ($agent) use ($leadQuery, $bookedIds, $request) {
            $agentLeadIds = (clone $leadQuery)->where('agent_id', $agent->id)->pluck('id');
            $calls = CallLog::where('agent_id', $agent->id)
                ->when($request->filled('date_from'), fn ($q) => $q->whereDate('call_time', '>=', $request->input('date_from')))
                ->when($request->filled('date_to'), fn ($q) => $q->whereDate('call_time', '<=', $request->input('date_to')));

            return [
                'agent' => $agent,
                'assigned' => $agentLeadIds->count(),
                'contacted' => Lead::whereIn('id', $agentLeadIds)->whereNotNull('first_response_at')->count(),
                'booked' => Lead::whereIn('id', $agentLeadIds)->whereIn('lead_status_id', $bookedIds)->count(),
                'total_calls' => (clone $calls)->count(),
                'connected_calls' => (clone $calls)->where('outcome', 'connected')->count(),
            ];
        });

        return view('reports.index', compact(
            'agents',
            'sources',
            'statuses',
            'totalLeads',
            'bySource',
            'byCampaign',
            'byStatus',
            'agentSummary',
            'datePreset','dateFrom','dateTo'
        ));
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $leads = $this->buildFilteredQuery($request)
            ->with(['status', 'manager', 'agent', 'project'])
            ->orderByDesc('updated_at')
            ->get();

        $spreadsheet = new Spreadsheet();

        // Sheet 1: Lead Details (RPT-FR-3)
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Leads Report');
        $sheet->fromArray([
            'Lead ID', 'Client Name', 'Phone', 'Email', 'Source', 'Campaign', 'Budget (AED)',
            'Preferred Location', 'Property Type', 'Project', 'Manager', 'Agent', 'Status',
            'Created Date', 'Last Update Date',
        ], null, 'A1');

        $rowNum = 2;
        foreach ($leads as $lead) {
            $sheet->fromArray([
                $lead->lead_code,
                $lead->client_name,
                $lead->phone,
                $lead->email ?? '',
                $lead->source_name,
                $lead->campaign_name ?? '',
                $lead->budget !== null ? (float) $lead->budget : ($lead->budget_text ?? ''),
                $lead->preferred_location ?? '',
                $lead->property_type ?? '',
                $lead->project?->name ?? '',
                $lead->manager?->name ?? '',
                $lead->agent?->name ?? 'Unassigned',
                $lead->status?->name ?? '',
                $lead->created_at?->format('Y-m-d H:i'),
                $lead->updated_at?->format('Y-m-d H:i'),
            ], null, "A{$rowNum}");
            $rowNum++;
        }

        // Sheet 2: Agent Summary (RPT-FR-4)
        $summarySheet = $spreadsheet->createSheet();
        $summarySheet->setTitle('Agent Summary');
        $statuses = LeadStatus::ordered()->get();
        $summaryHeaders = array_merge(['Agent', 'Total Leads', 'Total Calls', 'Connected Calls'], $statuses->pluck('name')->all());
        $summarySheet->fromArray($summaryHeaders, null, 'A1');

        $grouped = $leads->groupBy('agent_id');
        $sRow = 2;
        foreach ($grouped as $agentId => $agentLeads) {
            $agentName = $agentId ? ($agentLeads->first()->agent?->name ?? 'Unknown') : 'Unassigned';
            $totalCalls = $agentId ? CallLog::where('agent_id', $agentId)->whereIn('lead_id', $agentLeads->pluck('id'))->count() : 0;
            $connectedCalls = $agentId ? CallLog::where('agent_id', $agentId)->whereIn('lead_id', $agentLeads->pluck('id'))->where('outcome', 'connected')->count() : 0;

            $counts = [$agentName, $agentLeads->count(), $totalCalls, $connectedCalls];
            foreach ($statuses as $st) {
                $counts[] = $agentLeads->where('lead_status_id', $st->id)->count();
            }
            $summarySheet->fromArray($counts, null, "A{$sRow}");
            $sRow++;
        }

        $filename = 'rainbow_properties_crm_report_' . now()->format('Ymd_His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    protected function buildFilteredQuery(Request $request)
    {
        $user = $request->user();
        $query = Lead::visibleTo($user);

        if ($agentIds = array_filter((array) $request->input('agent_ids', []))) {
            $query->whereIn('agent_id', $agentIds);
        } elseif ($agentId = $request->input('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($sourceId = $request->input('lead_source_id')) {
            $query->where('lead_source_id', $sourceId);
        }

        if ($statusId = $request->input('lead_status_id')) {
            $query->where('lead_status_id', $statusId);
        }
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $datePreset = ($dateFrom && $dateTo)? 'custom': $request->input('date_preset', '30days');
        [$start, $end] = DateRanger::resolveDateRange($datePreset, $dateFrom, $dateTo);

        if($start && $end){
            // $query->whereDate('created_at', '>=', $start);
            $query->whereBetween('created_at', [$start, $end]);
        }
        // if ($from = $request->input('date_from')) {
        //     $query->whereDate('created_at', '>=', $from);
        // }

        // if ($to = $request->input('date_to')) {
        //     $query->whereDate('created_at', '<=', $to);
        // }

        return $query;
    }
}
