<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\{PortalAccount, ZohoCustomerSync};
use App\Services\ZohoBooksClient;
use Illuminate\Http\Request;

class ZohoBooksWebhookController extends Controller
{
    public function __invoke(PortalAccount $account, Request $request, ZohoBooksClient $client)
    {
        abort_unless($account->type === 'zoho_books' && $account->status === 'active' && $account->health_status === 'connected', 404);
        $secret = $account->getCredential('webhook_secret');
        $provided = $request->header('X-Zoho-Webhook-Token');
        abort_unless($secret && is_string($provided) && hash_equals($secret, $provided), 403);
        foreach (['organization_id', 'customer_id'] as $key) {
            if (is_int($request->input($key)) && $request->input($key) >= 0) $request->merge([$key => (string) $request->input($key)]);
        }
        $validated = $request->validate(['organization_id' => ['required', 'string', 'regex:/^[0-9]{1,100}$/D'], 'customer_id' => ['required', 'string', 'regex:/^[0-9]{1,100}$/D']]);
        abort_unless(hash_equals((string) $account->getCredential('organization_id'), $validated['organization_id']), 403);
        $record = ZohoCustomerSync::firstOrCreate(['remote_scope' => $client->scope($account), 'customer_id' => $validated['customer_id']], ['portal_account_id' => $account->id]);
        $record->update(['portal_account_id' => $account->id]);
        \App\Jobs\SyncZohoCustomer::dispatch($record->id);
        return response()->json(['status' => 'queued'], 202);
    }
}
