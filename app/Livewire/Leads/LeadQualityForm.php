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

    #[On('open-lead-quality-feedback')]
    public function open(int $id): void
    {
        $lead = LeadQualityAccess::lead($id, auth()->user());
        $this->resetValidation();
        $this->leadId = $lead->id;
        $latest = $lead->qualityFeedbacks()->where('organization_id', auth()->user()->organization_id)->latest('id')->first();
        $this->type = $latest?->type ?? '';
        $this->remarks = $latest?->remarks ?? '';
        $this->showModal = true;
    }

    public function submit(): void
    {
        abort_unless($this->showModal && $this->leadId, 422);
        $user = auth()->user();
        LeadQualityAccess::lead($this->leadId, $user);
        $this->remarks = trim($this->remarks);
        $this->validate(['type' => ['required', Rule::in(array_keys(LeadQualityFeedback::TYPES))], 'remarks' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($user) {
            Lead::withoutGlobalScopes()->whereKey($this->leadId)->lockForUpdate()->firstOrFail();
            $lead = LeadQualityAccess::lead($this->leadId, $user);
            $latest = $lead->qualityFeedbacks()->where('organization_id', $user->organization_id)->latest('id')->first();
            // Repeated requests with unchanged content do not duplicate history.
            if ($latest && $latest->type === $this->type && ($latest->remarks ?? '') === $this->remarks) return;
            $teamId = TeamAccess::isLeader($user) ? TeamAccess::teams($user)->value('id')
                : SalesTeamMember::where('user_id', $lead->assigned_to ?: $user->id)->where('is_active', true)
                    ->whereHas('salesTeam', fn ($q) => $q->where(fn ($q) => $q->where('ownable_type', \App\Models\Organization::class)->where('ownable_id', $user->organization_id)
                        ->orWhere(fn ($q) => $q->where('ownable_type', \App\Models\User::class)->whereIn('ownable_id', \App\Models\User::where('organization_id', $user->organization_id)->select('id')))))
                    ->value('sales_team_id');
            $lead->qualityFeedbacks()->create(['organization_id' => $user->organization_id, 'user_id' => $user->id,
                'project_id' => $lead->campaign()->withoutGlobalScopes()->value('project_id'), 'team_id' => $teamId,
                'type' => $this->type, 'remarks' => $this->remarks ?: null]);
        });
        $this->showModal = false;
        $this->dispatch('lead-updated');
        $this->dispatch('toast', type: 'success', message: 'Lead quality feedback saved.');
    }

    public function render() { return view('livewire.leads.lead-quality-form'); }
}
