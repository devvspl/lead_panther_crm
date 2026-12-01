<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('lead_quality_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('sales_teams')->nullOnDelete();
            $table->string('type', 40);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['lead_id', 'organization_id', 'id']);
            $table->index(['organization_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('lead_quality_feedbacks'); }
};
