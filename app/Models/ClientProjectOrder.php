<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientProjectOrder extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'purchased_quantity' => 'integer',
        'delivered_quantity' => 'integer',
        'rate_per_lead' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public static function generateOrderNumber(): string
    {
        $prefix = 'ORD-' . now()->format('Y') . '-';
        $latest = static::where('order_number', 'like', $prefix . '%')->orderByDesc('id')->value('order_number');
        $next = $latest ? ((int) substr($latest, strlen($prefix))) + 1 : 1;
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id')->withoutGlobalScopes();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id')->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocationRules(): HasMany
    {
        return $this->hasMany(LeadAllocationRule::class, 'order_id');
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(LeadDeliveryItem::class, 'order_id');
    }

    public function remainingQuantity(): int
    {
        return max(0, $this->purchased_quantity - $this->delivered_quantity);
    }

    public function isValid(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->remainingQuantity() <= 0) {
            return false;
        }

        if ($this->start_date && now()->startOfDay()->lt($this->start_date->startOfDay())) {
            return false;
        }

        if ($this->end_date && now()->endOfDay()->gt($this->end_date->endOfDay())) {
            return false;
        }

        return true;
    }

    public function recordDelivery(int $count = 1): void
    {
        $this->increment('delivered_quantity', $count);
        if ($this->delivered_quantity >= $this->purchased_quantity && $this->purchased_quantity > 0) {
            $this->update(['status' => 'completed']);
        }
    }
}
