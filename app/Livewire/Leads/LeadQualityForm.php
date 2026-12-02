<?php

namespace App\Livewire\Leads;

use App\Models\{Lead, LeadQualityFeedback, SalesTeamMember};
use App\Support\{LeadQualityAccess, TeamAccess};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\{Locked, On};
use Livewire\Component;

class LeadQualityForm extends Component
{
    public bool $showModal = false;
    #[Locked] public ?int $leadId = null;
    public string $type = '';
    public string $remarks = '';
    public string $category = '';
    public ?string $nextFollowupDate = null;
    #[Locked] public string $submissionToken = '';

    public function updatedCategory(): void { $this->type = ''; $this->resetValidation('type'); }

    public const DEAL_TYPES = ['meeting_scheduled', 'meeting_done', 'site_visit_scheduled', 'site_visit_done', 'negotiation_in_progress', 'loan_discussion', 'booking_amount_awaited', 'booking_done', 'converted', 'closed_won'];

    public function getOutcomeProperty(): string
    {
        return match ($this->category) {
            'call_response' => 'no_response', 'negative' => 'not_interested', 'invalid' => 'quality_issue',
            'positive' => in_array($this->type, self::DEAL_TYPES, true) ? 'site_deal' : 'interested', default => '',
        };
    }

    public function selectOutcome(string $outcome): void
    {
        [$this->category, $this->type] = match ($outcome) {
            'no_response' => ['call_response', 'ringing_not_responding'],
            'interested' => ['positive', 'interested'], 'not_interested' => ['negative', 'not_interested'],
            'site_deal' => ['positive', 'site_visit_scheduled'], 'quality_issue' => ['invalid', 'wrong_number'],
            default => abort(422),
        };
        $this->resetValidation(['category', 'type']);
    }

    public function setFollowup(int $days): void
    {
        abort_unless(in_array($days, [0, 1, 3], true), 422);
        $this->nextFollowupDate = now()->addDays($days)->format('Y-m-d');
    }

    public function getCurrentLeadProperty(): ?Lead
    {
        return $this->showModal && $this->leadId && LeadQualityAccess::submit(auth()->user())
            ? Lead::panelQuery(auth()->user())->find($this->leadId) : null;
    }

    public function viewHistory(): void
    {
        LeadQualityAccess::lead($this->leadId ?? 0, auth()->user());
        $this->showModal = false;
        $this->dispatch('open-lead-detail', id: $this->leadId, tab: 'quality');
    }

    public function submitAndNext(): void
    {
        $current = LeadQualityAccess::lead($this->leadId ?? 0, auth()->user());
        $this->submit();
        $next = Lead::panelQuery(auth()->user())->where('leads.id', '<', $current->id)
            ->when($current->campaign_id, fn ($q) => $q->where('campaign_id', $current->campaign_id))
            ->orderByDesc('leads.id')->value('leads.id');
        if ($next) $this->open((int) $next);
        else $this->dispatch('toast', type: 'info', message: 'Saved. No more authorized leads in this campaign.');
    }

    #[On('open-lead-quality-feedback')]
    public function open(int $id): void
    {
        $lead = LeadQualityAccess::lead($id, auth()->user());
        $this->resetValidation();
        $this->leadId = $lead->id;
        $latest = $lead->qualityFeedbacks()->where('organization_id', auth()->user()->organization_id)->latest('id')->first();
        $this->type = $latest?->type ?? '';
        $this->category = $latest?->category ?? \App\Support\LeadQualityCatalog::category($this->type) ?? '';
        $this->nextFollowupDate = $latest?->next_followup_date?->format('Y-m-d');
        $this->submissionToken = (string) \Illuminate\Support\Str::uuid();
        $this->remarks = $latest?->remarks ?? '';
        $this->showModal = true;
    }

    public function submit(): void
    {
        abort_unless($this->showModal && $this->leadId, 422);
        $user = auth()->user();
        LeadQualityAccess::lead($this->leadId, $user);
        $this->remarks = trim($this->remarks);
        $this->validate([
            'category' => ['required', Rule::in(array_keys(\App\Support\LeadQualityCatalog::CATEGORIES))],
            'type' => ['required', Rule::in(array_keys(\App\Support\LeadQualityCatalog::GROUPS[$this->category] ?? []))],
            'remarks' => ['nullable', 'string', 'max:2000'], 'nextFollowupDate' => ['nullable', 'date_format:Y-m-d'],
            'submissionToken' => ['required', 'uuid'],
        ]);
        DB::transaction(function () use ($user) {
            Lead::withoutGlobalScopes()->whereKey($this->leadId)->lockForUpdate()->firstOrFail();
            $lead = LeadQualityAccess::lead($this->leadId, $user);
            if (LeadQualityFeedback::where('submission_token', $this->submissionToken)->exists()) return;
            $teamId = TeamAccess::isLeader($user) ? TeamAccess::teams($user)->value('id')
                : SalesTeamMember::where('user_id', $lead->assigned_to ?: $user->id)->where('is_active', true)
                    ->whereHas('salesTeam', fn ($q) => $q->where(fn ($q) => $q->where('ownable_type', \App\Models\Organization::class)->where('ownable_id', $user->organization_id)
                        ->orWhere(fn ($q) => $q->where('ownable_type', \App\Models\User::class)->whereIn('ownable_id', \App\Models\User::where('organization_id', $user->organization_id)->select('id')))))
                    ->value('sales_team_id');
            $lead->qualityFeedbacks()->create(['organization_id' => $user->organization_id, 'user_id' => $user->id,
                'project_id' => $lead->campaign()->withoutGlobalScopes()->value('project_id'), 'team_id' => $teamId,
                'type' => $this->type, 'category' => $this->category, 'remarks' => $this->remarks ?: null,
                'next_followup_date' => $this->nextFollowupDate ?: null, 'submission_token' => $this->submissionToken,
                'probability' => \App\Support\LeadQualityCatalog::probability($this->type)]);
        });
        $this->showModal = false;
        $this->dispatch('lead-updated');
        $this->dispatch('toast', type: 'success', message: 'Lead quality feedback saved.');
    }

    public function render() { return view('livewire.leads.lead-quality-form'); }
}
