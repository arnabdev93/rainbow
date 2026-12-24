<?php

namespace App\Http\Controllers\Api\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Agent\Concerns\ScopesLeadsByRole;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadNote;
use App\Models\LeadStatus;
use App\Models\User;
use App\Models\Client;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\LeadInterestForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AgentLeadController extends Controller
{
    use ScopesLeadsByRole;

    public function index(Request $request): JsonResponse
    {
        return $this->listLeads($request, Lead::TYPE_LEAD);
    }

    /** My Data: third-party records imported from the web CRM. Never returned by My Leads. */
    public function myData(Request $request): JsonResponse
    {
        return $this->listLeads($request, Lead::TYPE_MY_DATA);
    }

    protected function listLeads(Request $request, string $recordType): JsonResponse
    {
        $query = $this->scopedLeads($request, $recordType)
            ->with(['status', 'leadSource', 'project', 'agent', 'openFollowUps'])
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
            'documents.uploader',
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
                'documents' => $lead->documents->map(fn (LeadDocument $d) => $this->formatDocument($d))->values(),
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
            'document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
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
        // Save the file first, so a failed upload does not leave the status changed.
        $document = $request->hasFile('document')
            ? $this->storeDocument($request, $lead, $newStatus, $agent)
            : null;

        $statusChanges = $lead->status?->id !== $newStatus->id;
        $statusService->changeStatus($lead, $newStatus, $agent, $note, $document);
        /* Convert to Client if lead booked - START */
            if($newStatus->code === 'PROPERTY_BOOKED'){
                if (!$lead->client) {
                    $requirements = collect([
                        $lead->property_type ? "Property Type: {$lead->property_type}" : null,
                        $lead->preferred_location ? "Preferred Location: {$lead->preferred_location}" : null,
                        "Budget: {$lead->formattedBudget()}",
                        $lead->project ? "Project: {$lead->project->name}" : null,
                    ])->filter()->implode(' | ');
                    $client = Client::create([
                        'client_code' => Client::generateCode(),
                        'lead_id' => $lead->id,
                        'name' => $lead->client_name,
                        'phone' => $lead->phone,
                        'email' => $lead->email,
                        'requirements' => $requirements,
                        'manager_id' => $lead->manager_id,
                        'agent_id' => $lead->agent_id,
                        'created_by' => $agent->id,
                    ]);

                    LeadLogService::record(
                        $lead,
                        'converted_to_client',
                        null,
                        $client->client_code,
                        "Lead converted to Client {$client->client_code}",
                        $agent
                    );

                }
            }
        /* Convert to Client if lead booked - END */
        // No status entry is written when the status stays the same, so log the upload itself.
        if ($document && ! $statusChanges) {
            LeadLogService::record($lead, 'document_uploaded', null, $document->original_name, $note, $agent, document: $document);
        }
        
        $lead->refresh()->load(['status', 'leadSource', 'project', 'openFollowUps']);
        return response()->json([
            'success' => true,
            'message' => "Lead status updated to {$newStatus->name}.",
            'data' => array_merge($this->formatLeadSummary($lead), [
                'document' => $document ? $this->formatDocument($document) : null,
            ]),
        ]);
    }
    //upload document
    public function uploadDocument(Request $request, Lead $lead): JsonResponse
    {
        /** @var User $agent */
        $agent = $request->user();
        $this->authorizeLeadOwnership($agent, $lead);

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $document = $this->storeDocument($request, $lead, null, $agent);

        LeadLogService::record($lead, 'document_uploaded', null, $document->original_name, $validated['note'] ?? null, $agent, document: $document);

        return response()->json([
            'success' => true,
            'message' => 'Document uploaded.',
            'data' => $this->formatDocument($document),
        ], 201);
    }

    public function downloadDocument(Request $request, Lead $lead, LeadDocument $document): StreamedResponse
    {
        $this->authorizeLeadOwnership($request->user(), $lead);
        abort_unless((int) $document->lead_id === (int) $lead->id, 404);

        return Storage::disk('local')->download($document->storage_path, $document->original_name);
    }

    protected function storeDocument(Request $request, Lead $lead, ?LeadStatus $status, User $agent): LeadDocument
    {
        $file = $request->file('document');
        $path = $file->store("lead_documents/{$lead->id}", 'local');
        abort_if($path === false, 500, 'Document could not be saved.');

        $document = LeadDocument::create([
            'lead_id' => $lead->id,
            'lead_status_id' => $status?->id,
            'original_name' => $file->getClientOriginalName(),
            'file_type' => strtolower($file->getClientOriginalExtension()),
            'file_size' => $file->getSize(),
            'storage_path' => $path,
            'uploaded_by' => $agent->id,
        ]);

        return $document;
    }

    protected function formatDocument(LeadDocument $document): array
    {
        return [
            'id' => $document->id,
            'original_name' => $document->original_name,
            'file_type' => $document->file_type,
            'file_size' => (int) $document->file_size,
            'lead_status_id' => $document->lead_status_id,
            'uploaded_by_name' => $document->uploader?->name,
            'download_url' => route('api.v1.agent.leads.documents.download', [$document->lead_id, $document->id]),
            'created_at' => $document->created_at?->toIso8601String(),
        ];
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

    protected function formatLeadSummary(Lead $lead): array
    {
        $nextFollowUp = $lead->relationLoaded('openFollowUps') ? $lead->openFollowUps->first() : null;

        return [
            'id' => $lead->id,
            'lead_code' => $lead->lead_code,
            'record_type' => $lead->record_type,
            'client_name' => $lead->client_name,
            'phone' => $lead->phone,
            'tel_uri' => 'tel:' . $lead->phone,
            'source_name' => $lead->source_name,
            'agent' => $lead->agent ? ['id' => $lead->agent->id, 'name' => $lead->agent->name] : null,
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
