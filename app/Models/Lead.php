<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    public const PROPERTY_TYPES = [
        'Apartment',
        'Villa',
        'Townhouse',
        'Penthouse',
        'Plot',
        'Commercial',
        'Off-Plan',
    ];

    public const TYPE_LEAD = 'lead';
    public const TYPE_MY_DATA = 'my_data';

    protected $fillable = [
        'lead_code',
        'client_name',
        'phone',
        'email',
        'lead_source_id',
        'source_name',
        'budget',
        'budget_text',
        'preferred_location',
        'property_type',
        'project_id',
        'manager_id',
        'agent_id',
        'lead_status_id',
        'tags',
        'meta_lead_id',
        'campaign_name',
        'ad_set_name',
        'ad_set_id',
        'meta_adset_id',
        'ad_name',
        'ad_id',
        'meta_ad_id',
        'form_name',
        'form_answers',
        'assigned_at',
        'first_response_at',
        'is_duplicate_flagged',
        'pending_call_update',
        'pending_call_at',
        'created_by',
        'record_type',
        'import_job_id',
    ];

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'tags' => 'array',
            'form_answers' => 'array',
            'assigned_at' => 'datetime',
            'first_response_at' => 'datetime',
            'is_duplicate_flagged' => 'boolean',
            'pending_call_update' => 'boolean',
            'pending_call_at' => 'datetime',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'lead_status_id');
    }

    public function leadSource(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function adSet(): BelongsTo
    {
        return $this->belongsTo(AdSet::class, 'ad_set_id');
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class, 'ad_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(LeadLog::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(LeadDocument::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(LeadNote::class)->orderByDesc('created_at');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class)->orderByDesc('call_time');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->orderByDesc('due_at');
    }

    public function openFollowUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->where('status', FollowUp::STATUS_OPEN)->orderBy('due_at');
    }

    public function siteVisits(): HasMany
    {
        return $this->hasMany(SiteVisit::class)->orderByDesc('scheduled_at');
    }

    public function client(): HasOne
    {
        return $this->hasOne(Client::class);
    }

    public function capiEvents(): HasMany
    {
        return $this->hasMany(CapiEventLog::class)->orderByDesc('created_at');
    }

    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }

    public function isMyData(): bool
    {
        return $this->record_type === self::TYPE_MY_DATA;
    }

    /** Regular leads only (Meta, manual, lead import). Use on every My Leads / dashboard / report query. */
    public function scopeLeadsOnly(Builder $query): Builder
    {
        return $query->where($query->getModel()->qualifyColumn('record_type'), self::TYPE_LEAD);
    }

    /** Third-party "My Data" records only. */
    public function scopeMyDataOnly(Builder $query): Builder
    {
        return $query->where($query->getModel()->qualifyColumn('record_type'), self::TYPE_MY_DATA);
    }

    public function isFromMeta(): bool
    {
        return ! empty($this->meta_lead_id);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isManager()) {
            $teamOnly = CrmSetting::getBool('manager_team_only', true);
            if (! $teamOnly) {
                return $query;
            }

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
            $code = sprintf('TPD-%05d', $next);
            $next++;
        } while (self::where('lead_code', $code)->exists());

        return $code;
    }

    public function formattedBudget(): string
    {
        if ($this->budget_text) {
            return $this->budget_text;
        }

        if ($this->budget !== null) {
            return 'AED ' . number_format((float) $this->budget, 0);
        }

        return '—';
    }
}
