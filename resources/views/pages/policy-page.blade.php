<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->seo_title ?: ($page->title . ' — Lead Panther CRM') }}</title>
    @if($page->seo_description)
        <meta name="description" content="{{ $page->seo_description }}">
    @endif
    @if($page->seo_keywords)
        <meta name="keywords" content="{{ $page->seo_keywords }}">
    @endif
    <link rel="canonical" href="{{ $page->canonical_url ?: url('/' . $page->slug) }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#0A0A0A">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('icons/icon-192x192.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/icon.svg') }}">
    <x-ui.vite-assets />
</head>

<body class="bg-canvas text-ink font-sans antialiased selection:bg-accent selection:text-white flex flex-col min-h-screen">

    @if(!empty($isPreview))
        <div class="bg-amber-500 text-white text-xs font-semibold py-2 px-4 text-center">
            Admin Preview Mode — Status: {{ strtoupper($page->status) }} | Publication: {{ strtoupper($page->publication_status) }}
            <a href="{{ route('admin.policy-pages.index', ['page' => $page->slug]) }}" class="underline ml-3 font-bold">Back to Editor</a>
        </div>
    @endif

    <x-public.header />

    <main class="flex-1 py-10 sm:py-12">
        <div class="max-w-7xl mx-auto px-6">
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

    <x-public.footer />
</body>
</html>
