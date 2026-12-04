<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scheduled_task_runs')) {
            DB::table('scheduled_task_runs')
                ->where('task_key', 'team-availability')
                ->delete();
        }
    }

    public function down(): void
    {
        //
    }
};
