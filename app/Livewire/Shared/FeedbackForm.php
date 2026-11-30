<?php

namespace App\Livewire\Shared;

use App\Models\Feedback;
use App\Support\FeedbackAccess;
use Illuminate\Support\Facades\{Cache, DB, RateLimiter, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class FeedbackForm extends Component
{
    use WithFileUploads;

    public bool $showModal = false;
    public string $type = 'suggestion';
    public string $subject = '';
    public string $description = '';
    public $attachment = null;
    #[Locked] public string $submissionToken = '';
    #[Locked] public string $pageUrl = '';

    public function open(string $url): void
    {
        abort_unless(FeedbackAccess::submit(auth()->user()), 403);
        $this->resetValidation();
        $this->reset(['type', 'subject', 'description', 'attachment']);
        $parts = parse_url($url);
        $allowedHost = request()->getHost();
        abort_unless(is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && ($parts['host'] ?? '') === $allowedHost, 422);
        $this->pageUrl = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/');
        $this->submissionToken = (string) Str::uuid();
        $this->showModal = true;
    }

    public function submit(): void
    {
        abort_unless(FeedbackAccess::submit(auth()->user()), 403);
        abort_unless(Str::isUuid($this->submissionToken) && $this->pageUrl !== '', 422);
        $this->subject = trim($this->subject);
        $this->description = trim($this->description);
        $this->validate([
            'type' => ['required', Rule::in(array_keys(Feedback::TYPES))],
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx', 'max:5120'],
        ]);
        $user = auth()->user();
        Cache::lock('feedback-submit:'.$user->id.':'.$this->submissionToken, 30)->block(5, function () use ($user) {
            if (Feedback::where('submission_token', $this->submissionToken)->exists()) return;
            $rateKey = 'feedback-submit:'.$user->id;
            if (RateLimiter::tooManyAttempts($rateKey, 5)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['subject' => 'You have submitted several messages. Please try again in an hour.']);
            }
            $path = null;
            try {
                if ($this->attachment) {
                    $path = $this->attachment->store('feedback/'.$this->submissionToken, 'local');
                    if (! $path) throw new \RuntimeException('Attachment storage failed');
                }
                DB::transaction(fn () => Feedback::create([
                    'submission_token' => $this->submissionToken, 'user_id' => $user->id, 'organization_id' => $user->organization_id,
                    'submitted_name' => $user->name, 'submitted_email' => $user->email, 'submitted_user_code' => $user->user_code,
                    'submitted_role' => $user->getRoleNames()->implode(', '), 'type' => $this->type,
                    'subject' => $this->subject, 'description' => $this->description, 'page_url' => $this->pageUrl,
                    'attachment_path' => $path,
                    'attachment_name' => $this->attachment ? mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', basename(str_replace('\\', '/', $this->attachment->getClientOriginalName()))), 0, 200) : null,
                    'status' => 'pending_review',
                ]));
                RateLimiter::hit($rateKey, 3600);
            } catch (\Throwable $exception) {
                if ($path) Storage::disk('local')->delete($path);
                report($exception);
                throw \Illuminate\Validation\ValidationException::withMessages(['attachment' => 'Feedback could not be saved. Please try again.']);
            }
        });
        $this->showModal = false;
        $this->reset(['subject', 'description', 'attachment']);
        $this->dispatch('toast', type: 'success', message: 'Thank you. Your feedback is pending review.');
    }

    public function render() { return view('livewire.shared.feedback-form'); }
}
