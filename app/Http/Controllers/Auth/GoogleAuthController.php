<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));
        $redirectUri = trim((string) config('services.google.redirect', ''));

        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            Log::warning('Google OAuth redirect aborted: missing configuration', [
                'has_client_id' => $clientId !== '',
                'has_client_secret' => $clientSecret !== '',
                'has_redirect' => $redirectUri !== '',
            ]);
            return redirect()->route('login')->with('error', 'Google login is not configured yet. Please use WhatsApp OTP or password login.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . $query);
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->route('login')->with('error', 'Google sign-in was cancelled or denied.');
        }

        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedState === '' || ! hash_equals($expectedState, $state) || $code === '') {
            Log::warning('Google OAuth callback invalid state or missing code', [
                'has_expected_state' => $expectedState !== '',
                'has_state' => $state !== '',
                'has_code' => $code !== '',
            ]);
            return redirect()->route('login')->with('error', 'Invalid Google authentication state. Please try again.');
        }

        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));
        $redirectUri = trim((string) config('services.google.redirect', ''));

        try {
            $tokenResponse = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

            if (! $tokenResponse->successful() || empty($tokenResponse->json('access_token'))) {
                Log::warning('Google OAuth token exchange failed', ['status' => $tokenResponse->status()]);
                return redirect()->route('login')->with('error', 'Unable to complete Google sign-in. Please try again.');
            }

            $userInfoResponse = Http::withToken((string) $tokenResponse->json('access_token'))
                ->timeout(15)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');

            if (! $userInfoResponse->successful()) {
                Log::warning('Google OAuth userinfo failed', ['status' => $userInfoResponse->status()]);
                return redirect()->route('login')->with('error', 'Unable to fetch Google profile. Please try again.');
            }
        } catch (\Throwable $e) {
            Log::error('Google OAuth error', ['error' => $e->getMessage()]);
            return redirect()->route('login')->with('error', 'Google sign-in timed out. Please try again.');
        }

        $profile = $userInfoResponse->json() ?? [];
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $emailVerified = (bool) ($profile['email_verified'] ?? false);
        $googleId = trim((string) ($profile['sub'] ?? '')) ?: null;
        $avatar = trim((string) ($profile['picture'] ?? '')) ?: null;

        if ($email === '' || ! $emailVerified) {
            Log::warning('Google OAuth rejected: missing or unverified email', [
                'has_email' => $email !== '',
                'email_verified' => $emailVerified,
            ]);
            return redirect()->route('login')->with('error', 'Your Google account must have a verified email address.');
        }

        try {
            // Duplicate check by google_id or email before login/registration
            $user = User::with('organization')
                ->where(function ($query) use ($email, $googleId) {
                    $query->where('email', $email);
                    if ($googleId) {
                        $query->orWhere('google_id', $googleId);
                    }
                })
                ->first();

            if ($user) {
                if ($user->status !== 'active') {
                    Log::warning('Google OAuth login blocked: inactive user', ['user_id' => $user->id, 'status' => $user->status]);
                    return redirect()->route('login')->with('error', 'Your account is inactive or suspended. Contact your administrator.');
                }
                if ($user->organization && $user->organization->status !== 'active') {
                    Log::warning('Google OAuth login blocked: inactive organization', ['user_id' => $user->id, 'org_status' => $user->organization->status]);
                    return redirect()->route('login')->with('error', 'Your organization is inactive or pending approval.');
                }
                if (! $user->roles()->exists()) {
                    Log::warning('Google OAuth login blocked: user has no role', ['user_id' => $user->id]);
                    return redirect()->route('login')->with('error', 'Your account does not have an assigned role. Please contact your administrator.');
                }

                $user->forceFill([
                    'google_id' => $user->google_id ?: $googleId,
                    'avatar' => $avatar ?: $user->avatar,
                    'email_verified_at' => $user->email_verified_at ?: now(),
                    'last_login_at' => now(),
                    'last_login_ip' => $request->ip(),
                ])->save();

                Log::info('Google OAuth user logged in', ['user_id' => $user->id]);
            } else {
                $user = DB::transaction(function () use ($profile, $email, $googleId, $avatar, $request) {
                    $created = User::create([
                        'name' => trim((string) ($profile['name'] ?? '')) ?: explode('@', $email)[0],
                        'email' => $email,
                        'google_id' => $googleId,
                        'avatar' => $avatar,
                        'password' => Hash::make(Str::random(32)),
                        'email_verified_at' => now(),
                        'status' => 'active',
                        'last_login_at' => now(),
                        'last_login_ip' => $request->ip(),
                    ]);

                    $builderRole = Role::firstOrCreate([
                        'name' => 'Builder/Developer',
                        'guard_name' => 'web',
                    ]);

                    $created->syncRoles([$builderRole->name]);

                    return $created;
                });

                event(new Registered($user));
                Log::info('Google OAuth user registered', ['user_id' => $user->id]);
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->intended($this->resolveDashboardRedirect($user));
        } catch (\Throwable $e) {
            Log::error('Google OAuth user login/register exception', ['error' => $e->getMessage()]);
            return redirect()->route('login')->with('error', 'Unable to complete Google sign-in. Please try again.');
        }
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
