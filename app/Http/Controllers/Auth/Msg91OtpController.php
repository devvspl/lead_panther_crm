<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Msg91OtpController extends Controller
{
    public function sendLoginOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mobile' => ['required', 'string', 'min:8', 'max:20'],
        ]);

        $parsed = $this->parseMobile($validated['mobile']);
        if (! $parsed) {
            return response()->json([
                'ok' => false,
                'message' => 'Enter a valid mobile number with country code (e.g. +919876543210).',
            ], 422);
        }

        $cooldownKey = 'msg91_otp_cooldown:' . sha1($parsed['e164']);
        $cooldownUntil = Cache::get($cooldownKey);
        if ($cooldownUntil && $cooldownUntil > now()->timestamp) {
            $remaining = (int) ($cooldownUntil - now()->timestamp);
            return response()->json([
                'ok' => false,
                'retry_after' => $remaining,
                'message' => "Please wait {$remaining} seconds before requesting another OTP.",
            ], 429);
        }

        $user = $this->findUserByMobile($parsed);
        if (! $user || $user->status !== 'active' || ($user->organization && $user->organization->status !== 'active')) {
            Cache::put($cooldownKey, now()->addSeconds(60)->timestamp, 60);
            return response()->json([
                'ok' => true,
                'cooldown' => 60,
                'message' => 'If an active account is registered with this mobile number, an OTP has been sent.',
            ]);
        }

        $authKey = trim((string) config('services.msg91.authkey', ''));
        if ($authKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'MSG91_AUTHKEY is not configured on the server.',
            ], 503);
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $msg91Mobile = ltrim($parsed['e164'], '+');

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders(['authkey' => $authKey])
                ->post('https://control.msg91.com/api/v5/otp?' . http_build_query([
                    'mobile' => $msg91Mobile,
                    'otp' => $otp,
                ]));
        } catch (ConnectionException $e) {
            Log::warning('MSG91 send OTP timeout', ['error' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => 'OTP service timed out. Please try again.'], 504);
        } catch (\Throwable $e) {
            Log::error('MSG91 send OTP error', ['error' => $e->getMessage()]);
            return response()->json(['ok' => false, 'message' => 'Unable to send OTP right now.'], 503);
        }

        $body = $response->json() ?? [];
        if (! $response->successful() || strtolower((string) ($body['type'] ?? '')) === 'error') {
            Log::warning('MSG91 send OTP failed', ['status' => $response->status(), 'body' => $body]);
            return response()->json([
                'ok' => false,
                'message' => (string) ($body['message'] ?? 'Unable to send OTP. Please try again.'),
            ], 502);
        }

        $user->forceFill([
            'otp_code' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(5),
            'otp_attempts' => 0,
        ])->save();

        Cache::put($cooldownKey, now()->addSeconds(60)->timestamp, 60);

        return response()->json([
            'ok' => true,
            'cooldown' => 60,
            'message' => 'If an active account is registered with this mobile number, an OTP has been sent.',
        ]);
    }

    public function verifyLoginOtp(Request $request): JsonResponse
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

        $user = $this->findUserByMobile($parsed);
        if (! $user || empty($user->otp_code)) {
            return response()->json(['ok' => false, 'message' => 'Invalid or expired OTP. Please request a new code.'], 422);
        }

        if (! $user->otp_expires_at || $user->otp_expires_at->isPast()) {
            $user->forceFill(['otp_code' => null, 'otp_expires_at' => null, 'otp_attempts' => 0])->save();
            return response()->json(['ok' => false, 'message' => 'OTP has expired. Please request a new code.'], 422);
        }

        if ((int) $user->otp_attempts >= 5) {
            $user->forceFill(['otp_code' => null, 'otp_expires_at' => null, 'otp_attempts' => 0])->save();
            return response()->json(['ok' => false, 'message' => 'Maximum verification attempts exceeded. Please request a new OTP.'], 429);
        }

        if (! Hash::check($validated['otp'], (string) $user->otp_code)) {
            $attempts = (int) $user->otp_attempts + 1;
            $user->forceFill(['otp_attempts' => $attempts])->save();
            if ($attempts >= 5) {
                $user->forceFill(['otp_code' => null, 'otp_expires_at' => null, 'otp_attempts' => 0])->save();
                return response()->json(['ok' => false, 'message' => 'Maximum verification attempts exceeded. Please request a new OTP.'], 429);
            }
            return response()->json(['ok' => false, 'message' => 'Incorrect OTP. Please try again.'], 422);
        }

        if ($user->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your account is inactive or suspended. Contact your administrator.'], 403);
        }
        if ($user->organization && $user->organization->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your organization is inactive or pending approval.'], 403);
        }
        if (! $user->roles()->exists()) {
            return response()->json(['ok' => false, 'message' => 'Your account does not have an assigned role. Please contact your administrator.'], 403);
        }

        $user->forceFill([
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
            'mobile_verified_at' => $user->mobile_verified_at ?: now(),
        ])->save();

        Auth::login($user, (bool) ($validated['remember'] ?? false));
        $request->session()->regenerate();

        return response()->json([
            'ok' => true,
            'redirect' => $this->resolveDashboardRedirect($user),
            'message' => 'Logged in successfully.',
        ]);
    }

    public function verifyLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_token' => ['required', 'string', 'max:4096'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $verification = $this->verifyAccessTokenWithMsg91($validated['access_token']);
        if (! $verification['ok']) {
            return response()->json(['ok' => false, 'message' => $verification['message']], $verification['status']);
        }

        $parsed = $this->parseMobile((string) ($verification['mobile'] ?? ''));
        if (! $parsed) {
            return response()->json([
                'ok' => false,
                'message' => 'Could not determine verified mobile number from MSG91.',
            ], 422);
        }

        $user = $this->findUserByMobile($parsed);
        if (! $user) {
            return response()->json([
                'ok' => false,
                'message' => 'No active account found for this mobile number. Please register first.',
            ], 422);
        }

        if ($user->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your account is inactive or suspended. Contact your administrator.'], 403);
        }

        if ($user->organization && $user->organization->status !== 'active') {
            return response()->json(['ok' => false, 'message' => 'Your organization is inactive or pending approval.'], 403);
        }

        if (! $user->roles()->exists()) {
            return response()->json(['ok' => false, 'message' => 'Your account does not have an assigned role. Please contact your administrator.'], 403);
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

    public function verifyRegister(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_token' => ['required', 'string', 'max:4096'],
        ]);

        $verification = $this->verifyAccessTokenWithMsg91($validated['access_token']);
        if (! $verification['ok']) {
            return response()->json(['ok' => false, 'message' => $verification['message']], $verification['status']);
        }

        $parsed = $this->parseMobile((string) ($verification['mobile'] ?? ''));
        if (! $parsed) {
            return response()->json([
                'ok' => false,
                'message' => 'Could not determine verified mobile number from MSG91.',
            ], 422);
        }

        if ($this->findUserByMobile($parsed)) {
            return response()->json([
                'ok' => false,
                'message' => 'This mobile number is already registered. Please log in instead.',
            ], 422);
        }

        $request->session()->put([
            'whatsapp_verified_mobile' => $parsed['e164'],
            'whatsapp_verified_at' => now()->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'verified' => true,
            'mobile' => $parsed['e164'],
            'message' => 'Mobile number verified successfully.',
        ]);
    }

    protected function verifyAccessTokenWithMsg91(string $accessToken): array
    {
        $authKey = trim((string) config('services.msg91.authkey', ''));
        if ($authKey === '') {
            return ['ok' => false, 'status' => 503, 'message' => 'MSG91_AUTHKEY is not configured on the server.'];
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->post('https://control.msg91.com/api/v5/widget/verifyAccessToken', [
                    'authkey' => $authKey,
                    'access-token' => $accessToken,
                ]);
        } catch (ConnectionException $e) {
            Log::warning('MSG91 verifyAccessToken timeout', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 504, 'message' => 'MSG91 verification timed out. Please try again.'];
        } catch (\Throwable $e) {
            Log::error('MSG91 verifyAccessToken error', ['error' => $e->getMessage()]);
            return ['ok' => false, 'status' => 503, 'message' => 'Unable to verify OTP right now.'];
        }

        $body = $response->json() ?? [];
        $isSuccess = $response->successful() && (
            strtolower((string) ($body['type'] ?? '')) === 'success'
            || (bool) ($body['success'] ?? false) === true
        );

        if (! $isSuccess) {
            Log::warning('MSG91 verifyAccessToken failed', [
                'status' => $response->status(),
                'type' => $body['type'] ?? null,
                'message' => $body['message'] ?? null,
            ]);
            return ['ok' => false, 'status' => 422, 'message' => (string) ($body['message'] ?? 'OTP verification failed or expired.')];
        }

        $mobile = data_get($body, 'data.mobile')
            ?? data_get($body, 'data.identifier')
            ?? data_get($body, 'mobile')
            ?? data_get($body, 'message');

        return ['ok' => true, 'mobile' => is_string($mobile) ? $mobile : ''];
    }

    protected function parseMobile(string $raw): ?array
    {
        $digits = preg_replace('/\D/', '', trim($raw));
        if (! $digits || strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        if (strlen($digits) === 10) {
            $countryCode = '91';
            $subscriber = $digits;
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $countryCode = '91';
            $subscriber = substr($digits, 2);
        } else {
            $countryCode = substr($digits, 0, strlen($digits) - 10);
            $subscriber = substr($digits, -10);
        }

        return [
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
