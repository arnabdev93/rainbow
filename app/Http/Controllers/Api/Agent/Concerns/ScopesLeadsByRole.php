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
    protected function scopedLeads(Request $request): Builder
    {
        $user = $request->user();

        if (! $user->isManager()) {
            return Lead::query()->where('agent_id', $user->id);
        }

        $query = Lead::query()->where('manager_id', $user->id);
        $agentId = $this->selectedAgentId($request);

        // No agent selected: only the manager's own leads, none held by an agent.
        if ($agentId === null) {
            return $query->where(fn ($q) => $q->whereNull('agent_id')->orWhere('agent_id', $user->id));
        }

        return Lead::query()
            ->where('manager_id', $user->id)
            ->when($this->selectedAgentId($request), fn ($q, $agentId) => $q->where('agent_id', $agentId));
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
