<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\CustomFormController;
use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\CustomForm;
use App\Models\CustomFormSubmission;
use App\Models\Project;
use App\Models\User;
use App\Services\CustomFormSubmissionService;
use App\Services\ExportService;
use App\Support\CustomFormSchema;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class CustomFormSubmissions extends Component
{
    use HasAdvancedTable {
        resetTableFilters as protected resetAdvancedTableFilters;
    }

    private const FILTER_DEFAULTS = ['client' => '', 'project' => '', 'from' => '', 'to' => ''];

    public function mount(): void
    {
        $this->columnFilters = array_replace(self::FILTER_DEFAULTS, $this->columnFilters);
    }

    public function resetTableFilters(): void
    {
        $this->resetAdvancedTableFilters();
        $this->columnFilters = self::FILTER_DEFAULTS;
    }

    #[Url]
    public string $form = '';

    public string $tab = 'submissions';

    public string $trend = 'daily';

    public bool $showDetails = false;

    #[Locked]
    public ?int $selectedId = null;

    public function boot(): void
    {
        CustomFormSchema::admin();
    }

    public function tableColumns(): array
    {
        return [
            ['key' => 'uuid', 'label' => 'Submission ID', 'class' => 'text-xs font-mono'], ['key' => 'form_name', 'label' => 'Form', 'render' => fn ($r) => e($r->schema['name'])],
            ...collect(['name' => 'Customer Name', 'mobile' => 'Mobile', 'email' => 'Email'])->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'render' => fn ($r) => e($r->mapped[$key] ?? '—')])->values()->all(),
            ['key' => 'client', 'label' => 'Associated Client', 'render' => fn ($r) => e($r->context_client ?? 'General')], ['key' => 'project', 'label' => 'Associated Project', 'render' => fn ($r) => e($r->context_project ?? '—')],
            ['key' => 'source_url', 'label' => 'Source Website'], ['key' => 'created_at', 'label' => 'Submitted', 'type' => 'date', 'format' => 'd M Y, H:i', 'sortable' => true], ['key' => 'status', 'label' => 'Lead Status', 'sortable' => true],
            ['key' => 'lead_id', 'label' => 'CRM Lead ID'], ['key' => 'actions', 'label' => 'Actions', 'render' => fn ($r) => view('custom-forms.submission-actions', compact('r'))->render()],
        ];
    }

    private function query()
    {
        $this->validate(['form' => 'nullable|integer', 'columnFilters.client' => 'nullable|integer', 'columnFilters.project' => 'nullable|integer', 'columnFilters.from' => 'nullable|date_format:Y-m-d', 'columnFilters.to' => 'nullable|date_format:Y-m-d', 'statusFilter' => 'in:all,pending,created,duplicate,failed']);
        $q = CustomFormSubmission::query();
        if ($this->form) {
            $q->where('custom_form_id', $this->form);
        }
        if ($this->statusFilter !== 'all') {
            $q->where('status', $this->statusFilter);
        }
        // Associations use immutable submission snapshots so edits/deletions do not rewrite history.
        foreach (['client', 'project'] as $key) {
            if ($this->columnFilters[$key] ?? '') {
                $q->where('schema->'.$key.'_id', (int) $this->columnFilters[$key]);
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if ($this->columnFilters[$key] ?? '') {
                $q->whereDate('created_at', $op, $this->columnFilters[$key]);
            }
        }
        if ($this->search !== '') {
            $q->where(fn ($q) => $q->where('uuid', 'like', '%'.trim($this->search).'%')->orWhere('mapped', 'like', '%'.trim($this->search).'%')->orWhere('source_url', 'like', '%'.trim($this->search).'%'));
        }

        return $q;
    }

    public function updatedColumnFilters(): void
    {
        $this->resetPage();
    }

    public function updatedForm(): void
    {
        $this->resetPage();
    }

    public function viewDetails(int $id): void
    {
        $this->selectedId = CustomFormSubmission::findOrFail($id)->id;
        $this->showDetails = true;
    }

    public function retry(int $id): void
    {
        $record = CustomFormSubmission::findOrFail($id);
        abort_unless(in_array($record->status, ['failed', 'pending']), 422);
        $record = app(CustomFormSubmissionService::class)->process($record);
        CustomFormController::audit('custom_form.retried', $record);
        $this->dispatch('toast', type: $record->status === 'failed' ? 'error' : 'success', message: $record->status === 'failed' ? 'Creation still failed. Review the submission details and application log.' : 'Submission processed.');
    }

    private function withContext($rows)
    {
        $clients = User::whereIn('id', $rows->map(fn ($r) => $r->schema['client_id'] ?? null)->filter()->unique())->pluck('name', 'id');
        $projects = Project::withoutGlobalScopes()->whereIn('id', $rows->map(fn ($r) => $r->schema['project_id'] ?? null)->filter()->unique())->pluck('name', 'id');

        return $rows->each(function ($r) use ($clients, $projects) {
            $r->context_client = $clients[$r->schema['client_id'] ?? 0] ?? null;
            $r->context_project = $projects[$r->schema['project_id'] ?? 0] ?? null;
        });
    }

    public function exportExcel()
    {
        $rows = $this->withContext($this->query()->orderByDesc('id')->get())->map(fn ($r) => [
            $r->uuid, $r->schema['name'], $r->mapped['name'] ?? '', $r->mapped['mobile'] ?? '', $r->mapped['email'] ?? '', $r->context_client ?? '', $r->context_project ?? '', $r->source_url, $r->created_at->toDateTimeString(), $r->status, $r->lead_id, $r->error,
            json_encode(collect($r->answers)->map(fn ($a) => is_array($a) && ($a['file'] ?? false) ? ['file' => $a['name'], 'size' => $a['size'], 'mime' => $a['mime']] : $a)->all(), JSON_UNESCAPED_UNICODE),
        ])->map(fn ($row) => array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value, $row));

        return app(ExportService::class)->downloadExcel('Custom_Form_Submissions.xlsx', ['Submission ID', 'Form', 'Name', 'Mobile', 'Email', 'Associated Client', 'Associated Project', 'Source Website', 'Submitted', 'Status', 'CRM Lead ID', 'Error', 'Original Answers'], $rows, 'Form Submissions');
    }

    public function render()
    {
        $query = $this->query();
        $sort = in_array($this->sortField, ['created_at', 'status']) ? $this->sortField : 'created_at';
        $rows = (clone $query)->orderBy($sort, $this->sortDirection === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->paginate(in_array($this->perPage, [10, 15, 25, 50, 100]) ? $this->perPage : 15);
        $this->withContext($rows->getCollection());
        $analytics = [];
        if ($this->tab === 'analytics') {
            $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $total = array_sum($counts->all());
            $created = (int) ($counts['created'] ?? 0);
            $analytics['stats'] = ['Total Forms' => CustomForm::count(), 'Published Forms' => CustomForm::where('status', 'published')->count(), 'Total Submissions' => $total, 'Successful Leads' => $created, 'Failed Submissions' => (int) ($counts['failed'] ?? 0), 'Lead Creation Rate' => $total ? round(100 * $created / $total, 1).'%' : '0%'];
            $days = (clone $query)->selectRaw('DATE(created_at) as day, COUNT(*) as total')->groupByRaw('DATE(created_at)')->orderBy('day')->get();
            $trend = $days->groupBy(fn ($r) => $this->trend === 'monthly' ? substr($r->day, 0, 7) : $r->day)->map(fn ($g) => $g->sum('total'));
            $analytics['chart'] = ['type' => 'bar', 'data' => ['labels' => $trend->keys()->all(), 'datasets' => [['label' => 'Submissions', 'data' => $trend->values()->all(), 'backgroundColor' => '#4f46e5']]], 'options' => ['scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]]]];
            $analytics['performance'] = (clone $query)->selectRaw("custom_form_id, COUNT(*) as total, SUM(CASE WHEN status = 'created' THEN 1 ELSE 0 END) as successful")->groupBy('custom_form_id')->get();
            $forms = CustomForm::withTrashed()->with(['client', 'project'])->whereIn('id', $analytics['performance']->pluck('custom_form_id'))->get()->keyBy('id');
            $analytics['performance']->each(function ($r) use ($forms) {
                $f = $forms[$r->custom_form_id] ?? null;
                $r->name = $f?->name ?? 'Deleted form';
                $r->client_name = $f?->client?->name ?? 'General';
                $r->project_name = $f?->project?->name ?? '—';
            });
        }

        return view('livewire.admin.custom-form-submissions', ['rows' => $rows, 'forms' => CustomForm::withTrashed()->orderBy('name')->get(['id', 'name']), 'clients' => User::whereIn('id', CustomForm::withTrashed()->whereNotNull('client_id')->select('client_id'))->orderBy('name')->get(['id', 'name']), 'projects' => Project::withoutGlobalScopes()->whereIn('id', CustomForm::withTrashed()->whereNotNull('project_id')->select('project_id'))->orderBy('name')->get(['id', 'name']), 'selected' => $this->selectedId ? CustomFormSubmission::find($this->selectedId) : null, 'analytics' => $analytics])->layout('layouts.app');
    }
}
