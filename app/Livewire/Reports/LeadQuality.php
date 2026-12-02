<?php

namespace App\Livewire\Reports;

use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\{Lead, Organization, Campaign, Project, User};
use App\Support\{FeedbackAccess, LeadQualityAccess, TeamAccess};
use App\Services\LeadQualityReportService;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Illuminate\Pagination\LengthAwarePaginator;

class LeadQuality extends Component
{
    use HasAdvancedTable;
    public string $groupBy = 'organization';
    public function boot(): void
    {
        abort_unless(FeedbackAccess::review(auth()->user()) || LeadQualityAccess::submit(auth()->user()), 403);
        if (TeamAccess::isLeader(auth()->user())) abort_unless(auth()->user()->can('view-team-reports'), 403);
    }
    public function updatedGroupBy(): void { $this->resetPage(); }
    public function updatedColumnFilters(): void { $this->resetPage(); }
    public function tableColumns(): array
    {
        return collect(['name' => 'Organization / Project / Campaign', 'total' => 'Total Leads', 'positive' => 'Positive Feedback', 'negative' => 'Negative Feedback', 'contact_pending' => 'Contact Pending', 'reported_invalid' => 'Reported Invalid Leads', 'not_received' => 'Feedback Not Received', 'received_percentage' => 'Feedback Received %', 'positive_percentage' => 'Positive among Reviewed %'])->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'priority' => 1])->values()->all();
    }
    private function data()
    {
        $this->validate(['groupBy' => [Rule::in(['organization', 'project', 'campaign'])],
            'columnFilters.organization' => ['nullable', 'integer'], 'columnFilters.project' => ['nullable', 'integer'], 'columnFilters.campaign' => ['nullable', 'integer'],
            'columnFilters.from' => ['nullable', 'date_format:Y-m-d'], 'columnFilters.to' => ['nullable', 'date_format:Y-m-d']]);
        return app(LeadQualityReportService::class)->rows(auth()->user(), $this->groupBy, $this->columnFilters)
            ->filter(fn ($row) => $this->search === '' || mb_stripos($row['name'], $this->search) !== false)->values();
    }
    public function exportExcel()
    {
        return app(\App\Services\ExportService::class)->downloadExcel('Lead_Quality_Report.xlsx', array_column($this->tableColumns(), 'label'), $this->data()->map(fn ($row) => collect($row)->only(array_column($this->tableColumns(), 'key'))->all()), 'Lead Quality Report');
    }
    public function render()
    {
        $data = $this->data(); $perPage = in_array($this->perPage, [10,15,25,50,100], true) ? $this->perPage : 15;
        $leads = Lead::panelQuery();
        $campaignIds = (clone $leads)->select('campaign_id');
        $campaigns = Campaign::withoutGlobalScopes()->whereIn('id', $campaignIds)->orderBy('name')->get();
        return view('livewire.reports.lead-quality', ['rows' => new LengthAwarePaginator($data->forPage($this->getPage(), $perPage), $data->count(), $perPage, $this->getPage()),
            'organizations' => FeedbackAccess::review(auth()->user()) ? Organization::orderBy('name')->pluck('name', 'id') : Organization::whereKey(auth()->user()->organization_id)->pluck('name', 'id'),
            'projects' => Project::withoutGlobalScopes()->whereIn('id', $campaigns->pluck('project_id'))->orderBy('name')->pluck('name', 'id'), 'campaigns' => $campaigns->pluck('name', 'id')]);
    }
}
