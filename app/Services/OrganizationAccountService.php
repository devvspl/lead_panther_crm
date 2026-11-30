<?php

namespace App\Services;

use App\Models\{Client, CreditWallet, Organization};

class OrganizationAccountService
{
    /** Shared registration primitive; callers own their transaction and validation. */
    public function create(array $attributes, ?string $billingEmail, bool $createAccount = true): array
    {
        $organization = Organization::create($attributes);
        return [$organization, $createAccount ? $this->createMainAccount($organization, $billingEmail) : null];
    }

    public function createMainAccount(Organization $organization, ?string $email, ?string $name = null, ?string $phone = null): Client
    {
        // Client is the existing User-backed billing/organization owner model. Its model hooks
        // generate the established UserCode, secure random password and Builder/Developer role.
        $client = Client::create([
            'organization_id' => $organization->id, 'name' => $name ?: $organization->name,
            'email' => $email, 'phone' => $phone, 'status' => $organization->status ?: 'active',
        ]);
        CreditWallet::firstOrCreate(['client_id' => $client->id], ['balance' => 0]);
        return $client;
    }
}
