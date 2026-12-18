<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\LeadLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class LeadLogService
{
    public static function record(
        Lead $lead,
        string $actionType,
        ?string $oldValue = null,
        ?string $newValue = null,
        ?string $note = null,
        ?User $actor = null,
        bool $alsoAudit = true,
        ?LeadDocument $document = null
    ): LeadLog {
        $user = $actor ?? Auth::user();

        $log = LeadLog::create([
            'lead_id' => $lead->id,
            'action_type' => $actionType,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'note' => $note,
            'document_path' => $document?->storage_path,
            'document_name' => $document?->original_name,
            'performed_by' => $user?->id,
            'performed_by_name' => $user?->name ?? 'System',
            'performed_role' => $user?->roleLabel() ?? 'System',
            'created_at' => now(),
        ]);

        $lead->touch();

        if ($alsoAudit) {
            AuditService::record(
                entityType: 'Lead',
                entityId: $lead->id,
                entityLabel: "{$lead->lead_code} ({$lead->client_name})",
                action: $actionType,
                oldValues: $oldValue !== null ? ['value' => $oldValue] : null,
                newValues: $newValue !== null ? ['value' => $newValue] : null,
                description: $note,
                actor: $user
            );
        }

        return $log;
    }
}
