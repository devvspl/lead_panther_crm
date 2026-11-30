<?php

namespace App\Services;

use App\Models\{NotificationLog, Organization, PortalAccount, User, ZohoCustomerSync};
use Illuminate\Support\Facades\{Cache, DB, Validator};

class ZohoCustomerSyncService
{
    public function sync(ZohoCustomerSync $record): void
    {
        Cache::lock('zoho-customer:'.hash('sha256', $record->remote_scope.':'.$record->customer_id), 120)->block(10, function () use ($record) {
            $record->refresh();
            $client = app(ZohoBooksClient::class);
            $account = $record->integration;
            if (! $account || $client->scope($account) !== $record->remote_scope) throw new ZohoBooksException('The connection organization changed. Start a new synchronization.');
            $record->update(['status' => 'running', 'attempts' => $record->attempts + 1, 'error_message' => null]);
            try {
                $data = $client->get($account, 'contacts/'.$record->customer_id);
                $contact = $data['contact'] ?? [];
                if ((string) ($contact['contact_id'] ?? '') !== $record->customer_id) throw new ZohoBooksException('Zoho returned a different customer. No CRM record was changed.');
                if (($contact['contact_type'] ?? '') !== 'customer') { $record->update(['status' => 'skipped', 'last_synced_at' => now(), 'error_message' => 'The contact is not a customer.']); return; }
                if ($account->fresh()->status !== 'active' || $account->fresh()->health_status !== 'connected' || $client->scope($account) !== $record->remote_scope) throw new ZohoBooksException('Connection changed or was disconnected before customer delivery.');
                $primary = collect($contact['contact_persons'] ?? [])->first(fn ($person) => ! empty($person['is_primary_contact']));
                $email = trim((string) ($primary['email'] ?? '')) ?: trim((string) ($contact['email'] ?? ''));
                $email = $email !== '' ? mb_strtolower($email) : null;
                $validEmail = $email && filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 255;
                $name = trim((string) ($contact['company_name'] ?? '')) ?: trim((string) ($contact['contact_name'] ?? ''));
                $phone = collect([$primary['mobile'] ?? null, $primary['phone'] ?? null, $contact['mobile'] ?? null, $contact['phone'] ?? null])->map(fn ($value) => trim((string) $value))->first(fn ($value) => $value !== '');
                $address = $contact['billing_address'] ?? [];
                $attributes = [
                    'name' => $name, 'email' => $validEmail ? $email : null, 'phone' => $phone,
                    'address' => implode("\n", array_values(array_filter(array_map(fn ($key) => trim((string) ($address[$key] ?? '')), ['attention', 'address', 'street2', 'city', 'state', 'zip', 'country'])))) ?: null,
                    'gst_number' => trim((string) ($contact['gst_no'] ?? $contact['gstin'] ?? '')) ?: null,
                ];
                Validator::make($attributes, ['name' => 'required|string|max:255', 'email' => 'nullable|email|max:255', 'phone' => 'nullable|string|max:50', 'address' => 'nullable|string|max:10000', 'gst_number' => 'nullable|string|max:50'])->validate();
                // Serialize owner creation across sync records; the existing UserCode generator is reused.
                Cache::lock('organization-owner-provisioning', 120)->block(10, function () use ($record, $account, $contact, $primary, $attributes, $validEmail, $email, $phone) {
                    DB::transaction(function () use ($record, $account, $contact, $primary, $attributes, $validEmail, $email, $phone) {
                        $record->refresh();
                        $org = Organization::where('external_source', 'zoho_books:'.$record->remote_scope)->where('external_reference_id', $record->customer_id)->lockForUpdate()->first();
                        if (! $org) {
                            [$org] = app(OrganizationAccountService::class)->create($attributes + [
                                'status' => ($contact['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                                'external_source' => 'zoho_books:'.$record->remote_scope, 'external_reference_id' => $record->customer_id,
                            ], null, false);
                        } else $org->update($attributes);
                        $user = $record->user_id ? User::where('organization_id', $org->id)->whereKey($record->user_id)->first() : null;
                        $warning = ! $validEmail ? 'Primary email missing or invalid. Organization synced; no account was created.' : null;
                        if ($validEmail) {
                            $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
                            if ($existing && ((int) $existing->organization_id !== (int) $org->id || $existing->hasAnyRole(['Super Admin', 'super-admin']) || ($user && $existing->id !== $user->id))) {
                                $warning = 'Email already belongs to another CRM account. Existing account was not reassigned or duplicated.';
                            } else {
                                if (! $user && $existing) {
                                    // Link an existing main owner only; never elevate an executive or change its role.
                                    if ($existing->hasAnyRole(['Builder/Developer', 'Builder'])) $user = $existing;
                                    else $warning = 'Email belongs to an existing non-owner account. Review the customer mapping.';
                                }
                                if (! $warning && ! $user) {
                                    $displayName = trim(($primary['first_name'] ?? '').' '.($primary['last_name'] ?? '')) ?: ($contact['contact_name'] ?? $org->name);
                                    $user = app(OrganizationAccountService::class)->createMainAccount($org, $email, $displayName, $phone);
                                    if (! $user->hasAnyRole(['Builder/Developer', 'Builder'])) throw new ZohoBooksException('The CRM main-account role could not be assigned. Check role configuration.');
                                    $emailContent = app(NotificationDeliveryService::class)->accountLoginEmailDefaults();
                                    if (! str_contains($emailContent['body'], '{{password_setup_link}}')) $emailContent['body'] .= "\n\nSet up your password: {{password_setup_link}}";
                                    $log = NotificationLog::create([
                                        'notifiable_type' => User::class, 'notifiable_id' => $user->id, 'channel' => 'email', 'status' => 'pending', 'retries' => 0,
                                        'payload' => json_encode(['template_key' => 'account_login_details', 'organization_id' => $org->id, 'sender_id' => (int) $account->getCredential('connected_by'),
                                            'composer' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode($emailContent, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR),
                                    ]);
                                    $record->invitation_log_id = $log->id;
                                    \App\Jobs\SendAccountLoginDetails::dispatch($log->id)->afterCommit();
                                } elseif (! $warning && $user) {
                                    $displayName = trim(($primary['first_name'] ?? '').' '.($primary['last_name'] ?? '')) ?: ($contact['contact_name'] ?? $org->name);
                                    $user->update(['name' => $displayName, 'email' => $email, 'phone' => $phone]);
                                }
                            }
                        }
                        $record->fill(['organization_id' => $org->id, 'user_id' => $user?->id, 'status' => $warning ? 'needs_attention' : 'synced',
                            'error_message' => $warning, 'last_synced_at' => now(), 'source_modified_time' => $contact['last_modified_time'] ?? null])->save();
                    });
                });
            } catch (\Throwable $e) {
                $record->refresh();
                if (! ($e instanceof ZohoBooksException) && $record->status === 'synced' && $record->invitation_log_id) {
                    NotificationLog::whereKey($record->invitation_log_id)->where('status', 'pending')->update([
                        'status' => 'failed', 'last_error' => 'Account email could not be queued. Retry the email from the sync log.',
                    ]);
                    return;
                }
                $message = $e instanceof ZohoBooksException ? $e->getMessage() : ($e instanceof \Illuminate\Validation\ValidationException ? 'Zoho customer fields failed CRM validation. Check name, phone, address and GST lengths.' : 'Customer sync failed. Retry this record; no credentials were logged.');
                $record->refresh()->update(['status' => 'failed', 'error_message' => $message]);
                if ($e instanceof ZohoBooksException) throw $e;
                throw new ZohoBooksException($message, $e instanceof \Illuminate\Database\QueryException);
            }
        });
    }
}
