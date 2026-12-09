<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CustomForm extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['fields' => 'array', 'design' => 'array', 'settings' => 'array', 'mapping' => 'array', 'published_schema' => 'array', 'published_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(fn ($form) => $form->uuid ??= (string) Str::uuid());
    }

    public function client()
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class)->withoutGlobalScopes();
    }

    public function submissions()
    {
        return $this->hasMany(CustomFormSubmission::class);
    }

    public function snapshot(): array
    {
        return $this->only(['uuid', 'name', 'description', 'client_id', 'project_id', 'campaign_id', 'fields', 'design', 'settings', 'mapping']);
    }

    public function publicUrl(): string
    {
        return route('custom-forms.public', ['identifier' => $this->uuid]);
    }
}
