<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadDocument extends Model
{
    protected $fillable = [
        'lead_id',
        'lead_status_id',
        'original_name',
        'file_type',
        'file_size',
        'storage_path',
        'uploaded_by',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
    public function status()
    {
        return $this->belongsTo(LeadStatus::class, 'lead_status_id');
    }
}
