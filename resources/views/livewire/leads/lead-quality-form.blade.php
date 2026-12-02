<div>
    <x-modal name="lead-quality-feedback" wire:model.live="showModal" :show="$showModal" maxWidth="3xl">
        <form wire:submit="submit" class="flex flex-col max-h-[calc(100dvh-2rem)]">
            <header class="px-5 py-4 border-b border-border flex items-start justify-between gap-3 shrink-0">
                <div><h2 class="text-lg font-bold text-ink">Quick Lead Feedback</h2><p class="text-xs text-muted mt-1">Record the conversation and next step in seconds.</p></div>
                <x-ui.button variant="secondary" wire:click="$set('showModal', false)" class="!p-2" aria-label="Close feedback"><x-ui.team-icon name="close" /></x-ui.button>
            </header>
            <div class="p-4 sm:p-5 space-y-4 overflow-y-auto min-h-0">
                @if($lead = $this->currentLead)
                    @php
                        $historyCount = $lead->qualityFeedbacks()->where('organization_id', auth()->user()->organization_id)->count();
                        $projectName = $lead->project?->name;
                    @endphp
                    <div class="flex items-center gap-3 rounded-lg border border-border bg-canvas p-3">
                        <span class="w-10 h-10 rounded-full bg-surface border border-border text-primary flex items-center justify-center font-bold shrink-0">{{ mb_substr($lead->name, 0, 1) }}</span>
                        <div class="min-w-0 flex-1"><h3 class="text-sm font-bold text-ink truncate">{{ $lead->name }}</h3><p class="text-xs text-muted truncate">{{ $lead->lead_code }} @if($projectName)&middot; {{ $projectName }}@endif</p></div>
                        <x-ui.badge :status="$lead->current_stage">{{ ucwords(str_replace('_', ' ', $lead->current_stage)) }}</x-ui.badge>
                    </div>
                @endif

                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold text-ink mb-2">What was the outcome of the call?</legend>
                    <div class="grid grid-cols-6 sm:grid-cols-5 gap-2">
                        @foreach(['no_response' => ['No Response', 'phone'], 'interested' => ['Interested', 'check'], 'not_interested' => ['Not Interested', 'remove'], 'site_deal' => ['Site Visit / Deal', 'calendar'], 'quality_issue' => ['Quality Issue', 'alert']] as $key => [$label, $icon])
                            <x-ui.button variant="secondary" wire:click="selectOutcome('{{ $key }}')" :aria-pressed="$this->outcome === $key ? 'true' : 'false'"
                                class="relative flex flex-col items-center justify-center gap-2 !px-2 !py-3 !text-xs !shadow-none {{ in_array($key, ['site_deal', 'quality_issue']) ? 'col-span-3 sm:col-span-1' : 'col-span-2 sm:col-span-1' }} {{ $this->outcome === $key ? '!border-primary !bg-canvas ring-1 ring-primary !text-primary' : 'text-muted' }}">
                                <svg class="w-6 h-6 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    @if($icon === 'phone')<path d="M22 16.9v3a2 2 0 01-2.2 2A19.8 19.8 0 012 4.2 2 2 0 014 2h3a2 2 0 012 1.7c.1 1 .4 2 .7 2.9a2 2 0 01-.5 2.1L8 10a16 16 0 006 6l1.3-1.2a2 2 0 012.1-.5c.9.3 1.9.6 2.9.7a2 2 0 011.7 1.9z" />
                                    @elseif($icon === 'check')<path d="M7 10v11H3V10zm0 0 5-8a3 3 0 013 3l-1 5h5a2 2 0 012 2l-2 8H7" />
                                    @elseif($icon === 'remove')<path d="M7 14V3H3v11zm0 0 5 8a3 3 0 003-3l-1-5h5a2 2 0 002-2l-2-8H7" />
                                    @elseif($icon === 'calendar')<path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 012 2v14H3V6a2 2 0 012-2zM9 15l2 2 4-4" />
                                    @else<path d="m12 3 10 18H2L12 3zm0 6v5m0 3h.01" />@endif
                                </svg>
                                <span>{{ $label }}</span>
                                @if($this->outcome === $key)<span class="absolute top-1 right-1"><x-ui.team-icon name="check" class="!w-3 !h-3" /></span>@endif
                            </x-ui.button>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div><x-input-label for="quality-feedback-category" value="Feedback Category" class="!text-xs mb-1.5" /><x-ui.themed-select id="quality-feedback-category" wire:model.live="category" :options="['' => 'Select category'] + \App\Support\LeadQualityCatalog::CATEGORIES" /><x-input-error :messages="$errors->get('category')" /></div>
                    <div><x-input-label for="quality-feedback-type" value="Specific Feedback" class="!text-xs mb-1.5" /><x-ui.themed-select id="quality-feedback-type" wire:model.live="type" :disabled="$category === ''" :options="['' => 'Select feedback'] + (\App\Support\LeadQualityCatalog::GROUPS[$category] ?? [])" :wire:key="'quality-type-'.$category" searchable /><x-input-error :messages="$errors->get('type')" /></div>
                </div>
                @if($category)
                    @php
                        $choices = \App\Support\LeadQualityCatalog::GROUPS[$category] ?? [];
                        if ($category === 'positive') $choices = array_filter($choices, fn ($key) => $this->outcome === 'site_deal' ? in_array($key, \App\Livewire\Leads\LeadQualityForm::DEAL_TYPES) : !in_array($key, \App\Livewire\Leads\LeadQualityForm::DEAL_TYPES), ARRAY_FILTER_USE_KEY);
                        $choices = array_slice($choices, 0, 6, true);
                        if ($type && !isset($choices[$type])) $choices = [$type => \App\Models\LeadQualityFeedback::TYPES[$type] ?? $type] + array_slice($choices, 0, 5, true);
                    @endphp
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" aria-label="Quick feedback choices">
                        @foreach($choices as $key => $label)<x-ui.button variant="secondary" wire:click="$set('type', '{{ $key }}')" :aria-pressed="$type === $key ? 'true' : 'false'" class="!text-xs !px-2 !py-1.5 !shadow-none {{ $type === $key ? '!border-primary !text-primary !bg-canvas' : '' }}">{{ $label }}</x-ui.button>@endforeach
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 border-t border-border pt-4">
                    <div class="space-y-2"><x-input-label for="quality-next-followup" value="Next Follow-up (optional)" class="!text-xs" />
                        <div class="flex flex-wrap gap-1.5">@foreach([0 => 'Today', 1 => 'Tomorrow', 3 => 'After 3 Days'] as $days => $label)<x-ui.button variant="secondary" wire:click="setFollowup({{ $days }})" class="!px-2 !py-1 !text-xs !shadow-none {{ $nextFollowupDate === now()->addDays($days)->format('Y-m-d') ? '!border-primary !text-primary !bg-canvas' : '' }}">{{ $label }}</x-ui.button>@endforeach</div>
                        <x-text-input id="quality-next-followup" type="date" wire:model.live="nextFollowupDate" class="w-full border px-3 py-2" /><x-input-error :messages="$errors->get('nextFollowupDate')" />
                    </div>
                    <div x-data="{ remarks: $wire.entangle('remarks') }"><x-input-label for="quality-feedback-remarks" value="Remarks (optional)" class="!text-xs mb-1.5" />
                        <x-text-input as="textarea" id="quality-feedback-remarks" x-model="remarks" rows="3" maxlength="2000" placeholder="Add discussion details..." class="resize-y border px-3 py-2" /><p class="text-right text-[10px] text-muted mt-1"><span x-text="(remarks || '').length"></span>/2000</p><x-input-error :messages="$errors->get('remarks')" />
                    </div>
                </div>
                <p class="text-[11px] text-muted">Indicative estimate: {{ \App\Support\LeadQualityCatalog::probability($type) === null ? 'Unknown' : \App\Support\LeadQualityCatalog::probability($type).'%' }}. Estimates are not historical conversion rates. Feedback does not change lead stage, validity or replacement eligibility. The date does not schedule a task.</p>
            </div>
            <footer class="px-4 sm:px-5 py-4 border-t border-border shrink-0 flex flex-wrap items-center gap-2">
                <x-ui.button variant="secondary" wire:click="viewHistory" class="!text-xs !shadow-none sm:mr-auto" wire:loading.attr="disabled">View Past Feedback ({{ $historyCount ?? 0 }})</x-ui.button>
                <x-ui.button variant="secondary" wire:click="$set('showModal', false)" class="!text-xs">Cancel</x-ui.button>
                <x-ui.button variant="secondary" type="submit" wire:loading.attr="disabled" wire:target="submit,submitAndNext" class="!text-xs">Save Feedback</x-ui.button>
                <x-ui.button wire:click="submitAndNext" wire:loading.attr="disabled" wire:target="submit,submitAndNext" class="!text-xs flex-1 sm:flex-none" title="Save and open the next older authorized lead in this campaign">Save &amp; Next Lead &rarr;</x-ui.button>
            </footer>
        </form>
    </x-modal>
</div>
