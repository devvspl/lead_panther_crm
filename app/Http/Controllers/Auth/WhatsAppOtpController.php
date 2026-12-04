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

class WhatsAppOtpController extends Controller
{
    /**
     * Send a 6-digit WhatsApp OTP via MessageCentral VerifyNow for login or registration.
     */
    public function send(Request $request): JsonResponse
    {
        if (! config('services.whatsapp_otp.enabled', true)) {
            return response()->json([
                'ok' => false,
                'message' => 'WhatsApp OTP authentication is currently disabled. Please use password login.',
            ], 503);
        }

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

        // Enforce resend cooldown (default 60s)
        $cooldownSeconds = max(10, (int) config('services.whatsapp_otp.resend_cooldown', 60));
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

        // Invalidate any previous pending challenge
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

        // Generate cryptographically secure OTP and send via MessageCentral WhatsApp Now API
        $otpLength = max(4, min(8, (int) config('services.whatsapp_otp.length', 6)));
        $otp = str_pad((string) random_int(0, (10 ** $otpLength) - 1), $otpLength, '0', STR_PAD_LEFT);
        $otpHash = Hash::make($otp);

        $sendResult = $this->sendViaWhatsAppNow($parsed['country_code'], $parsed['subscriber'], $otp);
        if (! $sendResult['ok']) {
            try {
                DB::table('otp_verifications')->insert([
                    'user_id' => $existingUser?->id,
                    'mobile' => $e164,
                    'purpose' => $purpose,
                    'channel' => 'whatsapp',
                    'verification_id' => null,
                    'otp_hash' => $otpHash,
                    'status' => 'failed',
                    'attempts' => 0,
                    'ip_address' => $ip,
                    'provider_message' => $sendResult['message'] ?? 'Provider error',
                    'expires_at' => now(),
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

        // 5-minute expiry (or configured WHATSAPP_OTP_EXPIRY)
        $expirySeconds = max(60, (int) config('services.whatsapp_otp.expiry', 300));
        $expiresAt = now()->addSeconds($expirySeconds);

        $dbId = null;
        try {
            $dbId = DB::table('otp_verifications')->insertGetId([
                'user_id' => $existingUser?->id,
                'mobile' => $e164,
                'purpose' => $purpose,
                'channel' => 'whatsapp',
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
            'verification_id' => $sendResult['verification_id'] ?? null,
            'otp_hash' => $otpHash,
            'channel' => 'whatsapp',
            'attempts' => 0,
            'expires_at' => $expiresAt->timestamp,
        ], $expirySeconds);

        Cache::put($cooldownKey, now()->addSeconds($cooldownSeconds)->timestamp, $cooldownSeconds);

        return response()->json([
            'ok' => true,
            'cooldown' => $cooldownSeconds,
            'timeout' => $expirySeconds,
            'channel' => 'whatsapp',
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
        $otpLength = max(4, (int) config('services.whatsapp_otp.length', 6));
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
            'otp' => ['required', 'digits:' . $otpLength],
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
        $otpLength = max(4, (int) config('services.whatsapp_otp.length', 6));
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
            'otp' => ['required', 'digits:' . $otpLength],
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
     * Verify OTP challenge locally against hashed OTP, expiry, and attempt limits.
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
        if (! is_array($challenge) || empty($challenge['otp_hash'])) {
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

        $maxAttempts = max(1, (int) config('services.whatsapp_otp.max_attempts', 5));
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

        if (! Hash::check($otp, (string) $challenge['otp_hash'])) {
            if ($attempts >= $maxAttempts) {
                Cache::forget($challengeKey);
                if ($dbId) {
                    DB::table('otp_verifications')->where('id', $dbId)->update(['status' => 'locked', 'updated_at' => now()]);
                }
                return ['ok' => false, 'status' => 429, 'message' => 'Maximum verification attempts exceeded. Please request a new OTP.'];
            }

            return ['ok' => false, 'status' => 422, 'message' => 'Invalid OTP code. Please check and try again.'];
        }

        // One-time usage: delete OTP immediately after verification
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
     * Send WhatsApp Authentication OTP via MessageCentral WhatsApp Now API (flowType=WHATSAPP, type=BROADCAST).
     */
    protected function sendViaWhatsAppNow(string $countryCode, string $mobileNumber, string $otp): array
    {
        $baseUrl = rtrim((string) config('services.messagecentral.base_url', 'https://cpaas.messagecentral.com'), '/');
        $timeout = max(3, (int) config('services.messagecentral.timeout', 15));
        $senderId = trim((string) config('services.messagecentral.waba_sender_id', ''));
        $templateName = trim((string) config('services.messagecentral.whatsapp_template', ''));
        $langId = trim((string) config('services.messagecentral.whatsapp_language', 'en_US')) ?: 'en_US';

        if ($senderId === '' || $templateName === '') {
            Log::warning('MessageCentral WhatsApp Now missing WABA sender or template configuration');
            return [
                'ok' => false,
                'status' => 503,
                'message' => 'WhatsApp OTP template or sender ID is not configured. Please contact support or use password login.',
            ];
        }

        $token = $this->resolveMessageCentralToken($baseUrl, $timeout);
        if (! $token) {
            return [
                'ok' => false,
                'status' => 503,
                'message' => 'WhatsApp OTP provider is not configured. Please contact support or use password login.',
            ];
        }

        $query = [
            'flowType' => 'WHATSAPP',
            'type' => 'BROADCAST',
            'templateName' => $templateName,
            'senderId' => $senderId,
            'countryCode' => $countryCode,
            'mobileNumber' => $mobileNumber,
            'langId' => $langId,
            'variables' => $otp,
        ];

        $endpoint = $baseUrl . '/verification/v3/send?' . http_build_query($query);

        try {
            $response = Http::withHeaders([
                'authToken' => $token,
                'Accept' => 'application/json',
            ])->timeout($timeout)->post($endpoint);

            if ($response->status() === 401 && ! empty(config('services.messagecentral.password_base64'))) {
                $freshToken = $this->resolveMessageCentralToken($baseUrl, $timeout, true);
                if ($freshToken) {
                    $response = Http::withHeaders([
                        'authToken' => $freshToken,
                        'Accept' => 'application/json',
                    ])->timeout($timeout)->post($endpoint);
                }
            }
        } catch (ConnectionException $e) {
            Log::warning('MessageCentral WhatsApp Now send timeout', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 504, 'message' => 'WhatsApp OTP service timed out. Please try again.'];
        } catch (\Throwable $e) {
            Log::error('MessageCentral WhatsApp Now send error', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 503, 'message' => 'Unable to reach WhatsApp OTP service. Please try again later.'];
        }

        $body = $response->json() ?? [];
        $code = (int) ($body['responseCode'] ?? $response->status());
        $msg = (string) ($body['message'] ?? '');

        $verificationId = data_get($body, 'data.verificationId') ?? data_get($body, 'data.transactionId');
        if ($response->successful() && ($code === 200 || strtoupper($msg) === 'SUCCESS')) {
            return [
                'ok' => true,
                'verification_id' => $verificationId ? (string) $verificationId : null,
            ];
        }

        Log::warning('MessageCentral WhatsApp Now send failed', [
            'http_status' => $response->status(),
            'responseCode' => $code,
            'message' => $msg,
        ]);

        $httpStatus = match (true) {
            $response->status() === 401 || $code === 401 => 502,
            $response->status() === 402 || $code === 402 => 503,
            $code === 800 => 429,
            default => 502,
        };

        return [
            'ok' => false,
            'status' => $httpStatus,
            'message' => $this->mapMessageCentralError($code, $msg),
        ];
    }

    /**
     * Step 1: Generate or reuse cached MessageCentral authentication token (/auth/v1/authentication/token).
     */
    protected function resolveMessageCentralToken(string $baseUrl, int $timeout, bool $forceRefresh = false): ?string
    {
        $staticToken = config('services.messagecentral.auth_token');
        if (! $forceRefresh && ! empty($staticToken)) {
            return (string) $staticToken;
        }

        $customerId = config('services.messagecentral.customer_id');
        $key = config('services.messagecentral.password_base64');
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
                        'country' => config('services.messagecentral.country_code', '91'),
                        'email' => config('services.messagecentral.email'),
                    ], fn ($v) => $v !== null && $v !== ''));

                if ($resp->successful()) {
                    $data = $resp->json();
                    if (is_array($data)) {
                        return $data['token'] ?? data_get($data, 'data.token');
                    }
                    $raw = trim((string) $resp->body());
                    if ($raw !== '') {
                        return $raw;
                    }
                }

                Log::warning('MessageCentral token generation returned non-200', [
                    'status' => $resp->status(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('MessageCentral token generation failed', ['error' => $e->getMessage()]);
            }

            return null;
        });
    }

    protected function mapMessageCentralError(int $code, string $rawMessage = ''): string
    {
        $lower = strtolower($rawMessage);

        if ($code === 401 || str_contains($lower, 'token')) {
            return 'WhatsApp OTP provider authentication failed. Please contact support.';
        }
        if ($code === 402 || str_contains($lower, 'credit') || str_contains($lower, 'balance')) {
            return 'WhatsApp OTP service has insufficient credits. Please contact support.';
        }
        if (str_contains($lower, 'sender')) {
            return 'WhatsApp sender ID is invalid or not registered. Please contact support.';
        }
        if (str_contains($lower, 'template') || str_contains($lower, 'unapproved')) {
            return 'WhatsApp authentication template is invalid or not approved. Please contact support.';
        }
        if (str_contains($lower, 'recipient') || str_contains($lower, 'mobile')) {
            return 'Invalid WhatsApp recipient number. Please check the number and try again.';
        }

        return match ($code) {
            400 => 'Invalid WhatsApp OTP request. Please check the mobile number and try again.',
            409 => 'An active OTP request already exists. Please wait before trying again.',
            500 => 'WhatsApp OTP provider encountered a server error. Please try again.',
            501 => 'WhatsApp OTP provider configuration error (invalid customer ID).',
            511 => 'Unsupported or invalid country code.',
            800 => 'Maximum OTP limit reached. Please try again later.',
            default => 'Unable to deliver WhatsApp OTP right now. Please try again.',
        };
    }

    protected function parseMobile(string $raw): ?array
    {
        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($raw));
        if (! preg_match('/^\+?[0-9]{10,15}$/', $cleaned)) {
            return null;
        }

        $digits = ltrim($cleaned, '+');
        if (strlen($digits) === 10) {
            $countryCode = ltrim((string) config('services.messagecentral.country_code', '91'), '+');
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
