<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Spatie\Permission\Models\Role;

new #[Layout('layouts.guest')]
    class extends Component {
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Handle an incoming registration request.
     * Public registration is strictly restricted to the Builder/Developer role.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'phone' => ['required', 'string', 'min:8', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($validated['phone']));
        if (!preg_match('/^\+?[0-9]{10,15}$/', $cleaned)) {
            $this->addError('phone', 'Enter a valid mobile number with country code.');
            return;
        }
        $digits = ltrim($cleaned, '+');
        if (strlen($digits) === 10) {
            $e164 = '+' . ltrim((string) config('services.messagecentral.country', '91'), '+') . $digits;
        } else {
            $e164 = '+' . $digits;
        }

        $variants = array_values(array_unique([$e164, ltrim($e164, '+'), substr($digits, -10)]));
        if (User::whereIn('phone', $variants)->exists()) {
            $this->addError('phone', 'This mobile number is already registered.');
            return;
        }

        if (session('whatsapp_verified_mobile') !== $e164) {
            $this->addError('phone', 'Please verify your mobile number with OTP before registering.');
            return;
        }

        $verifiedAt = session('whatsapp_verified_at') ? \Carbon\Carbon::parse(session('whatsapp_verified_at')) : now();

        $user = DB::transaction(function () use ($validated, $e164, $verifiedAt) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $e164,
                'mobile_verified_at' => $verifiedAt,
                'password' => Hash::make($validated['password']),
            ]);

            $builderRole = Role::firstOrCreate([
                'name' => 'Builder/Developer',
                'guard_name' => 'web',
            ]);

            $user->syncRoles([$builderRole->name]);

            return $user;
        });

        session()->forget(['whatsapp_verified_mobile', 'whatsapp_verified_at']);

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div class="w-full max-w-[440px] space-y-3.5">
    <div class="bg-surface rounded-card border border-border p-5 sm:p-6 shadow-sm">
        <div class="text-center space-y-1 mb-4">
            <div
                class="inline-flex h-10 w-10 rounded-xl bg-ink text-white items-center justify-center font-bold text-lg shadow-sm mb-1">
                LP
            </div>
            <h1 class="text-xl font-bold text-ink tracking-tight">Create an account</h1>
            <p class="text-xs text-muted">Register your Builder / Developer account with Lead Panther</p>
        </div>

        @if (session('error'))
            <div class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                {{ session('error') }}
            </div>
        @endif

        <form wire:submit="register" class="space-y-3">
            <div>
                <label for="name" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1">Full
                    Name</label>
                <input wire:model="name" id="name" type="text" name="name" required autofocus placeholder="John Doe"
                    class="w-full px-3 py-2 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                <x-input-error :messages="$errors->get('name')" class="mt-1 text-xs text-danger" />
            </div>

            <div>
                <label for="email" class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1">Email
                    Address</label>
                <input wire:model="email" id="email" type="email" name="email" required placeholder="name@company.com"
                    class="w-full px-3 py-2 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                <x-input-error :messages="$errors->get('email')" class="mt-1 text-xs text-danger" />
            </div>

            <div x-data="{
                otpSent: false,
                otpVerified: false,
                otpCode: '',
                loading: false,
                cooldown: 0,
                timer: null,
                msg: '',
                err: '',
                startCooldown(sec) {
                    if (this.timer) clearInterval(this.timer);
                    this.cooldown = sec || 60;
                    this.timer = setInterval(() => {
                        if (this.cooldown > 0) this.cooldown--;
                        else { clearInterval(this.timer); this.timer = null; }
                    }, 1000);
                },
                async sendOtp() {
                    this.err = ''; this.msg = '';
                    const mobile = $wire.phone || '';
                    if (!mobile.trim()) { this.err = 'Enter mobile number with country code.'; return; }
                    this.loading = true;
                    try {
                        const res = await fetch('{{ url('/auth/whatsapp-otp/send') }}', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ mobile, purpose: 'register' })
                        });
                        const data = await res.json();
                        if (!res.ok) { this.err = data.message || 'Failed to send OTP.'; if (data.retry_after) this.startCooldown(data.retry_after); }
                        else { this.otpSent = true; this.msg = data.message || 'OTP sent to WhatsApp.'; this.startCooldown(data.cooldown || 60); }
                    } catch (e) { this.err = 'Network error.'; }
                    finally { this.loading = false; }
                },
                async verifyOtp() {
                    this.err = ''; this.msg = '';
                    const mobile = $wire.phone || '';
                    if (!/^\d{6}$/.test(this.otpCode.trim())) { this.err = 'Enter 6-digit OTP.'; return; }
                    this.loading = true;
                    try {
                        const res = await fetch('{{ url('/auth/whatsapp-otp/verify-register') }}', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ mobile, otp: this.otpCode.trim() })
                        });
                        const data = await res.json();
                        if (!res.ok) { this.err = data.message || 'Invalid or expired OTP.'; }
                        else { this.otpVerified = true; this.otpSent = false; this.msg = data.message || 'Verified.'; }
                    } catch (e) { this.err = 'Network error.'; }
                    finally { this.loading = false; }
                }
            }">
                <div class="flex items-center justify-between mb-1">
                    <label for="phone"
                        class="block text-xs font-semibold text-ink uppercase tracking-wider">Mobile</label>
                    <span x-show="otpVerified" x-cloak
                        class="text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-full">Verified</span>
                </div>
                <div class="flex gap-2">
                    <input wire:model="phone" id="phone" type="tel" name="phone" required :readonly="otpVerified"
                        placeholder="+919876543210"
                        class="flex-1 px-3 py-2 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                    <button type="button" x-show="!otpVerified" @click="sendOtp()" :disabled="loading || cooldown > 0"
                        class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg transition shrink-0 cursor-pointer disabled:opacity-50">
                        <span x-show="cooldown > 0" x-text="cooldown + 's'"></span>
                        <span x-show="cooldown === 0" x-text="otpSent ? 'Resend' : 'Send OTP'"></span>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('phone')" class="mt-1 text-xs text-danger" />
                <p x-show="err" x-text="err" class="mt-1 text-xs text-red-600"></p>
                <p x-show="msg" x-text="msg" class="mt-1 text-xs text-emerald-700"></p>

                <div x-show="otpSent && !otpVerified" x-cloak class="mt-2 flex gap-2">
                    <input x-model="otpCode" type="text" inputmode="numeric" maxlength="6"
                        placeholder="Enter 6-digit OTP"
                        class="flex-1 px-3 py-2 bg-surface text-ink text-sm font-mono tracking-widest rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink">
                    <button type="button" @click="verifyOtp()" :disabled="loading"
                        class="px-3.5 py-2 bg-ink text-white text-xs font-semibold rounded-lg hover:bg-black transition cursor-pointer disabled:opacity-50">
                        Verify
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div x-data="{ showPassword: false }">
                    <label for="password"
                        class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1">Password</label>
                    <div class="relative">
                        <input wire:model="password" id="password" :type="showPassword ? 'text' : 'password'"
                            name="password" required autocomplete="new-password" placeholder="••••••••"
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
                    <x-input-error :messages="$errors->get('password')" class="mt-1 text-xs text-danger" />
                </div>

                <div x-data="{ showConfirmPassword: false }">
                    <label for="password_confirmation"
                        class="block text-xs font-semibold text-ink uppercase tracking-wider mb-1">Confirm
                        Password</label>
                    <div class="relative">
                        <input wire:model="password_confirmation" id="password_confirmation"
                            :type="showConfirmPassword ? 'text' : 'password'" name="password_confirmation" required
                            autocomplete="new-password" placeholder="••••••••"
                            class="w-full px-3 py-2 pr-10 bg-surface text-ink text-sm rounded-lg border border-border focus:ring-2 focus:ring-ink focus:border-ink placeholder:text-muted transition">
                        <button type="button" @click="showConfirmPassword = !showConfirmPassword"
                            class="absolute inset-y-0 right-0 flex items-center pr-3 text-muted hover:text-ink transition cursor-pointer focus:outline-none"
                            tabindex="-1" title="Toggle confirm password visibility"
                            aria-label="Toggle confirm password visibility">
                            <svg x-show="!showConfirmPassword" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <svg x-show="showConfirmPassword" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                            </svg>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-1 text-xs text-danger" />
                </div>
            </div>

            <button type="submit"
                class="w-full py-2.5 px-4 bg-accent hover:bg-black text-white text-sm font-semibold rounded-lg shadow-sm transition duration-150 ease-in-out mt-2 cursor-pointer">
                Register
            </button>
        </form>

        <div class="relative my-5">
            <div class="absolute inset-0 flex items-center">
                <div class="w-full border-t border-border"></div>
            </div>
            <div class="relative flex justify-center text-xs"><span class="bg-surface px-2.5 text-muted">or</span></div>
        </div>

        <a href="{{ route('auth.google.redirect') }}"
            class="w-full py-2.5 px-4 bg-white hover:bg-canvas text-ink text-sm font-semibold rounded-lg border border-border shadow-sm transition flex items-center justify-center gap-2.5">
            <svg class="w-4 h-4" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4"
                    d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                <path fill="#34A853"
                    d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                <path fill="#FBBC05"
                    d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                <path fill="#EA4335"
                    d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
            </svg>
            <span>Continue with Google</span>
        </a>

        @if(config('services.msg91.token_auth'))
            <button type="button" id="msg91-register-btn"
                onclick="window.openMsg91RegisterWidget && window.openMsg91RegisterWidget()"
                class="w-full mt-2.5 py-2.5 px-4 bg-surface hover:bg-canvas text-ink text-sm font-semibold rounded-lg border border-border shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                <span>Verify Mobile via MSG91 OTP</span>
            </button>
            <div id="msg91-register-status" class="hidden mt-2 rounded-lg px-3 py-2 text-xs font-medium"></div>
            <script>
                (function () {
                    const widgetId = @js(config('services.msg91.widget_id'));
                    const tokenAuth = @js(config('services.msg91.token_auth'));
                    const verifyUrl = @js(route('auth.msg91-otp.verify-register'));
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

                    function setMsg91RegStatus(type, msg) {
                        const box = document.getElementById('msg91-register-status');
                        if (!box) return;
                        box.className = 'mt-2 rounded-lg px-3 py-2 text-xs font-medium border ' + (type === 'error'
                            ? 'bg-red-50 text-red-700 border-red-200'
                            : 'bg-emerald-50 text-emerald-800 border-emerald-200');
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

                    window.openMsg91RegisterWidget = function () {
                        loadMsg91(function () {
                            if (typeof window.initSendOTP !== 'function') return;
                            window.initSendOTP({
                                widgetId: widgetId,
                                tokenAuth: tokenAuth,
                                exposeMethods: false,
                                success: async function (data) {
                                    const token = typeof data === 'string' ? data : (data?.message || data?.accessToken || '');
                                    const res = await fetch(verifyUrl, {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                                        body: JSON.stringify({ access_token: token })
                                    });
                                    const json = await res.json();
                                    if (res.ok && json.ok && json.mobile) {
                                        @this.set('phone', json.mobile);
                                        setMsg91RegStatus('success', 'Verified: ' + json.mobile + '. Complete the form and click Register.');
                                    } else {
                                        setMsg91RegStatus('error', json.message || 'MSG91 verification failed.');
                                    }
                                },
                                failure: function (err) {
                                    setMsg91RegStatus('error', err?.message || 'OTP verification cancelled or failed.');
                                }
                            });
                        });
                    };
                })();
            </script>
        @endif
    </div>

    <!-- Below Card Login Link -->
    <div class="text-center">
        <p class="text-xs text-muted">
            Already registered?
            <a href="{{ route('login') }}" wire:navigate class="font-semibold text-ink hover:underline transition">
                Log in
            </a>
        </p>
    </div>
</div>