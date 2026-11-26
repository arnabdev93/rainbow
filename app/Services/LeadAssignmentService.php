<?php

namespace App\Services;

use App\Models\CrmSetting;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;

class LeadAssignmentService
{
    public function assign(Lead $lead, ?User $manager, ?User $agent, ?User $actor = null, ?string $note = null): Lead
    {
        $oldManager = $lead->manager?->name ?? 'Unassigned';
        $oldAgent = $lead->agent?->name ?? 'Unassigned';

        $newManagerId = $manager?->id ?? $agent?->manager_id ?? $lead->manager_id;
        $newAgentId = $agent?->id;

        $managerChanged = (int) $lead->manager_id !== (int) $newManagerId;
        $agentChanged = (int) $lead->agent_id !== (int) $newAgentId;

        $lead->manager_id = $newManagerId;
        $lead->agent_id = $newAgentId;

        if ($agentChanged && $newAgentId) {
            $lead->assigned_at = now();
        }

        $lead->save();
        $lead->load(['manager', 'agent']);

        if ($managerChanged) {
            LeadLogService::record(
                lead: $lead,
                actionType: 'manager_changed',
                oldValue: $oldManager,
                newValue: $lead->manager?->name ?? 'Unassigned',
                note: $note,
                actor: $actor
            );
        }

        if ($agentChanged) {
            // REM-FR-6: Move open follow-ups to the newly assigned agent
            if ($newAgentId) {
                FollowUp::where('lead_id', $lead->id)
                    ->where('status', FollowUp::STATUS_OPEN)
                    ->update(['agent_id' => $newAgentId]);
            }

            LeadLogService::record(
                lead: $lead,
                actionType: $oldAgent === 'Unassigned' ? 'assigned' : 'reassigned',
                oldValue: $oldAgent,
                newValue: $lead->agent?->name ?? 'Unassigned',
                note: $note,
                actor: $actor
            );
        }

        return $lead;
    }

    /**
     * ASG-FR-3: Optional round-robin assignment among configured active agents, skipping blocked agents.
     */
    public function autoAssignIfEnabled(Lead $lead): ?User
    {
        $source = $lead->leadSource ?? LeadSource::where('name', $lead->source_name)->first();
        if (! $source || ! $source->auto_assign_enabled) {
            return null;
        }

        $poolIds = CrmSetting::getJson('round_robin_agent_ids', []);

        $query = User::agents()->active()->orderBy('id');
        if ($lead->manager_id) {
            $query->where('manager_id', $lead->manager_id);
        } elseif (! empty($poolIds)) {
            $query->whereIn('id', $poolIds);
        }

        $eligibleAgents = $query->get();
        if ($eligibleAgents->isEmpty()) {
            return null;
        }

        $lastIndex = (int) CrmSetting::getValue('round_robin_last_index', -1);
        $nextIndex = ($lastIndex + 1) % $eligibleAgents->count();
        $selectedAgent = $eligibleAgents->values()->get($nextIndex);

        CrmSetting::setValue('round_robin_last_index', $nextIndex, 'assignment');

        if ($selectedAgent) {
            $this->assign(
                lead: $lead,
                manager: $selectedAgent->manager,
                agent: $selectedAgent,
                actor: null,
                note: 'Auto-assigned via Round Robin'
            );
        }

        return $selectedAgent;
    }
}
