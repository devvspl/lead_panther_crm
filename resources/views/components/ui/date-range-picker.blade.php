@props([
    'placeholder' => 'Select Date Range',
    'class' => '',
    'align' => 'left',
])

@php
    $wireModel = $attributes->wire('model')->value();
    $wireCustomFrom = $attributes->wire('custom-from')->value();
    $wireCustomTo = $attributes->wire('custom-to')->value();
@endphp

<div
    x-data="{
        open: false,
        popupStyle: {},
        placePopup() { this.popupStyle = window.LeadPantherUI.position(this.$refs.presetTrigger,this.$refs.presetPanel,192,'{{ $align }}'); },
        modalOpen: false,
        range: @if($wireModel) ($wire.entangle('{{ $wireModel }}') ?? 'month') @else 'month' @endif,
        customFrom: @if($wireCustomFrom) ($wire.entangle('{{ $wireCustomFrom }}') ?? '') @else '' @endif,
        customTo: @if($wireCustomTo) ($wire.entangle('{{ $wireCustomTo }}') ?? '') @else '' @endif,
        draftFrom: '',
        draftTo: '',
        fpInstance: null,
        destroy() { this.fpInstance?.destroy(); window.LeadPantherUI.lock(this.$el,false); },

        formatDate(d) {
            if (!d) return '';
            let date = typeof d === 'string' ? new Date(d + 'T00:00:00') : d;
            if (isNaN(date.getTime())) return d;
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },

        formatShortDate(d) {
            if (!d) return '';
            let date = typeof d === 'string' ? new Date(d + 'T00:00:00') : d;
            if (isNaN(date.getTime())) return d;
            return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
        },

        get triggerLabel() {
            if (this.range === 'today') return 'Today';
            if (this.range === 'yesterday') return 'Yesterday';
            if (this.range === 'week') return 'This Week';
            if (this.range === 'last7') return 'Last 7 Days';
            if (this.range === 'month') return 'This Month';
            if (this.range === 'lastMonth') return 'Last Month';
            if (this.range === 'quarter') return 'This Quarter';
            if (this.range === 'year') return 'This Year';
            if (this.range === 'all') return 'All Time';
            if (this.range === 'custom' && this.customFrom && this.customTo) {
                return `${this.formatShortDate(this.customFrom)} – ${this.formatDate(this.customTo)}`;
            }
            return 'This Month';
        },

        get draftLabel() {
            if (this.draftFrom && this.draftTo) {
                return `${this.formatDate(this.draftFrom)} – ${this.formatDate(this.draftTo)}`;
            }
            if (this.draftFrom) {
                return `${this.formatDate(this.draftFrom)} – Select End Date`;
            }
            return 'Please select a date range';
        },

        selectPreset(preset) {
            if (preset === 'custom') {
                this.open = false;
                this.openModal();
                return;
            }
            this.range = preset;
            this.open = false;
        },

        openModal() {
            this.draftFrom = this.customFrom || '';
            this.draftTo = this.customTo || '';
            this.modalOpen = true;

            this.$nextTick(() => {
                this.initFlatpickr();
            });
        },

        closeModal() {
            this.modalOpen = false;
            if (this.fpInstance) {
                try { this.fpInstance.destroy(); } catch (e) {}
                this.fpInstance = null;
            }
        },

        ensureFlatpickr(callback, attempts = 0) {
            if (typeof window.flatpickr === 'function') {
                callback();
                return;
            }

            if (attempts > 40) {
                return;
            }

            if (!document.getElementById('flatpickr-cdn-script')) {
                if (!document.getElementById('flatpickr-cdn-css')) {
                    const link = document.createElement('link');
                    link.id = 'flatpickr-cdn-css';
                    link.rel = 'stylesheet';
                    link.href = 'https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css';
                    document.head.appendChild(link);
                }

                const script = document.createElement('script');
                script.id = 'flatpickr-cdn-script';
                script.src = 'https://cdn.jsdelivr.net/npm/flatpickr';
                script.onload = () => callback();
                document.head.appendChild(script);
            } else {
                setTimeout(() => this.ensureFlatpickr(callback, attempts + 1), 50);
            }
        },

        initFlatpickr(retryCount = 0) {
            this.ensureFlatpickr(() => {
                const el = this.$refs.calendar;
                if (!el) {
                    if (retryCount < 20) {
                        setTimeout(() => this.initFlatpickr(retryCount + 1), 50);
                    }
                    return;
                }

                if (this.fpInstance) {
                    try { this.fpInstance.destroy(); } catch (e) {}
                    this.fpInstance = null;
                }

                el.innerHTML = '';
                const inputEl = document.createElement('input');
                inputEl.type = 'text';
                inputEl.style.cssText = 'display: none !important; visibility: hidden; width: 0; height: 0; position: absolute; pointer-events: none; opacity: 0;';
                el.appendChild(inputEl);

                let initialDates = [];
                if (this.draftFrom && this.draftTo) {
                    initialDates = [this.draftFrom, this.draftTo];
                } else {
                    // Default to current month
                    let now = new Date();
                    let start = new Date(now.getFullYear(), now.getMonth(), 1);
                    let end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                    let startStr = start.toISOString().split('T')[0];
                    let endStr = end.toISOString().split('T')[0];
                    initialDates = [startStr, endStr];
                    this.draftFrom = startStr;
                    this.draftTo = endStr;
                }

                let isMobile = window.innerWidth < 768;
                try {
                    this.fpInstance = window.flatpickr(inputEl, {
                        mode: 'range',
                        showMonths: isMobile ? 1 : 2,
                        inline: true,
                        appendTo: el,
                        dateFormat: 'Y-m-d',
                        defaultDate: initialDates,
                        onChange: (selectedDates, dateStr, instance) => {
                            if (selectedDates.length === 2) {
                                this.draftFrom = instance.formatDate(selectedDates[0], 'Y-m-d');
                                this.draftTo = instance.formatDate(selectedDates[1], 'Y-m-d');
                            } else if (selectedDates.length === 1) {
                                this.draftFrom = instance.formatDate(selectedDates[0], 'Y-m-d');
                                this.draftTo = '';
                            }
                        }
                    });
                } catch (err) {
                    console.error('Flatpickr init error:', err);
                }
            });
        },

        updateFromInputs() {
            if (this.draftFrom && this.draftTo) {
                if (new Date(this.draftFrom) > new Date(this.draftTo)) {
                    let tmp = this.draftFrom;
                    this.draftFrom = this.draftTo;
                    this.draftTo = tmp;
                }
                if (this.fpInstance) {
                    this.fpInstance.setDate([this.draftFrom, this.draftTo], true);
                }
            } else if (this.draftFrom && this.fpInstance) {
                this.fpInstance.setDate([this.draftFrom], true);
            }
        },

        applyPresetInModal(presetKey) {
            let now = new Date();
            let start, end;

            switch (presetKey) {
                case 'today':
                    start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                    end = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                    break;
                case 'yesterday':
                    start = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
                    end = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
                    break;
                case 'week':
                    let day = now.getDay();
                    let diff = now.getDate() - day + (day === 0 ? -6 : 1);
                    start = new Date(now.getFullYear(), now.getMonth(), diff);
                    end = new Date(now.getFullYear(), now.getMonth(), diff + 6);
                    break;
                case 'last7':
                    start = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 6);
                    end = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                    break;
                case 'month':
                    start = new Date(now.getFullYear(), now.getMonth(), 1);
                    end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
                    break;
                case 'lastMonth':
                    start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
                    end = new Date(now.getFullYear(), now.getMonth(), 0);
                    break;
                case 'quarter':
                    let qMonth = Math.floor(now.getMonth() / 3) * 3;
                    start = new Date(now.getFullYear(), qMonth, 1);
                    end = new Date(now.getFullYear(), qMonth + 3, 0);
                    break;
                case 'year':
                    start = new Date(now.getFullYear(), 0, 1);
                    end = new Date(now.getFullYear(), 11, 31);
                    break;
                default:
                    start = new Date(now.getFullYear(), now.getMonth(), 1);
                    end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            }

            let startStr = start.toISOString().split('T')[0];
            let endStr = end.toISOString().split('T')[0];

            this.draftFrom = startStr;
            this.draftTo = endStr;

            if (this.fpInstance) {
                this.fpInstance.setDate([startStr, endStr], true);
            }
        },

        applyCustomRange() {
            if (!this.draftFrom || !this.draftTo) {
                return;
            }

            this.customFrom = this.draftFrom;
            this.customTo = this.draftTo;
            this.range = 'custom';

            @if($wireCustomFrom)
                $wire.set('{{ $wireCustomFrom }}', this.draftFrom);
            @endif
            @if($wireCustomTo)
                $wire.set('{{ $wireCustomTo }}', this.draftTo);
            @endif
            @if($wireModel)
                $wire.set('{{ $wireModel }}', 'custom');
            @endif

            $wire.dispatch('date-range-applied', {
                range: 'custom',
                from: this.draftFrom,
                to: this.draftTo
            });

            this.closeModal();
        }
    }"
    x-effect="window.LeadPantherUI.lock($el,modalOpen)" @keydown.escape.window="open=false; if(modalOpen) closeModal()"
    @resize.window="if(open) placePopup()" @scroll.window.capture="if(open && !$refs.presetPanel.contains($event.target)) placePopup()" x-on:livewire:navigating.window="open=false; closeModal()"
    class="relative inline-block min-w-0 max-w-full text-left text-xs {{ $class }}"
