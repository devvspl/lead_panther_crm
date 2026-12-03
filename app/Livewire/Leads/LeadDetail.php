<?php

namespace App\Livewire\Leads;

use Livewire\Component;
use App\Models\Lead;
use App\Models\User;
use App\Models\LeadCommunication;
use App\Models\LeadCall;
use App\Models\Meeting;
use App\Models\SiteVisit;
use App\Models\Negotiation;
use App\Models\Booking;
use App\Models\PaymentReceived;
use App\Models\Followup;
use App\Models\LeadReplacement;
use App\Models\ReplacementReason;
use App\Models\LeadStatusHistory;
use App\Models\LeadAssignment;
use App\Models\AuditLog;
use Carbon\Carbon;
use Livewire\Attributes\On;
use App\Models\Project;
use App\Models\ProjectUnit;
use App\Services\LeadJourneyService;
use App\Services\NotificationDeliveryService;
use App\Support\NavigationConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\WithFileUploads;

class LeadDetail extends Component
{
    use WithFileUploads;

    public $paymentProof = null;

    public string $replacementSupportingInfo = '';

    public bool $isOpen = false;

    use \Livewire\WithPagination;

    public function getQualityHistoryProperty()
    {
        $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->find($this->leadId);
        abort_unless($lead && $this->hasLeadAccess($lead, auth()->user()), 403);
        return $lead->qualityFeedbacks()->with(['user', 'organization'])
            ->when(! \App\Support\FeedbackAccess::review(auth()->user()), fn ($q) => $q->where('organization_id', auth()->user()->organization_id))
            ->latest('id')->paginate(10, ['*'], 'qualityHistoryPage');
    }

    public ?int $leadId = null;

    public string $activeTab = 'stage_details'; // stage_details, timeline, communications

    // Stage-specific form inputs
    public string $actionRemarks = '';

    public string $targetNextStage = '';

    // Contact / Call Form
    public string $callOutcome = 'Connected';

    public int $callDuration = 5;

    public string $callNotes = '';

    // Follow-up Form
    public string $followupDueAt = '';

    public string $followupNote = '';

    public string $followupType = 'call';

    public string $followupOutcome = 'connected';

    public string $followupOutcomeNotes = '';

    public ?int $completingFollowupId = null;

    public ?int $reschedulingFollowupId = null;

    public ?int $cancellingFollowupId = null;

    public string $cancellationReason = '';

    public bool $scheduleNextFollowup = false;

    public string $nextFollowupDueAt = '';

    public string $nextFollowupType = 'call';

    public string $nextFollowupNote = '';

    public string $followupCompleteOutcome = 'Completed';

    // Assign Follow-Up Modal State
    public bool $showAssignFollowupModal = false;
    public ?int $assigneeId = null;
    public string $assignDueAt = '';
    public string $assignType = 'call';
    public string $assignNote = '';

    // Reassign Follow-Up Modal State
    public bool $showReassignFollowupModal = false;
    public ?int $reassignFollowupId = null;
    public ?int $reassigneeId = null;
    public string $reassignDueAt = '';
    public string $reassignNote = '';

    // Request Follow-Up Modal State
    public bool $showRequestFollowupModal = false;
    public ?int $requestAssigneeId = null;
    public string $requestDueAt = '';
    public string $requestType = 'call';
    public string $requestNote = '';

    // Meeting Form
    public string $meetingScheduledAt = '';

    public string $meetingLocation = 'Site Office';

    public string $meetingStatus = 'Scheduled';

    public string $meetingNotes = '';

    // Site Visit Form
    public string $visitDate = '';

    public string $visitAttendance = 'attended';

    public string $visitOutcome = 'Liked layout';

    public string $visitRemarks = '';

    // Negotiation Form
    public string $quotedAmount = '';

    public string $negotiationNotes = '';

    // Booking Form
    public string $bookingUnit = '';

    public string $bookingAmount = '';

    public string $bookingDate = '';

    // Payment Form
    public string $paymentAmount = '';

    public string $paymentMethod = 'Bank Transfer';

    public string $paymentTransactionId = '';

    public string $paymentNotes = '';

    // Lost / Invalid Form
    public string $lostReason = 'Budget mismatch';

    public string $lostRemarks = '';

    // Replacement Form
    public ?int $replacementReasonId = null;

    public string $replacementRemarks = '';

    #[On('lead-display-config-updated')]
    public function refreshDisplayPreferences(): void
    {
        // Re-renders the lead details drawer with the updated organization display preferences
    }

    #[On('lead-updated')]
    public function refreshLead(): void
    {
        // Re-renders the lead details drawer with updated lead data
    }

    #[On('open-lead-detail')]
    public function openLead(int $id, ?string $tab = null): void
    {
        $user = auth()->user();
        $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->with(['client', 'project' => fn ($q) => Lead::usesSalesPanel() ? $q->withoutGlobalScopes() : $q, 'campaign' => fn ($q) => Lead::usesSalesPanel() ? $q->withoutGlobalScopes() : $q, 'leadSource', 'assignedTo', 'siteVisits', 'followups', 'meetings', 'bookings.payments'])->find($id);

        if (!$lead) {
            $this->dispatch('toast', type: 'error', message: 'Lead not found.');

            return;
        }

        // Backend authorization validation
        if (!$this->hasLeadAccess($lead, $user)) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You do not have permission to access this lead.');

            return;
        }

        $this->leadId = $id;
        $this->isOpen = true;
        $this->resetPage('qualityHistoryPage');
        $this->activeTab = ($tab && in_array($tab, ['stage_details', 'timeline', 'communications', 'quality'])) ? $tab : 'stage_details';

        // Prepopulate default form dates and fields
        $this->followupDueAt = now()->addDays(1)->format('Y-m-d\TH:i');
        $this->followupNote = '';
        $this->followupType = 'call';
        $this->followupOutcome = 'connected';
        $this->followupOutcomeNotes = '';
        $this->completingFollowupId = null;
        $this->reschedulingFollowupId = null;
        $this->cancellingFollowupId = null;
        $this->cancellationReason = '';
        $this->scheduleNextFollowup = false;
        $this->nextFollowupDueAt = now()->addDays(2)->format('Y-m-d\TH:i');
        $this->nextFollowupType = 'call';
        $this->nextFollowupNote = '';
        $this->meetingScheduledAt = now()->addDays(1)->format('Y-m-d\TH:i');
        $this->meetingLocation = 'Site Office';
        $this->visitDate = now()->addDays(2)->format('Y-m-d\TH:i');
        $this->bookingDate = now()->format('Y-m-d');
        $this->actionRemarks = '';
        $this->targetNextStage = '';

        // Prepopulate existing stage data if present
        $latestVisit = $lead->siteVisits()->latest()->first();
        if ($latestVisit) {
            $this->visitAttendance = $latestVisit->attendance ?: 'attended';
            $this->visitOutcome = $latestVisit->outcome ?: 'Liked layout';
            $this->visitRemarks = $latestVisit->remarks ?: '';
        }

        $latestMeeting = $lead->meetings()->latest()->first();
        if ($latestMeeting) {
            $this->meetingLocation = $latestMeeting->location ?: 'Site Office';
            $this->meetingStatus = $latestMeeting->outcome ?: 'Scheduled';
            $this->meetingNotes = $latestMeeting->notes ?: '';
        }

        $latestBooking = $lead->bookings()->latest()->first();
        if ($latestBooking) {
            $this->bookingUnit = $latestBooking->unit?->unit_number ?? '';
            $this->bookingAmount = \App\Support\FinancialVisibility::allowed() ? (string) $latestBooking->booking_amount : '';
            $this->paymentAmount = \App\Support\FinancialVisibility::allowed() ? (string) $latestBooking->booking_amount : '';
        }

