<div class="{{ ($inline ?? false) ? 'contents' : 'grid grid-cols-1 sm:grid-cols-2 gap-3 max-w-2xl' }}">
    <div><x-input-label value="Feedback Category" class="!text-xs mb-1.5" /><x-ui.themed-select wire:model.live="qualityCategoryFilter" :options="['' => 'All Categories'] + \App\Support\LeadQualityCatalog::CATEGORIES" /></div>
    <div><x-input-label value="Feedback Type" class="!text-xs mb-1.5" /><x-ui.themed-select wire:model.live="qualityFilter" :options="['' => 'All Feedback'] + ($qualityCategoryFilter ? (\App\Support\LeadQualityCatalog::GROUPS[$qualityCategoryFilter] ?? []) : \App\Models\LeadQualityFeedback::TYPES)" :wire:key="'quality-filter-type-'.$qualityCategoryFilter" searchable /></div>
</div>
