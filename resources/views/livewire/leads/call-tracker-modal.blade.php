<div
    x-data="{
        elapsed: '00:00',
        timer: null,
        startedIso: @entangle('startedAtIso'),
        phase: @entangle('phase'),
        syncTimer() {
            if (this.timer) { clearInterval(this.timer); this.timer = null; }
            if (this.phase === 'active' && this.startedIso) {
                const startMs = new Date(this.startedIso).getTime();
                const tick = () => {
                    const diff = Math.max(0, Math.floor((Date.now() - startMs) / 1000));
                    const hrs = Math.floor(diff / 3600);
                    const mins = Math.floor((diff % 3600) / 60);
                    const secs = diff % 60;
                    const pad = n => String(n).padStart(2, '0');
                    this.elapsed = hrs > 0 ? `${pad(hrs)}:${pad(mins)}:${pad(secs)}` : `${pad(mins)}:${pad(secs)}`;
                };
                tick();
                this.timer = setInterval(tick, 1000);
            } else {
                this.elapsed = '00:00';
            }
        }
    }"
    x-init="$watch('phase', () => syncTimer()); $watch('startedIso', () => syncTimer()); syncTimer();"
    x-on:call-dialer-open.window="if ($event.detail?.uri) { window.location.href = $event.detail.uri; }"
>
    <x-modal name="call-tracker-modal" wire:model.live="showModal" :show="$showModal" maxWidth="md">
        <div class="p-5 space-y-4">
            <header class="flex items-start justify-between gap-3 border-b border-border pb-3">
                <div>
                    <h2 class="text-base font-bold text-ink">
                        @if($phase === 'confirm') Start Call Confirmation
                        @elseif($phase === 'active') Call in Progress
                        @else Call Completed
                        @endif
                    </h2>
                    <p class="text-xs text-muted mt-0.5">{{ $leadName }} &middot; <span class="font-mono">{{ $leadCode }}</span></p>
                </div>
                <x-ui.button variant="secondary" wire:click="closeModal" class="!p-1.5" aria-label="Close">
                    <x-ui.team-icon name="close" />
                </x-ui.button>
            </header>

            <div class="rounded-lg border border-border bg-canvas p-3.5 text-center space-y-1.5">
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider block">Lead Contact</span>
                <div class="font-mono text-base font-bold text-ink">{{ $maskedPhone }}</div>

                @if($phase === 'confirm')
                    <p class="text-xs text-muted pt-1">Do you want to start a call with this lead?</p>
                @elseif($phase === 'active')
                    <div class="pt-2 space-y-1">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-semibold">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            Started at {{ $startedAtDisplay }}
                        </span>
                        <div class="font-mono text-2xl font-bold text-ink tracking-wider pt-1" x-text="elapsed">00:00</div>
                    </div>
                @else
                    <div class="pt-2 space-y-1 text-xs">
                        <div class="text-muted">Started: <span class="font-mono font-semibold text-ink">{{ $startedAtDisplay }}</span> &middot; Ended: <span class="font-mono font-semibold text-ink">{{ $endedAtDisplay }}</span></div>
                        <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold mt-1">
                            Call Duration: {{ $completedDurationText }}
                        </div>
                    </div>
                @endif
            </div>

            @if($phase === 'active')
                <div>
                    <x-input-label for="call-tracker-notes" value="Call Notes (optional)" class="!text-xs mb-1" />
                    <x-text-input as="textarea" id="call-tracker-notes" wire:model="notes" rows="2" placeholder="Add brief call summary..." class="w-full border px-3 py-2 text-xs" />
                </div>
            @endif

            <p class="text-[10px] text-muted leading-snug">
                Note: Start Call and End Call are user-reported CRM events. Launching the device dialer does not verify carrier connection.
            </p>

            <footer class="flex items-center justify-end gap-2 pt-2 border-t border-border">
                @if($phase === 'confirm')
                    <x-ui.button variant="secondary" wire:click="cancelCall" class="!text-xs">Cancel</x-ui.button>
                    <x-ui.button wire:click="startCall" class="!text-xs !bg-emerald-600 hover:!bg-emerald-700 !text-white">Start Call</x-ui.button>
                @elseif($phase === 'active')
                    <x-ui.button variant="danger" wire:click="endCall" class="!text-xs">End Call</x-ui.button>
                @else
                    <x-ui.button wire:click="$set('showModal', false)" class="!text-xs">Done</x-ui.button>
                @endif
            </footer>
        </div>
    </x-modal>
</div>
