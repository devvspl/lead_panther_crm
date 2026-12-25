<div class="p-6 max-w-4xl mx-auto space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">System Lockdown &amp; Operations Control</h1>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                Safely pause or restore all website, API, webhook, and background operations without server/hosting access. Zero existing data is deleted or modified.
            </p>
        </div>

        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $isLocked ? 'bg-red-100 text-red-800 border border-red-200' : 'bg-emerald-100 text-emerald-800 border border-emerald-200' }}">
            {{ $isLocked ? 'OPERATIONS LOCKED (503)' : 'OPERATIONS ACTIVE' }}
        </span>
    </div>

    @if($generatedBypassToken && $unlockUrl)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 space-y-2 text-sm text-amber-950">
            <div class="font-semibold">Save Your Emergency Unlock Link &amp; Token Now</div>
            <p>If your admin session expires while the system is locked, use this link or token to restore operations without hosting/SSH access:</p>
            <div class="font-mono text-xs bg-white border border-amber-200 rounded p-2 break-all">
                Token: {{ $generatedBypassToken }}
            </div>
            <div class="font-mono text-xs bg-white border border-amber-200 rounded p-2 break-all">
                URL: {{ $unlockUrl }}
            </div>
        </div>
    @endif

    <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-6 space-y-4 shadow-sm">
        @if($isLocked)
            <div class="space-y-3">
                <h2 class="text-lg font-semibold text-red-700">System is Currently Locked</h2>
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    All public pages, user dashboards, logins, custom forms, APIs, webhooks, and scheduled background tasks are currently blocked with HTTP 503.
                </p>
                <div class="text-xs text-gray-500 space-y-1">
                    <div><span class="font-semibold">Displayed Message:</span> {{ \App\Support\SystemLock::reason() }}</div>
                    @if($state?->locked_at)
                        <div><span class="font-semibold">Locked At:</span> {{ $state->locked_at }}</div>
                    @endif
                </div>

                <div class="pt-2">
                    <button
                        type="button"
                        wire:click="unlockSystem"
                        class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold"
                    >
                        Restore All Operations
                    </button>
                </div>
            </div>
        @else
            <div class="space-y-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Block / Disable All Operations</h2>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    Enabling System Lockdown immediately blocks all web requests, logins, APIs, webhooks, and scheduled jobs while keeping all database records, leads, files, and settings 100% intact.
                </p>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Public Maintenance Message</label>
                    <textarea
                        wire:model="reason"
                        rows="3"
                        class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm p-2.5"
                    ></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Type <span class="font-mono">LOCK SYSTEM</span> to confirm</label>
                    <input
                        type="text"
                        wire:model="confirmPhrase"
                        placeholder="LOCK SYSTEM"
                        class="w-full rounded-lg border border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm p-2.5"
                    >
                </div>

                <button
                    type="button"
                    wire:click="lockSystem"
                    class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-semibold"
                >
                    Disable All Operations Safely
                </button>
            </div>
        @endif
    </div>
</div>
