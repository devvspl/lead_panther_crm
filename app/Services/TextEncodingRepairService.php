<?php

namespace App\Services;

use App\Support\TextEncodingInspector;
use Illuminate\Support\Facades\{Crypt, DB, Storage};
use RuntimeException;

class TextEncodingRepairService
{
    public const ALLOWED = ['leads' => ['name', 'requirement', 'property_type'], 'lead_metadata' => ['value'], 'meta_ad_records' => ['name'], 'campaigns' => ['name'], 'projects' => ['name'], 'lead_form_mappings' => ['form_name'], 'portal_accounts' => ['health_message']];

    public static function databaseFingerprint(): string
    {
        $db = DB::connection();
        return hash('sha256', json_encode([$db->getDriverName(), $db->getConfig('host'), $db->getConfig('port'), $db->getDatabaseName()]));
    }

    public function apply(array $report, array $plan, bool $apply = false): array
    {
        if (($report['database_fingerprint'] ?? '') !== self::databaseFingerprint()) throw new RuntimeException('Audit belongs to a different database or predates fingerprint verification.');
        $indexed = [];
        foreach ($report['findings'] as $finding) $indexed[$finding['table'].'.'.$finding['column'].'.'.$finding['id']] = $finding;
        $repairs = [];
        foreach (array_unique($plan) as $reference) {
            $finding = $indexed[$reference] ?? null;
            if (! $finding || ! $finding['review'] || ! in_array($finding['column'], self::ALLOWED[$finding['table']] ?? [], true) || $finding['key'] !== 'id') throw new RuntimeException('Plan contains an unapproved field or a finding without a reversible proposal.');
            $proposal = json_decode(Crypt::decryptString($finding['review']), true, flags: JSON_THROW_ON_ERROR);
            if (hash('sha256', $proposal['before']) !== $finding['sha256'] || TextEncodingInspector::proposal($proposal['before']) !== $proposal['after']) throw new RuntimeException('Proposal verification failed.');
            $repairs[] = array_merge($finding, $proposal);
        }
        if (! $apply) return ['dry_run' => true, 'cells' => count($repairs)];
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'])) {
            foreach (array_unique(array_column($repairs, 'table')) as $table) {
                $metadata = DB::selectOne('SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]);
                if (strtolower($metadata?->engine ?? '') !== 'innodb') throw new RuntimeException('Repairs require transactional InnoDB tables. No changes made.');
            }
        }
        return DB::transaction(function () use ($repairs) {
            foreach ($repairs as $repair) {
                $current = DB::table($repair['table'])->where('id', $repair['id'])->lockForUpdate()->value($repair['column']);
                if (! is_string($current) || ! hash_equals($repair['sha256'], hash('sha256', $current))) throw new RuntimeException('A reviewed record changed since the audit. Nothing was repaired; run a new audit.');
            }
            $backup = 'encoding-audit/backup-'.now()->format('Ymd-His').'-'.\Illuminate\Support\Str::random(8).'.enc';
            $encrypted = Crypt::encryptString(json_encode(['database_fingerprint' => self::databaseFingerprint(), 'created_at' => now()->toIso8601String(), 'repairs' => $repairs], JSON_THROW_ON_ERROR));
            if (! Storage::disk('local')->put($backup, $encrypted) || Storage::disk('local')->get($backup) !== $encrypted) throw new RuntimeException('Private backup verification failed; nothing was repaired.');
            foreach ($repairs as $repair) {
                DB::table($repair['table'])->where('id', $repair['id'])->update([$repair['column'] => $repair['after']]);
                if (DB::table($repair['table'])->where('id', $repair['id'])->value($repair['column']) !== $repair['after']) throw new RuntimeException('Read-back verification failed; transaction rolled back.');
            }
            return ['dry_run' => false, 'cells' => count($repairs), 'backup' => $backup, 'verified' => true];
        });
    }
}
