<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->seo_title ?: ($page->title . ' — Lead Panther') }}</title>
    @if($page->seo_description)
        <meta name="description" content="{{ $page->seo_description }}">
    @endif
    @if($page->seo_keywords)
        <meta name="keywords" content="{{ $page->seo_keywords }}">
    @endif
    <link rel="canonical" href="{{ $page->canonical_url ?: url('/' . $page->slug) }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />
    @if(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @else
        <script src="https://cdn.tailwindcss.com"></script>
    @endif
</head>
<body class="bg-canvas text-ink antialiased selection:bg-accent selection:text-white flex flex-col min-h-screen">

    @if(!empty($isPreview))
        <div class="bg-amber-500 text-white text-xs font-semibold py-2 px-4 text-center">
            Admin Preview Mode — Status: {{ strtoupper($page->status) }} | Publication: {{ strtoupper($page->publication_status) }}
            <a href="{{ route('admin.policy-pages.index', ['page' => $page->slug]) }}" class="underline ml-3 font-bold">Back to Editor</a>
        </div>
    @endif

    <header class="sticky top-0 z-40 w-full bg-surface/90 backdrop-blur-md border-b border-border">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="{{ url('/') }}" class="flex items-center gap-2.5 group">
                <div class="w-8 h-8 rounded-lg bg-accent flex items-center justify-center text-white font-black text-sm tracking-tight shadow-sm">
                    LP
                </div>
                <span class="font-bold text-lg tracking-tight text-ink">Lead Panther</span>
            </a>

            <div class="flex items-center gap-3 text-sm">
                <a href="{{ route('terms-and-conditions') }}" class="hidden sm:inline-block font-medium {{ $page->slug === 'terms-and-conditions' ? 'text-ink font-semibold' : 'text-muted hover:text-ink' }} transition">Terms</a>
                <a href="{{ route('privacy-policy') }}" class="hidden sm:inline-block font-medium {{ $page->slug === 'privacy-policy' ? 'text-ink font-semibold' : 'text-muted hover:text-ink' }} transition">Privacy</a>
                <a href="{{ route('refund-and-cancellation-policy') }}" class="hidden sm:inline-block font-medium {{ $page->slug === 'refund-and-cancellation-policy' ? 'text-ink font-semibold' : 'text-muted hover:text-ink' }} transition">Refunds</a>
                <a href="{{ route('login') }}" class="px-3.5 py-2 rounded-lg bg-accent text-white font-semibold text-xs hover:bg-black transition">Log in</a>
            </div>
        </div>
    </header>

    <main class="flex-1 py-12 sm:py-16">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-surface rounded-2xl border border-border shadow-2xs p-6 sm:p-10 space-y-8">
                <div class="border-b border-border pb-6 space-y-2">
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">{{ $page->title }}</h1>
                    @if($page->short_description)
                        <p class="text-sm text-muted leading-relaxed">{{ $page->short_description }}</p>
                    @endif
                    @if($page->published_at)
                        <p class="text-xs text-muted">Last updated: {{ $page->published_at->format('d M Y') }}</p>
                    @endif
                </div>

                @if($sections->isEmpty())
                    <p class="text-sm text-muted">No published content sections are available for this policy page yet.</p>
                @else
                    <div class="space-y-8">
                        @foreach($sections as $section)
                            <section class="space-y-3">
                                <h2 class="text-lg font-bold text-ink">{{ $section->section_title }}</h2>
                                <div class="prose prose-sm max-w-none text-ink/90 leading-relaxed space-y-3 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_a]:text-primary [&_a]:underline [&_table]:w-full [&_table]:border-collapse [&_th]:border [&_th]:border-border [&_th]:p-2 [&_th]:bg-canvas [&_td]:border [&_td]:border-border [&_td]:p-2">
                                    {!! $section->section_content !!}
                                </div>
                            </section>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </main>

    <footer class="bg-surface border-t border-border py-8 mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-muted">
            <p>&copy; {{ date('Y') }} Lead Panther. All rights reserved.</p>
            <div class="flex flex-wrap items-center gap-5">
                <a href="{{ route('terms-and-conditions') }}" class="hover:text-ink transition">Terms &amp; Conditions</a>
                <a href="{{ route('privacy-policy') }}" class="hover:text-ink transition">Privacy Policy</a>
                <a href="{{ route('refund-and-cancellation-policy') }}" class="hover:text-ink transition">Refund &amp; Cancellation Policy</a>
            </div>
        </div>
    </footer>
</body>
</html>
