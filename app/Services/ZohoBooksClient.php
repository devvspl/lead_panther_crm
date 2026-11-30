<?php

namespace App\Services;

use App\Models\PortalAccount;
use Illuminate\Support\Facades\{Cache, DB, Http};

class ZohoBooksClient
{
    public const REGIONS = ['in' => 'India', 'com' => 'United States', 'eu' => 'Europe', 'com.au' => 'Australia', 'jp' => 'Japan', 'ca' => 'Canada', 'com.cn' => 'China', 'sa' => 'Saudi Arabia'];

    public function region(PortalAccount $account): string
    {
        $region = $account->getCredential('region');
        if (! isset(self::REGIONS[$region])) throw new ZohoBooksException('Choose a supported Zoho data center.');
        return $region;
    }

    public function scope(PortalAccount $account): string { return $this->region($account).':'.$account->getCredential('organization_id'); }
    public function accountsUrl(PortalAccount $account): string { return 'https://accounts.zoho.'.$this->region($account); }
    public function apiUrl(PortalAccount $account): string { return 'https://www.zohoapis.'.$this->region($account).'/books/v3'; }

    public function exchange(PortalAccount $account, #[\SensitiveParameter] string $code): void
    {
        $this->tokenRequest($account, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => route('zoho-books.callback')]);
    }

    private function tokenRequest(PortalAccount $account, #[\SensitiveParameter] array $parameters): void
    {
        try {
            $response = Http::asForm()->withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(20)
                ->post($this->accountsUrl($account).'/oauth/v2/token', $parameters + [
                    'client_id' => $account->getCredential('client_id'), 'client_secret' => $account->getCredential('client_secret'),
                ]);
            if ($response->status() === 429 || $response->serverError()) throw new ZohoBooksException('Zoho token service is temporarily unavailable. Retry later.', true, $this->retryAfter($response));
            $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
            if (! $response->successful() || empty($data['access_token']) || ! empty($data['error'])) throw new ZohoBooksException('Zoho authorization expired or was rejected. Reconnect this account.');
            $domain = rtrim((string) ($data['api_domain'] ?? ''), '/');
            if ($domain !== 'https://www.zohoapis.'.$this->region($account)) throw new ZohoBooksException('Zoho returned a different data center. Select the matching region and reconnect.');
            if (empty($data['refresh_token']) && ! $account->getCredential('refresh_token')) throw new ZohoBooksException('Zoho did not return offline access. Reconnect and grant consent.');
            if (($parameters['grant_type'] ?? '') === 'refresh_token' && ($account->fresh()->status !== 'active' || $account->fresh()->health_status !== 'connected')) throw new ZohoBooksException('The connection was disconnected during token refresh.');
            DB::transaction(function () use ($account, $data) {
                $account->setCredential('access_token', $data['access_token']);
                if (! empty($data['refresh_token'])) $account->setCredential('refresh_token', $data['refresh_token']);
                $account->setCredential('token_expires_at', now()->addSeconds(max(60, (int) ($data['expires_in'] ?? 3600)))->toIso8601String());
            });
        } catch (ZohoBooksException $e) { throw $e; }
        catch (\Throwable $e) { throw new ZohoBooksException('Zoho token service could not be reached or returned invalid data.', true); }
    }

    private function refresh(PortalAccount $account, #[\SensitiveParameter] ?string $rejectedToken = null): void
    {
        Cache::lock('zoho-token:'.$account->id, 60)->block(10, function () use ($account, $rejectedToken) {
            $token = $account->getCredential('access_token');
            $expiry = $account->getCredential('token_expires_at');
            if ($token && $expiry && \Carbon\Carbon::parse($expiry)->isAfter(now()->addMinute()) && ($rejectedToken === null || $token !== $rejectedToken)) return;
            $refresh = $account->getCredential('refresh_token');
            if (! $refresh) throw new ZohoBooksException('Offline access is missing. Reconnect Zoho Books.');
            try { $this->tokenRequest($account, ['grant_type' => 'refresh_token', 'refresh_token' => $refresh]); }
            catch (ZohoBooksException $e) {
                if (! $e->retryable) $account->update(['health_status' => 'reconnect_required', 'health_message' => $e->getMessage()]);
                throw $e;
            }
        });
    }

    public function get(PortalAccount $account, string $path, array $parameters = [], bool $requireConnected = true): array
    {
        if ($account->type !== 'zoho_books' || ($requireConnected && ($account->fresh()->status !== 'active' || $account->fresh()->health_status !== 'connected'))) throw new ZohoBooksException('Connect Zoho Books before synchronizing customers.');
        // Paths are internal relative resources, never API-returned pagination URLs.
        if (! preg_match('~^(contacts(?:/[0-9]+)?|organizations/[0-9]+)$~D', $path)) throw new ZohoBooksException('Invalid Zoho resource.');
        $this->refresh($account);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = $account->getCredential('access_token');
            try {
                $response = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken '.$token])->withOptions(['allow_redirects' => false])
                    ->connectTimeout(5)->timeout(20)->get($this->apiUrl($account).'/'.$path, ['organization_id' => $account->getCredential('organization_id')] + $parameters);
            } catch (\Throwable $e) { throw new ZohoBooksException('Zoho Books could not be reached. The sync will retry.', true); }
            if ($response->status() === 401 && $attempt === 0) { $this->refresh($account, $token); continue; }
            if ($response->status() === 429 || $response->serverError()) throw new ZohoBooksException('Zoho Books is temporarily unavailable or rate limited. The sync will retry.', true, $this->retryAfter($response));
            try { $data = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR); }
            catch (\JsonException $e) { throw new ZohoBooksException('Zoho Books returned invalid UTF-8 JSON.', true); }
            if (! $response->successful() || ! is_array($data) || (int) ($data['code'] ?? -1) !== 0) throw new ZohoBooksException('Zoho rejected access to this resource. Check the organization and OAuth permissions.');
            return $data;
        }
        throw new ZohoBooksException('Zoho access was rejected after token refresh. Reconnect the account.');
    }

    private function retryAfter($response): int { return max(30, min(3600, (int) $response->header('Retry-After') ?: 60)); }
}
