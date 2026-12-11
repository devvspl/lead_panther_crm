<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Msg91OtpController extends Controller
{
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
