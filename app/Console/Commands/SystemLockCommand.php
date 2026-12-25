<?php

namespace App\Console\Commands;

use App\Support\SystemLock;
use Illuminate\Console\Command;

class SystemLockCommand extends Command
{
    protected $signature = 'system:lock-control
        {action : lock|unlock|status}
        {--reason= : Custom maintenance message when locking}';

    protected $description = 'Safely lock, unlock, or inspect the global system operations lock without altering existing data';

    public function handle(): int
    {
        $action = strtolower((string) $this->argument('action'));

        return match ($action) {
            'lock' => $this->handleLock(),
            'unlock' => $this->handleUnlock(),
            'status' => $this->handleStatus(),
            default => $this->invalidAction($action),
        };
    }

    private function handleLock(): int
    {
        $result = SystemLock::lock(null, $this->option('reason'));
        $this->warn('System operations are now LOCKED (zero data modified).');
        $this->line('Emergency Unlock Token: ' . $result['bypass_token']);

        return self::SUCCESS;
    }

    private function handleUnlock(): int
    {
        SystemLock::unlock(null);
        $this->info('System operations are now UNLOCKED and active.');

        return self::SUCCESS;
    }

    private function handleStatus(): int
    {
        $locked = SystemLock::isLocked();
        $this->line('Status: ' . ($locked ? 'LOCKED' : 'ACTIVE'));
        if ($locked) {
            $this->line('Reason: ' . SystemLock::reason());
        }

        return self::SUCCESS;
    }

    private function invalidAction(string $action): int
    {
        $this->error("Invalid action '{$action}'. Use lock, unlock, or status.");

        return self::FAILURE;
    }
}
