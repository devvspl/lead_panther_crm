<div wire:poll.30s>
    @if($issues)
        <aside wire:key="delivery-issues-{{ md5(json_encode($issues)) }}" x-data="{ dismissed: false }" x-show="!dismissed" role="alert" class="relative rounded-lg border border-red-200 bg-red-50 p-3 sm:p-4 text-red-900">
            <button type="button" @click="dismissed = true" aria-label="Dismiss lead delivery issues" class="absolute right-2 top-2 p-1 rounded-md text-red-700 hover:bg-red-100 focus-visible:outline-2"><x-ui.team-icon name="close" /></button>
            <div class="flex items-start gap-2 pr-6">
                <svg class="w-5 h-5 shrink-0 mt-0.5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m12 3 10 18H2L12 3zm0 6v5m0 3h.01" /></svg>
                <div class="min-w-0"><h2 class="text-sm font-bold">Lead Delivery Issues</h2><p class="mt-1 text-xs">{{ collect($issues)->every(fn ($issue) => $issue['title'] === 'Delivery Failed') ? 'Some undelivered leads have unsuccessful attempts recorded. These past errors do not confirm that current credits or settings are incorrect:' : 'The following current settings or recorded delivery issues need attention for this organization:' }}</p>
                    <ul class="mt-2 space-y-1 text-xs list-disc pl-4">@foreach($issues as $issue)<li class="break-words"><span class="font-semibold">{{ $issue['title'] }}</span> &mdash; {{ $issue['message'] }}</li>@endforeach</ul>
                </div>
            </div>
        </aside>
    @endif
</div>
