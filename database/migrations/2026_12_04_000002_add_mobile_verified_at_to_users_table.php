<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'mobile_verified_at')) {
                $table->timestamp('mobile_verified_at')->nullable()->after('email_verified_at')->index();
            }
        });

        // Add unique constraint on phone only if no duplicate non-null phone numbers exist
        $hasDuplicates = DB::table('users')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->select('phone')
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $hasDuplicates) {
            try {
                Schema::table('users', function (Blueprint $table) {
                    $table->unique('phone', 'users_phone_unique');
                });
            } catch (\Throwable $e) {
                // Keep existing phone index if unique index already exists or cannot be applied
            }
        }
    }

    public function down(): void
    {
        try {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_phone_unique');
            });
        } catch (\Throwable $e) {
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'mobile_verified_at')) {
                $table->dropIndex(['mobile_verified_at']);
                $table->dropColumn('mobile_verified_at');
            }
        });
    }
};
