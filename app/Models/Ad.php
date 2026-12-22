<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ad extends Model
{
    public const SOURCE_META = 'meta';     // pulled from the Meta Marketing API
    public const SOURCE_MANUAL = 'manual'; // created by hand in the CRM
    public const SOURCE_AUTO = 'auto';     // created automatically from an incoming lead / old lead data

    public const STATUSES = ['ACTIVE', 'PAUSED', 'ARCHIVED'];

    protected $table = 'ads';

    protected $fillable = [
        'meta_ad_id',
        'name',
        'ad_set_id',
        'meta_adset_id',
        'meta_campaign_id',
        'campaign_name',
        'ad_account_id',
        'status',
        'source',
        'manager_id',
        'agent_id',
        'project_id',
        'is_auto_assign_enabled',
        'notes',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_auto_assign_enabled' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function adSet(): BelongsTo
    {
        return $this->belongsTo(AdSet::class, 'ad_set_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'ad_id');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('campaign_name', 'like', "%{$term}%")
                ->orWhere('meta_ad_id', 'like', "%{$term}%");
        });
    }

    public function isMeta(): bool
    {
        return $this->source === self::SOURCE_META;
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::SOURCE_META => 'Meta Sync',
            self::SOURCE_MANUAL => 'Manual',
            default => 'Auto (from leads)',
        };
    }

    public function statusColor(): string
    {
        return match (strtoupper((string) $this->status)) {
            'ACTIVE' => 'green',
            'PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED' => 'yellow',
            default => 'secondary',
        };
    }
}
