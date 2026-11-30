<?php

namespace App\Jobs;

use App\Models\ZohoCustomerSync;
use App\Services\{ZohoBooksException, ZohoCustomerSyncService};
use Illuminate\Contracts\Queue\{ShouldQueue, ShouldBeUnique};
use Illuminate\Foundation\Queue\Queueable;

class SyncZohoCustomer implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 5;
    public int $timeout = 90;
    public int $uniqueFor = 1800;
    public function __construct(public int $recordId) { $this->afterCommit(); }
    public function uniqueId(): string { return 'zoho-customer:'.$this->recordId; }
    public function backoff(): array { return [60, 300, 900, 1800]; }
    public function handle(ZohoCustomerSyncService $service): void
    {
        $record = ZohoCustomerSync::find($this->recordId);
        if (! $record) return;
        try { $service->sync($record); }
        catch (ZohoBooksException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) { $this->release($e->retryAfter); return; }
            $this->fail($e);
        }
    }
    public function failed(?\Throwable $exception): void
    {
        ZohoCustomerSync::whereKey($this->recordId)->where('status', '!=', 'failed')->update(['status' => 'failed', 'error_message' => 'Customer synchronization did not complete. Retry or reconnect Zoho Books.']);
    }
}
