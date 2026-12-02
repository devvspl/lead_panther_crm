<div class="space-y-5">
    <div><h2 class="text-lg font-bold text-ink">Lead Quality Report</h2><p class="text-xs text-muted">Latest feedback per lead and recipient organization. Contact Pending includes call/disposition feedback, not invalid leads. Reviewed means any feedback received. Dates filter lead creation. Invalid reports require verification; no replacement is implied.</p></div>
    <div class="max-w-xs"><x-input-label value="Group By" /><x-ui.themed-select wire:model.live="groupBy" :options="['organization' => 'Client / Organization', 'project' => 'Project', 'campaign' => 'Campaign']" /></div>
    <x-ui.advanced-table :columns="$this->tableColumns()" :rows="$rows" :visibleColumns="$visibleColumns" :filterCount="$this->activeFilterCount" :showQuickFilters="false" searchPlaceholder="Search group...">
        <x-slot name="filters">
            @foreach(['organization' => $organizations, 'project' => $projects, 'campaign' => $campaigns] as $key => $options)<div><x-input-label :value="ucfirst($key)" /><x-ui.themed-select wire:model.live="columnFilters.{{ $key }}" :options="['' => 'All'] + $options->all()" searchable /></div>@endforeach
            <div><x-input-label value="Leads From" /><x-text-input type="date" wire:model.live="columnFilters.from" /></div><div><x-input-label value="Leads To" /><x-text-input type="date" wire:model.live="columnFilters.to" /></div>
        </x-slot>
        <x-slot name="action"><x-ui.export-button target="exportExcel" /></x-slot>
    </x-ui.advanced-table>
</div>
