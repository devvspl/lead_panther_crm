<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\HasAdvancedTable;
use App\Models\{PortalAccount, ZohoCustomerSync};
use App\Services\ZohoBooksClient;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class ZohoBooks extends Component
{
    use HasAdvancedTable;
    public string $displayName = 'Zoho Books';
    public string $clientId = '';
    public string $clientSecret = '';
    public string $organizationId = '';
    public string $region = 'in';
    public string $newWebhookSecret = '';

    public function boot(): void { abort_unless(auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin']), 403); }

    public function mount(): void
    {
        if ($account = $this->connection) {
            $this->displayName = $account->name;
            $this->clientId = $account->getCredential('client_id') ?? '';
            $this->organizationId = $account->getCredential('organization_id') ?? '';
            $this->region = $account->getCredential('region') ?? 'in';
        }
    }

    public function getConnectionProperty(): ?PortalAccount { return PortalAccount::where('type', 'zoho_books')->orderBy('id')->first(); }

    public function saveConfiguration(): void
    {
        $this->validate(['displayName' => 'required|string|max:255', 'clientId' => 'required|string|max:255',
            'clientSecret' => [($this->connection?->getCredential('client_secret') ? 'nullable' : 'required'), 'string', 'max:1000'],
            'organizationId' => ['required', 'string', 'regex:/^[0-9]{1,70}$/D'], 'region' => ['required', Rule::in(array_keys(ZohoBooksClient::REGIONS))]]);
        Cache::lock('zoho-books-configuration', 30)->block(5, function () {
            DB::transaction(function () {
                $account = PortalAccount::where('type', 'zoho_books')->firstOrCreate(['type' => 'zoho_books'], ['name' => $this->displayName, 'status' => 'inactive', 'health_status' => 'disconnected']);
                $changed = $account->getCredential('client_id') !== $this->clientId || $account->getCredential('organization_id') !== $this->organizationId || $account->getCredential('region') !== $this->region || ($this->clientSecret !== '' && $account->getCredential('client_secret') !== $this->clientSecret);
                $account->update(['name' => $this->displayName]);
                if ($changed) {
                    $account->setCredential('oauth_revision', (string) Str::uuid());
                    foreach (['access_token', 'refresh_token', 'token_expires_at', 'webhook_secret'] as $key) $account->setCredential($key, null);
                    $account->update(['status' => 'inactive', 'health_status' => 'disconnected', 'health_message' => 'Configuration saved. Connect using Zoho OAuth.']);
                }
                foreach (['client_id' => $this->clientId, 'organization_id' => $this->organizationId, 'region' => $this->region] as $key => $value) $account->setCredential($key, $value);
                if ($this->clientSecret !== '') $account->setCredential('client_secret', $this->clientSecret);
            });
        });
        unset($this->connection);
        $this->clientSecret = '';
        $this->newWebhookSecret = '';
        $this->dispatch('toast', type: 'success', message: 'Zoho Books settings saved. Connect to authorize access.');
    }

    public function disconnect(): void
    {
        if (! $account = $this->connection) return;
        $account->setCredential('oauth_revision', (string) Str::uuid());
        $account->update(['status' => 'inactive', 'health_status' => 'disconnected', 'health_message' => 'Zoho Books disconnected. Existing customer mappings are retained.']);
        foreach (['access_token', 'refresh_token', 'token_expires_at', 'webhook_secret'] as $key) $account->setCredential($key, null);
        $this->newWebhookSecret = '';
        $this->dispatch('toast', type: 'success', message: 'Zoho Books disconnected.');
    }

    public function syncCustomers(): void
    {
        $account = $this->connection;
        abort_unless($account && $account->status === 'active' && $account->health_status === 'connected', 422);
        \App\Jobs\SyncZohoCustomers::dispatch($account->id, app(ZohoBooksClient::class)->scope($account));
        $this->dispatch('toast', type: 'success', message: 'Customer synchronization queued.');
    }

    private function record(int $id): ZohoCustomerSync
    {
        abort_unless($account = $this->connection, 404);
        $record = ZohoCustomerSync::where('remote_scope', app(ZohoBooksClient::class)->scope($account))->find($id);
        abort_unless($record, 404);
        return $record;
    }

    public function retryCustomer(int $id): void
    {
        $record = $this->record($id);
        abort_unless($this->connection->status === 'active' && $this->connection->health_status === 'connected', 422);
        $record->update(['portal_account_id' => $this->connection->id]);
        \App\Jobs\SyncZohoCustomer::dispatch($record->id);
        $this->dispatch('toast', type: 'success', message: 'Customer retry queued.');
    }

    public function retryInvitation(int $id): void
    {
        $record = $this->record($id);
        if (($log = $record->invitation) && $log->status === 'failed') {
            $payload = json_decode($log->payload, true);
            abort_unless(($payload['template_key'] ?? '') === 'account_login_details' && (int) $log->notifiable_id === (int) $record->user_id && (int) ($payload['organization_id'] ?? 0) === (int) $record->organization_id, 403);
            $payload['sender_id'] = auth()->id();
            $log->update(['status' => 'pending', 'last_error' => null, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
            \App\Jobs\SendAccountLoginDetails::dispatch($log->id);
        }
    }

    public function generateWebhookSecret(): void
    {
        abort_unless($account = $this->connection, 422);
        $this->newWebhookSecret = Str::random(64);
        $account->setCredential('webhook_secret', $this->newWebhookSecret);
    }

    public function tableColumns(): array
    {
        return [
            ['key' => 'customer_id', 'label' => 'Zoho Customer ID', 'sortable' => true, 'priority' => 1],
            ['key' => 'organization_id', 'label' => 'CRM Organization', 'render' => fn ($row) => e($row->organization?->name ?? 'Not created'), 'priority' => 1],
            ['key' => 'user_id', 'label' => 'Main User', 'render' => fn ($row) => e($row->user?->email ?? 'Not created'), 'priority' => 2],
            ['key' => 'status', 'label' => 'Sync Status', 'sortable' => true, 'priority' => 1],
            ['key' => 'last_synced_at', 'label' => 'Last Synced', 'type' => 'date', 'format' => 'd M Y H:i', 'sortable' => true, 'priority' => 2],
            ['key' => 'error_message', 'label' => 'Details', 'priority' => 2],
            ['key' => 'invitation_log_id', 'label' => 'Account Email', 'render' => fn ($row) => e($row->invitation?->status ?? 'Not requested'), 'priority' => 2],
            ['key' => 'actions', 'label' => 'Actions', 'render' => function ($row) {
                $buttons = '<button type="button" class="text-xs font-semibold text-primary" wire:click="retryCustomer('.(int) $row->id.')">Retry / Sync</button>';
                if ($row->invitation?->status === 'failed') $buttons .= ' <button type="button" class="text-xs font-semibold text-primary" wire:click="retryInvitation('.(int) $row->id.')">Retry Email</button>';
                return $buttons;
            }, 'priority' => 1],
        ];
    }

    public function render()
    {
        $account = $this->connection;
        $query = ZohoCustomerSync::with(['organization', 'user', 'invitation']);
        $account ? $query->where('remote_scope', app(ZohoBooksClient::class)->scope($account)) : $query->whereRaw('1 = 0');
        if ($this->search !== '') $query->where(fn ($q) => $q->where('customer_id', 'like', '%'.$this->search.'%')->orWhereHas('organization', fn ($o) => $o->where('name', 'like', '%'.$this->search.'%')));
        $sort = in_array($this->sortField, ['customer_id', 'status', 'last_synced_at'], true) ? $this->sortField : 'updated_at';
        return view('livewire.settings.zoho-books', ['account' => $account, 'syncRows' => $query->orderBy($sort, $this->sortDirection === 'asc' ? 'asc' : 'desc')->paginate(in_array($this->perPage, [15, 25, 50], true) ? $this->perPage : 15)]);
    }
}
