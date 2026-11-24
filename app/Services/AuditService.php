<?php

namespace App\Services;

use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    public static function record(
        string $entityType,
        ?int $entityId,
        ?string $entityLabel,
        string $action,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?User $actor = null
    ): AuditEntry {
        $user = $actor ?? Auth::user();

        return AuditEntry::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_label' => $entityLabel,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => $description,
            'performed_by' => $user?->id,
            'performed_by_name' => $user?->name ?? 'System',
            'performed_role' => $user?->roleLabel() ?? 'System',
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
