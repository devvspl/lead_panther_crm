<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('mobile', 32)->index();
            $table->string('purpose', 20)->index(); // login | register
            $table->string('channel', 20)->default('whatsapp'); // whatsapp | sms
            $table->string('verification_id', 120)->nullable()->index();
            $table->string('otp_hash');
            $table->string('status', 24)->default('sent')->index(); // sent | verified | expired | locked | invalidated | failed
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->text('provider_message')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['mobile', 'purpose', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_verifications');
    }
};
