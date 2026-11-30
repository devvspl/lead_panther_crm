<?php

namespace App\Console\Commands;

use App\Support\TextEncodingInspector;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt, DB, Storage};

class AuditTextEncoding extends Command
{
    protected $signature = 'encoding:audit {--table=* : Restrict to named tables in the configured database} {--limit=0 : Maximum rows per table; zero scans all rows}';
    protected $description = 'Read-only charset and text audit; encrypts any proposed data repairs for review';

    public function handle(): int
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'])) {
            $this->error('This database audit requires MySQL or MariaDB. No changes made.');
            return self::FAILURE;
        }
        $tables = $db->select('SELECT TABLE_NAME AS name, TABLE_COLLATION AS collation_name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ? ORDER BY TABLE_NAME', ['BASE TABLE']);
        $requested = $this->option('table');
        if (array_diff($requested, array_column($tables, 'name'))) { $this->error('Unknown table in the configured database.'); return self::FAILURE; }
        $report = ['created_at' => now()->toIso8601String(), 'read_only' => true, 'limited' => (int) $this->option('limit') > 0,
            'session' => $db->selectOne('SELECT @@character_set_client AS client, @@character_set_connection AS connection_charset, @@character_set_results AS results_charset, @@character_set_database AS database_charset, @@collation_database AS database_collation'),
            'database_fingerprint' => \App\Services\TextEncodingRepairService::databaseFingerprint(), 'configured_charset' => $db->getConfig('charset'), 'configured_collation' => $db->getConfig('collation'), 'tables' => [], 'findings' => [], 'errors' => []];
        foreach ($tables as $table) {
            if ($requested && ! in_array($table->name, $requested, true)) continue;
            $columns = $db->select('SELECT COLUMN_NAME AS name, CHARACTER_SET_NAME AS charset_name, COLLATION_NAME AS collation_name, COLUMN_KEY AS key_type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$table->name]);
            $primary = array_values(array_filter($columns, fn ($c) => $c->key_type === 'PRI'));
            $textColumns = array_values(array_filter($columns, fn ($c) => $c->charset_name !== null));
            $entry = ['collation' => $table->collation_name, 'rows_scanned' => 0, 'suspect_cells' => 0,
                'columns' => array_map(fn ($c) => ['name' => $c->name, 'charset' => $c->charset_name, 'collation' => $c->collation_name], $textColumns)];
            // Authentication/credential stores are outside the repair scope; never export their contents.
            if (preg_match('/sessions|password|credential|personal_access_token|cache|jobs|migrations/i', $table->name)) { $entry['skipped'] = 'authentication, credentials or infrastructure'; $report['tables'][$table->name] = $entry; continue; }
            if (count($primary) !== 1 || ! $textColumns) { $entry['skipped'] = 'no text columns or no single primary key'; $report['tables'][$table->name] = $entry; continue; }
            $key = $primary[0]->name;
            $scan = array_values(array_filter(array_column($textColumns, 'name'), fn ($name) => ! preg_match('/password|token|secret|encrypted|credential|private_key/i', $name)));
            try {
                $query = $db->table($table->name)->select(array_unique(array_merge([$key], $scan)))->orderBy($key);
                if ((int) $this->option('limit') > 0) $query->limit((int) $this->option('limit'));
                foreach ($query->cursor() as $row) {
                    $entry['rows_scanned']++;
                    foreach ($scan as $column) {
                        $value = $row->{$column};
                        if (! is_string($value) || $value === '') continue;
                        $flags = TextEncodingInspector::flags($value);
                        $decoded = json_decode($value, true);
                        // JSON unicode escapes must be examined as text, not just as ASCII source bytes.
                        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) $flags = array_unique(array_merge($flags, $this->jsonFlags($decoded)));
                        if (! $flags) continue;
                        $entry['suspect_cells']++;
                        $candidate = TextEncodingInspector::proposal($value);
                        $report['findings'][] = ['table' => $table->name, 'key' => $key, 'id' => $row->{$key}, 'column' => $column,
                            'flags' => array_values($flags), 'sha256' => hash('sha256', $value),
                            'review' => $candidate !== null ? Crypt::encryptString(json_encode(['before' => $value, 'after' => $candidate], JSON_THROW_ON_ERROR)) : null];
                    }
                }
            } catch (\Throwable $exception) { $report['errors'][] = ['table' => $table->name, 'error' => 'Read failed; inspect database access and retry.']; }
            $report['tables'][$table->name] = $entry;
        }
        $path = 'encoding-audit/'.now()->format('Ymd-His').'-'.\Illuminate\Support\Str::random(6).'.json';
        if (! Storage::disk('local')->put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))) { $this->error('Cannot save private audit report.'); return self::FAILURE; }
        $this->line(json_encode(['report' => $path, 'tables' => count($report['tables']), 'rows_scanned' => array_sum(array_column($report['tables'], 'rows_scanned')), 'suspect_cells' => count($report['findings']), 'read_errors' => count($report['errors'])], JSON_THROW_ON_ERROR));
        return $report['errors'] ? self::FAILURE : self::SUCCESS;
    }

    private function jsonFlags(array $data): array
    {
        $flags = [];
        foreach ($data as $key => $value) {
            if (preg_match('/password|token|secret|credential|private_key/i', (string) $key)) continue;
            if (is_array($value)) $flags = array_merge($flags, $this->jsonFlags($value));
            elseif (is_string($value)) $flags = array_merge($flags, TextEncodingInspector::flags($value));
        }
        return array_values(array_unique($flags));
    }
}
