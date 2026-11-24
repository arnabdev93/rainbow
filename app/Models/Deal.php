<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Deal extends Model
{
    public const STAGES = [
        'proposal' => 'Proposal Sent',
        'negotiation' => 'Negotiation',
        'booking_token' => 'Booking Token',
        'booked' => 'Booked / Closed',
        'closed_lost' => 'Closed Lost',
    ];

    protected $fillable = [
        'client_id',
        'project_id',
        'property_title',
        'stage',
        'value',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? ucfirst($this->stage);
    }
}
