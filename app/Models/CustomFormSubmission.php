<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFormSubmission extends Model
{
    protected $guarded = [];

    protected $casts = ['schema' => 'array', 'answers' => 'array', 'mapped' => 'array', 'notified_at' => 'datetime'];

    public function form()
    {
        return $this->belongsTo(CustomForm::class, 'custom_form_id')->withTrashed();
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class)->withoutGlobalScopes();
    }
}
