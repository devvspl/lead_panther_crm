<div class="space-y-5" @if($account?->status === 'active' && $account?->health_status === 'connected') wire:poll.15s @endif>
    @if(session('zoho_success'))<p role="status" class="text-sm text-primary">{{ session('zoho_success') }}</p>@endif
    @if(session('zoho_error'))<p role="alert" class="text-sm text-danger">{{ session('zoho_error') }}</p>@endif
    <section class="rounded-2xl border border-border bg-surface p-5 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><h2 class="text-base font-bold text-ink">Zoho Books Customers</h2><p class="text-xs text-muted mt-1">Create or update CRM organizations and main accounts from Zoho customers.</p></div>
            <span class="text-xs font-semibold text-ink">{{ $account?->health_status ?? 'Not configured' }}</span>
        </div>
        @if($account?->health_message)<p class="text-xs text-muted" role="status">{{ $account->health_message }}</p>@endif
        <form wire:submit="saveConfiguration" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><x-input-label for="zoho-display-name" value="Connection Name" class="!text-xs mb-1" /><x-text-input id="zoho-display-name" wire:model="displayName" class="w-full" /><x-input-error :messages="$errors->get('displayName')" /></div>
                <div><x-input-label for="zoho-region" value="Zoho Data Center" class="!text-xs mb-1" /><x-ui.themed-select id="zoho-region" wire:model="region">@foreach(\App\Services\ZohoBooksClient::REGIONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-ui.themed-select><x-input-error :messages="$errors->get('region')" /></div>
                <div><x-input-label for="zoho-client-id" value="OAuth Client ID" class="!text-xs mb-1" /><x-text-input id="zoho-client-id" wire:model="clientId" autocomplete="off" class="w-full" /><x-input-error :messages="$errors->get('clientId')" /></div>
                <div><x-input-label for="zoho-client-secret" value="OAuth Client Secret" class="!text-xs mb-1" /><x-text-input id="zoho-client-secret" type="password" wire:model="clientSecret" autocomplete="new-password" placeholder="Leave blank to keep the saved secret" class="w-full" /><x-input-error :messages="$errors->get('clientSecret')" /></div>
                <div><x-input-label for="zoho-organization-id" value="Zoho Books Organization ID" class="!text-xs mb-1" /><x-text-input id="zoho-organization-id" wire:model="organizationId" inputmode="numeric" class="w-full" /><x-input-error :messages="$errors->get('organizationId')" /></div>
                <div><x-input-label value="OAuth Redirect URI" class="!text-xs mb-1" /><p class="text-xs text-muted break-all rounded-lg border border-border p-2.5">{{ route('zoho-books.callback') }}</p></div>
            </div>
            <p class="text-xs text-muted">Register the redirect URI in your Zoho server-based OAuth client. Changing credentials, region or organization requires reconnecting. Tokens are encrypted and never shown here.</p>
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveConfiguration">Save Settings</x-ui.button>
                @if($account)
                    <a href="{{ route('zoho-books.connect', $account) }}" class="inline-flex items-center rounded-lg border border-border px-4 py-2 text-sm font-medium text-ink">Connect / Reconnect Zoho</a>
                    @if($account->status === 'active' && $account->health_status === 'connected')
                        <x-ui.button variant="secondary" wire:click="syncCustomers" wire:loading.attr="disabled" wire:target="syncCustomers">Sync Customers</x-ui.button>
                        <x-ui.button variant="secondary" wire:click="disconnect" wire:confirm="Disconnect Zoho Books? Existing customer mappings will be retained.">Disconnect</x-ui.button>
                    @endif
                @endif
            </div>
        </form>
        @if($account)
            <details class="border-t border-border pt-4">
                <summary class="cursor-pointer text-sm font-semibold text-ink">Automatic sync &amp; optional customer webhook</summary>
                <div class="mt-3 space-y-3 text-xs text-muted">
                    <p>Connected accounts are checked every 15 minutes by the existing scheduler and queue. New and changed customers are processed independently.</p>
                    <p>For faster updates, configure a Zoho Books Customers workflow for Created or Edited, with a POST webhook to:</p>
                    <p class="break-all font-mono text-ink">{{ route('webhooks.zoho-books', $account) }}</p>
                    <p>Send a JSON body with <code>organization_id</code> (your Books organization ID) and <code>customer_id</code> (the workflow customer's Contact ID). Set the custom header <code>X-Zoho-Webhook-Token</code> to the secret below. CRM retrieves the full customer securely from Zoho.</p>
                    <x-ui.button variant="secondary" wire:click="generateWebhookSecret" wire:confirm="Generate a new webhook secret? Update the Zoho webhook header if one is already configured.">Generate Webhook Secret</x-ui.button>
                    @if($newWebhookSecret)<p class="break-all rounded-lg bg-canvas p-3 text-ink font-mono select-all">{{ $newWebhookSecret }}</p><p>Copy this secret now. It is not loaded again after leaving this page.</p>@endif
                    <p>Account emails use the existing email design and secure password setup links. Missing or conflicting emails are shown for review; no default passwords or follow-up tasks are sent.</p>
                </div>
            </details>
        @endif
    </section>
    <x-ui.advanced-table :columns="$this->tableColumns()" :rows="$syncRows" :visibleColumns="$visibleColumns" :sortField="$sortField" :sortDirection="$sortDirection" :showFilterDropdown="false" tableTitle="Customer Sync Log" searchPlaceholder="Search Zoho customer ID or organization..." emptyTitle="No Customers Synced" emptyMessage="Connect Zoho Books and choose Sync Customers to begin." />
</div>
