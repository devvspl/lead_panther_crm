<x-ui.dropdown align="right" width="56">
    <x-slot name="trigger">
        <x-ui.button variant="secondary" class="inline-flex items-center justify-center gap-1.5 h-8 !px-2.5 !text-xs !font-semibold" aria-label="Actions for {{ $r->name }}">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </x-ui.button>
    </x-slot>
    <x-slot name="content">
        <x-dropdown-link class="!text-xs" :href="route('admin.custom-forms.edit',$r)">Edit</x-dropdown-link>
        <x-dropdown-link class="!text-xs" :href="route('admin.custom-forms.preview',$r)" target="_blank">Preview</x-dropdown-link>
        @if($r->published_schema)
            <x-ui.button variant="secondary" class="w-full !border-0 !shadow-none !rounded-none !text-xs !text-left" wire:click="embed({{ $r->id }})">Embed</x-ui.button>
            <x-ui.button variant="secondary" class="w-full !border-0 !shadow-none !rounded-none !text-xs !text-left" wire:click="toggle({{ $r->id }})">{{ $r->status === 'published' ? 'Deactivate' : 'Activate' }}</x-ui.button>
        @endif
        <x-dropdown-link class="!text-xs" :href="route('admin.custom-forms.submissions',['form'=>$r->id])">Submissions</x-dropdown-link>
        <x-ui.button variant="secondary" class="w-full !border-0 !shadow-none !rounded-none !text-xs !text-left" wire:click="duplicate({{ $r->id }})">Duplicate</x-ui.button>
        <div class="border-t border-border my-1"></div>
        <x-ui.button variant="secondary" class="w-full !border-0 !shadow-none !rounded-none !text-xs !text-left !text-danger" wire:confirm="Delete this form? Public access will stop. Existing submission history will be preserved." wire:click="delete({{ $r->id }})">Delete</x-ui.button>
    </x-slot>
</x-ui.dropdown>
