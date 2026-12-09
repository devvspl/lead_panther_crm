<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PolicyPageSection extends Model
{
    protected $fillable = [
        'policy_page_id',
        'section_title',
        'section_content',
        'sort_order',
        'status',
    ];

    public function policyPage(): BelongsTo
    {
        return $this->belongsTo(PolicyPage::class);
    }
}
