<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\CustomFormController;
use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\CustomForm;
use App\Models\Project;
use App\Models\User;
use App\Support\CustomFormSchema;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CustomForms extends Component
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

    public bool $showEmbed = false;

    #[Locked]
    public ?int $embedId = null;

    public function boot(): void
    {
        CustomFormSchema::admin();
    }

    public function tableColumns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Form Name', 'sortable' => true, 'render' => fn ($row) => e($row->name).(! empty($row->settings['is_template']) ? '<span class="block text-[10px] text-primary mt-1">Reusable Template</span>' : '')], ['key' => 'uuid', 'label' => 'Form ID', 'class' => 'text-xs font-mono'],
            ['key' => 'client', 'label' => 'Client', 'render' => fn ($r) => e($r->client?->name ?? 'General')], ['key' => 'project', 'label' => 'Project', 'render' => fn ($r) => e($r->project?->name ?? '—')],
            ['key' => 'submissions_count', 'label' => 'Submissions'], ['key' => 'valid_count', 'label' => 'Valid Leads'], ['key' => 'status', 'label' => 'Status', 'sortable' => true],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date', 'sortable' => true], ['key' => 'updated_at', 'label' => 'Updated', 'type' => 'date', 'sortable' => true],
            ['key' => 'actions', 'label' => 'Actions', 'render' => fn ($r) => view('custom-forms.actions', compact('r'))->render()],
        ];
    }

    private function query()
    {
        $this->validate(['columnFilters.from' => 'nullable|date_format:Y-m-d', 'columnFilters.to' => 'nullable|date_format:Y-m-d', 'columnFilters.client' => 'nullable|integer', 'columnFilters.project' => 'nullable|integer', 'statusFilter' => 'in:all,draft,published,inactive']);
        $q = CustomForm::with(['client', 'project'])->withCount(['submissions', 'submissions as valid_count' => fn ($q) => $q->where('status', 'created')]);
        if ($this->search !== '') {
            $q->where('name', 'like', '%'.trim($this->search).'%');
        }
        if ($this->statusFilter !== 'all') {
            $q->where('status', $this->statusFilter);
        }
        foreach (['client', 'project'] as $key) {
            if ($this->columnFilters[$key] ?? '') {
                $q->where($key.'_id', $this->columnFilters[$key]);
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if ($this->columnFilters[$key] ?? '') {
                $q->whereDate('created_at', $operator, $this->columnFilters[$key]);
            }
        }

        return $q->orderBy(in_array($this->sortField, ['name', 'status', 'created_at', 'updated_at']) ? $this->sortField : 'updated_at', $this->sortDirection === 'asc' ? 'asc' : 'desc')->orderByDesc('id');
    }

    public function updatedColumnFilters(): void
    {
        $this->resetPage();
    }

    public function embed(int $id): void
    {
        $form = CustomForm::findOrFail($id);
        abort_unless($form->published_schema, 422, 'Publish the form first.');
        $this->embedId = $id;
        $this->showEmbed = true;
    }

    public function duplicate(int $id): void
    {
        $form = CustomForm::findOrFail($id)->replicate(['uuid', 'slug', 'published_schema', 'published_at']);
        $form->name = Str::limit($form->name, 170, '').' (Copy)';
        $form->slug = 'enquiry-'.Str::lower(Str::random(12));
        $form->status = 'draft';
        $form->created_by = auth()->id();
        $form->save();
        CustomFormController::audit('custom_form.duplicated', $form);
        $this->redirectRoute('admin.custom-forms.edit', ['form' => $form->id]);
    }

    public function toggle(int $id): void
    {
        $form = CustomForm::findOrFail($id);
        abort_unless($form->published_schema, 422, 'Publish this form before activating.');
        $form->update(['status' => $form->status === 'published' ? 'inactive' : 'published']);
        CustomFormController::audit('custom_form.toggled', $form);
    }

    public function delete(int $id): void
    {
        $form = CustomForm::findOrFail($id);
        $form->update(['status' => 'inactive']);
        $form->delete();
        CustomFormController::audit('custom_form.deleted', $form);
    }

    public function render()
    {
        return view('livewire.admin.custom-forms', ['rows' => $this->query()->paginate(in_array($this->perPage, [10, 15, 25, 50, 100]) ? $this->perPage : 15), 'clients' => User::whereIn('id', CustomForm::whereNotNull('client_id')->select('client_id'))->orderBy('name')->get(), 'projects' => Project::withoutGlobalScopes()->whereIn('id', CustomForm::whereNotNull('project_id')->select('project_id'))->orderBy('name')->get(), 'embedForm' => $this->embedId ? CustomForm::find($this->embedId) : null])->layout('layouts.app');
    }
}
