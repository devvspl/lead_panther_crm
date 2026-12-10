<?php

namespace App\Support;

use App\Models\Campaign;
use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFormSchema
{
    public const TYPES = ['text' => 'Single Line Text', 'name' => 'Full Name', 'email' => 'Email', 'phone' => 'Phone Number', 'mobile' => 'Mobile Number', 'number' => 'Number', 'textarea' => 'Textarea', 'select' => 'Dropdown', 'radio' => 'Radio Buttons', 'checkboxes' => 'Checkboxes', 'date' => 'Date Picker', 'time' => 'Time Picker', 'file' => 'File Upload', 'hidden' => 'Hidden Field', 'url' => 'URL', 'heading' => 'Heading', 'paragraph' => 'Description / Paragraph', 'divider' => 'Divider', 'consent' => 'Consent Checkbox'];

    public const MAPPINGS = ['name' => 'Lead Name', 'mobile' => 'Mobile', 'email' => 'Email', 'city' => 'City', 'location' => 'Location', 'budget' => 'Budget', 'property_type' => 'Property Type', 'requirement' => 'Requirement / Notes', 'project' => 'Configured Project Reference'];

    public const DISPLAY_TYPES = ['heading', 'paragraph', 'divider'];

    public const DESIGN = ['width' => 720, 'background' => '#ffffff', 'primary_color' => '#4f46e5', 'text_color' => '#111827', 'label_color' => '#374151', 'border_color' => '#d1d5db', 'radius' => 8, 'input_height' => 42, 'font_size' => 14, 'button_text' => 'Submit Enquiry', 'button_color' => '#4f46e5', 'button_alignment' => 'left', 'spacing' => 16, 'label_position' => 'above', 'custom_css' => ''];

    public const SETTINGS = ['success_message' => 'Thank you. Your enquiry has been received.', 'redirect_url' => '', 'allowed_domains' => [], 'duplicate_control' => true, 'notification_email' => '', 'notify_admin' => true, 'show_branding' => true, 'lead_type' => '', 'max_file_kb' => 5120, 'file_types' => 'jpg,jpeg,png,webp,pdf,txt,csv,docx,xlsx'];

    public static function admin(): void
    {
        abort_unless(auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin']), 403);
    }

    public static function options(array $field): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) ($field['options'] ?? ''))), fn ($v) => $v !== ''));
    }

    public static function visible(array $field, array $answers): bool
    {
        $key = $field['condition_field'] ?? '';
        if ($key === '') {
            return true;
        }
        $value = $answers[$key] ?? null;

        return is_array($value) ? in_array((string) ($field['condition_value'] ?? ''), $value, true) : (string) $value === (string) ($field['condition_value'] ?? '');
    }

    public static function validate(array $schema, bool $publish = false): array
    {
        $schema['design'] = array_replace(self::DESIGN, $schema['design'] ?? []);
        $schema['settings'] = array_replace(self::SETTINGS, $schema['settings'] ?? []);
        $schema['design']['layout'] ??= 'classic';
        Validator::make($schema, [
            'name' => 'required|string|max:180', 'slug' => ['required', 'string', 'max:180', 'regex:/^[a-z0-9][a-z0-9-]*$/D'], 'description' => 'nullable|string|max:4000',
            'client_id' => 'nullable|integer|exists:users,id', 'project_id' => 'nullable|integer|exists:projects,id', 'campaign_id' => 'nullable|integer|exists:campaigns,id',
            'fields' => 'present|array', 'fields.*.key' => ['required', 'distinct', 'regex:/^[a-z][a-z0-9_]{0,59}$/D'], 'fields.*.type' => ['required', Rule::in(array_keys(self::TYPES))],
            'fields.*.label' => 'required|string|max:250', 'fields.*.placeholder' => 'nullable|string|max:250', 'fields.*.help' => 'nullable|string|max:1000', 'fields.*.default' => 'nullable|string|max:2000',
            'fields.*.required' => 'boolean', 'fields.*.min' => 'nullable|integer|min:0|max:10000', 'fields.*.max' => 'nullable|integer|min:1|max:10000',
            'fields.*.options' => 'nullable|string|max:16000', 'fields.*.error' => 'nullable|string|max:500', 'fields.*.validation' => ['nullable', Rule::in(['', 'alpha', 'alpha_num', 'integer', 'numeric'])],
            'fields.*.condition_field' => 'nullable|string|max:60', 'fields.*.condition_value' => 'nullable|string|max:2000', 'fields.*.css_class' => ['nullable', 'regex:/^[a-zA-Z0-9_ -]{0,120}$/D'],
            'fields.*.column' => ['required', Rule::in([1, 2])], 'fields.*.step' => 'required|integer|min:1|max:50', 'fields.*.section' => 'nullable|string|max:150',
            'design.width' => 'integer|min:280|max:1600', 'design.radius' => 'integer|min:0|max:40', 'design.input_height' => 'integer|min:30|max:90', 'design.font_size' => 'integer|min:12|max:28', 'design.spacing' => 'integer|min:4|max:48',
            'design.button_text' => 'required|string|max:80', 'design.button_alignment' => [Rule::in(['left', 'center', 'right'])], 'design.label_position' => [Rule::in(['above', 'inline'])], 'design.custom_css' => 'nullable|string|max:2000',
            'design.layout' => [Rule::in(['classic', 'card', 'minimal', 'split'])],
            'settings.success_message' => 'required|string|max:2000', 'settings.redirect_url' => ['nullable', 'url:http,https', 'max:2048'], 'settings.notification_email' => 'nullable|email|max:254',
            'settings.allowed_domains' => 'array', 'settings.allowed_domains.*' => ['required', 'url:http,https', 'max:253'], 'settings.max_file_kb' => 'integer|min:1|max:10240',
            'settings.file_types' => ['required', 'regex:/^(jpg|jpeg|png|webp|pdf|txt|csv|docx|xlsx)(,(jpg|jpeg|png|webp|pdf|txt|csv|docx|xlsx))*$/D'],
            'settings.duplicate_control' => 'boolean', 'settings.notify_admin' => 'boolean', 'settings.show_branding' => 'boolean', 'settings.lead_type' => 'nullable|string|max:100',
            'settings.is_template' => 'sometimes|boolean',
            'settings.template_form_name' => 'sometimes|string|max:180',
            'mapping' => 'array', 'mapping.*' => ['nullable', Rule::in(array_keys(self::MAPPINGS))],
        ])->validate();
        foreach (['background', 'primary_color', 'text_color', 'label_color', 'border_color', 'button_color'] as $color) {
            if (! preg_match('/^#[a-f0-9]{6}$/iD', $schema['design'][$color] ?? '')) {
                throw ValidationException::withMessages(['design.'.$color => 'Use a six-digit hex color.']);
            }
        }
        foreach ($schema['settings']['allowed_domains'] as &$domain) {
            $domain = self::origin($domain);
            if (! $domain) {
                throw ValidationException::withMessages(['settings.allowed_domains' => 'Use complete http(s) origins without paths or credentials.']);
            }
        } unset($domain);
        $schema['settings']['allowed_domains'] = array_values(array_unique($schema['settings']['allowed_domains']));
        $keys = array_column($schema['fields'], 'key');
        $targets = [];
        foreach ($schema['fields'] as $index => $field) {
            if (($field['min'] ?? null) !== null && ($field['max'] ?? null) !== null && $field['min'] > $field['max']) {
                throw ValidationException::withMessages(['fields.'.$index.'.max' => 'Maximum must be at least minimum.']);
            }
            if (in_array($field['type'], ['select', 'radio', 'checkboxes']) && ! self::options($field)) {
                throw ValidationException::withMessages(['fields.'.$index.'.options' => 'Add at least one option.']);
            }
            if (! empty($field['condition_field']) && (! in_array($field['condition_field'], array_slice($keys, 0, $index), true))) {
                throw ValidationException::withMessages(['fields.'.$index.'.condition_field' => 'Conditions may reference an earlier field only.']);
            }
            $target = $schema['mapping'][$field['key']] ?? '';
            if ($target !== '') {
                if (in_array($target, $targets, true) || in_array($field['type'], [...self::DISPLAY_TYPES, 'file', 'checkboxes', 'consent'])) {
                    throw ValidationException::withMessages(['mapping' => 'Map each CRM field once using a scalar input field.']);
                }
                $targets[] = $target;
            }
        }
        if ($schema['project_id'] ?? null) {
            $project = Project::withoutGlobalScopes()->findOrFail($schema['project_id']);
            if (($schema['client_id'] ?? null) && $project->client_id != $schema['client_id']) {
                throw ValidationException::withMessages(['project_id' => 'Project must belong to the associated client.']);
            }
        }
        if (($schema['campaign_id'] ?? null) && (! ($schema['project_id'] ?? null) || ! Campaign::withoutGlobalScopes()->whereKey($schema['campaign_id'])->where('project_id', $schema['project_id'])->exists())) {
            throw ValidationException::withMessages(['campaign_id' => 'Campaign must belong to the selected project.']);
        }
        if ($publish) {
            foreach (['name', 'mobile'] as $required) {
                $key = array_search($required, $schema['mapping'], true);
                $field = collect($schema['fields'])->firstWhere('key', $key);
                if (! $key || ! $field || empty($field['required']) || ! empty($field['condition_field']) || in_array($field['type'], ['hidden', ...self::DISPLAY_TYPES])) {
                    throw ValidationException::withMessages(['mapping' => 'Publishing requires unconditional, required Lead Name and Mobile mappings.']);
                }
            }
            if (in_array('project', $targets) && empty($schema['project_id'])) {
                throw ValidationException::withMessages(['mapping' => 'Project field mapping requires a configured project.']);
            }
        }
        $schema['design']['custom_css'] = self::css((string) $schema['design']['custom_css']);

        return $schema;
    }

    public static function origin(string $value): ?string
    {
        $p = parse_url(trim($value));
        if (! $p || ! in_array($p['scheme'] ?? '', ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment']) || ! in_array($p['path'] ?? '', ['', '/'], true)) {
            return null;
        }

        return strtolower($p['scheme'].'://'.$p['host']).(isset($p['port']) ? ':'.$p['port'] : '');
    }

    public static function css(string $css): string
    {
        // Declaration-only styling is scoped to the form wrapper. No selectors, URLs or executable CSS.
        $safe = [];
        foreach (explode(';', $css) as $declaration) {
            if (preg_match('/^\s*(padding|margin|font-weight|line-height|letter-spacing|box-shadow)\s*:\s*([#a-zA-Z0-9.,% ()-]+)\s*$/D', $declaration, $m)
                && ! preg_match('/url|expression|var\(|javascript|import/i', $m[2])) {
                $safe[] = $m[1].':'.$m[2];
            }
        }

        return implode(';', $safe);
    }
}
