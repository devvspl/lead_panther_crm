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
            'columnFilters.from' => ['nullable', 'date_format:Y-m-d'], 'columnFilters.to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $q = LeadQualityFeedback::with(['lead', 'organization', 'project', 'team', 'user']);
        foreach (['organization', 'project', 'team'] as $key) if (! empty($this->columnFilters[$key])) $q->where($key.'_id', $this->columnFilters[$key]);
        if (! empty($this->columnFilters['type'])) $q->where('type', $this->columnFilters['type']);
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
            $r->project?->name, $r->team?->name, LeadQualityFeedback::TYPES[$r->type], $r->remarks, $r->user?->name, $r->created_at->format('Y-m-d H:i:s')]);
        return app(\App\Services\ExportService::class)->downloadExcel('Lead_Quality_Feedback.xlsx', ['Lead ID', 'Lead', 'Organization', 'Project', 'Team', 'Feedback', 'Remarks', 'Submitted By', 'Submitted Date'], $rows, 'Lead Quality Feedback');
    }

    public function render()
    {
        return view('livewire.admin.lead-quality-review', ['rows' => $this->query()->paginate(in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15),
            'organizations' => Organization::orderBy('name')->pluck('name', 'id'),
            'projects' => Project::withoutGlobalScopes()->when($this->columnFilters['organization'] ?? null, fn ($q, $id) => $q->whereHas('client', fn ($q) => $q->where('organization_id', $id)))->orderBy('name')->pluck('name', 'id'),
            'teams' => SalesTeam::orderBy('name')->pluck('name', 'id')])->layout('layouts.app');
    }
}
