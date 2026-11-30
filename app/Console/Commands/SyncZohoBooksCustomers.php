<?php

namespace App\Console\Commands;

use App\Models\PortalAccount;
use App\Services\ZohoBooksClient;
use Illuminate\Console\Command;

class SyncZohoBooksCustomers extends Command
{
    protected $signature = 'zoho-books:sync-customers';
    protected $description = 'Queue independent customer discovery for connected Zoho Books accounts';

    public function handle(ZohoBooksClient $client): int
    {
        PortalAccount::where('type', 'zoho_books')->where('status', 'active')->where('health_status', 'connected')->each(function ($account) use ($client) {
            \App\Jobs\SyncZohoCustomers::dispatch($account->id, $client->scope($account));
        });
        $this->info('Connected Zoho Books accounts queued.');
        return self::SUCCESS;
    }
}
