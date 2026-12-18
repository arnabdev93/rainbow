<?php

namespace App\Http\Controllers\Api\Agent\Concerns;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Agent: only leads assigned to them.
 * Manager: only leads assigned to them (manager_id), optionally narrowed with ?agent_id=.
 */
trait ScopesLeadsByRole
{
    /**
     * @param string|null $recordType Lead::TYPE_LEAD (default, My Leads) or Lead::TYPE_MY_DATA.
     *                                Pass null to include both (follow-ups, site visits, calls).
     */
    protected function scopedLeads(Request $request, ?string $recordType = Lead::TYPE_LEAD): Builder
    {
        $user = $request->user();

        $query = Lead::query()->when($recordType, fn ($q, $t) => $q->where('leads.record_type', $t));

        if (! $user->isManager()) {
            return $query->where('agent_id', $user->id);
        }

        $query->where('manager_id', $user->id);
        $agentId = $this->selectedAgentId($request);

        // No agent selected: only the manager's own leads, none held by an agent.
        if ($agentId === null) {
            return $query->where(fn ($q) => $q->whereNull('agent_id')->orWhere('agent_id', $user->id));
        }
        
        return $query->when($this->selectedAgentId($request), fn ($q, $agentId) => $q->where('agent_id', $agentId));
    }

    /** The agent a manager picked; always null for agents. */
    protected function selectedAgentId(Request $request): ?int
    {
        return $request->user()->isManager() && $request->filled('agent_id')
            ? (int) $request->input('agent_id')
            : null;
    }

    protected function authorizeLeadOwnership(User $user, Lead $lead): void
    {
        $allowed = match (true) {
            $user->isManager() => (int) $lead->manager_id === (int) $user->id,
            $user->isAgent()   => (int) $lead->agent_id === (int) $user->id,
            default            => false,
        };

        abort_unless($allowed, 403, 'You do not have access to this lead.');
    }
}
