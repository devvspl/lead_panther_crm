<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class Msg91OtpTestController extends Controller
{
    public function show(): View
    {
        return view('pages.msg91-otp-test', [
            'widgetId' => (string) config('services.msg91.widget_id', '366c6b6c714e323139393233'),
            'tokenAuth' => (string) config('services.msg91.token_auth', ''),
        ]);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'access_token' => ['required', 'string', 'max:4096'],
        ]);

        $authKey = trim((string) config('services.msg91.authkey', ''));
        if ($authKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'MSG91_AUTHKEY is not configured on the server.',
            ], 503);
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->post('https://control.msg91.com/api/v5/widget/verifyAccessToken', [
                    'authkey' => $authKey,
                    'access-token' => $validated['access_token'],
                ]);
        } catch (ConnectionException $e) {
            Log::warning('MSG91 verifyAccessToken timeout', ['error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'MSG91 verification timed out. Please try again.',
            ], 504);
        } catch (\Throwable $e) {
            Log::error('MSG91 verifyAccessToken error', ['error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'Unable to verify OTP token right now.',
            ], 503);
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

            return response()->json([
                'ok' => false,
                'message' => (string) ($body['message'] ?? 'OTP verification failed or expired. Please request a new OTP.'),
            ], 422);
        }

        $request->session()->put([
            'msg91_otp_verified' => true,
            'msg91_otp_verified_at' => now()->toIso8601String(),
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'OTP verified successfully by MSG91 server.',
            'data' => $body['data'] ?? null,
        ]);
    }
}
