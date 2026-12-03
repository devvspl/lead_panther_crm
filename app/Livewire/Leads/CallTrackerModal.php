<?php

namespace App\Livewire\Leads;

use App\Models\Lead;
use App\Models\LeadCall;
use App\Support\PhoneMasker;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CallTrackerModal extends Component
{
    public bool $showModal = false;

    #[Locked]
    public ?int $leadId = null;

    #[Locked]
    public ?int $callId = null;

    public string $leadName = '';
    public string $leadCode = '';
    public string $maskedPhone = '';
    public string $phase = 'confirm'; // 'confirm' | 'active' | 'completed'
    public ?string $startedAtIso = null;
    public ?string $startedAtDisplay = null;
    public ?string $endedAtDisplay = null;
    public string $completedDurationText = '';
    public string $notes = '';

    #[On('open-call-tracker')]
    public function open(int $leadId): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'super-admin'])
            || \App\Support\NavigationConfig::getRoleKey($user) === 'super-admin';

        $lead = $isSuperAdmin
            ? Lead::withoutGlobalScopes()->with('client')->findOrFail($leadId)
            : Lead::panelQuery($user)->with('client')->findOrFail($leadId);

        $this->leadId = $lead->id;
        $this->leadName = (string) $lead->name;
        $this->leadCode = (string) $lead->lead_code;
        $this->maskedPhone = PhoneMasker::formatForUser($lead->mobile, $user);
        $this->notes = '';
        $this->endedAtDisplay = null;
        $this->completedDurationText = '';

        // Resume any in-progress call for this user + lead instead of creating a duplicate
        $activeCall = LeadCall::where('lead_id', $lead->id)
            ->where('user_id', $user->id)
            ->where('status', 'started')
            ->latest('id')
            ->first();

        if ($activeCall && $activeCall->started_at) {
            $this->callId = $activeCall->id;
            $this->phase = 'active';
            $this->startedAtIso = $activeCall->started_at->toIso8601String();
            $this->startedAtDisplay = $activeCall->started_at->timezone(config('app.timezone'))->format('h:i:s A');
            $this->showModal = true;
            return;
        }

        // Prevent duplicate click records within 10 seconds
        $recentClick = LeadCall::where('lead_id', $lead->id)
            ->where('user_id', $user->id)
            ->where('status', 'clicked')
            ->where('clicked_at', '>=', now()->subSeconds(10))
            ->latest('id')
            ->first();

        $call = $recentClick ?? LeadCall::create([
            'lead_id' => $lead->id,
            'user_id' => $user->id,
            'organization_id' => $user->organization_id ?? $lead->client?->organization_id,
            'lead_code' => $lead->lead_code,
            'phone_reference' => PhoneMasker::mask($lead->mobile),
            'status' => 'clicked',
            'clicked_at' => now(),
            'called_at' => now(),
            'duration_seconds' => 0,
        ]);

        $this->callId = $call->id;
        $this->phase = 'confirm';
        $this->startedAtIso = null;
        $this->startedAtDisplay = null;
        $this->showModal = true;
    }

    public function startCall(): void
    {
        $user = auth()->user();
        if (! $user || ! $this->callId || ! $this->leadId) {
            abort(403);
        }

        $call = LeadCall::where('id', $this->callId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $isSuperAdmin = $user->hasAnyRole(['Super Admin', 'super-admin'])
            || \App\Support\NavigationConfig::getRoleKey($user) === 'super-admin';

        $lead = $isSuperAdmin
            ? Lead::withoutGlobalScopes()->findOrFail($this->leadId)
            : Lead::panelQuery($user)->findOrFail($this->leadId);

        if ($call->status !== 'started') {
            $startedAt = now();
            $call->update([
                'status' => 'started',
                'started_at' => $startedAt,
                'called_at' => $startedAt,
            ]);
        } else {
            $startedAt = $call->started_at ?? now();
        }

        $this->phase = 'active';
        $this->startedAtIso = $startedAt->toIso8601String();
        $this->startedAtDisplay = $startedAt->timezone(config('app.timezone'))->format('h:i:s A');

        $dialNumber = preg_replace('/[^0-9+]/', '', (string) $lead->mobile);
        if ($dialNumber !== '') {
            $this->dispatch('call-dialer-open', uri: 'tel:' . $dialNumber);
        }
    }

    public function endCall(): void
    {
        $user = auth()->user();
        if (! $user || ! $this->callId) {
            abort(403);
        }

        $call = LeadCall::where('id', $this->callId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $endedAt = now();
        $startedAt = $call->started_at ?? $call->clicked_at ?? $endedAt;
        $durationSeconds = max(0, (int) $startedAt->diffInSeconds($endedAt));

        $call->update([
            'status' => 'completed',
            'ended_at' => $endedAt,
            'duration_seconds' => $durationSeconds,
            'outcome' => $call->outcome ?: 'completed',
            'notes' => trim($this->notes) !== '' ? trim($this->notes) : null,
        ]);

        $this->phase = 'completed';
        $this->endedAtDisplay = $endedAt->timezone(config('app.timezone'))->format('h:i:s A');
        $this->completedDurationText = PhoneMasker::formatDuration($durationSeconds);

        $this->dispatch('lead-call-logged', leadId: $this->leadId);
    }

    public function cancelCall(): void
    {
        $user = auth()->user();
        if ($user && $this->callId && $this->phase === 'confirm') {
            LeadCall::where('id', $this->callId)
                ->where('user_id', $user->id)
                ->where('status', 'clicked')
                ->update(['status' => 'cancelled']);
        }

        $this->showModal = false;
    }

    public function closeModal(): void
    {
        if ($this->phase === 'confirm') {
            $this->cancelCall();
            return;
        }
        $this->showModal = false;
    }

    public function render()
    {
        return view('livewire.leads.call-tracker-modal');
    }
}
