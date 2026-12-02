<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_AGENT = 'agent';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_BLOCKED = 'blocked';

    public const PERM_MANAGE_AGENTS = 'manage_agents';
    public const PERM_MANAGE_MANAGERS = 'manage_managers';

    protected $fillable = [
        'user_code',
        'name',
        'email',
        'phone',
        'role',
        'manager_id',
        'panel_access',
        'permissions',
        'status',
        'avatar',
        'must_change_password',
        'device_push_token',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'panel_access' => 'boolean',
            'permissions' => 'array',
            'must_change_password' => 'boolean',
        ];
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function teamAgents(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id')->where('role', self::ROLE_AGENT);
    }

    public function managedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'manager_id');
    }

    public function assignedLeads(): HasMany
    {
        return $this->hasMany(Lead::class, 'agent_id');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class, 'agent_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class, 'agent_id');
    }

    public function siteVisits(): HasMany
    {
        return $this->hasMany(SiteVisit::class, 'agent_id');
    }

    public function revokeAllApiTokens(): void
    {
        $this->tokens()->delete();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }

    public function isAgent(): bool
    {
        return $this->role === self::ROLE_AGENT;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_BLOCKED;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->isManager() || ! $this->panel_access) {
            return false;
        }

        return in_array($permission, $this->permissions ?? [], true);
    }

    public function canSignInToPanel(): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->isAgent() && $this->panel_access) {
            return true;
        }
        return $this->isManager() && $this->panel_access;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_SUPER_ADMIN => 'Super Admin',
            self::ROLE_MANAGER => 'Manager',
            self::ROLE_AGENT => 'Agent',
            default => ucfirst($this->role),
        };
    }

    public function scopeManagers(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_MANAGER);
    }

    public function scopeAgents(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_AGENT);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public static function generateCode(string $role): string
    {
        $prefix = match ($role) {
            self::ROLE_SUPER_ADMIN => 'ADM',
            self::ROLE_MANAGER => 'MGR',
            default => 'AGT',
        };

        $lastId = (int) (self::where('role', $role)->max('id') ?? 0) + 1;

        do {
            $code = sprintf('%s-%04d', $prefix, $lastId);
            $lastId++;
        } while (self::where('user_code', $code)->exists());

        return $code;
    }
}
