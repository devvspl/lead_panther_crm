<?php

namespace App\Livewire\Admin;

use App\Support\SystemLock;
use Livewire\Component;

class SystemLockManager extends Component
{
    public string $reason = '';
    public string $confirmPhrase = '';
    public ?string $generatedBypassToken = null;

    private function guard(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && $user->status === 'active' && $user->hasAnyRole(['Super Admin', 'super-admin']),
            403
        );
    }

    public function mount(): void
    {
        $this->guard();
        $state = SystemLock::state();
        $this->reason = (string) ($state?->reason ?: SystemLock::DEFAULT_REASON);
    }

    public function lockSystem(): void
    {
        $this->guard();

        if (trim($this->confirmPhrase) !== 'LOCK SYSTEM') {
            $this->dispatch('toast', type: 'error', message: 'Enter exact confirmation phrase "LOCK SYSTEM" to proceed.');
            return;
        }

        $result = SystemLock::lock(auth()->id(), $this->reason);
        $this->generatedBypassToken = $result['bypass_token'];
        $this->confirmPhrase = '';

        $this->dispatch('toast', type: 'success', message: 'All website and background operations are now disabled. No existing data was modified.');
    }

    public function unlockSystem(): void
    {
        $this->guard();

        SystemLock::unlock(auth()->id());
        $this->generatedBypassToken = null;
        $this->confirmPhrase = '';

        $this->dispatch('toast', type: 'success', message: 'All website and background operations have been restored.');
    }

    public function render()
    {
        $this->guard();
        $state = SystemLock::state();

        return view('livewire.admin.system-lock-manager', [
            'isLocked' => SystemLock::isLocked(),
            'state' => $state,
            'unlockUrl' => $this->generatedBypassToken
                ? route('system-unlock.show', ['token' => $this->generatedBypassToken])
                : null,
        ]);
    }
}
