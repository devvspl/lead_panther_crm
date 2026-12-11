<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>MSG91 OTP Widget Test — Lead Panther CRM</title>
    <x-ui.vite-assets />
</head>
<body class="bg-canvas text-ink font-sans antialiased flex flex-col min-h-screen">
    <x-public.header />

    <main class="flex-1 py-12">
        <div class="max-w-xl mx-auto px-6">
            <div class="bg-surface rounded-2xl border border-border shadow-2xs p-6 sm:p-8 space-y-6">
                <div class="space-y-1">
                    <h1 class="text-xl font-bold text-ink">MSG91 OTP Widget — Public Test Page</h1>
                    <p class="text-xs text-muted">Tests the MSG91 Web SDK (Default UI) and server-side <code>verifyAccessToken</code> verification.</p>
                </div>

                @if(empty($tokenAuth))
                    <div class="rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                        <strong>MSG91_TOKEN_AUTH</strong> is not set in <code>.env</code> yet. Create or copy a token in <strong>MSG91 &rsaquo; OTP &rsaquo; Tokens</strong> and set <code>MSG91_TOKEN_AUTH</code> + <code>MSG91_AUTHKEY</code>.
                    </div>
                @endif

                <div id="otp-status-box" class="hidden rounded-lg px-3.5 py-2.5 text-xs font-medium"></div>

                <div class="space-y-3">
                    <button type="button" id="open-msg91-btn" disabled
                        class="w-full py-2.5 px-4 rounded-lg bg-ink hover:bg-black text-white text-sm font-semibold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                        Loading MSG91 OTP Widget...
                    </button>

                    <button type="button" id="resend-msg91-btn"
                        class="hidden w-full py-2 px-4 rounded-lg border border-border bg-surface hover:bg-canvas text-ink text-xs font-semibold transition cursor-pointer">
                        Resend / Retry OTP
                    </button>
                </div>
            </div>
        </div>
    </main>

    <x-public.footer />

    <script>
        (function () {
            const widgetId = @js($widgetId);
            const tokenAuth = @js($tokenAuth);
            const verifyUrl = @js(route('msg91-otp-test.verify'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            const openBtn = document.getElementById('open-msg91-btn');
            const resendBtn = document.getElementById('resend-msg91-btn');
            const statusBox = document.getElementById('otp-status-box');

            let widgetInitialized = false;

            function setStatus(type, message) {
                statusBox.classList.remove('hidden', 'bg-emerald-50', 'text-emerald-800', 'border-emerald-200', 'bg-red-50', 'text-red-700', 'border-red-200', 'bg-blue-50', 'text-blue-800', 'border-blue-200', 'border');
                statusBox.classList.add('border');
                if (type === 'success') {
                    statusBox.classList.add('bg-emerald-50', 'text-emerald-800', 'border-emerald-200');
                } else if (type === 'error') {
                    statusBox.classList.add('bg-red-50', 'text-red-700', 'border-red-200');
                } else {
                    statusBox.classList.add('bg-blue-50', 'text-blue-800', 'border-blue-200');
                }
                statusBox.textContent = message;
            }

            async function verifyOnServer(accessToken) {
                setStatus('info', 'Verifying OTP token with server...');
                openBtn.disabled = true;

                try {
                    const res = await fetch(verifyUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({ access_token: accessToken })
                    });

                    const json = await res.json();
                    if (res.ok && json.ok) {
                        setStatus('success', json.message || 'OTP verified successfully.');
                        resendBtn.classList.add('hidden');
                    } else {
                        setStatus('error', json.message || 'OTP verification failed or expired.');
                        resendBtn.classList.remove('hidden');
                    }
                } catch (err) {
                    setStatus('error', 'Network error while verifying OTP with server.');
                    resendBtn.classList.remove('hidden');
                } finally {
                    openBtn.disabled = false;
                }
            }

            function initWidgetOnce() {
                if (widgetInitialized || typeof window.initSendOTP !== 'function') return;
                if (!tokenAuth) {
                    openBtn.textContent = 'Set MSG91_TOKEN_AUTH in .env to Test';
                    return;
                }

                widgetInitialized = true;
                const configuration = {
                    widgetId: widgetId,
                    tokenAuth: tokenAuth,
                    exposeMethods: false,
                    success: function (data) {
                        const token = typeof data === 'string' ? data : (data?.message || data?.accessToken || '');
                        if (!token) {
                            setStatus('error', 'No access token returned by MSG91 widget.');
                            resendBtn.classList.remove('hidden');
                            return;
                        }
                        verifyOnServer(token);
                    },
                    failure: function (error) {
                        const msg = error?.message || 'OTP verification cancelled, failed, or expired.';
                        setStatus('error', msg);
                        resendBtn.classList.remove('hidden');
                    }
                };

                openBtn.disabled = false;
                openBtn.textContent = 'Verify with MSG91 OTP';

                const trigger = () => {
                    setStatus('info', 'Opening MSG91 OTP widget...');
                    window.initSendOTP(configuration);
                };

                openBtn.addEventListener('click', trigger);
                resendBtn.addEventListener('click', trigger);
            }

            function loadScriptWithFallback() {
                const primary = 'https://verify.msg91.com/otp-provider.js';
                const fallback = 'https://verify.phone91.com/otp-provider.js';

                const s1 = document.createElement('script');
                s1.src = primary;
                s1.async = true;
                s1.onload = initWidgetOnce;
                s1.onerror = function () {
                    const s2 = document.createElement('script');
                    s2.src = fallback;
                    s2.async = true;
                    s2.onload = initWidgetOnce;
                    s2.onerror = function () {
                        openBtn.textContent = 'Failed to load MSG91 OTP script';
                        setStatus('error', 'Could not load MSG91 OTP provider script.');
                    };
                    document.head.appendChild(s2);
                };
                document.head.appendChild(s1);
            }

            loadScriptWithFallback();
        })();
    </script>
</body>
</html>
