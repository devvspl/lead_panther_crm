@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl',
    'bodyScroll' => false,
])

@php
$wireModel = $attributes->wire('model')->value();
$viewport = $maxWidth === 'viewport';
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
    '3xl' => 'sm:max-w-3xl',
    '4xl' => 'sm:max-w-4xl',
    '5xl' => 'sm:max-w-5xl',
    '6xl' => 'sm:max-w-6xl',
    '7xl' => 'sm:max-w-7xl',
    'viewport' => 'sm:w-[90vw] sm:max-w-none',
][$maxWidth] ?? 'sm:max-w-2xl';
@endphp

<div
    x-data="{
        show: @if($wireModel) $wire.entangle(@js($wireModel)){{ $attributes->wire('model')->hasModifier('live') ? '.live' : '' }} @else @js($show) @endif,
        returnFocus: null,
        destroy() { window.LeadPantherUI.lock(this.$el, false); },
        focusables() {
            // All focusable element types...
            let selector = 'a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])'
            return [...$el.querySelectorAll(selector)]
                // All non-disabled elements...
                .filter(function(el) { return !el.disabled && el.tabIndex !== -1 && el.getClientRects().length > 0; })
        },
        firstFocusable() { return this.focusables()[0] },
        lastFocusable() { return this.focusables().slice(-1)[0] },
        nextFocusable() { return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable() },
        prevFocusable() { return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable() },
        nextFocusableIndex() { return (this.focusables().indexOf(document.activeElement) + 1) % (this.focusables().length + 1) },
        prevFocusableIndex() { return Math.max(0, this.focusables().indexOf(document.activeElement)) -1 },
    }"
    x-init="$watch('show', value => {
        window.LeadPantherUI.lock($el, value);
        if (value) { returnFocus = document.activeElement; $nextTick(() => firstFocusable()?.focus()); }
        else if (returnFocus?.isConnected) returnFocus.focus();
    }); window.LeadPantherUI.lock($el, show)"
    x-on:open-modal.window="$event.detail == '{{ $name }}' ? show = true : null"
    x-on:close-modal.window="$event.detail == '{{ $name }}' ? show = false : null"
    x-on:close.stop="show = false"
    x-on:keydown.escape.window="show = false"
    x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable()?.focus()"
    x-on:keydown.shift.tab.prevent="prevFocusable()?.focus()"
    x-show="show"
    role="dialog" aria-modal="true" aria-label="{{ str_replace('-', ' ', $name) }}" tabindex="-1"
    class="fixed inset-0 overscroll-contain px-3 sm:px-4 py-4 z-50 {{ ($viewport || $bodyScroll) ? 'flex items-center justify-center overflow-hidden' : 'overflow-y-auto' }}"
    style="display: {{ $show ? (($viewport || $bodyScroll) ? 'flex' : 'block') : 'none' }};"
>
    <div
        x-show="show"
        class="fixed inset-0 transform transition-all"
        x-on:click="show = false"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs"></div>
    </div>

    <div
        x-show="show"
        class="lp-modal-panel relative mx-auto w-full {{ $viewport ? 'h-[90dvh] max-h-[calc(100dvh-2rem)] overflow-hidden' : ($bodyScroll ? 'max-h-[calc(100dvh-2rem)] overflow-hidden flex flex-col' : 'max-h-[calc(100dvh-2rem)] overflow-y-auto') }} overscroll-contain bg-surface rounded-card border border-border shadow-2xl transform transition-all {{ $maxWidth }} sm:mx-auto"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    >
        {{ $slot }}
    </div>
</div>
