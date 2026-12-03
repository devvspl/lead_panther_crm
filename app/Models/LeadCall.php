<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadCall extends Model
{
    use \App\Traits\HidesArchivedLeads;

    protected $guarded = [];

    protected $casts = [
        'called_at' => 'datetime',
        'clicked_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'duration_seconds' => 'integer',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function getFormattedDurationAttribute(): string
    {
        return \App\Support\PhoneMasker::formatDuration((int) $this->duration_seconds);
    }
}
