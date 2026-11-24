<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportJob extends Model
{
    protected $fillable = [
        'file_name',
        'uploaded_by',
        'total_rows',
        'success_rows',
        'failed_rows',
        'error_report',
    ];

    protected function casts(): array
    {
        return [
            'error_report' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
