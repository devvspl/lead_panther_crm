<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\{LeadQualityFeedback, Organization, Project, SalesTeam};
use App\Support\FeedbackAccess;
use Illuminate\Validation\Rule;
use Livewire\Component;

class LeadQualityReview extends Component
{
    use HasAdvancedTable;
    public array $probabilities = [];
    public function mount(): void
    {
        $this->probabilities = array_replace(array_fill_keys(array_keys(LeadQualityFeedback::TYPES), null), \App\Support\LeadQualityCatalog::probabilities());
    }
    public function saveProbabilities(): void
    {
        $this->validate(['probabilities' => ['array'], 'probabilities.*' => ['nullable', 'integer', 'min:0', 'max:100']]);
        $values = array_intersect_key($this->probabilities, LeadQualityFeedback::TYPES);
        foreach (['ringing_not_responding', 'not_reachable', 'call_not_picked'] as $key) $values[$key] = null;
        \Illuminate\Support\Facades\Cache::lock('lead-quality-probability-settings', 10)->block(5, function () use ($values) {
            $setting = \App\Models\GeneralSetting::firstOrNew(['key' => 'lead_quality_probabilities']);
            if (! $setting->exists) $setting->user_id = auth()->id();
            $setting->value = json_encode($values); $setting->save();
        });
        request()->attributes->remove('lead_quality_probabilities');
        $this->dispatch('toast', type: 'success', message: 'Indicative estimates saved. Historical feedback estimates are unchanged.');
    }

    public function boot(): void { abort_unless(FeedbackAccess::review(auth()->user()), 403); }
    public function updatedColumnFilters(): void { $this->resetPage(); }

    public function tableColumns(): array
    {
        return [
            ['key' => 'lead.lead_code', 'label' => 'Lead ID', 'priority' => 1],
            ['key' => 'lead.name', 'label' => 'Lead', 'priority' => 1],
            ['key' => 'organization.name', 'label' => 'Organization', 'priority' => 1],
            ['key' => 'project.name', 'label' => 'Project', 'priority' => 2],
            ['key' => 'team.name', 'label' => 'Team', 'priority' => 2],
            ['key' => 'type', 'label' => 'Feedback', 'sortable' => true, 'render' => fn ($row) => e(LeadQualityFeedback::TYPES[$row->type]), 'priority' => 1],
            ['key' => 'category_label', 'label' => 'Category', 'type' => 'badge', 'priority' => 1],
            ['key' => 'next_followup_date', 'label' => 'Next Follow-up', 'type' => 'date', 'format' => 'd M Y', 'priority' => 2],
            ['key' => 'probability_label', 'label' => 'Indicative Estimate', 'priority' => 2],
            ['key' => 'remarks', 'label' => 'Remarks', 'priority' => 2],
            ['key' => 'user.name', 'label' => 'Submitted By', 'priority' => 1],
            ['key' => 'created_at', 'label' => 'Submitted Date', 'type' => 'date', 'format' => 'd M Y, H:i', 'sortable' => true, 'priority' => 1],
        ];
    }

    private function query()
    {
        $this->validate([
            'columnFilters.organization' => ['nullable', 'integer', 'exists:organizations,id'],
            'columnFilters.project' => ['nullable', 'integer', 'exists:projects,id'],
            'columnFilters.team' => ['nullable', 'integer', 'exists:sales_teams,id'],
            'columnFilters.type' => ['nullable', Rule::in(array_keys(LeadQualityFeedback::TYPES))],
            'columnFilters.category' => ['nullable', Rule::in(array_keys(\App\Support\LeadQualityCatalog::CATEGORIES))],
            'columnFilters.from' => ['nullable', 'date_format:Y-m-d'], 'columnFilters.to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $q = LeadQualityFeedback::with(['lead', 'organization', 'project', 'team', 'user']);
        foreach (['organization', 'project', 'team'] as $key) if (! empty($this->columnFilters[$key])) $q->where($key.'_id', $this->columnFilters[$key]);
        if (! empty($this->columnFilters['type'])) $q->where('type', $this->columnFilters['type']);
        if (! empty($this->columnFilters['category'])) $q->where('category', $this->columnFilters['category']);
        if (! empty($this->columnFilters['from'])) $q->where('created_at', '>=', $this->columnFilters['from'].' 00:00:00');
        if (! empty($this->columnFilters['to'])) $q->where('created_at', '<=', $this->columnFilters['to'].' 23:59:59');
        if ($this->search !== '') $q->where(fn ($q) => $q->where('remarks', 'like', '%'.trim($this->search).'%')
            ->orWhereHas('lead', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%')->orWhere('lead_code', 'like', '%'.trim($this->search).'%'))
            ->orWhereHas('user', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%')));
        return $q->orderBy(in_array($this->sortField, ['type', 'created_at'], true) ? $this->sortField : 'created_at', $this->sortDirection === 'asc' ? 'asc' : 'desc')->orderByDesc('id');
    }

    public function exportExcel()
    {
        $rows = $this->query()->get()->map(fn ($r) => [$r->lead?->lead_code, $r->lead?->name, $r->organization?->name,
            $r->project?->name, $r->team?->name, $r->category_label, LeadQualityFeedback::TYPES[$r->type], $r->remarks, $r->next_followup_date?->format('Y-m-d'), $r->probability_label, $r->user?->name, $r->created_at->format('Y-m-d H:i:s')]);
        return app(\App\Services\ExportService::class)->downloadExcel('Lead_Quality_Feedback.xlsx', ['Lead ID', 'Lead', 'Organization', 'Project', 'Team', 'Category', 'Feedback', 'Remarks', 'Next Follow-up', 'Indicative Estimate', 'Submitted By', 'Submitted Date'], $rows, 'Lead Quality Feedback');
    }

    public function render()
    {
        return view('livewire.admin.lead-quality-review', ['rows' => $this->query()->paginate(in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15),
            'organizations' => Organization::orderBy('name')->pluck('name', 'id'),
            'projects' => Project::withoutGlobalScopes()->when($this->columnFilters['organization'] ?? null, fn ($q, $id) => $q->whereHas('client', fn ($q) => $q->where('organization_id', $id)))->orderBy('name')->pluck('name', 'id'),
            'teams' => SalesTeam::orderBy('name')->pluck('name', 'id')])->layout('layouts.app');
    }
}
