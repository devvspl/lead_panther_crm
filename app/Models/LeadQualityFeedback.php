<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadQualityFeedback extends Model
{
    protected $table = 'lead_quality_feedbacks';
    protected $guarded = [];

    public const TYPES = [
        'interested' => 'Interested',
        'not_interested' => 'Not Interested',
        'not_reachable' => 'Not Reachable',
        'wrong_number' => 'Wrong Number',
        'duplicate_lead' => 'Duplicate Lead',
        'budget_mismatch' => 'Budget Mismatch',
        'location_mismatch' => 'Location Mismatch',
        'site_visit_done' => 'Site Visit Done',
        'converted' => 'Converted',
    ];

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
