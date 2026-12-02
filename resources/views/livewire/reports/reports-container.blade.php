<div class="space-y-6">
    <!-- Main Header -->
    <div>
        <h1 class="text-xl font-bold tracking-tight text-ink">Analytics & Reporting Hub</h1>
        <p class="text-xs text-muted">Reports calculated from stored lead, follow-up, replacement, booking, and payment records.</p>
    </div>

    <!-- Navigation Tabs -->
    <div class="border-b border-border flex flex-wrap items-center gap-2 pb-1">
        @if(\App\Support\FeedbackAccess::review(auth()->user()) || \App\Support\LeadQualityAccess::submit(auth()->user()))
        <button wire:click="setTab('quality')" class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'quality' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}">Lead Quality</button>
        @endif
        @canViewLeadSource
        <button
            wire:click="setTab('source')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'source' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            Source Performance
        </button>
@endcanViewLeadSource
        <button 
            wire:click="setTab('sla')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap flex items-center space-x-1.5 {{ $activeTab === 'sla' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            <span>SLA Response</span>
            
        </button>
        <button 
            wire:click="setTab('replacement')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'replacement' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            Replacement Rate
        </button>
        <button 
            wire:click="setTab('followup')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'followup' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            Follow-up Performance
        </button>
        @if(\App\Support\FinancialVisibility::allowed())
        <button 
            wire:click="setTab('revenue')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'revenue' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            Revenue & Bookings
        </button>
        @endif
        <button 
            wire:click="setTab('executive')" 
            class="px-4 py-2 text-xs font-bold rounded-t-lg transition border-b-2 whitespace-nowrap {{ $activeTab === 'executive' ? 'border-ink text-ink bg-surface' : 'border-transparent text-muted hover:text-ink' }}"
        >
            Sales Leaderboard
        </button>
    </div>

    <!-- Tab Contents -->
    <div>
        @if($activeTab === 'quality')
            <livewire:reports.lead-quality key="reports-lead-quality" />
        @elseif($activeTab === 'source')
            <livewire:reports.source-performance key="reports-source-performance" />
        @elseif($activeTab === 'sla')
            <livewire:reports.sla-dashboard key="reports-sla-dashboard" />
        @elseif($activeTab === 'replacement')
            <livewire:reports.replacement-rate key="reports-replacement-rate" />
        @elseif($activeTab === 'followup')
            <livewire:reports.followup-performance key="reports-followup-performance" />
        @elseif($activeTab === 'revenue')
            <livewire:reports.revenue-and-bookings key="reports-revenue-and-bookings" />
        @elseif($activeTab === 'executive')
            <livewire:reports.sales-executive-performance key="reports-sales-executive-performance" />
        @endif
    </div>
</div>
