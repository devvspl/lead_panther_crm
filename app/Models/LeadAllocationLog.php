<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadAllocationLog extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'leads_evaluated' => 'integer',
        'leads_allocated' => 'integer',
        'leads_skipped' => 'integer',
        'leads_failed' => 'integer',
        'details' => 'array',
    ];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LeadAllocationRule::class, 'rule_id');
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
