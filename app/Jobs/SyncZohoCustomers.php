<?php

namespace App\Jobs;

use App\Models\{PortalAccount, ZohoCustomerSync};
use App\Services\{ZohoBooksClient, ZohoBooksException};
use Illuminate\Contracts\Queue\{ShouldQueue, ShouldBeUnique};
use Illuminate\Foundation\Queue\Queueable;

class SyncZohoCustomers implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 5;
    public int $timeout = 60;
    public int $uniqueFor = 1800;
    public function __construct(public int $accountId, public string $remoteScope, public int $page = 1) { $this->afterCommit(); }
    public function uniqueId(): string { return 'zoho-list:'.$this->accountId.':'.$this->remoteScope.':'.$this->page; }
    public function backoff(): array { return [60, 300, 900, 1800]; }
    public function handle(ZohoBooksClient $client): void
    {
        $account = PortalAccount::where('type', 'zoho_books')->find($this->accountId);
        if (! $account || $account->status !== 'active' || $account->health_status !== 'connected' || $client->scope($account) !== $this->remoteScope) return;
        try {
            $result = $client->get($account, 'contacts', ['contact_type' => 'customer', 'page' => $this->page, 'per_page' => 200, 'sort_column' => 'last_modified_time', 'sort_order' => 'D']);
            if (! isset($result['contacts']) || ! is_array($result['contacts'])) throw new ZohoBooksException('Zoho returned an invalid customer list.', true);
            foreach ($result['contacts'] as $contact) {
                $id = (string) ($contact['contact_id'] ?? '');
                if (! preg_match('/^[0-9]{1,100}$/D', $id) || ($contact['contact_type'] ?? 'customer') !== 'customer') continue;
                $record = ZohoCustomerSync::firstOrCreate(['remote_scope' => $this->remoteScope, 'customer_id' => $id], ['portal_account_id' => $account->id]);
                $complete = $record->organization_id && ($record->status === 'needs_attention' || ($record->status === 'synced' && $record->user_id));
                if ($complete && ! empty($contact['last_modified_time']) && $record->source_modified_time === $contact['last_modified_time']) continue;
                $record->update(['portal_account_id' => $account->id]);
                SyncZohoCustomer::dispatch($record->id);
            }
            if (! empty($result['page_context']['has_more_page'])) self::dispatch($account->id, $this->remoteScope, $this->page + 1);
            $account->setCredential('last_polled_at', now()->toIso8601String());
            $account->update(['health_message' => 'Customer discovery page '.$this->page.' completed. Individual records are queued.']);
        } catch (ZohoBooksException $e) {
            $account->update(['health_message' => $e->getMessage()]);
            if ($e->retryable && $this->attempts() < $this->tries) { $this->release($e->retryAfter); return; }
            $this->fail($e);
        }
    }
}
