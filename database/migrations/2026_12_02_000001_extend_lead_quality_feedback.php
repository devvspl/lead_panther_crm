<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        // Existing archive deletion handles restrictive references by retaining the lead.
        // Never cascade-delete feedback history during a permanent purge.
        Schema::table('lead_quality_feedbacks', function (Blueprint $table) {
            $table->dropForeign(['lead_id']);
            $table->foreign('lead_id')->references('id')->on('leads')->restrictOnDelete();
        });
        Schema::table('lead_quality_feedbacks', function (Blueprint $table) {
            $table->string('category', 30)->nullable()->index();
            $table->date('next_followup_date')->nullable();
            $table->unsignedTinyInteger('probability')->nullable();
            $table->uuid('submission_token')->nullable()->unique();
        });
        // Categorize only known legacy types; preserve all original content and timestamps.
        foreach (['positive' => ['interested', 'site_visit_done', 'converted'], 'negative' => ['not_interested', 'budget_mismatch', 'location_mismatch'], 'call_response' => ['not_reachable'], 'invalid' => ['wrong_number', 'duplicate_lead']] as $category => $types) {
            DB::table('lead_quality_feedbacks')->whereNull('category')->whereIn('type', $types)->update(['category' => $category]);
        }
    }
    public function down(): void
    {
        Schema::table('lead_quality_feedbacks', function (Blueprint $table) {
            $table->dropForeign(['lead_id']);
            $table->foreign('lead_id')->references('id')->on('leads')->cascadeOnDelete();
        });
        Schema::table('lead_quality_feedbacks', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropUnique(['submission_token']);
        });
        Schema::table('lead_quality_feedbacks', fn (Blueprint $table) => $table->dropColumn(['category', 'next_followup_date', 'probability', 'submission_token']));
    }
};
