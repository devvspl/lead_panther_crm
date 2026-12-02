<div class="space-y-5">
    <div><h1 class="text-xl font-bold text-ink">Lead Quality Feedback Review</h1><p class="text-sm text-muted mt-1">All submitted assessments, including previous feedback when updated.</p></div>
    <details class="bg-surface rounded-card border border-border p-4"><summary class="text-sm font-semibold text-ink cursor-pointer">Configure Indicative Conversion Estimates</summary>
        <p class="text-xs text-muted my-3">Initial estimates, not historical conversion rates. Blank means Unknown. Changes apply to new submissions; historical snapshots are retained. No-contact responses remain Unknown.</p>
        <form wire:submit="saveProbabilities" class="space-y-4"><div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @foreach(\App\Models\LeadQualityFeedback::TYPES as $key => $label)
                @if(!in_array($key, ['ringing_not_responding', 'not_reachable', 'call_not_picked']))<div><x-input-label :value="$label.' (%)'" /><x-text-input type="number" min="0" max="100" wire:model="probabilities.{{ $key }}" placeholder="Unknown" variant="compact" /><x-input-error :messages="$errors->get('probabilities.'.$key)" /></div>@endif
            @endforeach
        </div><x-ui.button type="submit" wire:loading.attr="disabled">Save Estimates</x-ui.button></form>
    </details>
    <x-ui.advanced-table :columns="$this->tableColumns()" :rows="$rows" :visibleColumns="$visibleColumns" :sortField="$sortField" :sortDirection="$sortDirection" searchPlaceholder="Search lead, user or remarks..." emptyTitle="No Lead Quality Feedback" emptyMessage="Feedback submitted by clients and their teams will appear here.">
        <x-slot name="filters">
            <div><x-input-label value="Feedback Category" /><x-ui.themed-select wire:model.live="columnFilters.category" :options="['' => 'All Categories'] + \App\Support\LeadQualityCatalog::CATEGORIES" /></div>
            @foreach(['organization' => ['Organization', $organizations], 'project' => ['Project', $projects], 'team' => ['Team', $teams], 'type' => ['Feedback Type', \App\Models\LeadQualityFeedback::TYPES]] as $key => [$label, $options])
                <div><x-input-label :value="$label" class="!text-xs mb-1.5" /><x-ui.themed-select wire:model.live="columnFilters.{{ $key }}" searchable><option value="">All</option>@foreach($options as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-ui.themed-select></div>
            @endforeach
            <div><x-input-label value="From" class="!text-xs mb-1.5" /><x-text-input type="date" wire:model.live="columnFilters.from" variant="compact" /></div>
            <div><x-input-label value="To" class="!text-xs mb-1.5" /><x-text-input type="date" wire:model.live="columnFilters.to" variant="compact" /></div>
        </x-slot>
        <x-slot name="action"><x-ui.button variant="secondary" wire:click="exportExcel" wire:loading.attr="disabled">Export Feedback</x-ui.button></x-slot>
    </x-ui.advanced-table>
</div>
