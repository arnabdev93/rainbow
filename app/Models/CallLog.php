<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallLog extends Model
{
    public const OUTCOMES = [
        'connected' => 'Connected',
        'not_answered' => 'Not Answered',
        'busy' => 'Busy',
        'wrong_number' => 'Wrong Number',
    ];

    protected $fillable = [
        'lead_id',
        'agent_id',
        'call_time',
        'logged_at',
        'duration_seconds',
        'outcome',
        'note',
        'provider',
    ];

    protected function casts(): array
    {
        return [
            'call_time' => 'datetime',
            'logged_at' => 'datetime',
            'duration_seconds' => 'integer',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function outcomeLabel(): string
    {
        return self::OUTCOMES[$this->outcome] ?? ucfirst($this->outcome);
    }
}
