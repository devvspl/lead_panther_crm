<div class="space-y-4" x-data="{ fieldSearch: '', dragType: '', dragIndex: null, previewSize: 'desktop' }">
    <header class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0 flex-1 max-w-xl">
            <a href="{{ route('admin.custom-forms.index') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-muted hover:text-ink mb-2">← All Forms</a>
            <div class="flex items-center flex-wrap gap-2"><h1 class="text-xl font-bold text-ink">Form Builder</h1><span class="rounded-full border border-border bg-surface px-2 py-0.5 text-[11px] font-semibold text-muted">{{ ucfirst($saved?->status ?? 'draft') }}</span><span class="text-[11px] {{ $hasUnsavedChanges ? 'text-amber-700' : 'text-muted' }}" role="status">{{ $hasUnsavedChanges ? 'Unsaved changes' : 'All changes saved' }}</span></div>
            <label for="builder-form-name" class="sr-only">Form Name</label>
            <x-text-input id="builder-form-name" wire:model.live.debounce.500ms="schema.name" class="w-full mt-2 px-3 py-2 !font-semibold" placeholder="Give your form a name" />
            <p class="mt-1.5 text-xs text-muted">Build your enquiry form, connect its answers to CRM, then share it on your website.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 lg:pt-7">
            <x-ui.button variant="secondary" wire:click="$set('showTemplates',true)" class="inline-flex items-center gap-1.5 h-9 !text-xs !font-semibold"><x-ui.team-icon name="copy" />Templates</x-ui.button>
            <x-ui.button variant="secondary" wire:click="$set('tab','design')" class="inline-flex items-center gap-1.5 h-9 !text-xs !font-semibold"><x-ui.team-icon name="leads" />Preview</x-ui.button>
            <x-ui.button variant="secondary" wire:click="save" wire:loading.attr="disabled" class="inline-flex items-center gap-1.5 h-9 !text-xs !font-semibold"><span wire:loading.remove wire:target="save">Save Draft</span><span wire:loading wire:target="save">Saving…</span></x-ui.button>
            <x-ui.button wire:click="$set('tab','publish')" class="inline-flex items-center gap-1.5 h-9 !text-xs !font-semibold"><x-ui.team-icon name="link" />Publish & Share</x-ui.button>
        </div>
    </header>

    @if($errors->any())
        <div class="rounded-xl border border-danger/30 bg-danger/5 p-4 text-sm text-danger" role="alert"><strong>A few settings need your attention</strong><ul class="list-disc pl-5 mt-1 space-y-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <nav class="grid grid-cols-2 lg:grid-cols-4 gap-2 rounded-xl border border-border bg-surface p-2" aria-label="Form setup steps">
        @foreach(['build'=>['Form fields','Add questions and arrange your form'], 'design'=>['Appearance','Style your form and test the preview'], 'settings'=>['Lead settings','Choose how answers enter your CRM'], 'publish'=>['Publish & share','Get your link and website embed code']] as $key=>[$label,$hint])
            <button type="button" wire:click="$set('tab','{{ $key }}')" @if($tab===$key) aria-current="step" @endif class="flex items-center gap-3 rounded-lg p-3 text-left transition {{ $tab===$key ? 'bg-primary/10 text-primary' : 'text-muted hover:bg-canvas' }}">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $tab===$key ? 'bg-primary text-white' : 'bg-canvas border border-border' }}">{{ $loop->iteration }}</span><span><span class="block text-xs font-semibold">{{ $label }}</span><span class="hidden sm:block text-[11px] mt-0.5 {{ $tab===$key ? 'text-ink/70' : 'text-muted' }}">{{ $hint }}</span></span>
            </button>
        @endforeach
    </nav>

    @if($tab==='build')
        @include('custom-forms.editor.build')
    @elseif($tab==='design')
        @include('custom-forms.editor.design')
    @elseif($tab==='settings')
        @include('custom-forms.editor.settings')
    @else
        @include('custom-forms.editor.publish')
    @endif

    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
        <p class="text-xs text-muted">{{ count($schema['fields']) }} fields · {{ count(array_unique(array_column($schema['fields'],'step'))) }} {{ count(array_unique(array_column($schema['fields'],'step'))) === 1 ? 'step' : 'steps' }}@if($saved) · Saved {{ $saved->updated_at->format('d M, H:i') }}@endif</p>
        <div class="flex gap-2">
            @if($tab!=='build')<x-ui.button variant="secondary" wire:click="$set('tab','{{ ['design'=>'build','settings'=>'design','publish'=>'settings'][$tab] ?? 'build' }}')" class="h-9 !text-xs !font-semibold">Back</x-ui.button>@endif
            @if($tab!=='publish')<x-ui.button wire:click="$set('tab','{{ ['build'=>'design','design'=>'settings','settings'=>'publish'][$tab] }}')" class="h-9 !text-xs !font-semibold">Continue to {{ ['build'=>'Appearance','design'=>'Lead Settings','settings'=>'Publish & Share'][$tab] }} →</x-ui.button>@endif
        </div>
    </footer>
    @include('custom-forms.editor.templates')
</div>
