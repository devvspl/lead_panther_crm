<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PortalAccount;
use App\Services\{ZohoBooksClient, ZohoBooksException};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ZohoBooksOAuthController extends Controller
{
    private function authorizeAdmin(): void { abort_unless(auth()->user()?->status === 'active' && auth()->user()->hasAnyRole(['Super Admin', 'super-admin']), 403); }

    public static function fingerprint(PortalAccount $account): string
    {
        return hash('sha256', json_encode([$account->getCredential('client_id'), $account->getCredential('client_secret'), $account->getCredential('region'), $account->getCredential('organization_id'), $account->getCredential('oauth_revision')]));
    }

    public function connect(PortalAccount $account, Request $request, ZohoBooksClient $client)
    {
        $this->authorizeAdmin();
        abort_unless($account->type === 'zoho_books' && $account->getCredential('client_id') && $account->getCredential('client_secret') && preg_match('/^[0-9]{1,100}$/D', $account->getCredential('organization_id') ?? ''), 422);
        $state = Str::random(64);
        Cache::put('zoho-oauth:'.hash('sha256', $state), ['account_id' => $account->id, 'user_id' => auth()->id(),
            'session' => hash('sha256', $request->session()->getId()), 'fingerprint' => self::fingerprint($account)], now()->addMinutes(10));
        return redirect()->away($client->accountsUrl($account).'/oauth/v2/auth?'.http_build_query([
            'scope' => 'ZohoBooks.contacts.READ,ZohoBooks.settings.READ', 'client_id' => $account->getCredential('client_id'),
            'response_type' => 'code', 'access_type' => 'offline', 'prompt' => 'consent',
            'redirect_uri' => route('zoho-books.callback'), 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request, ZohoBooksClient $client)
    {
        $this->authorizeAdmin();
        $request->validate(['state' => 'required|string|size:64', 'code' => 'nullable|string|max:2048']);
        $key = 'zoho-oauth:'.hash('sha256', $request->string('state'));
        $state = Cache::pull($key);
        abort_unless(is_array($state) && $state['user_id'] === auth()->id() && hash_equals($state['session'], hash('sha256', $request->session()->getId())), 403);
        $account = PortalAccount::where('type', 'zoho_books')->findOrFail($state['account_id']);
        abort_unless(hash_equals($state['fingerprint'], self::fingerprint($account)), 409);
        try {
            if ($request->filled('error') || ! $request->filled('code')) throw new ZohoBooksException('Zoho authorization was cancelled.');
            $client->exchange($account, $request->string('code')->toString());
            if (! hash_equals($state['fingerprint'], self::fingerprint($account))) throw new ZohoBooksException('Zoho settings changed during authorization. Connect again.');
            $result = $client->get($account, 'organizations/'.$account->getCredential('organization_id'), [], false);
            if ((string) data_get($result, 'organization.organization_id') !== $account->getCredential('organization_id')) throw new ZohoBooksException('Zoho returned a different Books organization.');
            $account->setCredential('connected_by', (string) auth()->id());
            $account->update(['status' => 'active', 'health_status' => 'connected', 'health_message' => 'Zoho Books connected. Customer synchronization is enabled.']);
            \App\Jobs\SyncZohoCustomers::dispatch($account->id, $client->scope($account));
            return redirect()->route('settings.integrations', ['tab' => 'zoho'])->with('zoho_success', 'Zoho Books connected. Customers are queued for synchronization.');
        } catch (ZohoBooksException $e) {
            $account->update(['status' => 'inactive', 'health_status' => 'error', 'health_message' => $e->getMessage()]);
            return redirect()->route('settings.integrations', ['tab' => 'zoho'])->with('zoho_error', $e->getMessage());
        }
    }
}
