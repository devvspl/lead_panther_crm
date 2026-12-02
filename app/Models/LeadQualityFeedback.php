<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadQualityFeedback extends Model
{
    protected $table = 'lead_quality_feedbacks';
    protected $guarded = [];

    protected $casts = ['next_followup_date' => 'date', 'probability' => 'integer'];
    public const TYPES = [...\App\Support\LeadQualityCatalog::GROUPS['call_response'], ...\App\Support\LeadQualityCatalog::GROUPS['positive'], ...\App\Support\LeadQualityCatalog::GROUPS['negative'], ...\App\Support\LeadQualityCatalog::GROUPS['invalid']];
    public function getCategoryLabelAttribute(): string { return \App\Support\LeadQualityCatalog::CATEGORIES[$this->category ?? \App\Support\LeadQualityCatalog::category($this->type)] ?? 'Unclassified'; }
    public function getProbabilityLabelAttribute(): string { return $this->probability === null ? 'Unknown' : $this->probability.'%'; }

    public function lead()
    {
        return $this->belongsTo(Lead::class)->withoutGlobalScopes();
    }
    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function project()
    {
        return $this->belongsTo(Project::class)->withoutGlobalScopes();
    }
    public function team()
    {
        return $this->belongsTo(SalesTeam::class, 'team_id');
    }
}
