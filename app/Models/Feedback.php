<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    protected $table = 'feedback';
    protected $guarded = [];
    protected $casts = ['reviewed_at' => 'datetime'];

    public const TYPES = ['suggestion' => 'Suggestion', 'issue' => 'Issue / Bug', 'feature_request' => 'Feature Request', 'other' => 'Other'];
    public const STATUSES = ['pending_review' => 'Pending Review', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'rejected' => 'Rejected'];

    protected static function booted(): void
    {
        static::created(function (self $feedback) {
            $feedback->forceFill(['code' => sprintf('FB-%s-%06d', $feedback->created_at->format('Y'), $feedback->id)])->saveQuietly();
        });
    }

    public function user() { return $this->belongsTo(User::class); }
    public function organization() { return $this->belongsTo(Organization::class); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
