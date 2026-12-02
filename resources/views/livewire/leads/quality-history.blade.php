<section class="rounded-lg border border-border p-4 space-y-3">
    <h3 class="text-sm font-bold text-ink">Lead Quality Feedback History</h3>
    <p class="text-xs text-muted">Reported invalid leads require verification and the agreed replacement policy. These assessments do not change lead validity or workflow.</p>
    @forelse($qualityHistory as $feedback)
        <article class="border-b border-border pb-3 last:border-0 space-y-1" wire:key="quality-history-{{ $feedback->id }}">
            <div class="flex flex-wrap gap-2"><x-ui.badge>{{ $feedback->category_label }}</x-ui.badge><x-ui.badge>{{ \App\Models\LeadQualityFeedback::TYPES[$feedback->type] ?? $feedback->type }}</x-ui.badge></div>
            <p class="text-xs text-muted">{{ $feedback->user?->name ?? 'Former user' }} · {{ $feedback->created_at->format('d M Y, H:i T') }} · {{ $feedback->organization?->name }}</p>
            @if($feedback->remarks)<p class="text-sm text-ink whitespace-pre-wrap break-words">{{ $feedback->remarks }}</p>@endif
            <p class="text-xs text-muted">Next follow-up: {{ $feedback->next_followup_date?->format('d M Y') ?? 'Not specified' }} · Indicative estimate: {{ $feedback->probability_label }}</p>
        </article>
    @empty<p class="text-xs text-muted">Feedback not received.</p>@endforelse
    {{ $qualityHistory->links() }}
</section>
