<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)] gap-4 items-start">
    <section class="rounded-xl border border-border bg-surface p-5 space-y-5">
        <div><h2 class="text-base font-semibold">{{ $saved?->published_schema ? 'Update your live form' : 'Ready to share your form?' }}</h2><p class="text-xs text-muted mt-1">Publishing makes the current version available through its share link and website embed.</p></div>
        <dl class="grid grid-cols-2 gap-4 rounded-lg bg-canvas p-4 text-xs"><div><dt class="text-muted">Form</dt><dd class="font-semibold mt-1 break-words">{{ $schema['name'] ?: 'Untitled form' }}</dd></div><div><dt class="text-muted">Fields</dt><dd class="font-semibold mt-1">{{ count($schema['fields']) }}</dd></div><div><dt class="text-muted">Current status</dt><dd class="font-semibold mt-1">{{ ucfirst($saved?->status ?? 'draft') }}</dd></div><div><dt class="text-muted">Lead destination</dt><dd class="font-semibold mt-1">Master Lead Pool</dd></div></dl>
        @if($publishErrors)
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4"><h3 class="font-semibold text-xs text-amber-800">Complete these settings before publishing</h3><ul class="list-disc pl-4 mt-2 space-y-1 text-xs text-amber-800">@foreach(array_unique($publishErrors) as $message)<li>{{ $message }}</li>@endforeach</ul></div>
            <x-ui.button variant="secondary" wire:click="$set('tab','settings')" class="inline-flex items-center gap-1.5 !text-xs !font-semibold"><x-ui.team-icon name="settings" />Review Lead Settings</x-ui.button>
        @else
            <div class="flex items-start gap-2 rounded-lg bg-success/5 border border-success/20 p-4"><x-ui.team-icon name="check" class="text-success mt-0.5" /><div><p class="text-xs font-semibold text-ink">Required settings are complete</p><p class="text-[11px] text-muted mt-1">Your form has the required Name and Mobile mappings and can be published.</p></div></div>
        @endif
        <div class="flex flex-wrap gap-2"><x-ui.button variant="secondary" wire:click="$set('tab','design')" class="!text-xs !font-semibold">Preview Form</x-ui.button><x-ui.button wire:click="save(true)" wire:loading.attr="disabled" :disabled="count($publishErrors)>0" class="inline-flex items-center gap-1.5 !text-xs !font-semibold disabled:opacity-50"><x-ui.team-icon name="check" />{{ $saved?->published_schema ? 'Publish Changes' : 'Publish Form' }}</x-ui.button></div>
        @if($saved?->published_schema)<p class="text-[11px] text-muted">Saving a draft keeps the live version unchanged. Publish Changes when you want visitors to see your latest edits.</p>@else<p class="text-[11px] text-muted">You can keep editing by using Save Draft. Visitors can access this form only after you publish it.</p>@endif
    </section>
    <section class="rounded-xl border border-border bg-surface p-5 space-y-4">
        <header><h2 class="text-sm font-semibold">Share link & website embed</h2><p class="text-xs text-muted mt-1">Copy the link for direct sharing, or add the embed code to your website.</p></header>
        @if($saved?->published_schema)
            @if($saved->status!=='published')<p class="text-xs rounded-lg bg-amber-50 border border-amber-200 p-3 text-amber-800">This form is currently inactive. Publish it to enable these links.</p>@endif
            @include('custom-forms.embed',['embedForm'=>$saved])
            @if($saved->status==='published')<div class="flex flex-wrap gap-2 pt-3 border-t border-border"><x-ui.button variant="secondary" :href="$saved->publicUrl()" target="_blank" class="inline-flex items-center gap-1.5 !text-xs !font-semibold"><x-ui.team-icon name="link" />Open Live Form</x-ui.button><x-ui.button variant="secondary" :href="route('admin.custom-forms.submissions',['form'=>$saved->id])" class="!text-xs !font-semibold">View Submissions</x-ui.button></div>@endif
        @else
            <div class="rounded-lg border border-dashed border-border py-12 px-6 text-center"><x-ui.team-icon name="link" class="mx-auto !w-8 !h-8 text-muted mb-3" /><h3 class="text-sm font-semibold">Your share link will appear here</h3><p class="text-xs text-muted mt-2 max-w-xs mx-auto">Complete the required settings and click Publish Form. You’ll then get a direct URL, JavaScript embed and iframe embed.</p></div>
        @endif
    </section>
</div>
