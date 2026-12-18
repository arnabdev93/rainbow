<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LeadLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'lead_id',
        'action_type',
        'old_value',
        'new_value',
        'note',
        'document_path',
        'document_name',
        'performed_by',
        'performed_by_name',
        'performed_role',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Lead log entries are immutable and read-only.');
        });

        static::deleting(function () {
            throw new LogicException('Lead log entries cannot be deleted.');
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function actionLabel(): string
    {
        return ucwords(str_replace('_', ' ', $this->action_type));
    }
}
