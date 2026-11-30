<div x-data="{}">
    @if(\App\Support\FeedbackAccess::submit(auth()->user()))
        <button type="button" x-on:click="$wire.open(window.location.href)" aria-label="Give Feedback"
            class="fixed right-0 top-1/2 -translate-y-1/2 z-40 rounded-l-xl border border-primary/20 bg-primary text-white px-2.5 py-4 shadow-lg focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
            style="writing-mode: vertical-rl;">
            <span class="text-xs font-semibold tracking-wide">Feedback</span>
        </button>
        <x-modal name="feedback-submission" wire:model.live="showModal" :show="$showModal" maxWidth="2xl">
            <form wire:submit="submit" class="flex flex-col max-h-[calc(100dvh-4rem)]">
                <header class="px-5 sm:px-6 py-4 border-b border-border flex items-center justify-between gap-3">
                    <div><h2 class="text-lg font-bold text-ink">Give Feedback</h2><p class="text-xs text-muted mt-1">Help us improve Lead Panther CRM.</p></div>
                    <x-ui.button variant="secondary" wire:click="$set('showModal', false)" aria-label="Close feedback form" class="!p-2">&times;</x-ui.button>
                </header>
                <div class="p-5 sm:p-6 space-y-4 overflow-y-auto min-h-0">
                    <fieldset>
                        <legend class="text-xs font-semibold text-ink mb-2">Feedback Type <span class="text-danger">*</span></legend>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            @foreach(\App\Models\Feedback::TYPES as $key => $label)
                                <label class="flex items-center gap-2 rounded-lg border px-3 py-3 text-xs cursor-pointer {{ $type === $key ? 'border-primary bg-primary/5 text-primary' : 'border-border text-ink' }}">
                                    <input type="radio" wire:model.live="type" value="{{ $key }}" class="text-primary border-border focus:ring-primary"><span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error :messages="$errors->get('type')" class="mt-1" />
                    </fieldset>
                    <div>
                        <x-input-label for="feedback-subject" value="Subject *" class="!text-xs mb-1.5" />
                        <x-text-input id="feedback-subject" wire:model="subject" maxlength="200" required placeholder="Enter a short title for your feedback" class="w-full !text-sm" />
                        <x-input-error :messages="$errors->get('subject')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="feedback-details" value="Details *" class="!text-xs mb-1.5" />
                        <x-text-input as="textarea" id="feedback-details" wire:model.live.debounce.300ms="description" rows="5" maxlength="1000" required placeholder="Tell us more about your feedback..." class="resize-y" />
                        <p class="mt-1 text-right text-[11px] text-muted">{{ mb_strlen($description) }} / 1000</p>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="feedback-attachment" value="Attach File (Optional)" class="!text-xs mb-1.5" />
                        <x-text-input id="feedback-attachment" type="file" wire:model="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx" class="w-full !text-xs p-2" />
                        <p class="text-[11px] text-muted mt-1">Max 5 MB &middot; JPG, PNG, PDF, Word or Excel</p>
                        <p wire:loading wire:target="attachment" class="text-xs text-primary" role="status">Uploading attachment&hellip;</p>
                        <x-input-error :messages="$errors->get('attachment')" class="mt-1" />
                    </div>
                </div>
                <footer class="border-t border-border px-5 sm:px-6 py-4 flex justify-end gap-2">
                    <x-ui.button variant="secondary" wire:click="$set('showModal', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submit,attachment" class="disabled:opacity-50"><span wire:loading.remove wire:target="submit">Submit Feedback</span><span wire:loading wire:target="submit">Submitting&hellip;</span></x-ui.button>
                </footer>
            </form>
        </x-modal>
    @endif
</div>
