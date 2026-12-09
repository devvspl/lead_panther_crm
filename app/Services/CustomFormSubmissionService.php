<?php

namespace App\Services;

use App\Jobs\NotifyCustomFormSubmission;
use App\Jobs\ProcessInboundLeadJob;
use App\Models\CustomFormSubmission;
use App\Models\LeadMetadata;
use App\Models\PortalAccount;
use App\Models\Project;
use App\Models\WebhookLog;
use App\Support\CustomFormSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFormSubmissionService
{
    public function validateAnswers(array $schema, array $answers, array $files = []): array
    {
        $rules = [];
        $messages = [];
        $normalized = [];
        foreach ($schema['fields'] as $field) {
            $key = $field['key'];
            if (! CustomFormSchema::visible($field, $normalized) || in_array($field['type'], CustomFormSchema::DISPLAY_TYPES, true)) {
                continue;
            }
            $value = $field['type'] === 'file' ? ($files[$key] ?? null) : ($answers[$key] ?? ($field['default'] ?? null));
            if ($value === '') {
                $value = null;
            }
            $normalized[$key] = $value;
            $rule = [! empty($field['required']) ? 'required' : 'nullable'];
            switch ($field['type']) {
                case 'email': $rule[] = 'email';
                    $rule[] = 'max:254';
                    break;
                case 'phone': case 'mobile': $rule[] = 'regex:/^[+0-9 ()-]{7,25}$/D';
                    break;
                case 'number': $rule[] = 'numeric';
                    break;
                case 'url': $rule[] = 'url:http,https';
                    $rule[] = 'max:2048';
                    break;
                case 'date': $rule[] = 'date_format:Y-m-d';
                    break;
                case 'time': $rule[] = 'date_format:H:i';
                    break;
                case 'select': case 'radio': $rule[] = Rule::in(CustomFormSchema::options($field));
                    break;
                case 'checkboxes': $rule[] = 'array';
                    $rules[$key.'.*'] = [Rule::in(CustomFormSchema::options($field))];
                    break;
                case 'consent': if (! empty($field['required']) || $value !== null) {
                    $rule[] = 'accepted';
                } break;
                case 'file': $rule[] = 'file';
                    $rule[] = 'mimes:'.$schema['settings']['file_types'];
                    $rule[] = 'max:'.$schema['settings']['max_file_kb'];
                    break;
                default: $rule[] = 'string';
                    $rule[] = 'max:'.(($field['max'] ?? null) ?: 10000);
            }
            if (! empty($field['min']) && ! in_array($field['type'], ['file', 'consent', 'date', 'time'], true)) {
                $rule[] = 'min:'.$field['min'];
            }
            if (! empty($field['max']) && ! in_array($field['type'], ['file', 'consent', 'date', 'time'], true)) {
                $rule[] = 'max:'.$field['max'];
            }
            if (! empty($field['validation'])) {
                $rule[] = $field['validation'];
            }
            $rules[$key] = $rule;
            if (! empty($field['error'])) {
                foreach (['required', 'email', 'regex', 'in', 'min', 'max', 'accepted', 'numeric', 'integer', 'alpha', 'alpha_num'] as $suffix) {
                    $messages[$key.'.'.$suffix] = $field['error'];
                }
            }
        }
        Validator::make($normalized, $rules, $messages, collect($schema['fields'])->pluck('label', 'key')->all())->validate();
        $mapped = [];
        foreach ($schema['mapping'] as $key => $target) {
            if ($target && array_key_exists($key, $normalized) && $normalized[$key] !== null) {
                $mapped[$target] = $normalized[$key];
            }
        }
        $mapped['mobile'] = preg_replace('/[^0-9]/', '', (string) ($mapped['mobile'] ?? ''));
        Validator::make($mapped, ['name' => 'required|string|max:255', 'mobile' => ['required', 'regex:/^[0-9]{7,15}$/D'], 'email' => 'nullable|email|max:254', 'city' => 'nullable|string|max:100', 'location' => 'nullable|string|max:255', 'property_type' => 'nullable|string|max:100', 'requirement' => 'nullable|string|max:10000', 'budget' => 'nullable|max:100'])->validate();
        if (isset($mapped['project'])) {
            $project = Project::withoutGlobalScopes()->find($schema['project_id']);
            if (! $project || ! in_array((string) $mapped['project'], [(string) $project->id, $project->name], true)) {
                throw ValidationException::withMessages(['project' => 'The project answer must match this form’s configured project.']);
            }
            unset($mapped['project']);
        }

        return $mapped;
    }

    public function process(CustomFormSubmission $submission): CustomFormSubmission
    {
        return Cache::lock('custom-submission:'.$submission->uuid, 90)->block(5, function () use ($submission) {
            $submission->refresh();
            if (in_array($submission->status, ['created', 'duplicate'], true)) {
                return $submission;
            }
            $submission->increment('attempts');
            try {
                // Serialize custom-form intake across forms for the same contact before CRM deduplication.
                Cache::lock('custom-contact:'.hash('sha256', (string) ($submission->mapped['mobile'] ?? '')), 90)->block(5, function () use ($submission) {
                    DB::transaction(function () use ($submission) {
                        $payload = array_merge($submission->mapped ?? [], ['_submission_uuid' => $submission->uuid, '_form_name' => $submission->schema['name']]);
                        $account = PortalAccount::firstOrCreate(['type' => 'custom_form', 'name' => 'Custom Forms'], ['status' => 'active']);
                        $log = WebhookLog::create(['portal_account_id' => $account->id, 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'processed' => false, 'received_at' => now()]);
                        $submission->update(['webhook_log_id' => $log->id]);
                        (new ProcessInboundLeadJob($log))->handle();
                        $log->refresh();
                        $leadId = LeadMetadata::withoutGlobalScopes()->where('key', 'custom_form_submission')->where('value', $submission->uuid)->value('lead_id');
                        if (! $log->processed || ! $leadId) {
                            throw new \RuntimeException('The existing lead processor did not confirm creation.');
                        }
                        $submission->update(['lead_id' => $leadId, 'status' => str_starts_with($log->error_message ?? '', 'Duplicate lead detected') ? 'duplicate' : 'created', 'error' => null]);
                    });
                });
            } catch (\Throwable $e) {
                report($e);
                $submission->update(['status' => 'failed', 'error' => 'Lead creation did not complete. Check the configured project/campaign and platform account, then retry.']);
            }
            if (in_array($submission->status, ['created', 'duplicate'], true) && ! $submission->notified_at) {
                try {
                    NotifyCustomFormSubmission::dispatch($submission->id)->afterCommit();
                } catch (\Throwable $e) {
                    report($e);
                } // A mail/queue outage must not undo a recorded enquiry.
            }

            return $submission->fresh();
        });
    }
}
