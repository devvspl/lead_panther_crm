<div>
    <x-modal name="lead-quality-feedback" wire:model.live="showModal" :show="$showModal" maxWidth="lg">
        <form wire:submit="submit" class="flex flex-col max-h-[calc(100dvh-4rem)]">
            <header class="px-5 py-4 border-b border-border"><h2 class="font-bold text-ink">Lead Quality Feedback</h2><p class="text-xs text-muted mt-1">Share your assessment. Previous feedback is retained in history.</p></header>
            <div class="p-5 space-y-4 overflow-y-auto">
                <div><x-input-label for="quality-feedback-type" value="Feedback Type" class="mb-1.5" />
                    <x-ui.themed-select id="quality-feedback-type" wire:model="type" searchable><option value="">Select feedback</option>@foreach(\App\Models\LeadQualityFeedback::TYPES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-ui.themed-select>
                    <x-input-error :messages="$errors->get('type')" class="mt-1" /></div>
                <div><x-input-label for="quality-feedback-remarks" value="Remarks (optional)" class="mb-1.5" />
                    <textarea id="quality-feedback-remarks" wire:model="remarks" rows="4" maxlength="2000" class="w-full rounded-lg border-border bg-surface text-ink text-sm focus:border-primary focus:ring-primary"></textarea>
                    <x-input-error :messages="$errors->get('remarks')" class="mt-1" /></div>
            </div>
            <footer class="px-5 py-4 border-t border-border flex justify-end gap-2"><x-ui.button variant="secondary" wire:click="$set('showModal', false)">Cancel</x-ui.button><x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit">Submit</x-ui.button></footer>
        </form>
    </x-modal>
</div>
