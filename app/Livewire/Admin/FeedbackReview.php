<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\Feedback;
use App\Support\FeedbackAccess;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

class FeedbackReview extends Component
{
    use HasAdvancedTable;

    public bool $showDetails = false;
    #[Locked] public ?int $selectedId = null;
    public string $reviewStatus = 'pending_review';

    public function boot(): void { abort_unless(FeedbackAccess::review(auth()->user()), 403); }

    public function tableColumns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Feedback Code', 'sortable' => true, 'class' => 'font-mono text-xs', 'priority' => 1],
            ['key' => 'submitted_name', 'label' => 'Submitted By', 'sortable' => true, 'priority' => 1],
            ['key' => 'submitted_role', 'label' => 'User Role', 'sortable' => true, 'priority' => 2],
            ['key' => 'type', 'label' => 'Feedback Type', 'sortable' => true, 'render' => fn ($row) => e(Feedback::TYPES[$row->type] ?? $row->type), 'priority' => 2],
            ['key' => 'subject', 'label' => 'Subject', 'sortable' => true, 'priority' => 1],
            ['key' => 'created_at', 'label' => 'Submitted Date', 'type' => 'date', 'format' => 'd M Y, H:i', 'sortable' => true, 'priority' => 2],
            ['key' => 'status', 'label' => 'Status', 'sortable' => true, 'render' => fn ($row) => e(Feedback::STATUSES[$row->status] ?? $row->status), 'priority' => 1],
            ['key' => 'actions', 'label' => 'Actions', 'render' => fn ($row) => '<button type="button" class="text-primary text-xs font-semibold hover:underline" wire:click="viewDetails('.(int) $row->id.')">View &amp; Review</button>', 'priority' => 1],
        ];
    }

    public function filterConfig(): array
    {
        return [
            ['key' => 'type', 'label' => 'Feedback Type', 'type' => 'select', 'options' => Feedback::TYPES],
            ['key' => 'from', 'label' => 'Submitted From', 'type' => 'date'],
            ['key' => 'to', 'label' => 'Submitted To', 'type' => 'date'],
        ];
    }

    private function query()
    {
        $this->validate([
            'columnFilters.type' => ['nullable', Rule::in(array_merge(['all', ''], array_keys(Feedback::TYPES)))],
            'columnFilters.from' => ['nullable', 'date_format:Y-m-d'], 'columnFilters.to' => ['nullable', 'date_format:Y-m-d'],
            'statusFilter' => [Rule::in(array_merge(['all'], array_keys(Feedback::STATUSES)))],
        ]);
        $query = $this->reviewable();
        if ($this->search !== '') $query->where(function ($q) {
            foreach (['code', 'submitted_name', 'submitted_email', 'submitted_role', 'subject', 'description'] as $field) $q->orWhere($field, 'like', '%'.trim($this->search).'%');
        });
        if ($this->statusFilter !== 'all') $query->where('status', $this->statusFilter);
        if (! empty($this->columnFilters['type']) && $this->columnFilters['type'] !== 'all') $query->where('type', $this->columnFilters['type']);
        if (! empty($this->columnFilters['from'])) $query->whereDate('created_at', '>=', $this->columnFilters['from']);
        if (! empty($this->columnFilters['to'])) $query->whereDate('created_at', '<=', $this->columnFilters['to']);
        $sort = in_array($this->sortField, ['code', 'submitted_name', 'submitted_role', 'type', 'subject', 'created_at', 'status'], true) ? $this->sortField : 'created_at';
        return $query->orderBy($sort, $this->sortDirection === 'asc' ? 'asc' : 'desc')->orderByDesc('id');
    }

    private function reviewable()
    {
        return Feedback::where('submitted_role', 'not like', '%Super Admin%')->where('submitted_role', 'not like', '%super-admin%');
    }

    public function updatedColumnFilters(): void { $this->resetPage(); }

    public function viewDetails(int $id): void
    {
        $feedback = $this->reviewable()->find($id);
        abort_unless($feedback, 404);
        $this->selectedId = $feedback->id;
        $this->reviewStatus = $feedback->status;
        $this->showDetails = true;
    }

    public function getSelectedFeedbackProperty(): ?Feedback
    {
        return $this->selectedId ? $this->reviewable()->with('reviewer')->findOrFail($this->selectedId) : null;
    }

    public function saveStatus(): void
    {
        $this->validate(['reviewStatus' => ['required', Rule::in(array_keys(Feedback::STATUSES))]]);
        abort_unless($this->selectedId, 422);
        $this->reviewable()->findOrFail($this->selectedId)->update(['status' => $this->reviewStatus, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
        $this->dispatch('toast', type: 'success', message: 'Feedback status updated.');
    }

    public function exportExcel()
    {
        $rows = $this->query()->get()->map(fn ($row) => [
            'code' => $row->code, 'name' => $row->submitted_name, 'email' => $row->submitted_email,
            'role' => $row->submitted_role, 'type' => Feedback::TYPES[$row->type], 'subject' => $row->subject,
            'details' => $row->description, 'date' => $row->created_at->format('Y-m-d H:i:s'),
            'status' => Feedback::STATUSES[$row->status], 'page' => $row->page_url,
        ]);
        return app(\App\Services\ExportService::class)->downloadExcel('Feedback_Review.xlsx', ['Feedback Code', 'Submitted By', 'Email', 'User Role', 'Feedback Type', 'Subject', 'Details', 'Submitted Date', 'Status', 'Page URL'], $rows, 'Feedback Review');
    }

    public function render()
    {
        $rows = $this->query()->paginate(in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15);
        return view('livewire.admin.feedback-review', ['feedbackRows' => $rows])->layout('layouts.app');
    }
}
