<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->string('gst_number', 50)->nullable();
            $table->string('external_source', 100)->nullable();
            $table->string('external_reference_id', 100)->nullable();
            $table->unique(['external_source', 'external_reference_id'], 'organizations_external_unique');
        });
        Schema::create('zoho_customer_syncs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portal_account_id')->constrained('portal_accounts')->restrictOnDelete();
            $table->string('remote_scope', 100);
            $table->string('customer_id', 100);
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('invitation_log_id')->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('source_modified_time', 100)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['remote_scope', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zoho_customer_syncs');
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropUnique('organizations_external_unique');
            $table->dropColumn(['email', 'phone', 'address', 'gst_number', 'external_source', 'external_reference_id']);
        });
    }
};