>
    <!-- Trigger Button -->
    <button
        type="button"
        @click="open = !open; if(open) $nextTick(() => placePopup())" x-ref="presetTrigger" :aria-expanded="open"
        class="inline-flex items-center justify-between gap-2 h-9 sm:h-8 text-xs px-2.5 sm:px-3 bg-canvas text-ink rounded-lg border border-border focus:outline-none focus:ring-2 focus:ring-ink hover:bg-canvas/80 transition w-full min-w-0 whitespace-nowrap shadow-xs font-semibold"
    >
        <div class="flex items-center gap-1.5 truncate">
            <svg class="w-3.5 h-3.5 text-muted shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span class="truncate" x-text="triggerLabel"></span>
        </div>
        <svg class="w-3.5 h-3.5 text-muted transition-transform duration-150 shrink-0" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <!-- Dropdown Panel -->
    <template x-teleport="body">
    <div x-ref="presetPanel" :style="popupStyle" @keydown.escape.stop.prevent="open=false; $refs.presetTrigger.focus()"
        x-show="open"
        x-cloak
        @click.outside="if(!$refs.presetTrigger.contains($event.target)) open = false"
        x-transition:enter="transition ease-out duration-100"
        x-transition:enter-start="transform opacity-0 scale-95"
        x-transition:enter-end="transform opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-75"
        x-transition:leave-start="transform opacity-100 scale-100"
        x-transition:leave-end="transform opacity-0 scale-95"
        class="fixed z-[100] overflow-y-auto overscroll-contain bg-surface rounded-card border border-border shadow-xl p-1.5 text-xs space-y-0.5"
    >
        <button
            type="button"
            @click="selectPreset('today')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'today' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>Today</span>
            <span x-show="range === 'today'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('yesterday')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'yesterday' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>Yesterday</span>
            <span x-show="range === 'yesterday'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('last7')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'last7' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>Last 7 Days</span>
            <span x-show="range === 'last7'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('week')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'week' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>This Week</span>
            <span x-show="range === 'week'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('month')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'month' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>This Month</span>
            <span x-show="range === 'month'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('quarter')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'quarter' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>This Quarter</span>
            <span x-show="range === 'quarter'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <button
            type="button"
            @click="selectPreset('all')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between"
            :class="range === 'all' ? 'bg-canvas text-ink font-bold' : 'text-ink'"
        >
            <span>All Time</span>
            <span x-show="range === 'all'" class="text-ink font-bold text-xs">✓</span>
        </button>

        <div class="border-t border-border my-1"></div>

        <button
            type="button"
            @click="selectPreset('custom')"
            class="w-full text-left px-3 py-1.5 rounded-md hover:bg-canvas transition flex items-center justify-between font-medium text-ink"
            :class="range === 'custom' ? 'bg-canvas text-ink font-bold' : ''"
        >
            <div class="flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
                <span>Custom Range...</span>
            </div>
            <span x-show="range === 'custom'" class="text-ink font-bold text-xs">✓</span>
        </button>
    </div>

    </template>

    <!-- Custom Date Range Modal -->
    <template x-teleport="body">
        <div
            x-show="modalOpen" role="dialog" aria-modal="true" aria-label="Custom date range"
            x-cloak
            class="fixed inset-0 z-50 overflow-y-auto p-3 sm:p-4 flex items-center justify-center min-h-full"
        >
            <!-- Backdrop -->
            <div
                x-show="modalOpen"
                x-transition:enter="transition-opacity ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="closeModal()"
                class="fixed inset-0 bg-black/50 backdrop-blur-xs transition-opacity"
            ></div>

            <!-- Modal Card -->
            <div
                x-show="modalOpen"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-4 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:scale-95"
                @click.stop
                class="relative bg-surface rounded-card border border-border shadow-2xl w-full max-w-[800px] max-h-[90dvh] flex flex-col mx-auto overflow-hidden z-10 my-auto"
            >
                <!-- Modal Header -->
                <div class="flex items-center justify-between px-4 sm:px-5 py-2.5 sm:py-3 border-b border-border bg-canvas/40 shrink-0">
                    <div>
                        <h3 class="text-sm font-bold text-ink">Select Custom Date Range</h3>
                        <p class="text-[11px] text-muted">Choose quick presets or click on calendar to select dates.</p>
                    </div>
                    <button
                        type="button"
                        @click="closeModal()"
                        class="text-muted hover:text-ink p-1 rounded-lg transition"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <!-- Modal Body: 2 Columns -->
                <div class="flex flex-col md:flex-row divide-y md:divide-y-0 md:divide-x divide-border overflow-y-auto overflow-x-hidden flex-1 min-h-0">
                    <!-- Left: Quick Presets Sidebar -->
                    <div class="w-full md:w-36 p-2.5 sm:p-3 bg-canvas/20 shrink-0 text-xs">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-muted px-1 md:px-2 block mb-1.5">Presets</span>
                        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-1 gap-1.5 md:gap-1">
                            <button type="button" @click="applyPresetInModal('today')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">Today</button>
                            <button type="button" @click="applyPresetInModal('yesterday')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">Yesterday</button>
                            <button type="button" @click="applyPresetInModal('week')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">This Week</button>
                            <button type="button" @click="applyPresetInModal('last7')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">Last 7 Days</button>
                            <button type="button" @click="applyPresetInModal('month')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">This Month</button>
                            <button type="button" @click="applyPresetInModal('lastMonth')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">Last Month</button>
                            <button type="button" @click="applyPresetInModal('quarter')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">This Quarter</button>
                            <button type="button" @click="applyPresetInModal('year')" class="w-full text-center md:text-left px-2 py-1.5 rounded-lg bg-surface md:bg-transparent border border-border md:border-0 hover:bg-canvas text-ink font-medium transition text-[11px] sm:text-xs">This Year</button>
                        </div>
                    </div>

                    <!-- Right: Direct Inputs + Flatpickr 2-month Calendar -->
                    <div class="flex-1 p-3 sm:p-3.5 flex flex-col items-center min-w-0 overflow-x-hidden">
                        <!-- Direct Start/End Date Inputs Bar -->
                        <div class="w-full grid grid-cols-2 sm:flex sm:items-center sm:justify-center gap-2 max-w-[420px] mb-2">
                            <div class="flex-1 min-w-0">
                                <label class="text-[9px] font-bold uppercase tracking-wider text-muted block mb-0.5">From Date</label>
                                <input
                                    type="date"
                                    x-model="draftFrom"
                                    @change="updateFromInputs()"
                                    class="w-full h-8 sm:h-7 px-2 bg-canvas text-ink text-xs rounded-md border border-border focus:ring-1 focus:ring-ink font-medium"
                                >
                            </div>
                            <span class="hidden sm:inline text-muted text-xs mt-3">→</span>
                            <div class="flex-1 min-w-0">
                                <label class="text-[9px] font-bold uppercase tracking-wider text-muted block mb-0.5">To Date</label>
                                <input
                                    type="date"
                                    x-model="draftTo"
                                    @change="updateFromInputs()"
                                    class="w-full h-8 sm:h-7 px-2 bg-canvas text-ink text-xs rounded-md border border-border focus:ring-1 focus:ring-ink font-medium"
                                >
                            </div>
                        </div>

                        <!-- Calendar Container -->
                        <div x-ref="calendar" class="w-full flex justify-center overflow-x-auto"></div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="flex flex-col sm:flex-row items-center justify-between gap-2.5 sm:gap-3 px-4 sm:px-5 py-2.5 sm:py-3 border-t border-border bg-canvas/40 shrink-0">
                    <div class="flex items-center gap-2 text-xs text-center sm:text-left">
                        <span class="text-muted font-medium">Selected Range:</span>
                        <span class="font-bold text-ink" x-text="draftLabel"></span>
                    </div>

                    <div class="grid grid-cols-2 sm:flex items-center gap-2 w-full sm:w-auto justify-end">
                        <button
                            type="button"
                            @click="closeModal()"
                            class="px-4 py-2 sm:py-1.5 border border-border bg-surface text-ink text-xs font-semibold rounded-lg hover:bg-canvas transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            @click="applyCustomRange()"
                            :disabled="!draftFrom || !draftTo"
                            class="px-4 py-2 sm:py-1.5 bg-ink text-white text-xs font-semibold rounded-lg hover:bg-neutral-800 transition disabled:opacity-50 disabled:cursor-not-allowed shadow-xs"
                        >
                            Apply Range
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

    <style>
        .flatpickr-input {
            display: none !important;
        }
        .flatpickr-calendar.inline {
            box-shadow: none !important;
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
        }
        /* Explicit sizing and alignment for 2-month view */
        .flatpickr-calendar.multiMonth {
            width: 616px !important;
            margin: 0 auto !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-months {
            width: 616px !important;
            display: flex !important;
            align-items: center !important;
            margin-bottom: 0.25rem !important;
            position: relative !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-month {
            width: 308px !important;
            max-width: 308px !important;
            flex: 1 1 308px !important;
            text-align: center !important;
            height: 34px !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-innerContainer {
            width: 616px !important;
            display: flex !important;
            justify-content: center !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-rContainer {
            width: 616px !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-weekdays {
            width: 616px !important;
            display: flex !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-weekdaycontainer {
            width: 308px !important;
            min-width: 308px !important;
            max-width: 308px !important;
            flex: 1 1 308px !important;
            display: flex !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-weekday {
            flex: 1 !important;
            text-align: center !important;
            color: #6b7280 !important;
            font-size: 0.75rem !important;
            font-weight: 600 !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-days {
            width: 616px !important;
            min-width: 616px !important;
            display: flex !important;
        }
        .flatpickr-calendar.multiMonth .dayContainer {
            width: 308px !important;
            min-width: 308px !important;
            max-width: 308px !important;
            flex: 1 1 308px !important;
            display: flex !important;
            flex-wrap: wrap !important;
            justify-content: space-around !important;
        }
        .flatpickr-calendar.multiMonth .flatpickr-day {
            flex-basis: 14.2857143% !important;
            max-width: 39px !important;
            width: 39px !important;
            height: 38px !important;
            line-height: 38px !important;
            text-align: center !important;
        }
        .flatpickr-current-month {
            font-size: 0.875rem !important;
            font-weight: 700 !important;
            color: #111827 !important;
        }
        .flatpickr-day.selected, .flatpickr-day.startRange, .flatpickr-day.endRange {
            background: #111827 !important;
            border-color: #111827 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
        }
        .flatpickr-day.inRange {
            background: #f3f4f6 !important;
            border-color: transparent !important;
            color: #111827 !important;
            box-shadow: -5px 0 0 #f3f4f6, 5px 0 0 #f3f4f6 !important;
        }
        .flatpickr-day:hover {
            background: #f3f4f6 !important;
        }
        .flatpickr-weekday {
            color: #6b7280 !important;
            font-size: 0.75rem !important;
            font-weight: 600 !important;
        }
    </style>
</div>
