<?php

namespace App\Jobs;

use App\Models\CustomFormSubmission;
use App\Models\User;
use App\Services\NotificationDeliveryService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyCustomFormSubmission implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public int $submissionId) {}

    public function uniqueId(): string
    {
        return 'custom-form-notify:'.$this->submissionId;
    }

    public function handle(NotificationDeliveryService $delivery): void
    {
        $record = CustomFormSubmission::find($this->submissionId);
        if (! $record || $record->notified_at) {
            return;
        }
        $settings = $record->schema['settings'];
        if ($settings['notify_admin'] ?? true) {
            User::where('status', 'active')->whereHas('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'super-admin']))->each(function ($user) use ($delivery, $record) {
                $delivery->sendWeb($user, 'custom_form.submitted', 'New Custom Form Enquiry', 'A submission was received for '.$record->schema['name'].'.', 'custom-form:'.$record->uuid, 'leads', $user->organization_id, CustomFormSubmission::class, $record->id, false, false, false);
            });
        }
        if (! empty($settings['notification_email'])) {
            $delivery->send('email', $settings['notification_email'], 'custom_form_submission', ['form_name' => $record->schema['name'], 'submission_id' => $record->uuid, 'message' => 'A new enquiry was received. View it in Custom Forms → Submissions.'], $record);
        }
        $record->update(['notified_at' => now()]);
    }
}