        $firstReason = ReplacementReason::first();
        $this->replacementReasonId = $firstReason ? $firstReason->id : null;
        $this->replacementRemarks = '';
    }

    #[On('lead-archived')]
    public function close(): void
    {
        $this->isOpen = false;
        $this->leadId = null;
    }

    /**
     * Strict role & organization access check
     */
    protected function hasLeadAccess(Lead $lead, $user): bool
    {
        if ($lead->internal_processing_pending) return false;
        if (! $user) {
            return false;
        }
        if (Lead::usesSalesPanel()) {
            return Lead::panelQuery()->whereKey($lead->id)->exists();
        }

        $roleKey = NavigationConfig::getRoleKey($user);

        if ($roleKey === 'super-admin' || $user->hasRole('Super Admin') || $user->hasRole('super-admin')) {
            return true;
        }

        if ($roleKey === 'sales-executive' || $user->hasRole('sales-executive') || $user->hasRole('Sales Executive')) {
            return (int) $lead->assigned_to === (int) $user->id || $lead->followups()->where('assigned_to', $user->id)->exists();
        }

        if ($roleKey === 'builder' || $user->hasRole('builder') || $user->hasRole('Builder')) {
            $orgId = $user->organization_id;
            if (!$orgId) {
                return (int) $lead->client_id === (int) $user->id || (int) $lead->assigned_to === (int) $user->id;
            }

            return ($lead->client && (int) $lead->client->organization_id === (int) $orgId)
                || ($lead->assignedTo && (int) $lead->assignedTo->organization_id === (int) $orgId)
                || (int) $lead->client_id === (int) $user->id
                || (int) $lead->assigned_to === (int) $user->id;
        }

        return true;
    }

    protected function getActiveLead(): ?Lead
    {
        if (! $this->leadId) {
            return null;
        }
        $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->find($this->leadId);
        if (!$lead || !$this->hasLeadAccess($lead, auth()->user())) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized action on lead.');

            return null;
        }
        if (Lead::usesSalesPanel()) {
            $lead->load(['campaign' => fn ($q) => $q->withoutGlobalScopes(), 'project' => fn ($q) => $q->withoutGlobalScopes()]);
        }

        return $lead;
    }

    /**
     * Unified state transition recorder with validation and audit logging
     */
    protected function recordStageTransition(Lead $lead, string $newStage, string $remarks = ''): void
    {
        $oldStage = $lead->current_stage;
        $user = auth()->user();

        $updateData = [
            'current_stage' => $newStage,
            'status' => in_array($newStage, ['closed_won']) ? 'closed_won' : (in_array($newStage, ['lost', 'invalid', 'unreachable']) ? 'closed' : 'in_progress'),
        ];

        if (! $lead->first_response_at && ! Lead::usesSalesPanel()) {
            $updateData['first_response_at'] = now();
        }

        $lead->update($updateData);

        LeadStatusHistory::create([
            'lead_id' => $lead->id,
            'from_status' => $oldStage,
            'to_status' => $newStage,
            'changed_by' => $user?->id ?? 1,
            'changed_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $user?->id ?? 1,
            'action' => 'lead.stage_changed',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'from_value' => json_encode(['current_stage' => $oldStage]),
            'to_value' => json_encode([
                'current_stage' => $newStage,
                'remarks' => $remarks,
            ]),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
            'created_at' => now(),
        ]);
    }

    // -------------------------------------------------------------------------
    // STAGE-SPECIFIC ACTIONS
    // -------------------------------------------------------------------------

    // Stage 1: New / Contacted
    protected function performLogCallAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'callOutcome' => 'required|string|max:100',
            'callDuration' => 'required|integer|min:0',
        ]);

        $user = auth()->user();

        LeadCall::create([
            'lead_id' => $lead->id,
            'user_id' => $user?->id ?? 1,
            'duration_seconds' => $this->callDuration * 60,
            'outcome' => $this->callOutcome,
            'called_at' => now(),
        ]);

        if (!$lead->first_response_at) {
            $lead->update(['first_response_at' => now()]);
        }

        if (in_array(Lead::usesSalesPanel() ? Lead::normalizeStage($lead->current_stage) : $lead->current_stage, ['new', 'assigned'])) {
            $this->recordStageTransition($lead, 'contacted', "Call logged: {$this->callOutcome}");
        } else {
            AuditLog::create([
                'user_id' => $user?->id ?? 1,
                'action' => 'lead.call_logged',
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'from_value' => json_encode([]),
                'to_value' => json_encode(['outcome' => $this->callOutcome, 'duration_minutes' => $this->callDuration, 'notes' => $this->callNotes]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
                'created_at' => now(),
            ]);
        }

        if (Lead::usesSalesPanel()) {
            $this->logLeadAction($lead, 'contact_recorded', [], ['outcome' => $this->callOutcome, 'duration_minutes' => $this->callDuration], $this->callNotes);
        }
        $this->dispatch('toast', type: 'success', message: 'Call log recorded successfully.');
        $this->dispatch('lead-updated');
    }

    protected function performAddRemarksAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'actionRemarks' => 'required|string|min:3|max:1000',
        ]);

        $user = auth()->user();

        AuditLog::create([
            'user_id' => $user?->id ?? 1,
            'action' => 'lead.note_added',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'from_value' => json_encode([]),
            'to_value' => json_encode(['note' => $this->actionRemarks]),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
            'created_at' => now(),
        ]);

        $this->actionRemarks = '';
        $this->dispatch('toast', type: 'success', message: 'Remarks saved to activity history.');
        $this->dispatch('lead-updated');
    }

    // Stage 2: Interested -> Schedule Follow-up or Advance
    protected function performMarkInterestedAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->recordStageTransition($lead, 'interested', $this->actionRemarks ?: 'Customer confirmed interest in project.');
        $this->actionRemarks = '';
        $this->dispatch('toast', type: 'success', message: 'Lead marked as Interested.');
        $this->dispatch('lead-updated');
    }

    protected function performScheduleFollowupAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'followupDueAt' => Lead::usesSalesPanel() ? 'required|date|after:now' : 'required|date',
            'followupType' => 'required|string|in:call,whatsapp,meeting,site_visit,other',
            'followupNote' => 'nullable|string|max:500',
        ]);

        $user = auth()->user();

        $fu = Followup::create([
            'lead_id' => $lead->id,
            'created_by' => $user?->id ?? 1,
            'due_at' => Carbon::parse($this->followupDueAt),
            'type' => $this->followupType ?: 'call',
            'note' => $this->followupNote ?: 'Customer follow-up ' . ($this->followupType ?: 'call'),
            'status' => 'pending',
        ]);

        if (in_array(Lead::usesSalesPanel() ? Lead::normalizeStage($lead->current_stage) : $lead->current_stage, ['new', 'assigned', 'contacted', 'interested'])) {
            $this->recordStageTransition($lead, 'follow_up', "Follow-up ({$fu->type_label}) scheduled for {$this->followupDueAt}");
        }

        AuditLog::create([
            'user_id' => auth()->id() ?? 1,
            'action' => 'lead.followup_scheduled',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
            'from_value' => null,
            'to_value' => json_encode([
                'followup_id' => $fu->id,
                'due_at' => $this->followupDueAt,
                'type' => $fu->type,
                'note' => $fu->note,
            ]),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
            'created_at' => now(),
        ]);

        $this->followupNote = '';
        $this->dispatch('toast', type: 'success', message: 'Follow-up scheduled successfully.');
        $this->dispatch('lead-updated');
    }

    // Stage 3: Follow-Up & Reminder
    protected function performCompleteFollowupAction(int $followupId): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $fu = Followup::where('lead_id', $lead->id)->find($followupId);
        if ($fu) {
            if (Lead::usesSalesPanel()) {
                $this->validatePendingFollowup($fu);
            }

            if ($this->scheduleNextFollowup) {
                $this->validate([
                    'nextFollowupDueAt' => Lead::usesSalesPanel() ? 'required|date|after:now' : 'required|date',
                    'nextFollowupType' => 'required|string|in:call,whatsapp,meeting,site_visit,other',
                    'nextFollowupNote' => 'nullable|string|max:500',
                ]);
            }

            $outcomeNotes = $this->followupOutcomeNotes ?: $this->followupNote;
            $fu->update([
                'status' => 'completed',
                'outcome' => $this->followupOutcome ?: 'connected',
                'outcome_notes' => $outcomeNotes,
                'completed_at' => now(),
                'completed_by' => auth()->id(),
            ]);

            if ($fu->isRequested() && $fu->requested_by) {
                $fu->update([
                    'request_status' => Followup::REQUEST_COMPLETED,
                ]);

                $requester = User::find($fu->requested_by);
                if ($requester && $requester->status === 'active') {
                    app(NotificationDeliveryService::class)->sendWeb(
                        $requester,
                        'followup_request_completed',
                        'Follow-Up Request Completed: ' . $lead->name,
                        auth()->user()->name . " has completed the requested follow-up for {$lead->name} ({$lead->lead_code}) with outcome: " . ($fu->outcome_label ?? $fu->outcome) . ($outcomeNotes ? ". Remarks: " . $outcomeNotes : '.'),
                        'followup_req_done:' . $fu->id . ':' . now()->timestamp,
                        'followup',
                        $lead->client?->organization_id ?? $requester->organization_id,
                        'lead',
                        $lead->id,
                        important: true,
                        context: ['lead_id' => $lead->id, 'followup_id' => $fu->id]
                    );
                }
            }

            $nextFu = null;
            if ($this->scheduleNextFollowup && $this->nextFollowupDueAt) {
                $nextFu = Followup::create([
                    'lead_id' => $lead->id,
                    'created_by' => auth()->id() ?? 1,
                    'due_at' => Carbon::parse($this->nextFollowupDueAt),
                    'type' => $this->nextFollowupType ?: 'call',
                    'note' => $this->nextFollowupNote ?: 'Follow-up next step',
                    'status' => 'pending',
                ]);
            }

            AuditLog::create([
                'user_id' => auth()->id() ?? 1,
                'action' => 'lead.followup_completed',
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
                'from_value' => json_encode(['followup_id' => $fu->id, 'status' => 'pending']),
                'to_value' => json_encode([
                    'status' => 'completed',
                    'outcome' => $fu->outcome,
                    'outcome_notes' => $fu->outcome_notes,
                    'next_followup_id' => $nextFu?->id,
                    'next_due_at' => $this->nextFollowupDueAt ?: null,
                ]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
                'created_at' => now(),
            ]);

            $this->completingFollowupId = null;
            $this->scheduleNextFollowup = false;
            $this->followupOutcomeNotes = '';
            $this->dispatch('toast', type: 'success', message: 'Follow-up marked completed.');
            $this->dispatch('lead-updated');
        }
    }

    protected function performRescheduleFollowupAction(int $followupId): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'followupDueAt' => Lead::usesSalesPanel() ? 'required|date|after:now' : 'required|date',
            'followupType' => 'nullable|string|in:call,whatsapp,meeting,site_visit,other',
            'followupNote' => 'nullable|string|max:500',
        ]);

        $fu = Followup::where('lead_id', $lead->id)->find($followupId);
        if ($fu) {
            if (Lead::usesSalesPanel()) {
                $this->validatePendingFollowup($fu);
            }
            $oldDue = $fu->due_at;
            $fu->update([
                'due_at' => Carbon::parse($this->followupDueAt),
                'type' => $this->followupType ?: $fu->type,
                'note' => $this->followupNote ?: $fu->note,
                'status' => 'pending',
                'escalation_level' => 0,
                'escalated_at' => null,
                'escalation_notes' => null,
            ]);

            AuditLog::create([
                'user_id' => auth()->id() ?? 1,
                'action' => 'lead.followup_rescheduled',
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
                'from_value' => json_encode(['due_at' => $oldDue?->toIso8601String()]),
                'to_value' => json_encode(['due_at' => $this->followupDueAt, 'type' => $fu->type, 'note' => $this->followupNote]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
                'created_at' => now(),
            ]);

            $this->reschedulingFollowupId = null;
            $this->dispatch('toast', type: 'success', message: 'Follow-up rescheduled successfully.');
            $this->dispatch('lead-updated');
        }
    }

    protected function performCancelFollowupAction(int $followupId): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'cancellationReason' => 'nullable|string|max:500',
        ]);

        $fu = Followup::where('lead_id', $lead->id)->find($followupId);
        if ($fu) {
            if (Lead::usesSalesPanel()) {
                $this->validatePendingFollowup($fu);
            }

            $fu->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancellation_reason' => $this->cancellationReason ?: 'Cancelled by user',
            ]);

            AuditLog::create([
                'user_id' => auth()->id() ?? 1,
                'action' => 'lead.followup_cancelled',
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
                'from_value' => json_encode(['followup_id' => $fu->id, 'status' => 'pending']),
                'to_value' => json_encode(['status' => 'cancelled', 'reason' => $fu->cancellation_reason]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
                'created_at' => now(),
            ]);

            $this->cancellingFollowupId = null;
            $this->cancellationReason = '';
            $this->dispatch('toast', type: 'success', message: 'Follow-up cancelled.');
            $this->dispatch('lead-updated');
        }
    }

    // Stage 4: Meeting Scheduled
    protected function performScheduleMeetingAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'meetingScheduledAt' => Lead::usesSalesPanel() ? 'required|date|after:now' : 'required|date',
            'meetingLocation' => 'required|string|max:200',
        ]);

        $user = auth()->user();

        if (Lead::usesSalesPanel() && Lead::normalizeStage($lead->current_stage) === 'meeting_scheduled') {
            $meeting = $lead->meetings()->latest()->firstOrFail();
            $before = $meeting->getAttributes();
            $meeting->update(['scheduled_at' => $this->meetingScheduledAt, 'location' => $this->meetingLocation, 'notes' => $this->meetingNotes]);
            $this->logLeadAction($lead, 'meeting_rescheduled', $before, $meeting->getAttributes(), $this->meetingNotes);

            return;
        }
        Meeting::create([
            'lead_id' => $lead->id,
            'scheduled_at' => Carbon::parse($this->meetingScheduledAt),
            'location' => $this->meetingLocation,
            'type' => 'In-Person Meeting',
            'notes' => $this->meetingNotes ?: 'Meeting scheduled with customer',
            'outcome' => 'Scheduled',
        ]);

        $this->recordStageTransition($lead, 'meeting_scheduled', "Meeting scheduled at {$this->meetingLocation} for {$this->meetingScheduledAt}");
        $this->dispatch('toast', type: 'success', message: 'Meeting scheduled successfully.');
        $this->dispatch('lead-updated');
    }

    protected function performUpdateMeetingStatusAction(string $status): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        if (Lead::usesSalesPanel()) {
            Validator::make(['status' => $status], ['status' => 'in:Scheduled,Completed,Cancelled,No Show'])->validate();
        }
        $latestMeeting = $lead->meetings()->latest()->first();
        if ($latestMeeting) {
            $latestMeeting->update([
                'outcome' => $status,
                'notes' => $this->meetingNotes ?: $latestMeeting->notes,
            ]);
        }

        AuditLog::create([
            'user_id' => auth()->id() ?? 1,
            'action' => 'lead.meeting_updated',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'from_value' => json_encode([]),
            'to_value' => json_encode(['outcome' => $status, 'notes' => $this->meetingNotes]),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
            'created_at' => now(),
        ]);

        $this->dispatch('toast', type: 'success', message: "Meeting marked as {$status}.");
        $this->dispatch('lead-updated');
    }

    // Stage 5: Site Visit Completed
    protected function performSaveSiteVisitAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'visitDate' => 'required|date',
            'visitAttendance' => Lead::usesSalesPanel() ? 'required|in:attended,no_show' : 'required|string',
            'visitOutcome' => 'required|string|max:200',
        ]);

        $user = auth()->user();

        if (Lead::usesSalesPanel() && Lead::normalizeStage($lead->current_stage) === 'site_visit' && ($visit = $lead->siteVisits()->latest()->first())) {
            $this->validate(['visitRemarks' => 'required|string|min:3|max:1000']);
            $before = $visit->getAttributes();
            $visit->update(['remarks' => $this->visitRemarks, 'outcome' => $this->visitOutcome]);
            $this->logLeadAction($lead, 'visit_updated', $before, $visit->getAttributes(), $this->visitRemarks);

            return;
        }
        SiteVisit::create([
            'lead_id' => $lead->id,
            'visit_date' => Carbon::parse($this->visitDate),
            'executive_id' => $user?->id ?? 1,
            'attendance' => $this->visitAttendance,
            'outcome' => $this->visitOutcome,
            'remarks' => $this->visitRemarks,
        ]);

        $this->recordStageTransition($lead, 'site_visit', "Site visit recorded: {$this->visitOutcome}");
        $this->dispatch('toast', type: 'success', message: 'Site visit recorded successfully.');
        $this->dispatch('lead-updated');
    }

    // Stage 6: Negotiation & Proposal
    protected function performSaveNegotiationAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'negotiationNotes' => 'required|string|max:1000',
        ]);

        $user = auth()->user();

        Negotiation::create([
            'lead_id' => $lead->id,
            'notes' => $this->negotiationNotes,
            'status' => 'in_progress',
        ]);

        if (Lead::usesSalesPanel()) {
            $this->validate(['quotedAmount' => 'nullable|numeric|min:1']);
        }
        if ($this->quotedAmount) {
            $numericBudget = (float) str_replace([',', ' '], '', $this->quotedAmount);
            if ($numericBudget > 0) {
                $lead->update(['budget' => $numericBudget]);
            }
        }

        $this->recordStageTransition($lead, 'negotiation', "Negotiation note: {$this->negotiationNotes}");
        $this->dispatch('toast', type: 'success', message: 'Negotiation notes recorded.');
        $this->dispatch('lead-updated');
    }

    // Stage 7: Unit Booking
    protected function performSaveBookingAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'bookingAmount' => 'required|numeric|min:1',
            'bookingUnit' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();

        if (Lead::usesSalesPanel()) {
            $this->validate(['bookingUnit' => 'required|string|max:100', 'bookingDate' => 'required|date']);
            $unit = ProjectUnit::where('project_id', $lead->project_id)->where('unit_number', $this->bookingUnit)->lockForUpdate()->first();
            $booking = $lead->bookings()->latest()->first();
            Validator::make(['unit' => $unit && (! in_array(strtolower($unit->status), ['reserved', 'booked', 'sold']) || ($booking && $booking->project_unit_id === $unit->id))], ['unit' => 'accepted'], ['unit.accepted' => 'Select an available unit belonging to this project.'])->validate();
            if ($booking && $booking->project_unit_id !== $unit->id) {
                ProjectUnit::whereKey($booking->project_unit_id)->update(['status' => 'available']);
            }
            $unit->update(['status' => 'reserved']);
            $values = ['project_unit_id' => $unit->id, 'booking_amount' => $this->bookingAmount, 'booked_at' => $this->bookingDate, 'status' => 'confirmed'];
            $booking ? $booking->update($values) : $lead->bookings()->create($values);
            $lead->update(['booking_status' => 'confirmed']);
            $this->recordStageTransition($lead, 'booking', 'Booking details saved.');

            return;
        }
        $unit = null;
        if ($lead->project_id) {
            $unit = ProjectUnit::firstOrCreate(
                ['project_id' => $lead->project_id, 'unit_number' => $this->bookingUnit ?: 'Unit-101'],
                ['type' => 'Standard', 'price' => (float) $this->bookingAmount, 'status' => 'booked']
            );
        } else {
            $proj = Project::first();
            if ($proj) {
                $unit = ProjectUnit::firstOrCreate(
                    ['project_id' => $proj->id, 'unit_number' => $this->bookingUnit ?: 'Unit-101'],
                    ['type' => 'Standard', 'price' => (float) $this->bookingAmount, 'status' => 'booked']
                );
            }
        }

        $booking = Booking::create([
            'lead_id' => $lead->id,
            'project_unit_id' => $unit?->id ?? 1,
            'booking_amount' => (float) $this->bookingAmount,
            'booked_at' => $this->bookingDate ? Carbon::parse($this->bookingDate) : now(),
            'status' => 'confirmed',
        ]);

        $lead->update(['booking_status' => 'confirmed']);

        $this->recordStageTransition($lead, 'booking', 'Unit booking created for ₹'.number_format((float) $this->bookingAmount));
        $this->dispatch('toast', type: 'success', message: 'Unit booking recorded successfully.');
        $this->dispatch('lead-updated');
    }

    // Stage 8: Payment Received
    protected function performRecordPaymentAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'paymentAmount' => 'required|numeric|min:1',
            'paymentMethod' => 'required|string|max:50',
            'paymentTransactionId' => 'nullable|string|max:100',
        ]);

        $latestBooking = $lead->bookings()->latest()->first();

        if (Lead::usesSalesPanel()) {
            Validator::make(['booking' => $latestBooking?->id], ['booking' => 'required'])->validate();
            $this->validate(['paymentTransactionId' => 'required|string|max:100|unique:payments,transaction_id']);
        }
        PaymentReceived::create([
            'booking_id' => $latestBooking?->id,
            'amount' => (float) $this->paymentAmount,
            'method' => $this->paymentMethod,
            'transaction_id' => $this->paymentTransactionId ?: 'TXN-'.strtoupper(uniqid()),
            'paid_at' => now(),
            'status' => 'completed',
        ]);

        $this->recordStageTransition($lead, 'payment_received', 'Payment of ₹'.number_format((float) $this->paymentAmount)." recorded via {$this->paymentMethod}");
        $this->dispatch('toast', type: 'success', message: 'Payment recorded successfully.');
        $this->dispatch('lead-updated');
    }

    // Stage 9: Closed Won
    protected function performMarkClosedWonAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        if (Lead::usesSalesPanel()) {
            $booking = $lead->bookings()->with('payments')->latest()->first();
            Validator::make(['paid' => $booking && $booking->payments->where('status', 'completed')->sum('amount') >= $booking->booking_amount], ['paid' => 'accepted'], ['paid.accepted' => 'The booking amount must be paid before closing won.'])->validate();
            ProjectUnit::whereKey($booking->project_unit_id)->update(['status' => 'sold']);
        }
        $this->recordStageTransition($lead, 'closed_won', $this->actionRemarks ?: 'Deal successfully closed won.');
        $this->dispatch('toast', type: 'success', message: 'Congratulations! Lead marked as Closed Won.');
        $this->dispatch('lead-updated');
    }

    // Stage 10: Lost (Mandatory Reason & Remarks)
    protected function performMarkLostAction(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'lostReason' => 'required|string|min:3|max:100',
            'lostRemarks' => 'required|string|min:5|max:1000',
        ]);

        $this->recordStageTransition($lead, 'lost', "Reason: {$this->lostReason}. Remarks: {$this->lostRemarks}");
        $this->dispatch('toast', type: 'info', message: 'Lead marked as Lost.');
        $this->dispatch('lead-updated');
    }

    // Outcome: Invalid / Unreachable
    protected function performMarkInvalidAction(string $statusType = 'invalid'): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'lostRemarks' => 'required|string|min:5|max:1000',
        ]);

        $target = in_array($statusType, ['unreachable', 'wrong_number']) ? 'unreachable' : 'invalid';
        $this->recordStageTransition($lead, $target, "Marked {$target}. Remarks: {$this->lostRemarks}");
        $this->dispatch('toast', type: 'warning', message: "Lead marked as {$target}.");
        $this->dispatch('lead-updated');
    }

    // Super Admin Replacement Request (Builder / Developer only)
    protected function performRequestReplacement(): void
    {
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $user = auth()->user();
        $isSales = NavigationConfig::getRoleKey($user) === 'sales-executive' || $user->hasRole(['sales-executive', 'Sales Executive']);
        if ($isSales) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: Sales Executives cannot submit replacement claims.');

            return;
        }

        $this->validate([
            'replacementReasonId' => 'required|exists:replacement_reasons,id',
            'replacementRemarks' => Lead::usesSalesPanel() ? 'required|string|min:5|max:1000' : 'nullable|string|max:1000',
            'replacementSupportingInfo' => 'nullable|string|max:2000',
        ]);

        if ($lead->replacement_status === 'pending') {
            $this->dispatch('toast', type: 'warning', message: 'A replacement claim is already pending Super Admin review for this lead.');

            return;
        }

        $reason = ReplacementReason::find($this->replacementReasonId);

        $slaMet = true;
        if ($lead->created_at) {
            $slaMet = Carbon::parse($lead->client_response_start)->diffInMinutes(now()) <= 30;
        }

        if (Lead::usesSalesPanel()) {
            $slaMet = $lead->first_response_at && Carbon::parse($lead->client_response_start)->diffInMinutes($lead->first_response_at) <= 30;
        }
        $replacement = LeadReplacement::create([
            'lead_id' => $lead->id,
            'reason_id' => $reason->id,
            'requested_by' => $user?->id ?? 1,
            'requested_at' => now(),
            'sla_met' => $slaMet,
            'status' => 'pending',
        ]);

        $lead->update(['replacement_status' => 'pending']);

        AuditLog::create([
            'user_id' => $user?->id ?? 1,
            'action' => 'lead.return_requested',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'from_value' => json_encode(['replacement_status' => 'none']),
            'to_value' => json_encode([
                'replacement_status' => 'pending',
                'replacement_id' => $replacement->id,
                'reason_id' => $reason->id,
                'reason_label' => $reason->label,
                'remarks' => $this->replacementRemarks,
                'supporting_information' => $this->replacementSupportingInfo,
                'sla_met' => $slaMet,
            ]),
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
            'created_at' => now(),
        ]);

        $this->dispatch('toast', type: 'success', message: 'Lead returned to Super Admin for replacement review. Credits will be refunded upon approval.');
        $this->dispatch('lead-updated');
    }

    public function logCallAction(): void
    {
        $this->saveLeadAction('logCallAction', fn () => $this->performLogCallAction());
    }

    public function addRemarksAction(): void
    {
        $this->saveLeadAction('addRemarksAction', fn () => $this->performAddRemarksAction());
    }

    public function markInterestedAction(): void
    {
        $this->saveLeadAction('markInterestedAction', fn () => $this->performMarkInterestedAction());
    }

    public function scheduleFollowupAction(): void
    {
        $this->saveLeadAction('scheduleFollowupAction', fn () => $this->performScheduleFollowupAction());
    }

    public function completeFollowupAction(int $followupId): void
    {
        $this->saveLeadAction('completeFollowupAction', fn () => $this->performCompleteFollowupAction($followupId));
    }

    public function rescheduleFollowupAction(int $followupId): void
    {
        $this->saveLeadAction('rescheduleFollowupAction', fn () => $this->performRescheduleFollowupAction($followupId));
    }

    public function cancelFollowupAction(int $followupId): void
    {
        $this->saveLeadAction('cancelFollowupAction', fn () => $this->performCancelFollowupAction($followupId));
    }

    public function canManageFollowupAssignment(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['Super Admin', 'super-admin'])) {
            return true;
        }
        if ($user->hasAnyRole(['Builder/Developer', 'Builder', 'builder', 'Client'])) {
            return true;
        }
        if (\App\Support\TeamAccess::isLeader($user)) {
            return true;
        }

        return false;
    }

    public function getSelectableExecutivesProperty()
    {
        $user = auth()->user();
        if (! $user) {
            return collect();
        }

        if ($user->hasAnyRole(['Super Admin', 'super-admin'])) {
            $orgId = $this->lead?->client?->organization_id ?? $this->lead?->assignedTo?->organization_id;

            return User::where('status', 'active')
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Executive', 'sales-executive', 'Sales Executive']))
                ->orderBy('name')
                ->get();
        }

        if (\App\Support\TeamAccess::isLeader($user)) {
            $teamIds = \App\Models\SalesTeamMember::where('user_id', $user->id)
                ->where('is_active', true)
                ->pluck('sales_team_id');

            $memberUserIds = \App\Models\SalesTeamMember::whereIn('sales_team_id', $teamIds)
                ->where('is_active', true)
                ->pluck('user_id');

            return User::whereIn('id', $memberUserIds)
                ->where('status', 'active')
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Executive', 'sales-executive', 'Sales Executive', 'Team Leader']))
                ->orderBy('name')
                ->get();
        }

        $orgId = $user->organization_id ?? $this->lead?->client?->organization_id;
        if ($orgId) {
            return User::where('organization_id', $orgId)
                ->where('status', 'active')
                ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Executive', 'sales-executive', 'Sales Executive']))
                ->orderBy('name')
                ->get();
        }

        return collect();
    }

    public function openAssignFollowupModal(): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $lead = $this->getActiveLead();
        $this->assigneeId = $lead?->assigned_to ?: $this->selectableExecutives->first()?->id;
        $this->assignDueAt = now()->addDays(1)->hour(11)->minute(0)->format('Y-m-d\TH:i');
        $this->assignType = 'call';
        $this->assignNote = '';
        $this->showAssignFollowupModal = true;
    }

    public function saveAssignFollowup(): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        $this->validate([
            'assigneeId' => 'required|exists:users,id',
            'assignDueAt' => 'required|date',
            'assignType' => 'required|string|in:call,whatsapp,meeting,site_visit,other',
            'assignNote' => 'nullable|string|max:1000',
        ]);

        $assignee = User::findOrFail($this->assigneeId);

        $fu = Followup::create([
            'lead_id' => $lead->id,
            'assigned_to' => $assignee->id,
            'assigned_by' => auth()->id(),
            'assigned_at' => now(),
            'due_at' => Carbon::parse($this->assignDueAt),
            'type' => $this->assignType,
            'note' => $this->assignNote ?: 'Follow-up assigned by management',
            'status' => 'pending',
            'created_by' => auth()->id(),
        ]);

        if (in_array(Lead::usesSalesPanel() ? Lead::normalizeStage($lead->current_stage) : $lead->current_stage, ['new', 'assigned', 'contacted', 'interested'])) {
            $this->recordStageTransition($lead, 'follow_up', "Follow-up assigned to {$assignee->name} for {$this->assignDueAt}");
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
            'action' => 'lead.followup_assigned',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'to_value' => json_encode([
                'followup_id' => $fu->id,
                'assigned_to' => $assignee->name,
                'assigned_to_id' => $assignee->id,
                'due_at' => $this->assignDueAt,
                'type' => $this->assignType,
                'note' => $this->assignNote,
            ]),
            'created_at' => now(),
        ]);

        app(NotificationDeliveryService::class)->sendWeb(
            $assignee,
            'followup_assigned',
            'Follow-Up Assigned: ' . $lead->name,
            auth()->user()->name . " assigned you a follow-up for {$lead->name} ({$lead->lead_code}) scheduled for " . Carbon::parse($this->assignDueAt)->format('M d, H:i') . ($this->assignNote ? ': ' . $this->assignNote : '.'),
            'followup_assigned:' . $fu->id . ':' . now()->timestamp,
            'followup',
            $lead->client?->organization_id ?? auth()->user()?->organization_id,
            'lead',
            $lead->id,
            important: true,
            context: ['lead_id' => $lead->id, 'followup_id' => $fu->id]
        );

        $this->showAssignFollowupModal = false;
        $this->dispatch('toast', type: 'success', message: "Follow-up assigned to {$assignee->name}.");
        $this->dispatch('lead-updated');
    }

    public function openReassignFollowupModal(int $followupId): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $fu = Followup::findOrFail($followupId);
        $this->reassignFollowupId = $fu->id;
        $this->reassigneeId = $fu->assigned_to ?: $this->selectableExecutives->first()?->id;
        $this->reassignDueAt = $fu->due_at?->format('Y-m-d\TH:i') ?: now()->addDay()->format('Y-m-d\TH:i');
        $this->reassignNote = $fu->note ?: '';
        $this->showReassignFollowupModal = true;
    }

    public function saveReassignFollowup(): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $fu = Followup::findOrFail($this->reassignFollowupId);
        $lead = $this->getActiveLead();

        $this->validate([
            'reassigneeId' => 'required|exists:users,id',
            'reassignDueAt' => 'nullable|date',
            'reassignNote' => 'nullable|string|max:1000',
        ]);

        $oldAssignee = $fu->assigned_to ? User::find($fu->assigned_to) : null;
        $newAssignee = User::findOrFail($this->reassigneeId);

        $fu->update([
            'assigned_to' => $newAssignee->id,
            'assigned_by' => auth()->id(),
            'assigned_at' => now(),
            'due_at' => $this->reassignDueAt ? Carbon::parse($this->reassignDueAt) : $fu->due_at,
            'note' => $this->reassignNote ?: $fu->note,
            'escalation_level' => 0,
            'escalated_at' => null,
            'escalation_notes' => null,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'organization_id' => $lead?->client?->organization_id ?? auth()->user()?->organization_id,
            'action' => 'lead.followup_reassigned',
            'subject_type' => Lead::class,
            'subject_id' => $fu->lead_id,
            'from_value' => json_encode(['assigned_to' => $oldAssignee?->name, 'assigned_to_id' => $oldAssignee?->id]),
            'to_value' => json_encode(['assigned_to' => $newAssignee->name, 'assigned_to_id' => $newAssignee->id, 'due_at' => $fu->due_at?->toIso8601String()]),
            'created_at' => now(),
        ]);

        app(NotificationDeliveryService::class)->sendWeb(
            $newAssignee,
            'followup_assigned',
            'Follow-Up Reassigned to You: ' . ($lead?->name ?? 'Prospect'),
            auth()->user()->name . ' reassigned a follow-up for ' . ($lead?->name ?? 'Lead') . ' to you.',
            'followup_reassigned:' . $fu->id . ':' . now()->timestamp,
            'followup',
            $lead?->client?->organization_id ?? auth()->user()?->organization_id,
            'lead',
            $fu->lead_id,
            important: true,
            context: ['lead_id' => $fu->lead_id, 'followup_id' => $fu->id]
        );

        $this->showReassignFollowupModal = false;
        $this->dispatch('toast', type: 'success', message: "Follow-up reassigned to {$newAssignee->name}.");
        $this->dispatch('lead-updated');
    }

    public function openRequestFollowupModal(): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $lead = $this->getActiveLead();
        $this->requestAssigneeId = $lead?->assigned_to ?: $this->selectableExecutives->first()?->id;
        $this->requestDueAt = now()->addDays(1)->hour(15)->minute(0)->format('Y-m-d\TH:i');
        $this->requestType = 'call';
        $this->requestNote = '';
        $this->showRequestFollowupModal = true;
    }

    public function saveRequestFollowup(): void
    {
        abort_unless($this->canManageFollowupAssignment(), 403);
        $lead = $this->getActiveLead();
        if (! $lead) {
            return;
        }

        // Prevent duplicate pending requests for the same lead
        $hasActiveRequest = Followup::where('lead_id', $lead->id)
            ->whereNotNull('requested_by')
            ->whereIn('request_status', ['pending', 'accepted', 'in_progress'])
            ->exists();

        if ($hasActiveRequest) {
            $this->dispatch('toast', type: 'error', message: 'There is already an active follow-up request pending completion for this lead.');

            return;
        }

        $this->validate([
            'requestAssigneeId' => 'required|exists:users,id',
            'requestDueAt' => 'required|date',
            'requestType' => 'required|string|in:call,whatsapp,meeting,site_visit,other',
            'requestNote' => 'required|string|max:1000',
        ]);

        $assignee = User::findOrFail($this->requestAssigneeId);

        $fu = Followup::create([
            'lead_id' => $lead->id,
            'assigned_to' => $assignee->id,
            'assigned_by' => auth()->id(),
            'assigned_at' => now(),
            'requested_by' => auth()->id(),
            'requested_at' => now(),
            'request_status' => Followup::REQUEST_PENDING,
            'due_at' => Carbon::parse($this->requestDueAt),
            'type' => $this->requestType,
            'note' => $this->requestNote,
            'status' => 'pending',
            'created_by' => auth()->id(),
        ]);

        if (in_array(Lead::usesSalesPanel() ? Lead::normalizeStage($lead->current_stage) : $lead->current_stage, ['new', 'assigned', 'contacted', 'interested'])) {
            $this->recordStageTransition($lead, 'follow_up', "Follow-up requested from {$assignee->name} due {$this->requestDueAt}");
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'organization_id' => $lead->client?->organization_id ?? auth()->user()?->organization_id,
            'action' => 'lead.followup_requested',
            'subject_type' => Lead::class,
            'subject_id' => $lead->id,
            'to_value' => json_encode([
                'followup_id' => $fu->id,
                'requested_by' => auth()->user()->name,
                'assigned_to' => $assignee->name,
                'assigned_to_id' => $assignee->id,
                'due_at' => $this->requestDueAt,
                'instructions' => $this->requestNote,
            ]),
            'created_at' => now(),
        ]);

        app(NotificationDeliveryService::class)->sendWeb(
            $assignee,
            'followup_requested',
            'New Follow-Up Request: ' . $lead->name,
            auth()->user()->name . " requested a follow-up for {$lead->name} ({$lead->lead_code}) by " . Carbon::parse($this->requestDueAt)->format('M d, H:i') . '. Instructions: ' . $this->requestNote,
            'followup_requested:' . $fu->id . ':' . now()->timestamp,
            'followup',
            $lead->client?->organization_id ?? auth()->user()?->organization_id,
            'lead',
            $lead->id,
            important: true,
            context: ['lead_id' => $lead->id, 'followup_id' => $fu->id]
        );

        $this->showRequestFollowupModal = false;
        $this->dispatch('toast', type: 'success', message: "Follow-up requested from {$assignee->name}.");
        $this->dispatch('lead-updated');
    }

    public function acknowledgeFollowupRequest(int $followupId, string $status = 'accepted'): void
    {
        $fu = Followup::findOrFail($followupId);
        $user = auth()->user();

        $assigneeId = $fu->assigned_to ?: $fu->lead?->assigned_to;
        abort_unless($assigneeId === $user->id || $user->hasAnyRole(['Super Admin', 'super-admin']), 403);

        $fu->update([
            'request_status' => $status,
            'acknowledged_at' => now(),
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'organization_id' => $fu->lead?->client?->organization_id ?? $user->organization_id,
            'action' => 'lead.followup_request_' . $status,
            'subject_type' => Lead::class,
            'subject_id' => $fu->lead_id,
            'from_value' => json_encode(['request_status' => 'pending']),
            'to_value' => json_encode(['request_status' => $status, 'acknowledged_at' => now()->toIso8601String()]),
            'created_at' => now(),
        ]);

        if ($fu->requested_by) {
            $requester = User::find($fu->requested_by);
            if ($requester && $requester->status === 'active') {
                $statusLabel = $status === 'in_progress' ? 'started working on' : 'accepted';
                app(NotificationDeliveryService::class)->sendWeb(
                    $requester,
                    'followup_request_updated',
                    'Follow-Up Request ' . ucfirst($status) . ': ' . $fu->lead?->name,
                    "{$user->name} has {$statusLabel} your follow-up request for {$fu->lead?->name}.",
                    'followup_req_status:' . $fu->id . ':' . $status . ':' . now()->timestamp,
                    'followup',
                    $fu->lead?->client?->organization_id ?? $requester->organization_id,
                    'lead',
                    $fu->lead_id,
                    important: false,
                    context: ['lead_id' => $fu->lead_id, 'followup_id' => $fu->id]
                );
            }
        }

        $this->dispatch('toast', type: 'success', message: 'Follow-up request marked as ' . ($status === 'in_progress' ? 'In Progress' : 'Accepted') . '.');
        $this->dispatch('lead-updated');
    }

    public function scheduleMeetingAction(): void
    {
        $this->saveLeadAction('scheduleMeetingAction', fn () => $this->performScheduleMeetingAction());
    }

    public function updateMeetingStatusAction(string $status): void
    {
        $this->saveLeadAction('updateMeetingStatusAction', fn () => $this->performUpdateMeetingStatusAction($status));
    }

    public function saveSiteVisitAction(): void
    {
        $this->saveLeadAction('saveSiteVisitAction', fn () => $this->performSaveSiteVisitAction());
    }

    public function saveNegotiationAction(): void
    {
        $this->saveLeadAction('saveNegotiationAction', fn () => $this->performSaveNegotiationAction());
    }

    public function saveBookingAction(): void
    {
        $this->saveLeadAction('saveBookingAction', fn () => $this->performSaveBookingAction());
    }

    public function recordPaymentAction(): void
    {
        $this->saveLeadAction('recordPaymentAction', fn () => $this->performRecordPaymentAction());
    }

    public function markClosedWonAction(): void
    {
        $this->saveLeadAction('markClosedWonAction', fn () => $this->performMarkClosedWonAction());
    }

    public function markLostAction(): void
    {
        $this->saveLeadAction('markLostAction', fn () => $this->performMarkLostAction());
    }

    public function markInvalidAction(string $statusType = 'invalid'): void
    {
        $this->saveLeadAction('markInvalidAction', fn () => $this->performMarkInvalidAction($statusType));
    }

    public function requestReplacement(): void
    {
        $this->saveLeadAction('requestReplacement', fn () => $this->performRequestReplacement());
    }

    protected function validatePendingFollowup(Followup $followup): void
    {
        Validator::make(['status' => $followup->status], ['status' => 'in:pending'])->validate();
    }

    protected function saveLeadAction(string $action, callable $save): void
    {
        if (! Lead::usesSalesPanel()) {
            $save();

            return;
        }
        DB::transaction(function () use ($action, $save) {
            $lead = Lead::panelQuery()->lockForUpdate()->findOrFail($this->leadId);
            $role = NavigationConfig::getRoleKey(auth()->user());
            if ($action === 'requestReplacement') {
                abort_unless($role === 'builder', 403);
                Validator::make(['eligible' => ! in_array(Lead::normalizeStage($lead->current_stage), ['closed_won', 'booking', 'payment_received', 'replaced', 'pending_credit']) && ! $lead->replacements()->whereIn('status', ['pending', 'approved'])->exists()], ['eligible' => 'accepted'], ['eligible.accepted' => 'This lead is not eligible or already has a replacement request.'])->validate();
            } else {
                abort_unless($role === 'sales-executive', 403);
                Validator::make(['action' => $action], ['action' => Rule::in($lead->permittedSalesActions())], ['action.in' => 'This action is not available at the current lead stage.'])->validate();
            }
            $before = $lead->getAttributes();
            $save();
            $this->logLeadAction($lead, $action, $before, $lead->fresh()->getAttributes(), $this->actionRemarks ?: $this->lostRemarks);
        });
        $this->targetNextStage = '';
        $this->dispatch('lead-updated');
        $this->dispatch('toast', type: 'success', message: 'Lead action saved.');
    }

    protected function logLeadAction(Lead $lead, string $action, array $before, array $after, string $remarks = ''): void
    {
        AuditLog::create(['user_id' => auth()->id(), 'action' => 'lead.'.$action, 'subject_type' => Lead::class, 'subject_id' => $lead->id, 'from_value' => json_encode($before), 'to_value' => json_encode(['values' => $after, 'remarks' => $remarks]), 'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(), 'created_at' => now()]);
    }

    public function uploadPaymentProofAction(): void
    {
        $this->saveLeadAction('uploadPaymentProofAction', function () {
            $this->validate(['paymentProof' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120']);
            $lead = $this->getActiveLead();
            abort_unless($lead->bookings()->whereHas('payments')->exists(), 422);
            $path = $this->paymentProof->store($lead->client_id.'/'.$lead->id.'/payments', 'documents');
            $lead->metadata()->create(['key' => 'payment_proof', 'value' => $path]);
            $this->logLeadAction($lead, 'payment_proof_uploaded', [], ['path' => $path], $this->paymentNotes);
            $this->paymentProof = null;
        });
    }

    public function showFullJourney(): void
    {
        abort_unless(auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin']), 403);
        if ($this->leadId) {
            $this->dispatch('show-lead-journey', id: $this->leadId);
        }
    }

    #[On('push-lead-to-client')]
    public function pushLeadToClient(int $id): void
    {
        $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->with(['client', 'organization'])->find($id);
        if (!$lead) {
            $this->dispatch('toast', type: 'error', message: 'Lead not found.');

            return;
        }

        $clientOrgId = $lead->client?->organization_id ?: ($lead->organization?->id ?: null);
        if (!$clientOrgId) {
            $this->dispatch('toast', type: 'error', message: 'This lead has no associated client organization to push to.');

            return;
        }

        $this->dispatch('client-push-selected', organizationId: $clientOrgId, leadIds: [$id], sendNow: true)->to(\App\Livewire\Leads\ClientDeliveryCenter::class);
    }

    public function unassignExecutive(?string $reason = null): void
    {
        $user = auth()->user();
        $isSuperAdmin = $user && $user->hasAnyRole(['Super Admin', 'super-admin']);
        $isBuilder = $user && (\App\Support\NavigationConfig::getRoleKey($user) === 'builder' || $user->hasRole(['Builder', 'builder']));
        $isAdmin = $user && $user->hasRole(['Admin', 'admin', 'Account Manager', 'account-manager', 'super-admin']);

        if (!$isSuperAdmin && !$isAdmin && !$isBuilder) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You do not have permission to remove executive assignment.');

            return;
        }

        if (!$this->leadId) {
            return;
        }

        $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->with(['assignedTo', 'client'])->find($this->leadId);
        if (!$lead || !$lead->assigned_to) {
            $this->dispatch('toast', type: 'warning', message: 'Lead is not assigned to any executive.');

            return;
        }

        if ($isBuilder && $user?->organization_id) {
            $orgId = $user->organization_id;
            $hasOrgAccess = ($lead->client && $lead->client->organization_id === $orgId)
                || ($lead->assignedTo && $lead->assignedTo->organization_id === $orgId)
                || ($lead->client_id === $user->id)
                || ($lead->assigned_to === $user->id);

            if (!$hasOrgAccess) {
                $this->dispatch('toast', type: 'error', message: 'Unauthorized: Lead does not belong to your organization.');

                return;
            }
        }

        $previousAssignee = $lead->assignedTo;
        $previousAssigneeId = $lead->assigned_to;
        $previousAssigneeName = $previousAssignee?->name ?? "User #{$previousAssigneeId}";
        $hasActionTaken = !empty($lead->first_response_at) || !empty($lead->executive_first_response_at);

        \Illuminate\Support\Facades\DB::transaction(function () use ($lead, $user, $previousAssigneeId, $previousAssigneeName, $reason, $hasActionTaken) {
            LeadAssignment::where('lead_id', $lead->id)
                ->whereNull('unassigned_at')
                ->update(['unassigned_at' => now()]);

            $oldStage = $lead->current_stage;
            $newStage = in_array(Lead::normalizeStage($oldStage), ['assigned']) ? 'new' : $oldStage;
            $newStatus = in_array($lead->status, ['assigned']) ? 'new' : $lead->status;

            $lead->update([
                'assigned_to' => null,
                'current_stage' => $newStage,
                'status' => $newStatus,
                'executive_assigned_at' => null,
                'executive_response_due_at' => null,
                'executive_first_response_at' => null,
            ]);

            if ($oldStage !== $newStage) {
                \App\Models\LeadStatusHistory::create([
                    'lead_id' => $lead->id,
                    'from_status' => $oldStage,
                    'to_status' => $newStage,
                    'changed_by' => $user->id,
                    'changed_at' => now(),
                ]);
            }

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'lead.unassigned',
                'subject_type' => Lead::class,
                'subject_id' => $lead->id,
                'from_value' => json_encode([
                    'assigned_to' => $previousAssigneeId,
                    'assignee_name' => $previousAssigneeName,
                    'action_taken' => $hasActionTaken,
                ]),
                'to_value' => json_encode([
                    'assigned_to' => null,
                    'reason' => $reason ?: ($hasActionTaken ? 'Executive assignment removed by admin' : 'Executive has not taken action (unassigned by admin)'),
                ]),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'LeadPantherCRM/1.0',
                'created_at' => now(),
            ]);
        });

        $this->dispatch('lead-updated');
        $this->dispatch('toast', type: 'success', message: "Assignment removed for {$previousAssigneeName}. Lead is now unassigned.");
    }

    public function render(LeadJourneyService $journeyService)
    {
        $lead = null;
        $communications = [];
        $statusHistory = [];
        $replacementReasons = [];
        $journey = null;
        $leadFollowups = [];
        $leadCalls = [];
        $latestMeeting = null;
        $latestSiteVisit = null;
        $latestBooking = null;
        $latestNegotiation = null;
        $latestReplacement = null;
        $assignmentHistory = [];
        $isBuilder = false;
        $isSalesExecutive = false;

        if ($this->leadId) {
            $user = auth()->user();
            $roleKey = NavigationConfig::getRoleKey($user);
            $isBuilder = $roleKey === 'builder' || ($user && $user->hasRole(['builder', 'Builder', 'Builder/Developer']));
            $isSalesExecutive = $roleKey === 'sales-executive' || ($user && $user->hasRole(['sales-executive', 'Sales Executive']));

            $lead = (Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::query())->with([
                'client.organization',
                'project' => fn ($q) => Lead::usesSalesPanel() ? $q->withoutGlobalScopes() : $q,
                'campaign' => fn ($q) => Lead::usesSalesPanel() ? $q->withoutGlobalScopes() : $q,
                'leadSource',
                'assignedTo',
                'metadata',
                'followups',
                'siteVisits',
                'meetings',
                'bookings.payments',
                'replacements.reason',
            ])->find($this->leadId);

            if ($lead && ! $this->hasLeadAccess($lead, $user)) {
                $lead = null;
            }
            if ($lead) {
                $communications = LeadCommunication::where('lead_id', $this->leadId)->latest()->get();
                $statusHistory = LeadStatusHistory::where('lead_id', $this->leadId)->with('changer')->latest('changed_at')->get();
                $leadFollowups = Followup::where('lead_id', $this->leadId)->with(['creator', 'completedBy', 'cancelledBy', 'assignedTo', 'assignedBy', 'requestedBy'])->orderBy('due_at', 'desc')->get();
                $leadCalls = LeadCall::where('lead_id', $this->leadId)->with('user')->latest('called_at')->get();
                $latestMeeting = $lead->meetings()->latest()->first();
                $latestSiteVisit = $lead->siteVisits()->latest()->first();
                $latestBooking = $lead->bookings()->with('payments')->latest()->first();
                $latestNegotiation = Negotiation::where('lead_id', $this->leadId)->latest()->first();
                $latestReplacement = $lead->replacements()->latest()->first();
                $assignmentHistory = LeadAssignment::where('lead_id', $this->leadId)->with(['assignee', 'assigner'])->latest('assigned_at')->get();
                $replacementReasons = ReplacementReason::all();
                if (auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin'])) {
                    $journey = $journeyService->getJourney($lead);
                }
            }
        }

        return view('livewire.leads.lead-detail', [
            'salesActions' => $lead ? $lead->permittedSalesActions() : [],
            'normalizedStage' => $lead ? Lead::normalizeStage($lead->current_stage) : '',
            'activityLogs' => $lead ? AuditLog::where('subject_type', Lead::class)->where('subject_id', $lead->id)->with('user')->latest('created_at')->get() : collect(),
            'lead' => $lead,
            'communications' => $communications,
            'statusHistory' => $statusHistory,
            'leadFollowups' => $leadFollowups,
            'leadCalls' => $leadCalls,
            'latestMeeting' => $latestMeeting,
            'latestSiteVisit' => $latestSiteVisit,
            'latestBooking' => $latestBooking,
            'latestNegotiation' => $latestNegotiation,
            'latestReplacement' => $latestReplacement,
            'assignmentHistory' => $assignmentHistory,
            'replacementReasons' => $replacementReasons,
            'journey' => $journey,
            'isBuilder' => $isBuilder,
            'isSalesExecutive' => $isSalesExecutive,
        ]);
    }
}
