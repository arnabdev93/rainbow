<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LeadLogService;
use App\Services\LeadStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = Client::visibleTo($user)->with(['manager', 'agent', 'lead'])->withCount(['deals', 'documents']);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('client_code', 'like', "%{$search}%");
            });
        }

        if ($managerId = $request->input('manager_id')) {
            $query->where('manager_id', $managerId);
        }

        if ($agentId = $request->input('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        $clients = $query->orderByDesc('created_at')->paginate(20)->withQueryString();
        $managers = $user->isSuperAdmin() ? User::managers()->orderBy('name')->get() : collect();
        $agents = User::agents()
            ->when($user->isManager(), fn ($q) => $q->where('manager_id', $user->id))
            ->orderBy('name')
            ->get();

        return view('clients.index', compact('clients', 'managers', 'agents'));
    }

    public function convertFromLead(Request $request, Lead $lead): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Lead::visibleTo($user)->where('id', $lead->id)->exists(), 403);

        if ($lead->client) {
            return redirect()->route('clients.show', $lead->client)->with('info', 'This lead is already converted to a client.');
        }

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
            'created_by' => $user->id,
        ]);

        LeadLogService::record(
            $lead,
            'converted_to_client',
            null,
            $client->client_code,
            "Lead converted to Client {$client->client_code}",
            $user
        );

        return redirect()->route('clients.show', $client)->with('success', "Lead converted to Client {$client->client_code}.");
    }

    public function show(Request $request, Client $client): View
    {
        $user = $request->user();
        abort_unless(Client::visibleTo($user)->where('id', $client->id)->exists(), 403);

        $client->load(['lead.logs', 'lead.callLogs.agent', 'manager', 'agent', 'deals.project', 'documents.uploader']);
        $projects = Project::active()->orderBy('name')->get();

        return view('clients.show', compact('client', 'projects'));
    }

    public function storeDeal(Request $request, Client $client, LeadStatusService $statusService): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Client::visibleTo($user)->where('id', $client->id)->exists(), 403);

        $validated = $request->validate([
            'project_id' => ['nullable', 'exists:projects,id'],
            'property_title' => ['required', 'string', 'max:200'],
            'stage' => ['required', 'in:proposal,negotiation,booking_token,booked,closed_lost'],
            'value' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $dealStatus = $validated['stage'] === 'booked' ? 'booked' : ($validated['stage'] === 'closed_lost' ? 'lost' : 'open');

        $deal = Deal::create([
            'client_id' => $client->id,
            'project_id' => $validated['project_id'] ?? null,
            'property_title' => $validated['property_title'],
            'stage' => $validated['stage'],
            'value' => $validated['value'],
            'status' => $dealStatus,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $user->id,
        ]);

        AuditService::record('Deal', $deal->id, "{$client->client_code} - {$deal->property_title}", 'created', null, [
            'stage' => $deal->stage,
            'value' => $deal->value,
        ], null, $user);

        // DEAL-FR-3: When a deal is Booked, update lead status to PROPERTY BOOKED & trigger Meta CAPI Booked event
        if ($deal->stage === 'booked' && $client->lead) {
            if ($bookedStatus = LeadStatus::byCode('PROPERTY_BOOKED')) {
                $statusService->changeStatus($client->lead, $bookedStatus, $user, "Deal '{$deal->property_title}' booked (AED " . number_format((float) $deal->value) . ')');
            }
        }

        return back()->with('success', 'Deal added to client profile.');
    }

    public function updateDealStage(Request $request, Deal $deal, LeadStatusService $statusService): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Client::visibleTo($user)->where('id', $deal->client_id)->exists(), 403);

        $validated = $request->validate([
            'stage' => ['required', 'in:proposal,negotiation,booking_token,booked,closed_lost'],
        ]);

        $oldStage = $deal->stage;
        $dealStatus = $validated['stage'] === 'booked' ? 'booked' : ($validated['stage'] === 'closed_lost' ? 'lost' : 'open');

        $deal->update([
            'stage' => $validated['stage'],
            'status' => $dealStatus,
        ]);

        AuditService::record('Deal', $deal->id, "{$deal->client->client_code} - {$deal->property_title}", 'stage_updated', ['stage' => $oldStage], ['stage' => $deal->stage], null, $user);

        if ($deal->stage === 'booked' && $deal->client->lead) {
            if ($bookedStatus = LeadStatus::byCode('PROPERTY_BOOKED')) {
                $statusService->changeStatus($deal->client->lead, $bookedStatus, $user, "Deal '{$deal->property_title}' marked Booked");
            }
        }

        return back()->with('success', 'Deal stage updated.');
    }

    public function uploadDocument(Request $request, Client $client): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Client::visibleTo($user)->where('id', $client->id)->exists(), 403);

        $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        $file = $request->file('document');
        $path = $file->store("client_documents/{$client->id}", 'local');

        $doc = ClientDocument::create([
            'client_id' => $client->id,
            'original_name' => $file->getClientOriginalName(),
            'file_type' => strtolower($file->getClientOriginalExtension()),
            'file_size' => $file->getSize(),
            'storage_path' => $path,
            'uploaded_by' => $user->id,
        ]);

        AuditService::record('ClientDocument', $doc->id, "{$client->client_code} - {$doc->original_name}", 'uploaded', null, ['file' => $doc->original_name], null, $user);

        return back()->with('success', 'Document uploaded securely.');
    }

    public function downloadDocument(Request $request, ClientDocument $document): StreamedResponse
    {
        $user = $request->user();
        abort_unless(Client::visibleTo($user)->where('id', $document->client_id)->exists(), 403);

        return Storage::disk('local')->download($document->storage_path, $document->original_name);
    }
}
