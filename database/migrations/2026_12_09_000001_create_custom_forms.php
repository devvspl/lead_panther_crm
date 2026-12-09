<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_forms', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name', 180);
            $t->string('slug', 180)->unique();
            $t->text('description')->nullable();
            $t->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $t->json('fields');
            $t->json('design');
            $t->json('settings');
            $t->json('mapping');
            $t->json('published_schema')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('published_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('custom_form_submissions', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('custom_form_id')->constrained()->restrictOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('webhook_log_id')->nullable()->constrained()->nullOnDelete();
            $t->uuid('idempotency_key');
            $t->string('request_hash', 64);
            $t->json('schema');
            $t->json('answers');
            $t->json('mapped')->nullable();
            $t->string('status', 20)->default('pending')->index();
            $t->unsignedInteger('attempts')->default(0);
            $t->text('error')->nullable();
            $t->text('source_url')->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->timestamps();
            $t->unique(['custom_form_id', 'idempotency_key'], 'custom_submission_idempotency');
            $t->index(['custom_form_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_form_submissions');
        Schema::dropIfExists('custom_forms');
    }
};
