<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = [
        'client_code',
        'lead_id',
        'name',
        'phone',
        'email',
        'requirements',
        'manager_id',
        'agent_id',
        'notes',
        'created_by',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class)->orderByDesc('created_at');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClientDocument::class)->orderByDesc('created_at');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isManager()) {
            $agentIds = $user->teamAgents()->pluck('id')->all();

            return $query->where(function (Builder $q) use ($user, $agentIds) {
                $q->where('manager_id', $user->id)
                    ->orWhereIn('agent_id', $agentIds);
            });
        }

        return $query->where('agent_id', $user->id);
    }

    public static function generateCode(): string
    {
        $next = (int) (self::max('id') ?? 0) + 1;

        do {
            $code = sprintf('CLT-%05d', $next);
            $next++;
        } while (self::where('client_code', $code)->exists());

        return $code;
    }
}
