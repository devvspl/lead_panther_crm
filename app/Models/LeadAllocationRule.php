<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadAllocationRule extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'date_range_start' => 'datetime',
        'date_range_end' => 'datetime',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'target_quantity' => 'integer',
        'allocated_quantity' => 'integer',
        'priority' => 'integer',
        'config' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withoutGlobalScopes();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id')->withoutGlobalScopes();
    }

    public function leadSource(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ClientProjectOrder::class, 'order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(LeadAllocationLog::class, 'rule_id');
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(LeadDeliveryItem::class, 'allocation_rule_id');
    }

    public function isActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->start_at && now()->lt($this->start_at)) {
            return false;
        }

        if ($this->end_at && now()->gt($this->end_at)) {
            return false;
        }

        if ($this->target_quantity !== null && $this->allocated_quantity >= $this->target_quantity) {
            return false;
        }

        return true;
    }

    public function isFulfilled(): bool
    {
        return $this->target_quantity !== null && $this->allocated_quantity >= $this->target_quantity;
    }

    public function remainingQuantity(): ?int
    {
        if ($this->target_quantity === null) {
            return null;
        }
        return max(0, $this->target_quantity - $this->allocated_quantity);
    }

    /**
     * Checks if this rule matches a given lead based on project, campaign, source, and creation date.
     */
    public function matchesLead(Lead $lead): bool
    {
        // Project matching
        $leadProjectId = $lead->project_id ?? $lead->campaign?->project_id ?? $lead->project?->id;
        if ((int) $this->project_id !== (int) $leadProjectId) {
            return false;
        }

        // Campaign matching (if rule specifies a campaign)
        if ($this->campaign_id && (int) $this->campaign_id !== (int) $lead->campaign_id) {
            return false;
        }

        // Lead source matching (if rule specifies a source)
        if ($this->lead_source_id && (int) $this->lead_source_id !== (int) $lead->lead_source_id) {
            return false;
        }

        // Date range matching (generation date)
        $leadDate = $lead->created_at ?? now();
        if ($this->date_range_start && $leadDate->lt($this->date_range_start)) {
            return false;
        }
        if ($this->date_range_end && $leadDate->gt($this->date_range_end)) {
            return false;
        }

        return true;
    }
}
