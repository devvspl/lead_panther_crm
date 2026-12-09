@php
    $landingPrefix = request()->routeIs('landing') ? '' : route('landing');
@endphp

<!-- Sticky Top Navigation -->
<header class="sticky top-0 z-50 bg-surface/90 backdrop-blur-md border-b border-border transition-all">
    <div class="max-w-7xl mx-auto px-6 h-16 flex items-center justify-between">
        <!-- Logo Left -->
        <a href="{{ route('landing') }}" class="flex items-center space-x-3">
            <div class="h-9 w-9 rounded-xl bg-ink text-white flex items-center justify-center font-bold text-lg shadow-sm">
                LP
            </div>
            <span class="text-xl font-bold tracking-tight text-ink">LEAD PANTHER</span>
        </a>

        <!-- Nav Links Center -->
        <nav class="hidden md:flex items-center space-x-8 text-sm font-medium text-muted">
            <a href="{{ $landingPrefix }}#features" class="hover:text-ink transition-colors">Features</a>
            <a href="{{ $landingPrefix }}#how-it-works" class="hover:text-ink transition-colors">How it Works</a>
            <a href="{{ $landingPrefix }}#showcase" class="hover:text-ink transition-colors">Showcase</a>
            <a href="{{ $landingPrefix }}#pricing" class="hover:text-ink transition-colors">Pricing</a>
            <a href="{{ route('docs') }}" class="hover:text-ink transition-colors text-primary font-semibold">Documentation</a>
            <a href="{{ $landingPrefix }}#contact" class="hover:text-ink transition-colors">Contact</a>
        </nav>

        <!-- Buttons Right -->
        <div class="flex items-center space-x-2 sm:space-x-4">
            <button type="button" onclick="window.triggerLeadPantherInstall && window.triggerLeadPantherInstall()" data-pwa-install-button
                class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-border text-xs font-semibold text-ink hover:bg-canvas transition cursor-pointer">
                <svg data-pwa-icon-install class="w-3.5 h-3.5 text-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2zM12 9v4m0 0l-2-2m2 2l2-2" />
                </svg>
                <svg data-pwa-icon-installed class="w-3.5 h-3.5 text-emerald-600 shrink-0 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span data-pwa-install-label>Install App</span>
            </button>
            <a href="{{ route('login') }}"
                class="text-sm font-medium text-ink hover:text-muted transition-colors px-3 py-2">
                Log in
            </a>
            <a href="{{ route('register') }}"
                class="px-4 py-2 rounded-lg bg-ink text-white text-sm font-semibold hover:bg-black transition shadow-sm">
                Get Started
            </a>
        </div>
    </div>
</header>
