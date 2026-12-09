@php
    $landingPrefix = request()->routeIs('landing') ? '' : route('landing');
@endphp

<footer class="bg-surface border-t border-border py-16 text-xs text-muted mt-auto">
    <div class="max-w-7xl mx-auto px-6 grid grid-cols-2 md:grid-cols-5 gap-8 mb-12">
        <!-- Brand Column -->
        <div class="col-span-2 space-y-4">
            <div class="flex items-center space-x-3">
                <div class="h-8 w-8 rounded-xl bg-ink text-white flex items-center justify-center font-bold text-sm">
                    LP
                </div>
                <span class="text-base font-bold text-ink">LEAD PANTHER</span>
            </div>
            <p class="text-xs text-muted max-w-sm leading-relaxed">
                Lead Panther CRM is an enterprise-grade tenant-isolated lead management platform for real estate
                developers and channel partner networks.
            </p>
        </div>

        <!-- Col 1: Product -->
        <div class="space-y-3">
            <div class="font-bold text-ink uppercase tracking-wider text-[11px]">Product</div>
            <ul class="space-y-2">
                <li><a href="{{ $landingPrefix }}#features" class="hover:text-ink transition">Multi-Source Ingestion</a></li>
                <li><a href="{{ $landingPrefix }}#features" class="hover:text-ink transition">Credit Wallet</a></li>
                <li><a href="{{ $landingPrefix }}#features" class="hover:text-ink transition">SLA Timers</a></li>
                <li><a href="{{ $landingPrefix }}#features" class="hover:text-ink transition">Replacement Engine</a></li>
            </ul>
        </div>

        <!-- Col 2: Company -->
        <div class="space-y-3">
            <div class="font-bold text-ink uppercase tracking-wider text-[11px]">Company</div>
            <ul class="space-y-2">
                <li><a href="{{ $landingPrefix }}#features" class="hover:text-ink transition">About Us</a></li>
                <li><a href="{{ $landingPrefix }}#contact" class="hover:text-ink transition">Contact</a></li>
            </ul>
        </div>

        <!-- Col 3: Resources & Legal -->
        <div class="space-y-3">
            <div class="font-bold text-ink uppercase tracking-wider text-[11px]">Resources &amp; Legal</div>
            <ul class="space-y-2">
                <li><a href="{{ route('docs') }}" class="hover:text-ink transition font-semibold text-primary">Developer &amp; User Docs</a></li>
                <li><a href="{{ route('terms-and-conditions') }}" class="hover:text-ink transition">Terms &amp; Conditions</a></li>
                <li><a href="{{ route('privacy-policy') }}" class="hover:text-ink transition">Privacy Policy</a></li>
                <li><a href="{{ route('refund-and-cancellation-policy') }}" class="hover:text-ink transition">Refund &amp; Cancellation Policy</a></li>
            </ul>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-6 border-t border-border pt-8 flex flex-col md:flex-row justify-between items-center gap-4">
        <div>&copy; {{ date('Y') }} Lead Panther CRM. All rights reserved.</div>
        <div class="flex space-x-6 text-muted">
            <a href="{{ route('terms-and-conditions') }}" class="hover:text-ink transition">Terms</a>
            <a href="{{ route('privacy-policy') }}" class="hover:text-ink transition">Privacy</a>
            <a href="{{ route('refund-and-cancellation-policy') }}" class="hover:text-ink transition">Refunds</a>
        </div>
    </div>
</footer>
