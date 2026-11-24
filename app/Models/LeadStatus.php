<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadStatus extends Model
{
    public const TYPE_OPEN = 'open';
    public const TYPE_WON = 'won';
    public const TYPE_LOST = 'lost';

    public const DASHBOARD_CARDS = [
        'new_leads' => 'New Leads',
        'contacted' => 'Contacted',
        'follow_up' => 'Follow-up',
        'site_visit' => 'Site Visit',
        'booked' => 'Booked',
    ];

    public const CAPI_EVENTS = [
        'Lead' => 'Lead',
        'Qualified Lead' => 'Qualified Lead',
        'Site Visit' => 'Site Visit',
        'Booked' => 'Booked',
    ];

    public const PRESET_COLORS = [
        '#206bc4' => 'Blue',
        '#4299e1' => 'Azure',
        '#6574cd' => 'Indigo',
        '#ae3ec9' => 'Purple',
        '#d6336c' => 'Pink',
        '#d63939' => 'Red',
        '#f76707' => 'Orange',
        '#f59f00' => 'Yellow',
        '#74b816' => 'Lime',
        '#2fb344' => 'Green',
        '#0ca678' => 'Teal',
        '#17a2b8' => 'Cyan',
        '#626976' => 'Slate',
    ];

    protected $fillable = [
        'code',
        'name',
        'type',
        'color',
        'dashboard_card',
        'capi_event',
        'sort_order',
        'description',
        'is_default',
        'is_system',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public static function defaultStatus(): ?self
    {
        return self::where('is_default', true)->where('is_active', true)->first()
            ?? self::where('code', 'NEW')->first()
            ?? self::ordered()->first();
    }

    public static function byCode(string $code): ?self
    {
        return self::where('code', $code)->first();
    }
}
