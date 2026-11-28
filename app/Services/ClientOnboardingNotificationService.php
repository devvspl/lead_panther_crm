<?php

namespace App\Services;

use App\Mail\ClientOnboardedMail;
use App\Models\Organization;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ClientOnboardingNotificationService
{
    public const RECIPIENT_EMAIL = 'leads@leadpanther.com';

    /**
     * Notify internal operations when a new client organization is onboarded.
     *
     * @param Organization $organization
     * @param array $details
     * @return bool Whether the notification was dispatched or skipped
     */
    public function send(Organization $organization, array $details = []): bool
    {
        $orgId = $organization->id;
        $orgName = $details['client_name'] ?? $organization->name;
        $cacheKey = "client_onboarded_email_sent:{$orgId}";

        // Prevent duplicate emails if the onboarding request is retried or repeated
        if (!Cache::add($cacheKey, true, now()->addDay())) {
            Log::info("[ClientOnboardingNotification] Skipped duplicate onboarding email for Organization #{$orgId} ({$orgName}) — already sent.");
            return false;
        }

        try {
            // Fill default details if not provided
            $details['client_name'] = $orgName;
            $details['client_id'] = $details['client_id'] ?? $orgId;
            $details['status'] = $details['status'] ?? $organization->status ?? 'active';
            $details['onboarding_time'] = $details['onboarding_time'] ?? now()->format('M d, Y h:i A T');
            $details['created_by'] = $details['created_by'] ?? (auth()->check() ? auth()->user()->name : 'Super Admin');
            $details['action_url'] = $details['action_url'] ?? url('/admin/organizations/' . $orgId);

            Mail::to(self::RECIPIENT_EMAIL)->send(new ClientOnboardedMail($organization, $details));

            Log::info("[ClientOnboardingNotification] Successfully dispatched onboarding email for Organization #{$orgId} ({$orgName}) to " . self::RECIPIENT_EMAIL);
            return true;
        } catch (Throwable $e) {
            // Failure must never interrupt or roll back registration
            Log::error("[ClientOnboardingNotification] Failed to send onboarding email for Organization #{$orgId} ({$orgName}) to " . self::RECIPIENT_EMAIL . ": " . $e->getMessage(), [
                'exception' => $e,
                'organization_id' => $orgId,
                'details' => $details,
            ]);
            return false;
        }
    }
}
