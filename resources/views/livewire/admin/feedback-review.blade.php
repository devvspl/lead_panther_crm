<div class="space-y-5">
    <div><h1 class="text-xl font-bold text-ink">Feedback Review</h1><p class="text-sm text-muted mt-1">Review suggestions, issues and feature requests from CRM users.</p></div>
    <x-ui.advanced-table :columns="$this->tableColumns()" :rows="$feedbackRows" :visibleColumns="$visibleColumns" :sortField="$sortField" :sortDirection="$sortDirection"
        :quickFilters="collect(['all' => 'All'] + \App\Models\Feedback::STATUSES)->map(fn($label, $key) => ['key' => $key, 'label' => $label])->values()->all()"
        :activeStatus="$statusFilter" :filterCount="$this->activeFilterCount" searchPlaceholder="Search code, user, subject or details..." emptyTitle="No Feedback Found" emptyMessage="Submitted feedback will appear here. Try changing your filters.">
        <x-slot name="filters">
            <div><x-input-label for="feedback-type-filter" value="Feedback Type" class="!text-xs mb-1.5" /><x-ui.themed-select id="feedback-type-filter" wire:model.live="columnFilters.type" searchable><option value="">All Types</option>@foreach(\App\Models\Feedback::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-ui.themed-select></div>
            <div><x-input-label for="feedback-date-from" value="Submitted From" class="!text-xs mb-1.5" /><x-text-input id="feedback-date-from" type="date" variant="compact" wire:model.live="columnFilters.from" /></div>
            <div><x-input-label for="feedback-date-to" value="Submitted To" class="!text-xs mb-1.5" /><x-text-input id="feedback-date-to" type="date" variant="compact" wire:model.live="columnFilters.to" /></div>
        </x-slot>
        <x-slot name="action"><x-ui.button variant="secondary" wire:click="exportExcel" wire:loading.attr="disabled">Export Feedback</x-ui.button></x-slot>
    </x-ui.advanced-table>
    <x-modal name="feedback-review-details" wire:model.live="showDetails" :show="$showDetails" maxWidth="2xl">
        @if($showDetails && ($feedback = $this->selectedFeedback))
            <form wire:submit="saveStatus" class="flex flex-col max-h-[calc(100dvh-4rem)]">
                <header class="px-5 py-4 border-b border-border flex justify-between gap-3"><div><h2 class="font-bold text-ink">{{ $feedback->code }}</h2><p class="text-xs text-muted">{{ \App\Models\Feedback::TYPES[$feedback->type] }}</p></div><x-ui.button variant="secondary" wire:click="$set('showDetails', false)" aria-label="Close feedback details" class="!p-2">&times;</x-ui.button></header>
                <div class="p-5 space-y-4 overflow-y-auto min-h-0">
                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div><dt class="text-muted">Submitted By</dt><dd class="font-semibold text-ink mt-1">{{ $feedback->submitted_name }} &middot; {{ $feedback->submitted_user_code }}</dd><dd class="text-muted break-all">{{ $feedback->submitted_email }}</dd></div>
                        <div><dt class="text-muted">User Role</dt><dd class="text-ink mt-1">{{ $feedback->submitted_role }}</dd></div>
                        <div><dt class="text-muted">Submitted Date</dt><dd class="text-ink mt-1">{{ $feedback->created_at->format('d M Y, H:i T') }}</dd></div>
                        <div><dt class="text-muted">Status</dt><dd class="text-ink mt-1">{{ \App\Models\Feedback::STATUSES[$feedback->status] }}</dd></div>
                    </dl>
                    <div><h3 class="text-sm font-semibold text-ink">{{ $feedback->subject }}</h3><p class="mt-2 text-sm text-ink whitespace-pre-wrap break-words">{{ $feedback->description }}</p></div>
                    <div class="text-xs"><span class="text-muted">Submitted From</span><p class="mt-1 text-ink break-all">{{ $feedback->page_url }}</p></div>
                    @if($feedback->attachment_path)<a href="{{ route('admin.feedback.attachment', $feedback) }}" class="text-xs font-semibold text-primary underline">Download attachment: {{ $feedback->attachment_name }}</a>@endif
                    <div><x-input-label for="feedback-review-status" value="Update Status" class="!text-xs mb-1.5" /><x-ui.themed-select id="feedback-review-status" wire:model="reviewStatus">@foreach(\App\Models\Feedback::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-ui.themed-select><x-input-error :messages="$errors->get('reviewStatus')" class="mt-1" /></div>
                    @if($feedback->reviewed_at)<p class="text-[11px] text-muted">Last reviewed by {{ $feedback->reviewer?->name ?? 'Former user' }} on {{ $feedback->reviewed_at->format('d M Y, H:i T') }}</p>@endif
                </div>
                <footer class="px-5 py-4 border-t border-border flex justify-end gap-2"><x-ui.button variant="secondary" wire:click="$set('showDetails', false)">Close</x-ui.button><x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveStatus">Save Status</x-ui.button></footer>
            </form>
        @endif
    </x-modal>
</div>
