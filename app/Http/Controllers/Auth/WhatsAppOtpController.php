<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class WhatsAppOtpController extends Controller
{
    /**
     * Send a 6-digit WhatsApp OTP for login or registration.
     */
    public function send(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
            'purpose' => ['required', 'string', 'in:login,register'],
        ]);

        $parsed = $this->parseMobile($validated['mobile']);
        if (! $parsed) {
            return response()->json([
                'ok' => false,
                'message' => 'Enter a valid mobile number with country code (e.g. +919876543210).',
            ], 422);
        }

        $purpose = $validated['purpose'];
        $e164 = $parsed['e164'];
        $ip = (string) ($request->ip() ?? '127.0.0.1');

        // Rate limit by IP and mobile number
        $ipKey = "otp-send-ip:{$ip}";
        $mobileKey = "otp-send-mobile:{$e164}";
        if (RateLimiter::tooManyAttempts($ipKey, 15) || RateLimiter::tooManyAttempts($mobileKey, 5)) {
            $retryAfter = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($mobileKey), 60);
            return response()->json([
                'ok' => false,
                'retry_after' => $retryAfter,
                'message' => "Too many OTP requests. Please try again in {$retryAfter} seconds.",
            ], 429);
        }

        // Enforce 60-second resend cooldown
        $cooldownSeconds = max(10, (int) config('services.otp.resend_cooldown', 60));
        $cooldownKey = "otp_cooldown:{$purpose}:{$e164}";
        $cooldownUntil = Cache::get($cooldownKey);
        if ($cooldownUntil && $cooldownUntil > now()->timestamp) {
            $remaining = (int) ($cooldownUntil - now()->timestamp);
            return response()->json([
                'ok' => false,
                'retry_after' => $remaining,
                'message' => "Please wait {$remaining} seconds before requesting another OTP.",
            ], 429);
        }

        RateLimiter::hit($ipKey, 600);
        RateLimiter::hit($mobileKey, 900);

        $existingUser = $this->findUserByMobile($parsed);

        // Prevent duplicate mobile registration
        if ($purpose === 'register' && $existingUser) {
            return response()->json([
                'ok' => false,
                'message' => 'This mobile number is already registered. Please log in instead.',
            ], 422);
        }

        // For login: do not expose whether mobile belongs to an account
        if ($purpose === 'login' && (! $existingUser || $existingUser->status !== 'active' || ($existingUser->organization && $existingUser->organization->status !== 'active'))) {
            Log::info('WhatsApp OTP login skipped', [
                'mobile' => $e164,
                'user_found' => (bool) $existingUser,
                'user_status' => $existingUser?->status,
                'org_status' => $existingUser?->organization?->status,
            ]);
            Cache::put($cooldownKey, now()->addSeconds($cooldownSeconds)->timestamp, $cooldownSeconds);
            return response()->json([
                'ok' => true,
                'cooldown' => $cooldownSeconds,
                'message' => 'If an active account is registered with this mobile number, a WhatsApp OTP has been sent.',
            ]);
        }

        // Generate 6-digit OTP and invalidate any previous challenge
        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expirySeconds = max(60, (int) config('services.otp.expiry', 300));
        $expiresAt = now()->addSeconds($expirySeconds);
        $challengeKey = $this->challengeKey($purpose, $e164);
        Cache::forget($challengeKey);

        try {
            DB::table('otp_verifications')
                ->where('mobile', $e164)
                ->where('purpose', $purpose)
                ->where('status', 'sent')
                ->update(['status' => 'invalidated', 'updated_at' => now()]);
        } catch (\Throwable $e) {
            Log::error('WhatsApp OTP DB invalidate failed', ['mobile' => $e164, 'error' => $e->getMessage()]);
        }

        $sendResult = $this->dispatchOtpViaProvider($parsed['country_code'], $parsed['subscriber']);
        if (! $sendResult['ok']) {
            try {
                DB::table('otp_verifications')->insert([
                    'user_id' => $existingUser?->id,
                    'mobile' => $e164,
                    'purpose' => $purpose,
                    'channel' => strtolower((string) config('services.otp.channel', 'whatsapp')),
                    'verification_id' => null,
                    'otp_hash' => Hash::make($otp),
                    'status' => 'failed',
                    'attempts' => 0,
                    'ip_address' => $ip,
                    'provider_message' => $sendResult['message'] ?? 'Provider error',
                    'expires_at' => $expiresAt,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('WhatsApp OTP DB failed-log insert failed', ['mobile' => $e164, 'error' => $e->getMessage()]);
            }

            return response()->json([
                'ok' => false,
                'message' => $sendResult['message'],
            ], $sendResult['status'] ?? 503);
        }

        $otpHash = Hash::make($otp);
        $dbId = null;
        try {
            $dbId = DB::table('otp_verifications')->insertGetId([
                'user_id' => $existingUser?->id,
                'mobile' => $e164,
                'purpose' => $purpose,
                'channel' => $sendResult['channel'] ?? 'whatsapp',
                'verification_id' => $sendResult['verification_id'] ?? null,
                'otp_hash' => $otpHash,
                'status' => 'sent',
                'attempts' => 0,
                'ip_address' => $ip,
                'provider_message' => 'SUCCESS',
                'expires_at' => $expiresAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('WhatsApp OTP DB store failed', ['mobile' => $e164, 'error' => $e->getMessage()]);
        }

        Cache::put($challengeKey, [
            'db_id' => $dbId,
            'otp_hash' => $otpHash,
            'verification_id' => $sendResult['verification_id'] ?? null,
            'channel' => $sendResult['channel'] ?? 'whatsapp',
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expirySeconds);

        Cache::put($cooldownKey, now()->addSeconds($cooldownSeconds)->timestamp, $cooldownSeconds);

        return response()->json([
            'ok' => true,
            'cooldown' => $cooldownSeconds,
            'channel' => $sendResult['channel'] ?? 'whatsapp',
            'message' => $purpose === 'login'
                ? 'If an active account is registered with this mobile number, a WhatsApp OTP has been sent.'
                : 'WhatsApp OTP sent successfully. Please enter the 6-digit code.',
        ]);
    }

    /**
     * Verify WhatsApp OTP and authenticate the user without password.
     */
    public function verifyLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
            'otp' => ['required', 'digits:6'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $parsed = $this->parseMobile($validated['mobile']);
        if (! $parsed) {
            return response()->json(['ok' => false, 'message' => 'Invalid mobile number format.'], 422);
        }

        $verification = $this->verifyOtpChallenge('login', $parsed['e164'], $validated['otp'], (string) ($request->ip() ?? '127.0.0.1'));
        if (! $verification['ok']) {
            return response()->json(['ok' => false, 'message' => $verification['message']], $verification['status']);
        }

        $user = $this->findUserByMobile($parsed);
        if (! $user) {
            return response()->json(['ok' => false, 'message' => 'Invalid or expired OTP.'], 422);
        }

        if ($user->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your account is inactive or suspended. Contact your administrator.'], 403);
        }

        if ($user->organization && $user->organization->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your organization is inactive or pending approval.'], 403);
        }

        if (! $user->mobile_verified_at) {
            $user->forceFill(['mobile_verified_at' => now()])->save();
        }

        Auth::login($user, (bool) ($validated['remember'] ?? false));
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'redirect' => $this->resolveDashboardRedirect($user),
            'message' => 'Logged in successfully.',
        ]);
    }

    /**
     * Verify WhatsApp OTP for registration and store verified mobile in session.
     */
    public function verifyRegister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
            'otp' => ['required', 'digits:6'],
        ]);

        $parsed = $this->parseMobile($validated['mobile']);
        if (! $parsed) {
            return response()->json(['ok' => false, 'message' => 'Invalid mobile number format.'], 422);
        }

        if ($this->findUserByMobile($parsed)) {
            return response()->json(['ok' => false, 'message' => 'This mobile number is already registered.'], 422);
        }

        $verification = $this->verifyOtpChallenge('register', $parsed['e164'], $validated['otp'], (string) ($request->ip() ?? '127.0.0.1'));
        if (! $verification['ok']) {
            return response()->json(['ok' => false, 'message' => $verification['message']], $verification['status']);
        }

        $request->session()->put([
            'whatsapp_verified_mobile' => $parsed['e164'],
            'whatsapp_verified_at' => now()->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'verified' => true,
            'mobile' => $parsed['e164'],
            'message' => 'WhatsApp mobile number verified successfully.',
        ]);
    }

    /**
     * Verify OTP challenge against cache, expiry, attempt limits, and MessageCentral API.
     */
    protected function verifyOtpChallenge(string $purpose, string $e164, string $otp, string $ip): array
    {
        $rateKey = "otp-verify:{$e164}:{$ip}";
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $retryAfter = RateLimiter::availableIn($rateKey);
            return ['ok' => false, 'status' => 429, 'message' => "Too many verification attempts. Try again in {$retryAfter} seconds."];
        }
        RateLimiter::hit($rateKey, 900);

        $challengeKey = $this->challengeKey($purpose, $e164);
        $challenge = Cache::get($challengeKey);
        if (! is_array($challenge)) {
            return ['ok' => false, 'status' => 422, 'message' => 'Invalid or expired OTP. Please request a new code.'];
        }

        $dbId = $challenge['db_id'] ?? null;

        if (($challenge['expires_at'] ?? 0) < now()->timestamp) {
            Cache::forget($challengeKey);
            if ($dbId) {
                DB::table('otp_verifications')->where('id', $dbId)->update(['status' => 'expired', 'updated_at' => now()]);
            }
            return ['ok' => false, 'status' => 422, 'message' => 'OTP has expired. Please request a new code.'];
        }

        $maxAttempts = max(1, (int) config('services.otp.max_attempts', 5));
        $attempts = (int) ($challenge['attempts'] ?? 0) + 1;
        if ($attempts > $maxAttempts) {
            Cache::forget($challengeKey);
            if ($dbId) {
                DB::table('otp_verifications')->where('id', $dbId)->update(['status' => 'locked', 'updated_at' => now()]);
            }
            return ['ok' => false, 'status' => 429, 'message' => 'Maximum verification attempts exceeded. Please request a new OTP.'];
        }

        $challenge['attempts'] = $attempts;
        $remainingTtl = max(1, (int) (($challenge['expires_at'] ?? now()->timestamp) - now()->timestamp));
        Cache::put($challengeKey, $challenge, $remainingTtl);
        if ($dbId) {
            DB::table('otp_verifications')->where('id', $dbId)->update(['attempts' => $attempts, 'updated_at' => now()]);
        }

        $isValid = false;
        $verificationId = $challenge['verification_id'] ?? null;

        if (! empty($verificationId)) {
            $remoteCheck = $this->validateViaMessageCentral((string) $verificationId, $otp);
            if ($remoteCheck['timeout_or_error'] ?? false) {
                return ['ok' => false, 'status' => $remoteCheck['status'] ?? 503, 'message' => $remoteCheck['message']];
            }
            $isValid = (bool) ($remoteCheck['ok'] ?? false);
        } else {
            $isValid = Hash::check($otp, (string) ($challenge['otp_hash'] ?? ''));
        }

        if (! $isValid) {
            if ($attempts >= $maxAttempts) {
                Cache::forget($challengeKey);
                if ($dbId) {
                    DB::table('otp_verifications')->where('id', $dbId)->update(['status' => 'locked', 'updated_at' => now()]);
                }
                return ['ok' => false, 'status' => 429, 'message' => 'Maximum verification attempts exceeded. Please request a new OTP.'];
            }
            return ['ok' => false, 'status' => 422, 'message' => 'Invalid OTP code. Please check and try again.'];
        }

        // One-time usage: invalidate immediately
        Cache::forget($challengeKey);
        RateLimiter::clear($rateKey);
        if ($dbId) {
            DB::table('otp_verifications')->where('id', $dbId)->update([
                'status' => 'verified',
                'verified_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return ['ok' => true, 'status' => 200];
    }

    /**
     * Dispatch OTP via MessageCentral Verify Now API (WhatsApp primary, optional SMS fallback).
     */
    protected function dispatchOtpViaProvider(string $countryCode, string $mobileNumber): array
    {
        $channel = strtoupper((string) config('services.otp.channel', 'whatsapp')) === 'SMS' ? 'SMS' : 'WHATSAPP';
        $result = $this->sendViaMessageCentral($countryCode, $mobileNumber, $channel);

        if (! $result['ok'] && $channel === 'WHATSAPP' && config('services.otp.sms_fallback', false) && empty($result['insufficient_balance'])) {
            $fallback = $this->sendViaMessageCentral($countryCode, $mobileNumber, 'SMS');
            if ($fallback['ok']) {
                $fallback['channel'] = 'sms';
                return $fallback;
            }
        }

        return $result;
    }

    protected function sendViaMessageCentral(string $countryCode, string $mobileNumber, string $flowType): array
    {
        $baseUrl = rtrim((string) config('services.messagecentral.base_url', 'https://cpaas.messagecentral.com'), '/');
        $timeout = max(3, (int) config('services.messagecentral.timeout', 15));

        $token = $this->resolveMessageCentralToken($baseUrl, $timeout);
        if (! $token) {
            return [
                'ok' => false,
                'status' => 503,
                'message' => 'WhatsApp OTP provider is not configured. Please contact support or use password login.',
            ];
        }

        $query = [
            'countryCode' => $countryCode,
            'mobileNumber' => $mobileNumber,
            'flowType' => $flowType,
            'otpLength' => 6,
        ];

        $template = config('services.messagecentral.whatsapp_template');
        if ($flowType === 'WHATSAPP' && ! empty($template)) {
            $query['templateId'] = $template;
        }

        try {
            $response = Http::withHeaders([
                'authToken' => $token,
                'Accept' => 'application/json',
            ])->timeout($timeout)->post($baseUrl . '/verification/v3/send?' . http_build_query($query));

            if ($response->status() === 401 && ! empty(config('services.messagecentral.key'))) {
                Cache::forget('messagecentral_auth_token');
                $freshToken = $this->resolveMessageCentralToken($baseUrl, $timeout, true);
                if ($freshToken) {
                    $response = Http::withHeaders([
                        'authToken' => $freshToken,
                        'Accept' => 'application/json',
                    ])->timeout($timeout)->post($baseUrl . '/verification/v3/send?' . http_build_query($query));
                }
            }
        } catch (ConnectionException $e) {
            Log::warning('MessageCentral OTP send timeout', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 504, 'message' => 'WhatsApp OTP service timed out. Please try again.'];
        } catch (\Throwable $e) {
            Log::error('MessageCentral OTP send error', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 503, 'message' => 'Unable to reach WhatsApp OTP service. Please try again later.'];
        }

        $body = $response->json() ?? [];
        $code = (int) ($body['responseCode'] ?? $response->status());
        $msg = (string) ($body['message'] ?? '');

        if ($response->status() === 402 || $code === 402 || $code === 506 || Str::contains(strtolower($msg), ['balance', 'insufficient', 'credit'])) {
            Log::warning('MessageCentral insufficient balance', ['responseCode' => $code, 'message' => $msg]);
            return [
                'ok' => false,
                'status' => 503,
                'insufficient_balance' => true,
                'message' => 'WhatsApp OTP service is temporarily unavailable. Please use password login.',
            ];
        }

        $verificationId = data_get($body, 'data.verificationId');
        if ($response->successful() && $code === 200 && ! empty($verificationId)) {
            return [
                'ok' => true,
                'verification_id' => (string) $verificationId,
                'channel' => strtolower($flowType),
            ];
        }

        Log::warning('MessageCentral OTP send failed', [
            'status' => $response->status(),
            'flowType' => $flowType,
            'body' => $body,
            'raw_body' => empty($body) ? $response->body() : null,
        ]);

        return [
            'ok' => false,
            'status' => 502,
            'message' => 'Failed to send WhatsApp OTP. Please try again.',
        ];
    }

    protected function validateViaMessageCentral(string $verificationId, string $code): array
    {
        $baseUrl = rtrim((string) config('services.messagecentral.base_url', 'https://cpaas.messagecentral.com'), '/');
        $timeout = max(3, (int) config('services.messagecentral.timeout', 15));

        $token = $this->resolveMessageCentralToken($baseUrl, $timeout);
        if (! $token) {
            return ['ok' => false, 'timeout_or_error' => true, 'status' => 503, 'message' => 'WhatsApp OTP provider is not configured.'];
        }

        try {
            $response = Http::withHeaders([
                'authToken' => $token,
                'Accept' => 'application/json',
            ])->timeout($timeout)->get($baseUrl . '/verification/v3/validateOtp', [
                'verificationId' => $verificationId,
                'code' => $code,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('MessageCentral OTP validate timeout', ['error' => $e->getMessage()]);
            return ['ok' => false, 'timeout_or_error' => true, 'status' => 504, 'message' => 'OTP verification timed out. Please try again.'];
        } catch (\Throwable $e) {
            Log::error('MessageCentral OTP validate error', ['error' => $e->getMessage()]);
            return ['ok' => false, 'timeout_or_error' => true, 'status' => 503, 'message' => 'Unable to verify OTP right now.'];
        }

        $body = $response->json() ?? [];
        $status = strtoupper((string) data_get($body, 'data.verificationStatus', ''));
        $respCode = (int) ($body['responseCode'] ?? $response->status());

        if ($response->successful() && $respCode === 200 && in_array($status, ['VERIFICATION_COMPLETED', 'VERIFIED', 'SUCCESS'], true)) {
            return ['ok' => true];
        }

        return ['ok' => false];
    }

    protected function resolveMessageCentralToken(string $baseUrl, int $timeout, bool $forceRefresh = false): ?string
    {
        $staticToken = config('services.messagecentral.auth_token');
        if (! $forceRefresh && ! empty($staticToken)) {
            return (string) $staticToken;
        }

        $customerId = config('services.messagecentral.customer_id');
        $key = config('services.messagecentral.key');
        if (empty($customerId) || empty($key)) {
            return null;
        }

        if ($forceRefresh) {
            Cache::forget('messagecentral_auth_token');
        }

        return Cache::remember('messagecentral_auth_token', 3000, function () use ($baseUrl, $timeout, $customerId, $key) {
            try {
                $resp = Http::withHeaders(['Accept' => '*/*'])
                    ->timeout($timeout)
                    ->get($baseUrl . '/auth/v1/authentication/token', array_filter([
                        'customerId' => $customerId,
                        'key' => $key,
                        'scope' => 'NEW',
                        'country' => config('services.messagecentral.country', '91'),
                        'email' => config('services.messagecentral.email'),
                    ]));

                if ($resp->successful()) {
                    $data = $resp->json();
                    return $data['token'] ?? data_get($data, 'data.token');
                }

                Log::warning('MessageCentral token generation returned non-200', [
                    'status' => $resp->status(),
                    'body' => $resp->body(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('MessageCentral token generation failed', ['error' => $e->getMessage()]);
            }

            return null;
        });
    }

    protected function parseMobile(string $raw): ?array
    {
        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($raw));
        if (! preg_match('/^\+?[0-9]{10,15}$/', $cleaned)) {
            return null;
        }

        $digits = ltrim($cleaned, '+');
        if (strlen($digits) === 10) {
            $countryCode = ltrim((string) config('services.messagecentral.country', '91'), '+');
            $subscriber = $digits;
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $countryCode = '91';
            $subscriber = substr($digits, 2);
        } else {
            $countryCode = substr($digits, 0, strlen($digits) - 10);
            $subscriber = substr($digits, -10);
        }

        return [
            'country_code' => $countryCode,
            'subscriber' => $subscriber,
            'e164' => '+' . $countryCode . $subscriber,
            'variants' => array_values(array_unique([
                '+' . $countryCode . $subscriber,
                $countryCode . $subscriber,
                $subscriber,
                '+' . $subscriber,
            ])),
        ];
    }

    protected function findUserByMobile(array $parsed): ?User
    {
        $variants = $parsed['variants'];
        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        $normalizedSql = "REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', '')";

        return User::with('organization')
            ->where(function ($q) use ($variants, $placeholders, $normalizedSql) {
                $q->whereIn('phone', $variants)
                    ->orWhereRaw("{$normalizedSql} IN ({$placeholders})", $variants);
            })
            ->first();
    }

    protected function challengeKey(string $purpose, string $e164): string
    {
        return "otp_challenge:{$purpose}:" . sha1($e164);
    }

    protected function resolveDashboardRedirect(User $user): string
    {
        if (isset($user->organization) && ! $user->organization->is_active) {
            return route('auth.pending-approval', absolute: false);
        }

        return match (true) {
            $user->hasRole('Super Admin') => route('admin.dashboard', absolute: false),
            $user->hasRole('Builder/Developer') || $user->hasRole('Builder') => route('builder.dashboard', absolute: false),
            $user->hasRole('Team Leader') => route('team-leader.dashboard', absolute: false),
            $user->hasRole('Broker') => route('broker.dashboard', absolute: false),
            $user->hasRole('Channel Partner') => route('partner.dashboard', absolute: false),
            $user->hasRole('Executive') || $user->hasRole('Sales Executive') => route('sales.dashboard', absolute: false),
            $user->hasRole('Client') => route('client.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };
    }
}
