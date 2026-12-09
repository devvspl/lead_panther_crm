<div class="grid grid-cols-1 xl:grid-cols-[220px_minmax(0,1fr)_340px] 2xl:grid-cols-[240px_minmax(0,1fr)_360px] gap-4 xl:h-[calc(100dvh-21rem)] xl:min-h-[540px]">
    <aside x-ref="fieldLibrary" class="rounded-xl border border-border bg-surface flex flex-col min-h-0 overflow-hidden">
        <header class="p-4 border-b border-border"><h2 class="font-semibold text-sm text-ink">Add fields</h2><p class="text-[11px] text-muted mt-1">Click to add, or drag into your form.</p><x-text-input type="search" variant="compact" class="mt-3" x-model="fieldSearch" placeholder="Find a field…" aria-label="Find a field type" /></header>
        <div class="p-3 space-y-4 overflow-y-auto max-h-80 xl:max-h-none flex-1">
            @foreach(['Contact details'=>['name','mobile','email','phone','url'], 'Questions & choices'=>['text','textarea','number','select','radio','checkboxes','date','time','file','consent'], 'Layout & extras'=>['heading','paragraph','divider','hidden']] as $group=>$types)
                <div><h3 class="text-[10px] font-semibold uppercase tracking-wide text-muted mb-2">{{ $group }}</h3><div class="grid grid-cols-2 xl:grid-cols-1 gap-1.5">
                    @foreach($types as $type)
                        @php($label=\App\Support\CustomFormSchema::TYPES[$type])
                        <x-ui.button variant="secondary" class="w-full flex items-center gap-2 !text-left !px-2.5 !py-2 !text-xs !shadow-none" draggable="true" x-show="!fieldSearch || @js(strtolower($label)).includes(fieldSearch.toLowerCase())" @dragstart="dragType='{{ $type }}';dragIndex=null;$event.dataTransfer.effectAllowed='copy'" @dragend="dragType=''" wire:click="addField('{{ $type }}')" wire:loading.attr="disabled" wire:target="addField">
                            <span class="flex items-center justify-center w-6 h-6 rounded bg-primary/5 text-primary font-semibold text-[10px] shrink-0" aria-hidden="true">{{ ['name'=>'Aa','mobile'=>'#','email'=>'@','phone'=>'#','url'=>'↗','text'=>'T','textarea'=>'¶','number'=>'123','select'=>'⌄','radio'=>'◉','checkboxes'=>'☑','date'=>'31','time'=>'◷','file'=>'+','consent'=>'✓','heading'=>'H','paragraph'=>'¶','divider'=>'—','hidden'=>'···'][$type] }}</span><span>{{ $label }}</span>
                        </x-ui.button>
                    @endforeach
                </div></div>
            @endforeach
            <p x-show="fieldSearch" class="text-[11px] text-muted">Clear the search to see all field types.</p>
        </div>
    </aside>

    <section class="rounded-xl border border-border bg-canvas flex flex-col min-w-0 min-h-0 overflow-hidden" @dragover.prevent @drop.prevent="if(dragType){$wire.addField(dragType);dragType=''}">
        <header class="flex justify-between items-start gap-2 p-4 border-b border-border bg-surface"><div><h2 class="font-semibold text-sm text-ink">Your form</h2><p class="text-[11px] text-muted mt-1">Select a field to edit it. Drag to reorder, or use the arrow buttons.</p></div><span class="shrink-0 rounded-full bg-canvas px-2 py-1 text-[10px] text-muted">{{ count($schema['fields']) }} fields</span></header>
        <div class="p-3 sm:p-5 overflow-y-auto flex-1">
            <div class="rounded-xl border border-border bg-surface p-4 sm:p-5 max-w-3xl mx-auto shadow-2xs">
                <h3 class="font-semibold text-ink">{{ $schema['name'] ?: 'Untitled form' }}</h3>@if($schema['description'])<p class="text-xs text-muted mt-1 whitespace-pre-wrap">{{ $schema['description'] }}</p>@endif
                <div class="grid grid-cols-2 gap-2 mt-4">
                    @forelse($schema['fields'] as $i=>$field)
                        <div wire:key="canvas-{{ $i }}-{{ $field['key'] }}" role="button" tabindex="0" aria-label="Edit {{ $field['label'] }}" aria-pressed="{{ $selected===$i?'true':'false' }}" wire:click="selectField({{ $i }})" @keydown.enter.self.prevent="$wire.selectField({{ $i }})" @keydown.space.self.prevent="$wire.selectField({{ $i }})" draggable="true" @dragstart.stop="dragIndex={{ $i }};dragType='';$event.dataTransfer.effectAllowed='move'" @dragend="dragIndex=null" @dragover.prevent.stop @drop.prevent.stop="if(dragIndex!==null){$wire.moveField(dragIndex,{{ $i }});dragIndex=null}else if(dragType){$wire.addField(dragType);dragType=''}" class="{{ $field['column']==2 ? 'col-span-2 sm:col-span-1' : 'col-span-2' }} min-w-0 rounded-lg border p-3 cursor-pointer transition focus:outline-none focus:ring-2 focus:ring-primary/30 {{ $selected===$i ? 'border-primary bg-primary/5' : 'border-transparent hover:border-border hover:bg-canvas/50' }}">
                            <div class="flex items-center justify-between gap-2 mb-2"><span class="text-[10px] text-muted inline-flex gap-1.5 items-center"><span aria-hidden="true">⠿</span>{{ \App\Support\CustomFormSchema::TYPES[$field['type']] }}@if($field['step']>1) · Step {{ $field['step'] }}@endif</span>@if($selected===$i)<span class="text-[10px] text-primary font-semibold">Editing</span>@endif</div>
                            @if($field['section'])<p class="text-[11px] font-semibold text-muted mb-2">{{ $field['section'] }}</p>@endif
                            @include('custom-forms.editor.field-preview')
                            @if($selected===$i)
                            <div class="flex justify-between flex-wrap gap-2 mt-3 pt-2 border-t border-primary/10" @click.stop>
                                <div class="flex gap-1"><x-ui.button variant="secondary" class="!px-2 !py-1 !text-[11px] !shadow-none" :disabled="$i===0" wire:click.stop="moveField({{ $i }},{{ $i-1 }})" aria-label="Move {{ $field['label'] }} up">↑</x-ui.button><x-ui.button variant="secondary" class="!px-2 !py-1 !text-[11px] !shadow-none" :disabled="$i===count($schema['fields'])-1" wire:click.stop="moveField({{ $i }},{{ $i+1 }})" aria-label="Move {{ $field['label'] }} down">↓</x-ui.button></div>
                                <div class="flex gap-1"><x-ui.button variant="secondary" class="inline-flex items-center gap-1 !px-2 !py-1 !text-[11px] !shadow-none" wire:click.stop="duplicateField({{ $i }})"><x-ui.team-icon name="copy" class="!w-3 !h-3" />Duplicate</x-ui.button><x-ui.button variant="secondary" class="inline-flex items-center gap-1 !px-2 !py-1 !text-[11px] !shadow-none !text-danger" wire:click.stop="deleteField({{ $i }})"><x-ui.team-icon name="remove" class="!w-3 !h-3" />Remove</x-ui.button></div>
                            </div>@endif
                        </div>
                    @empty<div class="col-span-2 rounded-xl border border-dashed border-border p-8 text-center"><x-ui.team-icon name="add" class="mx-auto !w-6 !h-6 text-primary mb-2" /><h3 class="text-sm font-semibold">Your form starts here</h3><p class="text-xs text-muted mt-1">Choose a field from Add fields to get started.</p></div>@endforelse
                </div>
                <div class="pt-4 mt-3 border-t border-border"><span class="inline-flex rounded-lg bg-primary px-4 py-2 text-xs text-white" aria-hidden="true">{{ $schema['design']['button_text'] }}</span><p class="text-[10px] text-muted mt-2">Form layout preview. Use Appearance to test the interactive form.</p></div>
            </div>
            <div class="text-center mt-4"><x-ui.button variant="secondary" wire:click="addField('text')" class="inline-flex items-center gap-1.5 !text-xs !shadow-none"><x-ui.team-icon name="add" />Add a text field</x-ui.button></div>
        </div>
    </section>
    @include('custom-forms.editor.properties')
</div>
