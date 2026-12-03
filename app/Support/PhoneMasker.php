<?php

namespace App\Support;

use App\Models\User;

class PhoneMasker
{
    /**
     * Determine whether the given user is allowed to view unmasked mobile numbers.
     * Only Super Admin has full mobile number visibility.
     */
    public static function canViewUnmasked(?User $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['Super Admin', 'super-admin'])
            || NavigationConfig::getRoleKey($user) === 'super-admin';
    }

    /**
     * Mask a phone number for display (e.g., "+91 98XXXXXX45").
     */
    public static function mask(?string $phone): string
    {
        $raw = trim((string) $phone);
        if ($raw === '' || $raw === '—') {
            return '—';
        }

        $digits = preg_replace('/[^0-9]/', '', $raw);
        $len = strlen($digits);
        if ($len < 4) {
            return str_repeat('X', max(4, $len));
        }

        // Handle India 12-digit (91 + 10 digits) or +91 prefix
        if ($len === 12 && str_starts_with($digits, '91')) {
            $subscriber = substr($digits, 2);
            return '+91 ' . substr($subscriber, 0, 2) . 'XXXXXX' . substr($subscriber, -2);
        }

        // Standard 10-digit mobile
        if ($len === 10) {
            $prefix = str_starts_with($raw, '+91') ? '+91 ' : '';
            return $prefix . substr($digits, 0, 2) . 'XXXXXX' . substr($digits, -2);
        }

        // Other international / variable lengths
        $keepStart = min(2, intdiv($len, 3));
        $keepEnd = min(2, intdiv($len, 3));
        $maskLen = max(4, $len - $keepStart - $keepEnd);
        $hasPlus = str_starts_with($raw, '+') ? '+' : '';

        return $hasPlus . substr($digits, 0, $keepStart) . str_repeat('X', $maskLen) . substr($digits, -$keepEnd);
    }

    /**
     * Return either the full number (for Super Admin) or masked number (for all other users).
     */
    public static function formatForUser(?string $phone, ?User $user = null): string
    {
        if (static::canViewUnmasked($user)) {
            $raw = trim((string) $phone);
            return $raw !== '' ? $raw : '—';
        }

        return static::mask($phone);
    }

    /**
     * Format seconds into human-readable duration (e.g. "5 minutes 42 seconds").
     */
    public static function formatDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        }
        if ($minutes > 0) {
            $parts[] = $minutes . ' ' . ($minutes === 1 ? 'minute' : 'minutes');
        }
        if ($secs > 0 || empty($parts)) {
            $parts[] = $secs . ' ' . ($secs === 1 ? 'second' : 'seconds');
        }

        return implode(' ', $parts);
    }
}
