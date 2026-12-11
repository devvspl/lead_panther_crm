<?php

use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')]
    class extends Component {
    public LoginForm $form;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->form->authenticate();

        Session::regenerate();

        $user = auth()->user();

        // Check if Clients is inactive (Pending Approval)
        if (isset($user->organization) && !$user->organization->is_active) {
            $this->redirect(route('auth.pending-approval'), navigate: true);
            return;
        }

        // Role-based Spatie permission redirect logic
        $targetRoute = match (true) {
            $user->hasRole('Super Admin') => route('admin.dashboard', absolute: false),
            $user->hasRole('Builder/Developer') || $user->hasRole('Builder') => route('builder.dashboard', absolute: false),
            $user->hasRole('Team Leader') => route('team-leader.dashboard', absolute: false),
            $user->hasRole('Broker') => route('broker.dashboard', absolute: false),
            $user->hasRole('Channel Partner') => route('partner.dashboard', absolute: false),
            $user->hasRole('Executive') || $user->hasRole('Sales Executive') => route('sales.dashboard', absolute: false),
            $user->hasRole('Client') => route('client.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };

        $this->redirectIntended(default: $targetRoute, navigate: true);
    }
}; ?>

<div class="w-full max-w-[420px] space-y-3.5"
    x-data="{
        authMode: 'otp',
        otpMobile: '',
        otpCode: '',
        otpSent: false,
        otpRemember: false,
        loading: false,
        cooldown: 0,
        timer: null,
        otpError: '',
        otpSuccess: '',
        startCooldown(sec) {
            if (this.timer) clearInterval(this.timer);
            this.cooldown = sec || 60;
            this.timer = setInterval(() => {
                if (this.cooldown > 0) this.cooldown--;
                else { clearInterval(this.timer); this.timer = null; }
            }, 1000);
        },
        async sendOtp() {
            this.otpError = '';
            this.otpSuccess = '';
            if (!this.otpMobile.trim()) {
                this.otpError = 'Please enter your registered mobile number with country code.';
                return;
            }
            this.loading = true;
            try {
                const res = await fetch('{{ route('auth.whatsapp-otp.send') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ mobile: this.otpMobile, purpose: 'login' })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.otpError = data.message || 'Unable to send WhatsApp OTP.';
                    if (data.retry_after) this.startCooldown(data.retry_after);
                } else {
                    this.otpSent = true;
                    this.otpSuccess = data.message || 'OTP sent to WhatsApp.';
                    this.startCooldown(data.cooldown || 60);
                }
            } catch (e) {
                this.otpError = 'Network error. Please try again.';
            } finally {
                this.loading = false;
            }
        },
        async verifyOtp() {
            this.otpError = '';
            this.otpSuccess = '';
            if (!/^\d{6}$/.test(this.otpCode.trim())) {
                this.otpError = 'Please enter the 6-digit OTP.';
                return;
            }
            this.loading = true;
            try {
                const res = await fetch('{{ route('auth.whatsapp-otp.verify-login') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ mobile: this.otpMobile, otp: this.otpCode.trim(), remember: this.otpRemember })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.otpError = data.message || 'Invalid or expired OTP.';
                } else {
                    window.location.href = data.redirect || '{{ route('dashboard', absolute: false) }}';
                }
            } catch (e) {
                this.otpError = 'Network error. Please try again.';
            } finally {
                this.loading = false;
            }
        }
    }">
    <!-- Main Login Card -->
    <div class="bg-surface rounded-card border border-border p-5 sm:p-6 shadow-sm">
        <!-- Logo & Header -->
        <div class="text-center space-y-1 mb-4">
            <div
                class="inline-flex h-10 w-10 rounded-xl bg-ink text-white items-center justify-center font-bold text-lg shadow-sm mb-1">
                LP
            </div>
            <h1 class="text-xl font-bold text-ink tracking-tight">Welcome back</h1>
            <p class="text-xs font-medium text-muted">Log in to your Lead Panther account</p>
        </div>

        <!-- Auth Mode Toggle -->
        <div class="grid grid-cols-2 gap-1 p-1 rounded-lg bg-canvas border border-border mb-4 text-xs font-semibold">
            <button type="button" @click="authMode = 'otp'"
                :class="authMode === 'otp' ? 'bg-surface text-ink shadow-2xs border border-border' : 'text-muted hover:text-ink'"
                class="py-1.5 rounded-md transition cursor-pointer">
                WhatsApp OTP
            </button>
            <button type="button" @click="authMode = 'password'"
                :class="authMode === 'password' ? 'bg-surface text-ink shadow-2xs border border-border' : 'text-muted hover:text-ink'"
                class="py-1.5 rounded-md transition cursor-pointer">
                Password
            </button>
        </div>

        <!-- Session Status Notification -->
        <x-auth-session-status class="mb-3" :status="session('status')" />

        @if (session('error'))
            <div class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                {{ session('error') }}
            </div>
        @endif

        <form x-show="authMode === 'password'" x-cloak wire:submit="login" class="space-y-3.5">
            <!-- Email / Mobile Number / User Code Field -->
            <div>
                <label for="email" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">Username</label>
                <input wire:model="form.email" id="email" type="text" name="email" required autofocus
                    autocomplete="username" placeholder="name@company.com, +91..., or LP-000001"
                    class="w-full px-3 py-2 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                <x-input-error :messages="$errors->get('form.email')" class="mt-1 text-xs text-danger" />
            </div>

            <!-- Password Field -->
            <div x-data="{ showPassword: false }">
                <div class="flex items-center justify-between mb-1.5">
                    <label for="password"
                        class="block text-xs font-semibold text-ink uppercase tracking-wider">Password</label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" wire:navigate
                            class="text-xs font-medium text-muted hover:text-ink transition">
                            Forgot password?
                        </a>
                    @endif
                </div>
                <div class="relative">
                    <input wire:model="form.password" id="password" :type="showPassword ? 'text' : 'password'"
                        name="password" required autocomplete="current-password" placeholder="••••••••"
                        class="w-full px-3 py-2 pr-10 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                    <button type="button" @click="showPassword = !showPassword"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-muted hover:text-ink transition cursor-pointer focus:outline-none"
                        tabindex="-1" title="Toggle password visibility" aria-label="Toggle password visibility">
                        <svg x-show="!showPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg x-show="showPassword" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                        </svg>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('form.password')" class="mt-1 text-xs text-danger" />
            </div>

            <!-- Remember Me Checkbox -->
            <div class="flex items-center justify-between pt-0.5">
                <label for="remember" class="inline-flex items-center cursor-pointer">
                    <input wire:model="form.remember" id="remember" type="checkbox"
                        class="h-4 w-4 rounded border-border text-ink focus:ring-ink" name="remember">
                    <span class="ms-2 text-xs font-medium text-muted">Remember this device</span>
                </label>
            </div>

            <!-- Primary Action Button -->
            <button type="submit"
                class="w-full py-2.5 px-4 bg-accent hover:bg-black text-white text-sm font-semibold rounded-lg shadow-sm transition duration-150 ease-in-out mt-2 cursor-pointer">
                Log in
            </button>
        </form>

        <!-- WhatsApp OTP Login Flow -->
        <div x-show="authMode === 'otp'" class="space-y-3.5">
            <div x-show="otpError" x-text="otpError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700"></div>
            <div x-show="otpSuccess" x-text="otpSuccess" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-700"></div>

            <div>
                <label for="otp-mobile" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1.5">WhatsApp Mobile Number</label>
                <input id="otp-mobile" x-model="otpMobile" type="tel" :disabled="otpSent" placeholder="+919876543210"
                    class="w-full px-3 py-2 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition disabled:opacity-60">
            </div>

            <template x-if="!otpSent">
                <button type="button" @click="sendOtp()" :disabled="loading"
                    class="w-full py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg shadow-sm transition cursor-pointer disabled:opacity-50">
                    <span x-show="!loading">Send WhatsApp OTP</span>
                    <span x-show="loading">Sending OTP...</span>
                </button>
            </template>

            <template x-if="otpSent">
                <div class="space-y-3">
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="otp-code" class="block text-xs font-semibold text-ink uppercase tracking-wider">6-Digit OTP</label>
                            <button type="button" @click="otpSent = false; otpCode = ''; otpError = ''; otpSuccess = '';" class="text-xs font-medium text-muted hover:text-ink cursor-pointer">
                                Change number
                            </button>
                        </div>
                        <input id="otp-code" x-model="otpCode" type="text" inputmode="numeric" maxlength="6" placeholder="123456"
                            class="w-full px-3 py-2 bg-surface text-ink text-sm font-mono tracking-widest rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <label class="inline-flex items-center cursor-pointer">
                            <input x-model="otpRemember" type="checkbox" class="h-4 w-4 rounded border-border text-ink focus:ring-ink">
                            <span class="ms-2 font-medium text-muted">Remember this device</span>
                        </label>
                        <button type="button" @click="sendOtp()" :disabled="loading || cooldown > 0" class="font-semibold text-ink hover:underline disabled:opacity-40 cursor-pointer">
                            <span x-show="cooldown > 0" x-text="'Resend in ' + cooldown + 's'"></span>
                            <span x-show="cooldown === 0">Resend OTP</span>
                        </button>
                    </div>

                    <button type="button" @click="verifyOtp()" :disabled="loading"
                        class="w-full py-2.5 px-4 bg-accent hover:bg-black text-white text-sm font-semibold rounded-lg shadow-sm transition cursor-pointer disabled:opacity-50">
                        <span x-show="!loading">Verify &amp; Log in</span>
                        <span x-show="loading">Verifying...</span>
                    </button>
                </div>
            </template>
        </div>

        <div class="relative my-5">
            <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-border"></div></div>
            <div class="relative flex justify-center text-xs"><span class="bg-surface px-2.5 text-muted">or</span></div>
        </div>

        <a href="{{ route('auth.google.redirect') }}"
            class="w-full py-2.5 px-4 bg-white hover:bg-canvas text-ink text-sm font-semibold rounded-lg border border-border shadow-sm transition flex items-center justify-center gap-2.5">
            <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"/>
                <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"/>
                <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"/>
            </svg>
            <span>Continue with Google</span>
        </a>

        @if(config('services.msg91.token_auth'))
            <button type="button" id="msg91-login-btn"
                onclick="window.openMsg91LoginWidget && window.openMsg91LoginWidget()"
                class="w-full mt-2.5 py-2.5 px-4 bg-surface hover:bg-canvas text-ink text-sm font-semibold rounded-lg border border-border shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                <span>Login with Mobile OTP (MSG91)</span>
            </button>
            <div id="msg91-login-status" class="hidden mt-2 rounded-lg px-3 py-2 text-xs font-medium"></div>
            <script>
                (function () {
                    const widgetId = @js(config('services.msg91.widget_id'));
                    const tokenAuth = @js(config('services.msg91.token_auth'));
                    const verifyUrl = @js(route('auth.msg91-otp.verify-login'));
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

                    function setMsg91Status(type, msg) {
                        const box = document.getElementById('msg91-login-status');
                        if (!box) return;
                        box.className = 'mt-2 rounded-lg px-3 py-2 text-xs font-medium border ' + (type === 'error'
                            ? 'bg-red-50 text-red-700 border-red-200'
                            : 'bg-blue-50 text-blue-800 border-blue-200');
                        box.textContent = msg;
                    }

                    function loadMsg91(cb) {
                        if (typeof window.initSendOTP === 'function') return cb();
                        const s = document.createElement('script');
                        s.src = 'https://verify.msg91.com/otp-provider.js';
                        s.async = true;
                        s.onload = cb;
                        s.onerror = function () {
                            const s2 = document.createElement('script');
                            s2.src = 'https://verify.phone91.com/otp-provider.js';
                            s2.async = true;
                            s2.onload = cb;
                            document.head.appendChild(s2);
                        };
                        document.head.appendChild(s);
                    }

                    window.openMsg91LoginWidget = function () {
                        loadMsg91(function () {
                            if (typeof window.initSendOTP !== 'function') return;
                            window.initSendOTP({
                                widgetId: widgetId,
                                tokenAuth: tokenAuth,
                                exposeMethods: false,
                                success: async function (data) {
                                    const token = typeof data === 'string' ? data : (data?.message || data?.accessToken || '');
                                    setMsg91Status('info', 'Verifying OTP...');
                                    const res = await fetch(verifyUrl, {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                                        body: JSON.stringify({ access_token: token, remember: true })
                                    });
                                    const json = await res.json();
                                    if (res.ok && json.ok && json.redirect) {
                                        window.location.href = json.redirect;
                                    } else {
                                        setMsg91Status('error', json.message || 'MSG91 login failed.');
                                    }
                                },
                                failure: function (err) {
                                    setMsg91Status('error', err?.message || 'OTP verification cancelled or failed.');
                                }
                            });
                        });
                    };
                })();
            </script>
        @endif
    </div>

    <!-- Below Card Register Link -->
    <div class="text-center">
        <p class="text-xs text-muted">
            Don't have an account?
            <a href="{{ route('register') }}" wire:navigate class="font-semibold text-ink hover:underline transition">
                Create an Account
            </a>
        </p>
    </div>
</div>