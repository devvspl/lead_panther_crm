<?php

namespace App\Livewire\Admin;

use App\Models\{Organization, User, Project, Campaign, Lead, LeadDeliveryPlan, CreditWallet};
use App\Services\{LeadDistributionService, LeadPricingService};
use App\Support\AuditRedactor;
use Livewire\Attributes\Locked;
use Livewire\Component;

class OrganizationDeliveryIssues extends Component
{
    #[Locked] public int $organizationId;
    public function boot(): void
    {
        abort_unless(auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin']), 403);
    }

    public function getIssuesProperty(): array
    {
        $organization = Organization::findOrFail($this->organizationId);
        $owners = User::where('organization_id', $organization->id)->pluck('id');
        $service = app(LeadDistributionService::class);
        $issues = [];
        if ($organization->status !== 'active') $issues[] = ['title' => 'Organization Inactive', 'message' => 'This organization is inactive. Delivery requires an active organization and client account.'];
        $plans = LeadDeliveryPlan::where(fn ($q) => $q->where('organization_id', $organization->id)->orWhereIn('client_id', $owners))->get();
        foreach ($plans as $plan) {
            $health = $service->clientDeliveryHealth($plan);
            foreach ($health['alerts'] as $alert) {
                if (! in_array($alert['type'], ['error', 'warning'], true)) continue;
                $message = $alert['message'];
                if (str_starts_with($message, 'Database schema repair required:')) $message = 'Delivery cannot record lead activity because a required database update is pending. Complete the available system updates.';
                if (str_starts_with($message, 'Queue worker failed:')) $message = 'The background delivery processor failed. Check the latest Process Background Queue result in Scheduled Tasks.';
                $title = match (true) {
                    str_contains($message, 'Insufficient credits') => 'Low Lead Credits',
                    str_contains($message, 'reconciliation') => 'Credit Reconciliation Required',
                    str_contains($message, 'campaign') => 'No Active Campaign Mapping',
                    str_contains($message, 'project') => 'No Active Delivery Configuration',
                    str_contains($message, 'disabled'), str_starts_with($message, 'Delivery is ') => 'Lead Allocation Paused',
                    str_contains($message, 'Internal Processing') => 'Verification / Handover Pending',
                    str_starts_with($message, 'Lead #') => 'Delivery Failed',
                    default => 'Delivery Needs Attention',
                };
                $issues[] = ['title' => $title, 'message' => AuditRedactor::clean($message)];
            }
            if ($plan->state === 'active' && $health['ready'] === 0 && $health['awaiting'] === 0
                && ! $plan->items()->where('status', 'failed')->exists()) {
                $issues[] = ['title' => 'No Eligible Leads', 'message' => 'No undelivered leads are currently ready under this delivery plan. Check the available leads, allocation rules and verification requirements.'];
            }
        }
        if ($plans->isEmpty()) {
            $projects = Project::withoutGlobalScopes()->whereIn('client_id', $owners)->where('status', 'active')->get();
            $enabled = $projects->where('delivery_enabled', true);
            if ($projects->isEmpty()) $issues[] = ['title' => 'No Active Delivery Configuration', 'message' => 'No active client project or delivery plan is configured for this organization.'];
            elseif ($enabled->isEmpty()) $issues[] = ['title' => 'Lead Allocation Paused', 'message' => 'Lead delivery is disabled on all active projects for this organization.'];
            $campaigns = Campaign::withoutGlobalScopes()->whereIn('project_id', $enabled->pluck('id'))->where('status', 'active')->get();
            if ($enabled->isNotEmpty() && $campaigns->isEmpty()) $issues[] = ['title' => 'No Active Campaign Mapping', 'message' => 'The delivery-enabled projects have no active campaign. Map an active campaign to the correct client project.'];
            foreach ($enabled->whereIn('id', $campaigns->pluck('project_id'))->all() as $project) {
                $cost = (int) app(LeadPricingService::class)->resolveCost($project, null, $organization)['cost'];
                $balance = (int) CreditWallet::where('client_id', $project->client_id)->value('balance');
                if ($balance < $cost) $issues[] = ['title' => 'Low Lead Credits', 'message' => 'The billing account for '.$project->name.' has insufficient credits for a delivered lead. Add credits to this client account.'];
            }
            if ($campaigns->isNotEmpty() && ! $service->eligibleClientDeliveryLeads($organization->id)->whereIn('campaign_id', $campaigns->pluck('id'))->exists()) {
                $issues[] = ['title' => 'No Eligible Leads', 'message' => 'No undelivered leads currently meet the active campaign and delivery approval requirements. Check available leads and any pending verification.'];
            }
        }
        $failure = Lead::withoutGlobalScopes()->whereNull('archived_at')->whereIn('client_id', $owners)
            ->whereNull('delivered_at')->whereNotNull('delivery_failed_at')->latest('delivery_failed_at')->first();
        $item = \App\Models\LeadDeliveryItem::whereIn('client_id', $owners)->where('status', 'failed')->latest('updated_at')->first();
        if ($failure || $item) $issues[] = ['title' => 'Delivery Failed', 'message' => AuditRedactor::clean($item?->failure_reason ?: $failure?->delivery_error ?: 'A delivery attempt failed. Review its delivery history for details.')];
        return collect($issues)->unique(fn ($issue) => $issue['title'].'|'.$issue['message'])->values()->all();
    }

    public function render() { return view('livewire.admin.organization-delivery-issues', ['issues' => $this->issues]); }
}
