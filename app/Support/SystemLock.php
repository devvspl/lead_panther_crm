<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SystemLock
{
    public const DEFAULT_REASON = 'All system operations are temporarily disabled for maintenance. Existing data remains safe and intact.';

    private static ?bool $cachedLocked = null;
    private static ?object $cachedState = null;

    public static function reset(): void
    {
        self::$cachedLocked = null;
        self::$cachedState = null;
    }

    public static function state(): ?object
    {
        if (self::$cachedState !== null) {
            return self::$cachedState;
        }

        try {
            if (! Schema::hasTable('system_lock_states')) {
                return null;
            }

            $row = DB::table('system_lock_states')->where('id', 1)->first()
                ?? DB::table('system_lock_states')->first();

            self::$cachedState = $row ?: (object) [
                'id' => 1,
                'is_locked' => false,
                'reason' => null,
                'bypass_token_hash' => null,
                'locked_by' => null,
                'locked_at' => null,
                'unlocked_by' => null,
                'unlocked_at' => null,
            ];

            return self::$cachedState;
        } catch (Throwable) {
            return null;
        }
    }

    public static function isLocked(): bool
    {
        if (self::$cachedLocked !== null) {
            return self::$cachedLocked;
        }

        $state = self::state();
        self::$cachedLocked = (bool) ($state->is_locked ?? false);

        return self::$cachedLocked;
    }

    public static function reason(): string
    {
        $reason = trim((string) (self::state()?->reason ?? ''));

        return $reason !== '' ? $reason : self::DEFAULT_REASON;
    }

    /**
     * Lock all website and background operations without modifying or deleting any existing data.
     *
     * @return array{bypass_token: string}
     */
    public static function lock(?int $actorId = null, ?string $reason = null, ?string $plainBypassToken = null): array
    {
        $token = $plainBypassToken ?: Str::random(40);
        $now = now();
        $cleanReason = trim((string) $reason) ?: self::DEFAULT_REASON;

        DB::table('system_lock_states')->updateOrInsert(
            ['id' => 1],
            [
                'is_locked' => true,
                'reason' => $cleanReason,
                'bypass_token_hash' => hash('sha256', $token),
                'locked_by' => $actorId,
                'locked_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        self::reset();
        self::recordAudit('system.locked', $actorId, ['reason' => $cleanReason]);

        return ['bypass_token' => $token];
    }

    public static function unlock(?int $actorId = null): void
    {
        $now = now();

        DB::table('system_lock_states')->updateOrInsert(
            ['id' => 1],
            [
                'is_locked' => false,
                'bypass_token_hash' => null,
                'unlocked_by' => $actorId,
                'unlocked_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        self::reset();
        self::recordAudit('system.unlocked', $actorId, []);
    }

    public static function verifyBypassToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '') {
            return false;
        }

        $hash = self::state()?->bypass_token_hash;
        if (! is_string($hash) || $hash === '') {
            return false;
        }

        return hash_equals($hash, hash('sha256', $token));
    }

    private static function recordAudit(string $action, ?int $actorId, array $details): void
    {
        try {
            if (! Schema::hasTable('audit_logs')) {
                return;
            }

            AuditLog::create([
                'user_id' => $actorId,
                'action' => $action,
                'subject_type' => 'SystemLock',
                'subject_id' => 1,
                'to_value' => $details,
                'context' => ['category' => 'system', 'status' => 'success'],
                'ip_address' => app()->runningInConsole() ? null : request()?->ip(),
                'user_agent' => app()->runningInConsole() ? 'console' : request()?->userAgent(),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Never fail lock/unlock if audit logging is unavailable
        }
    }
}
