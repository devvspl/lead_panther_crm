<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AutoOfflineInactiveTeams extends Command
{
    protected $signature = 'team:auto-offline';
    protected $aliases = ['teams:auto-offline'];
    protected $description = 'Auto-mark sales executives offline after inactivity threshold';

    public function handle(): int
    {
        // Inactivity threshold: 60 minutes
        // Sales executives with no active session in the last 60 minutes are marked offline
        $cutoff = time() - (60 * 60);

        $activeUserIds = [];
        if (Schema::hasTable('sessions')) {
            $activeUserIds = DB::table('sessions')
                ->whereNotNull('user_id')
                ->where('last_activity', '>=', $cutoff)
                ->pluck('user_id')
                ->all();
        }

        $query = User::role('sales-executive')
            ->where('status', 'active');

        if (!empty($activeUserIds)) {
            $query->whereNotIn('id', $activeUserIds);
        }

        $count = $query->update(['status' => 'inactive']);

        $this->info("Auto-offline check completed: {$count} users set offline.");
        return Command::SUCCESS;
    }
}
