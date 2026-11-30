<?php

namespace App\Console\Commands;

use App\Services\TextEncodingRepairService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RepairTextEncoding extends Command
{
    protected $signature = 'encoding:repair {report : Private audit JSON path} {plan : Reviewed JSON array of table.column.id references} {--apply : Apply only the reviewed list after encrypted backup verification}';
    protected $description = 'Dry-run an explicitly reviewed repair list; --apply backs up and verifies every changed cell';

    public function handle(TextEncodingRepairService $service): int
    {
        try {
            $values = [];
            foreach (['report', 'plan'] as $argument) {
                $path = $this->argument($argument);
                if (! preg_match('~^encoding-audit/[A-Za-z0-9_-]+\.json$~D', $path)) throw new \RuntimeException('Only private encoding-audit JSON files are accepted.');
                $values[$argument] = json_decode(Storage::disk('local')->get($path), true, flags: JSON_THROW_ON_ERROR);
            }
            $result = $service->apply($values['report'], $values['plan'], (bool) $this->option('apply'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error('Repair stopped: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
