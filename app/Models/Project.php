<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\ClientScoped;

class Project extends Model
{
    use \App\Traits\HidesMonetaryValues;

    use ClientScoped;

    use \App\Traits\HasLeadCreditCost;
    protected $guarded = [];

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function campaigns(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Campaign::class)->withoutGlobalScopes();
    }

    public function clientOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClientProjectOrder::class, 'project_id');
    }

    public function allocationRules(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeadAllocationRule::class, 'project_id');
    }

    public function getProjectIdAttribute(): int
    {
        return (int) $this->id;
    }

    public function getProjectAttribute(): self
    {
        return $this;
    }
}
