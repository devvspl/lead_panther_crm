<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\CustomFormController;
use App\Models\Campaign;
use App\Models\CustomForm;
use App\Models\Project;
use App\Models\User;
use App\Support\CustomFormSchema;
use App\Support\CustomFormTemplates;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CustomFormEditor extends Component
{
    #[Locked]
    public ?int $formId = null;

    public array $schema = [];

    public int $selected = 0;

    public string $tab = 'build';

    public string $domains = '';

    public bool $showTemplates = false;

    public bool $showSaveTemplate = false;

    public string $templateName = '';

    public string $templateSearch = '';

    #[Locked]
    public string $selectedTemplate = 'builtin:general';

    private bool $initializing = false;

    public function boot(): void
    {
        CustomFormSchema::admin();
    }

    public function mount(?CustomForm $form = null): void
    {
        $this->initializing = true;
        if ($form?->exists) {
            $this->formId = $form->id;
            $this->schema = $form->attributesToArray();
        } else {
            $this->schema = ['uuid' => (string) Str::uuid(), 'name' => 'New Enquiry Form', 'slug' => 'enquiry-'.Str::lower(Str::random(8)), 'description' => '', 'client_id' => '', 'project_id' => '', 'campaign_id' => '', 'fields' => [], 'mapping' => [], 'design' => CustomFormSchema::DESIGN, 'settings' => CustomFormSchema::SETTINGS];
            $this->addField('name');
            $this->addField('mobile');
            $this->addField('email');
            $this->selected = 0;
        }
        $this->schema = array_replace(['description' => '', 'client_id' => null, 'project_id' => null, 'campaign_id' => null], $this->schema);
        foreach ($this->schema['fields'] as &$field) {
            $field = array_replace($this->fieldDefaults(), $field);
        }
        unset($field);
        $this->schema['design']['layout'] ??= $form?->exists ? 'classic' : 'card';
        $this->showTemplates = request()->boolean('templates');
        $this->domains = implode("\n", $this->schema['settings']['allowed_domains'] ?? []);
        $this->initializing = false;
    }

    private function fieldDefaults(): array
    {
        return ['placeholder' => '', 'default' => '', 'required' => false, 'help' => '', 'min' => null, 'max' => null, 'validation' => '', 'options' => '', 'error' => '', 'condition_field' => '', 'condition_value' => '', 'css_class' => '', 'column' => 1, 'step' => 1, 'section' => ''];
    }

    private function template(string $key): array
    {
        if (str_starts_with($key, 'builtin:')) {
            $template = CustomFormTemplates::all()[substr($key, 8)] ?? null;
            abort_unless($template, 404);

            return $template;
        }
        abort_unless(preg_match('/^saved:[0-9]+$/D', $key), 404);
        $form = CustomForm::where('settings->is_template', true)->findOrFail((int) substr($key, 6));

        return ['title' => $form->name, 'summary' => $form->description ?: 'Your reusable form template.', 'category' => 'Saved templates', ...$form->only(['name', 'description', 'fields', 'mapping', 'design']), 'name' => $form->settings['template_form_name'] ?? $form->name];
    }

    public function selectTemplate(string $key): void
    {
        $this->template($key);
        $this->selectedTemplate = $key;
    }

    public function applyTemplate(): void
    {
        $template = $this->template($this->selectedTemplate);
        $this->schema['fields'] = array_map(fn ($field) => array_replace($this->fieldDefaults(), $field), $template['fields']);
        $this->schema['mapping'] = $template['mapping'];
        $this->schema['design'] = array_replace(CustomFormSchema::DESIGN, ['layout' => 'classic'], $template['design']);
        if (! $this->formId) {
            $this->schema['name'] = $template['name'];
            $this->schema['description'] = $template['description'];
        }
        $this->selected = 0;
        $this->showTemplates = false;
        $this->tab = 'design';
        $this->resetErrorBag();
        $this->dispatch('toast', type: 'success', message: 'Template applied to your draft. Customize it, then save or publish when ready.');
    }

    public function openSaveTemplate(): void
    {
        $this->templateName = Str::limit($this->schema['name'].' template', 180, '');
        $this->showSaveTemplate = true;
    }

    public function saveTemplate(): void
    {
        $this->validate(['templateName' => 'required|string|max:180']);
        $copy = $this->schema;
        $copy['name'] = $this->templateName;
        $copy['slug'] = 'template-'.Str::lower(Str::random(16));
        $copy['client_id'] = $copy['project_id'] = $copy['campaign_id'] = null;
        $copy['settings'] = array_replace(CustomFormSchema::SETTINGS, ['is_template' => true, 'template_form_name' => $this->schema['name'], 'success_message' => $this->schema['settings']['success_message']]);
        $copy['mapping'] = array_filter(array_intersect_key($copy['mapping'], array_flip(array_column($copy['fields'], 'key'))), fn ($target) => $target !== 'project');
        $copy = CustomFormSchema::validate($copy);
        $form = CustomForm::create(Arr::only($copy, ['name', 'slug', 'description', 'client_id', 'project_id', 'campaign_id', 'fields', 'mapping', 'design', 'settings']) + ['status' => 'draft', 'created_by' => auth()->id()]);
        CustomFormController::audit('custom_form.template_saved', $form);
        $this->showSaveTemplate = false;
        $this->selectedTemplate = 'saved:'.$form->id;
        $this->showTemplates = true;
        $this->dispatch('toast', type: 'success', message: 'Reusable template saved. It is available in the template gallery.');
    }

    public function selectField(int $index): void
    {
        abort_unless(isset($this->schema['fields'][$index]), 422);
        $this->selected = $index;
        if (! $this->initializing) {
            $this->dispatch('custom-form-field-selected');
        }
    }

    public function updatedSchema($value, string $key): void
    {
        if ($key === 'client_id') {
            $this->schema['project_id'] = '';
            $this->schema['campaign_id'] = '';
        }
        if ($key === 'project_id') {
            $this->schema['campaign_id'] = '';
        }
    }

    public function addField(string $type): void
    {
        abort_unless(isset(CustomFormSchema::TYPES[$type]), 422);
        $key = $type.'_'.Str::lower(Str::random(6));
        $this->schema['fields'][] = ['key' => $key, 'type' => $type, 'label' => CustomFormSchema::TYPES[$type], 'placeholder' => '', 'default' => '', 'required' => in_array($type, ['name', 'mobile']), 'help' => '', 'min' => null, 'max' => null, 'validation' => '', 'options' => in_array($type, ['select', 'radio', 'checkboxes']) ? "Option 1\nOption 2" : '', 'error' => '', 'condition_field' => '', 'condition_value' => '', 'css_class' => '', 'column' => 1, 'step' => 1, 'section' => ''];
        $this->selectField(count($this->schema['fields']) - 1);
        if (in_array($type, ['name', 'mobile', 'email']) && ! in_array($type, $this->schema['mapping'], true)) {
            $this->schema['mapping'][$key] = $type;
        }
    }

    public function moveField(int $from, int $to): void
    {
        if (! isset($this->schema['fields'][$from], $this->schema['fields'][$to])) {
            return;
        }
        $field = array_splice($this->schema['fields'], $from, 1)[0];
        array_splice($this->schema['fields'], $to, 0, [$field]);
        $this->selectField($to);
    }

    public function duplicateField(int $index): void
    {
        abort_unless(isset($this->schema['fields'][$index]), 422);
        $field = $this->schema['fields'][$index];
        $field['key'] .= '_'.Str::lower(Str::random(4));
        $this->schema['fields'][] = $field;
        $this->selectField(count($this->schema['fields']) - 1);
    }

    public function deleteField(int $index): void
    {
        if (! isset($this->schema['fields'][$index])) {
            return;
        }
        unset($this->schema['mapping'][$this->schema['fields'][$index]['key']]);
        array_splice($this->schema['fields'], $index, 1);
        $this->selected = max(0, min($this->selected, count($this->schema['fields']) - 1));
    }

    public function save(bool $publish = false): void
    {
        $this->schema['settings']['allowed_domains'] = array_values(array_filter(array_map('trim', explode("\n", $this->domains))));
        foreach (['client_id', 'project_id', 'campaign_id'] as $key) {
            $this->schema[$key] = ($this->schema[$key] ?? null) ?: null;
        }
        $keys = array_column($this->schema['fields'], 'key');
        $this->schema['mapping'] = array_intersect_key($this->schema['mapping'], array_flip($keys));
        try {
            $schema = CustomFormSchema::validate($this->schema, $publish);
            Validator::make($schema, ['slug' => [Rule::unique('custom_forms', 'slug')->ignore($this->formId)]])->validate();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $firstKey = array_key_first($e->errors());
            if (str_starts_with($firstKey, 'fields.')) {
                $this->tab = 'build';
                $this->selected = (int) explode('.', $firstKey)[1];
            } elseif (str_starts_with($firstKey, 'design.')) {
                $this->tab = 'design';
            } else {
                $this->tab = 'settings';
            }
            $this->dispatch('toast', type: 'error', message: 'Check the highlighted form settings before saving.');

            return;
        }
        $form = $this->formId ? CustomForm::findOrFail($this->formId) : new CustomForm(['created_by' => auth()->id()]);
        $form->fill(Arr::only($schema, ['name', 'slug', 'description', 'client_id', 'project_id', 'campaign_id', 'fields', 'mapping', 'design', 'settings']));
        if (! $form->exists) {
            $form->uuid = (string) Str::uuid();
            $form->status = 'draft';
        }
        if ($publish) {
            $form->published_schema = $form->snapshot();
            $form->status = 'published';
            $form->published_at = now();
        }
        $form->save();
        $this->formId = $form->id;
        $this->schema = array_replace($this->schema, $form->attributesToArray());
        $this->domains = implode("\n", $form->settings['allowed_domains'] ?? []);
        CustomFormController::audit($publish ? 'custom_form.published' : 'custom_form.saved', $form);
        $this->resetErrorBag();
        $this->dispatch('toast', type: 'success', message: $publish ? 'Form published. Embed links are available in Custom Forms.' : 'Draft saved. The published version is unchanged.');
    }

    public function render()
    {
        // Every themed-select binding must exist before Livewire serializes the component.
        $this->schema['mapping'] = array_replace(array_fill_keys(array_column($this->schema['fields'], 'key'), ''), $this->schema['mapping']);

        $saved = $this->formId ? CustomForm::findOrFail($this->formId) : null;
        $current = Arr::only($this->schema, ['name', 'slug', 'description', 'client_id', 'project_id', 'campaign_id', 'fields', 'mapping', 'design', 'settings']);
        $current['settings']['allowed_domains'] = array_values(array_filter(array_map('trim', explode("\n", $this->domains))));
        foreach (['client_id', 'project_id', 'campaign_id'] as $key) {
            $current[$key] = ($current[$key] ?? null) ?: null;
        }
        $previous = $saved ? Arr::only($saved->attributesToArray(), array_keys($current)) : [];
        if ($saved) {
            $previous['design']['layout'] ??= 'classic';
        }
        $hasUnsavedChanges = ! $saved || $current != $previous;
        $publishErrors = [];
        if ($this->tab === 'publish') {
            try {
                CustomFormSchema::validate($current, true);
            } catch (ValidationException $e) {
                $publishErrors = $e->validator->errors()->all();
            }
        }

        $templates = [];
        $templatePreview = null;
        if ($this->showTemplates) {
            foreach (CustomFormTemplates::all() as $key => $item) {
                $templates['builtin:'.$key] = $item;
            }
            foreach (CustomForm::where('settings->is_template', true)->orderByDesc('updated_at')->get() as $item) {
                $templates['saved:'.$item->id] = ['title' => $item->name, 'summary' => $item->description ?: 'Your reusable form template.', 'category' => 'Saved templates', ...$item->only(['name', 'description', 'fields', 'mapping', 'design'])];
            }
            $templatePreview = array_replace($this->schema, $this->template($this->selectedTemplate));
            $templates = array_filter($templates, fn ($item) => $this->templateSearch === '' || Str::contains(mb_strtolower($item['title'].' '.$item['summary'].' '.$item['category']), mb_strtolower(trim($this->templateSearch))));
        }

        return view('livewire.admin.custom-form-editor', [
            'clients' => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['Builder/Developer', 'Builder', 'builder', 'Client', 'client', 'Broker', 'broker', 'Channel Partner', 'channel-partner']))->orderBy('name')->get(['id', 'name']),
            'projects' => Project::withoutGlobalScopes()->when($this->schema['client_id'] ?? null, fn ($q, $id) => $q->where('client_id', $id))->orderBy('name')->get(['id', 'name']),
            'campaigns' => Campaign::withoutGlobalScopes()->where('project_id', ($this->schema['project_id'] ?? null) ?: 0)->orderBy('name')->get(['id', 'name']),
            'saved' => $saved,
            'hasUnsavedChanges' => $hasUnsavedChanges,
            'publishErrors' => $publishErrors,
            'templates' => $templates,
            'templatePreview' => $templatePreview,
        ])->layout('layouts.app');
    }
}
