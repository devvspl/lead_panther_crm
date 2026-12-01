<div class="space-y-5">
    <div><h1 class="text-xl font-bold text-ink">Lead Quality Feedback Review</h1><p class="text-sm text-muted mt-1">All submitted assessments, including previous feedback when updated.</p></div>
    <x-ui.advanced-table :columns="$this->tableColumns()" :rows="$rows" :visibleColumns="$visibleColumns" :sortField="$sortField" :sortDirection="$sortDirection" searchPlaceholder="Search lead, user or remarks..." emptyTitle="No Lead Quality Feedback" emptyMessage="Feedback submitted by clients and their teams will appear here.">
        <x-slot name="filters">
            @foreach(['organization' => ['Organization', $organizations], 'project' => ['Project', $projects], 'team' => ['Team', $teams], 'type' => ['Feedback Type', \App\Models\LeadQualityFeedback::TYPES]] as $key => [$label, $options])
                <div><x-input-label :value="$label" class="!text-xs mb-1.5" /><x-ui.themed-select wire:model.live="columnFilters.{{ $key }}" searchable><option value="">All</option>@foreach($options as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-ui.themed-select></div>
            @endforeach
            <div><x-input-label value="From" class="!text-xs mb-1.5" /><x-text-input type="date" wire:model.live="columnFilters.from" variant="compact" /></div>
            <div><x-input-label value="To" class="!text-xs mb-1.5" /><x-text-input type="date" wire:model.live="columnFilters.to" variant="compact" /></div>
        </x-slot>
        <x-slot name="action"><x-ui.button variant="secondary" wire:click="exportExcel" wire:loading.attr="disabled">Export Feedback</x-ui.button></x-slot>
    </x-ui.advanced-table>
</div>
