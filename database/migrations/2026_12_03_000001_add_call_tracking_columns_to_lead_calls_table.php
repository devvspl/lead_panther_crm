<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_calls', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('user_id')->constrained('organizations')->nullOnDelete();
            $table->string('lead_code', 64)->nullable()->after('organization_id');
            $table->string('phone_reference', 64)->nullable()->after('lead_code');
            $table->string('status', 24)->default('completed')->after('outcome')->index();
            $table->timestamp('clicked_at')->nullable()->after('called_at');
            $table->timestamp('started_at')->nullable()->after('clicked_at');
            $table->timestamp('ended_at')->nullable()->after('started_at');
            $table->text('notes')->nullable()->after('ended_at');

            $table->index(['lead_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['organization_id', 'clicked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('lead_calls', function (Blueprint $table) {
            $table->dropIndex(['lead_id', 'status']);
            $table->dropIndex(['user_id', 'status']);
            $table->dropIndex(['organization_id', 'clicked_at']);
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn(['lead_code', 'phone_reference', 'status', 'clicked_at', 'started_at', 'ended_at', 'notes']);
        });
    }
};
