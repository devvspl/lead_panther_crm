<div>
    <x-modal name="lead-quality-feedback" wire:model.live="showModal" :show="$showModal" maxWidth="3xl" :bodyScroll="true">
        <form wire:submit="submit" class="flex flex-col flex-1 min-h-0 overflow-hidden">
            @php
                $lead = $this->currentLead;
                $historyCount = $lead ? $lead->qualityFeedbacks()->where('organization_id', auth()->user()->organization_id)->count() : 0;
                $assignmentStatus = $lead
                    ? ($lead->assigned_to ? 'Assigned' : ($lead->delivered_at ? 'Delivered' : 'Unassigned'))
                    : null;
                $assignmentColor = match ($assignmentStatus) {
                    'Assigned' => 'green',
                    'Delivered' => 'blue',
                    default => 'amber',
                };
            @endphp
            <header class="px-4 sm:px-5 py-3.5 border-b border-border shrink-0 space-y-2.5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold text-ink">Quick Lead Feedback</h2>
                        <p class="text-xs text-muted mt-0.5">Record the conversation and next step in seconds.</p>
                    </div>
                    <x-ui.button variant="secondary" wire:click="$set('showModal', false)" class="!p-2 shrink-0" aria-label="Close feedback"><x-ui.team-icon name="close" /></x-ui.button>
                </div>
                @if($lead)
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1.5 rounded-lg border border-border bg-canvas px-3 py-2">
                        <span class="text-sm font-bold text-ink truncate">{{ $lead->name }}</span>
                        <span class="text-xs font-mono font-medium text-muted bg-surface border border-border rounded px-1.5 py-0.5">{{ $lead->lead_code }}</span>
                        <x-ui.badge :color="$assignmentColor" class="ml-auto">{{ $assignmentStatus }}</x-ui.badge>
                    </div>
                @endif
            </header>
            <div class="p-4 sm:p-5 space-y-4 overflow-y-auto min-h-0 flex-1">

                <fieldset class="space-y-2">
                    <legend class="text-xs font-semibold text-ink mb-2">What was the outcome of the call?</legend>
                    @php
                        $outcomeStyles = [
                            'no_response' => [
                                'label' => 'No Response',
                                'icon' => 'phone',
                                'idle' => '!bg-slate-50/70 !border-slate-200 !text-slate-700 hover:!bg-slate-100/80 hover:!border-slate-300',
                                'active' => '!bg-slate-100 !border-slate-500 !text-slate-900 ring-1 ring-slate-400',
                                'icon_idle' => 'text-slate-500',
                                'icon_active' => 'text-slate-700',
                            ],
                            'interested' => [
                                'label' => 'Interested',
                                'icon' => 'check',
                                'idle' => '!bg-emerald-50/60 !border-emerald-200 !text-emerald-800 hover:!bg-emerald-50 hover:!border-emerald-300',
                                'active' => '!bg-emerald-100/80 !border-emerald-500 !text-emerald-900 ring-1 ring-emerald-500',
                                'icon_idle' => 'text-emerald-600',
                                'icon_active' => 'text-emerald-700',
                            ],
                            'not_interested' => [
                                'label' => 'Not Interested',
                                'icon' => 'remove',
                                'idle' => '!bg-red-50/60 !border-red-200 !text-red-800 hover:!bg-red-50 hover:!border-red-300',
                                'active' => '!bg-red-100/80 !border-red-500 !text-red-900 ring-1 ring-red-500',
                                'icon_idle' => 'text-red-600',
                                'icon_active' => 'text-red-700',
                            ],
                            'site_deal' => [
                                'label' => 'Site Visit / Deal',
                                'icon' => 'calendar',
                                'idle' => '!bg-blue-50/60 !border-blue-200 !text-blue-800 hover:!bg-blue-50 hover:!border-blue-300',
                                'active' => '!bg-blue-100/80 !border-blue-500 !text-blue-900 ring-1 ring-blue-500',
                                'icon_idle' => 'text-blue-600',
                                'icon_active' => 'text-blue-700',
                            ],
                            'quality_issue' => [
                                'label' => 'Quality Issue',
                                'icon' => 'alert',
                                'idle' => '!bg-orange-50/60 !border-orange-200 !text-orange-800 hover:!bg-orange-50 hover:!border-orange-300',
                                'active' => '!bg-orange-100/80 !border-orange-500 !text-orange-900 ring-1 ring-orange-500',
                                'icon_idle' => 'text-orange-600',
                                'icon_active' => 'text-orange-700',
                            ],
                        ];
                    @endphp
                    <div class="grid grid-cols-6 sm:grid-cols-5 gap-2">
                        @foreach($outcomeStyles as $key => $style)
                            @php $isActive = $this->outcome === $key; @endphp
                            <x-ui.button variant="secondary" wire:click="selectOutcome('{{ $key }}')" :aria-pressed="$isActive ? 'true' : 'false'"
                                class="relative flex flex-col items-center justify-center gap-2 !px-2 !py-3 !text-xs !shadow-none {{ in_array($key, ['site_deal', 'quality_issue']) ? 'col-span-3 sm:col-span-1' : 'col-span-2 sm:col-span-1' }} {{ $isActive ? $style['active'] : $style['idle'] }}">
                                <svg class="w-6 h-6 shrink-0 {{ $isActive ? $style['icon_active'] : $style['icon_idle'] }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    @if($style['icon'] === 'phone')<path d="M22 16.9v3a2 2 0 01-2.2 2A19.8 19.8 0 012 4.2 2 2 0 014 2h3a2 2 0 012 1.7c.1 1 .4 2 .7 2.9a2 2 0 01-.5 2.1L8 10a16 16 0 006 6l1.3-1.2a2 2 0 012.1-.5c.9.3 1.9.6 2.9.7a2 2 0 011.7 1.9z" />
                                    @elseif($style['icon'] === 'check')<path d="M7 10v11H3V10zm0 0 5-8a3 3 0 013 3l-1 5h5a2 2 0 012 2l-2 8H7" />
                                    @elseif($style['icon'] === 'remove')<path d="M7 14V3H3v11zm0 0 5 8a3 3 0 003-3l-1-5h5a2 2 0 002-2l-2-8H7" />
                                    @elseif($style['icon'] === 'calendar')<path d="M8 2v4m8-4v4M3 10h18M5 4h14a2 2 0 012 2v14H3V6a2 2 0 012-2zM9 15l2 2 4-4" />
                                    @else<path d="m12 3 10 18H2L12 3zm0 6v5m0 3h.01" />@endif
                                </svg>
                                <span>{{ $style['label'] }}</span>
                                @if($isActive)<span class="absolute top-1 right-1 {{ $style['icon_active'] }}"><x-ui.team-icon name="check" class="!w-3 !h-3" /></span>@endif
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
                        $choicePalette = [
                            'call_response' => ['idle' => '!border-slate-200 !bg-slate-50/60 !text-slate-700 hover:!bg-slate-100/80', 'active' => '!border-slate-500 !bg-slate-100 !text-slate-900 ring-1 ring-slate-400'],
                            'positive' => ['idle' => '!border-emerald-200 !bg-emerald-50/50 !text-emerald-800 hover:!bg-emerald-50', 'active' => '!border-emerald-500 !bg-emerald-100/80 !text-emerald-900 ring-1 ring-emerald-500'],
                            'site_deal' => ['idle' => '!border-blue-200 !bg-blue-50/50 !text-blue-800 hover:!bg-blue-50', 'active' => '!border-blue-500 !bg-blue-100/80 !text-blue-900 ring-1 ring-blue-500'],
                            'negative' => ['idle' => '!border-red-200 !bg-red-50/50 !text-red-800 hover:!bg-red-50', 'active' => '!border-red-500 !bg-red-100/80 !text-red-900 ring-1 ring-red-500'],
                            'invalid' => ['idle' => '!border-orange-200 !bg-orange-50/50 !text-orange-800 hover:!bg-orange-50', 'active' => '!border-orange-500 !bg-orange-100/80 !text-orange-900 ring-1 ring-orange-500'],
                        ];
                    @endphp
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2" aria-label="Quick feedback choices">
                        @foreach($choices as $key => $label)
                            @php
                                $paletteKey = ($category === 'positive' && in_array($key, \App\Livewire\Leads\LeadQualityForm::DEAL_TYPES, true)) ? 'site_deal' : $category;
                                $choiceClasses = $choicePalette[$paletteKey] ?? ['idle' => '', 'active' => '!border-primary !text-primary !bg-canvas'];
                            @endphp
                            <x-ui.button variant="secondary" wire:click="$set('type', '{{ $key }}')" :aria-pressed="$type === $key ? 'true' : 'false'" class="!text-xs !px-2 !py-1.5 !shadow-none {{ $type === $key ? $choiceClasses['active'] : $choiceClasses['idle'] }}">{{ $label }}</x-ui.button>
                        @endforeach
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
            </div>
            <footer class="px-4 sm:px-5 py-4 border-t border-border shrink-0 flex flex-wrap items-center gap-2">
                <x-ui.button variant="secondary" wire:click="viewHistory" class="!text-xs !shadow-none sm:mr-auto" wire:loading.attr="disabled">View Past Feedback ({{ $historyCount ?? 0 }})</x-ui.button>
                <x-ui.button variant="secondary" wire:click="$set('showModal', false)" class="!text-xs">Cancel</x-ui.button>
                <x-ui.button variant="secondary" type="submit" wire:loading.attr="disabled" wire:target="submit,submitAndNext" class="!text-xs !bg-emerald-600 hover:!bg-emerald-700 !text-white !border-emerald-600">Save Feedback</x-ui.button>
                <x-ui.button wire:click="submitAndNext" wire:loading.attr="disabled" wire:target="submit,submitAndNext" class="!text-xs flex-1 sm:flex-none" title="Save and open the next older authorized lead in this campaign">Save &amp; Next Lead &rarr;</x-ui.button>
            </footer>
        </form>
    </x-modal>
</div>
