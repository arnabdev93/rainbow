<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MetaForm extends Model
{
    protected $fillable = [
        'meta_form_id',
        'meta_page_id',
        'name',
        'status',
        'leads_count',
        'is_sync_enabled',
        'project_id',
        'manager_id',
        'questions',
        'field_mapping',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'is_sync_enabled' => 'boolean',
            'leads_count' => 'integer',
            'questions' => 'array',
            'field_mapping' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
