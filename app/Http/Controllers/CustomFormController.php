<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CustomForm;
use App\Models\CustomFormSubmission;
use App\Services\CustomFormSubmissionService;
use App\Support\CustomFormSchema;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CustomFormController extends Controller
{
    public function show(Request $request, string $identifier)
    {
        $form = CustomForm::where('status', 'published')->whereNotNull('published_schema')->where(fn ($q) => $q->where('uuid', $identifier)->orWhere('slug', $identifier))->firstOrFail();
        $schema = $form->published_schema;
        $domains = $schema['settings']['allowed_domains'];
        $parent = $this->referrerOrigin($request);
        if ($request->boolean('embed') || $request->header('Sec-Fetch-Dest') === 'iframe') {
            abort_if($domains && ! in_array($parent, $domains, true) && $parent !== $request->getSchemeAndHttpHost(), 403, 'This website is not allowed to embed this form.');
        }
        $request->attributes->set('custom_form_frame_ancestors', $domains);
        $token = Crypt::encryptString(json_encode(['uuid' => $form->uuid, 'hash' => hash('sha256', json_encode($schema)), 'expires' => now()->addHours(2)->timestamp, 'parent' => $parent]));

        return response()->view('custom-forms.public', compact('form', 'schema', 'token', 'parent'))->header('Cache-Control', 'no-store');
    }

    public function preview(CustomForm $form)
    {
        CustomFormSchema::admin();
        $schema = CustomFormSchema::validate($form->attributesToArray());

        return response()->view('custom-forms.public', ['form' => $form, 'schema' => $schema, 'token' => '', 'parent' => null, 'preview' => true])->header('Cache-Control', 'no-store');
    }

    private function referrerOrigin(Request $request): ?string
    {
        $p = parse_url($request->header('Referer', ''));

        return isset($p['scheme'], $p['host']) ? CustomFormSchema::origin($p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '')) : null;
    }

    public function submit(Request $request, string $uuid, CustomFormSubmissionService $service)
    {
        $form = CustomForm::where('uuid', $uuid)->where('status', 'published')->whereNotNull('published_schema')->firstOrFail();
        $schema = $form->published_schema;
        $request->validate(['token' => 'required|string|max:12000', 'idempotency_key' => 'required|uuid', 'website' => 'nullable|string|max:0', 'answers' => 'required|array', 'source_url' => 'nullable|url:http,https|max:2048']);
        abort_if(strlen(json_encode($request->input('answers'))) > 262144, 413);
        try {
            $nonce = json_decode(Crypt::decryptString((string) $request->input('token')), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(419, 'Reload the form and try again.');
        }
        abort_unless(($nonce['uuid'] ?? '') === $uuid && ($nonce['expires'] ?? 0) > now()->timestamp, 419, 'This form has expired. Reload it and try again.');
        abort_unless(hash_equals($nonce['hash'] ?? '', hash('sha256', json_encode($schema))), 409, 'This form has changed. Reload it and try again.');
        $domains = $schema['settings']['allowed_domains'];
        $origin = $request->header('Origin');
        abort_if($domains && (($origin && $origin !== $request->getSchemeAndHttpHost() && ! in_array($origin, $domains, true)) || (! empty($nonce['parent']) && $nonce['parent'] !== $request->getSchemeAndHttpHost() && ! in_array($nonce['parent'], $domains, true))), 403);
        $answers = $request->input('answers');
        $files = $request->file('answers', []);
        $mapped = $service->validateAnswers($schema, $answers, $files);
        $fingerprint = $answers;
        foreach ($files as $key => $file) {
            abort_unless($file instanceof UploadedFile, 422);
            $fingerprint[$key] = ['name' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', $file->getRealPath())];
        }
        ksort($fingerprint);
        $hash = hash('sha256', json_encode($fingerprint));
        $record = Cache::lock('custom-form-request:'.$form->id.':'.$request->input('idempotency_key'), 90)->block(5, function () use ($form, $request, $schema, $answers, $files, $mapped, $hash) {
            $existing = $form->submissions()->where('idempotency_key', $request->input('idempotency_key'))->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_hash, $hash), 409, 'This request identifier was already used for different answers.');

                return $existing;
            }
            if ($schema['settings']['duplicate_control']) {
                $repeat = $form->submissions()->where('request_hash', $hash)->whereIn('status', ['created', 'duplicate'])->where('created_at', '>=', now()->subMinutes(10))->first();
                if ($repeat) {
                    return $repeat;
                }
            }
            $stored = $answers;
            $paths = [];
            try {
                foreach ($files as $key => $file) {
                    // Only configured file fields which passed validation may be stored.
                    $field = collect($schema['fields'])->firstWhere('key', $key);
                    abort_unless($field && $field['type'] === 'file' && CustomFormSchema::visible($field, $answers), 422);
                    $path = $file->store('custom-forms/'.$form->uuid, 'local');
                    if (! $path) {
                        throw new \RuntimeException('The private upload could not be stored.');
                    }
                    $paths[] = $path;
                    $stored[$key] = ['file' => true, 'path' => $path, 'name' => mb_substr(basename($file->getClientOriginalName()), 0, 200), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
                }
                $record = $form->submissions()->create(['uuid' => (string) Str::uuid(), 'idempotency_key' => $request->input('idempotency_key'), 'request_hash' => $hash, 'schema' => $schema, 'answers' => $stored, 'mapped' => $mapped, 'status' => 'pending', 'source_url' => $request->input('source_url')]);
                self::audit('custom_form.submitted', $record);

                return $record;
            } catch (\Throwable $e) {
                foreach ($paths as $path) {
                    Storage::disk('local')->delete($path);
                } throw $e;
            }
        });
        if ($record->status === 'pending') {
            $record = $service->process($record);
        }

        return response()->json(['receipt' => $record->uuid, 'status' => $record->status === 'failed' ? 'pending_review' : 'received', 'message' => $schema['settings']['success_message'], 'redirect' => $schema['settings']['redirect_url']], $record->status === 'failed' ? 202 : 200);
    }

    public function attachment(CustomFormSubmission $submission, string $key)
    {
        CustomFormSchema::admin();
        $file = $submission->answers[$key] ?? null;
        abort_unless(is_array($file) && ($file['file'] ?? false) && str_starts_with($file['path'] ?? '', 'custom-forms/') && Storage::disk('local')->exists($file['path']), 404);
        self::audit('custom_form.attachment_downloaded', $submission);

        return Storage::disk('local')->download($file['path'], $file['name'], ['X-Content-Type-Options' => 'nosniff']);
    }

    public static function audit(string $action, $model): void
    {
        AuditLog::create(['user_id' => auth()->id(), 'action' => $action, 'subject_type' => get_class($model), 'subject_id' => $model->id, 'to_value' => ['uuid' => $model->uuid, 'status' => $model->status], 'created_at' => now()]);
    }
}
