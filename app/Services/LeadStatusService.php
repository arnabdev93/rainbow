<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadStatus;
use App\Models\User;

class LeadStatusService
{
    public function __construct(
        protected MetaCapiService $capiService
    ) {}

    public function changeStatus(Lead $lead, LeadStatus $newStatus, ?User $actor = null, ?string $note = null, ?LeadDocument $document = null): Lead
    {
        $oldStatus = $lead->status;

        if ($oldStatus && $oldStatus->id === $newStatus->id) {
            return $lead;
        }

        $lead->lead_status_id = $newStatus->id;
        $lead->save();
        $lead->setRelation('status', $newStatus);

        LeadLogService::record(
            lead: $lead,
            actionType: 'status_changed',
            oldValue: $oldStatus?->name ?? 'None',
            newValue: $newStatus->name,
            note: $note,
            actor: $actor,
            document: $document
        );

        // Automatically feed back to Meta CAPI if lead came from Meta and status maps to an event
        $this->capiService->sendForStatus($lead, $newStatus, $actor);

        return $lead;
    }
}
