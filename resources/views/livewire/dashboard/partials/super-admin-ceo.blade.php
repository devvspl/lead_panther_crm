@php
    $kpis = $ceoData['kpis'] ?? [];
    $salesRev = $ceoData['sales_revenue'] ?? [];
    $renewals = $ceoData['renewals'] ?? ['summary' => [], 'rows' => []];
    $delivery = $ceoData['delivery'] ?? ['summary' => [], 'orders' => []];
    $topBuyers = $ceoData['top_buyers'] ?? [];
    $locations = $ceoData['locations'] ?? [];
    $products = $ceoData['products'] ?? [];
    $quality = $ceoData['quality'] ?? ['distribution' => [], 'client_rows' => []];
    $profit = $ceoData['profitability'] ?? [];
    $alerts = $ceoData['alerts'] ?? [];
    $integrations = $ceoData['integrations'] ?? [];
@endphp

<div class="space-y-4">
    <!-- CEO Business Command Center KPIs (8 Cards) -->
    <div class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xs font-bold text-muted uppercase tracking-wider">CEO Business Command Center</h2>
            <span class="text-[11px] text-muted">Sales, Collections, Receivables &amp; Delivery ({{ $kpis['period_label'] ?? 'current period' }})</span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            @php
                $ceoCards = [
                    ['label' => 'Total Sales', 'value' => '₹' . number_format($kpis['total_sales'] ?? 0, 0), 'sub' => 'Confirmed business', 'bg' => 'bg-blue-50 text-blue-700 border-blue-200', 'route' => route('admin.organizations')],
                    ['label' => 'New Sales', 'value' => '₹' . number_format($kpis['new_sales'] ?? 0, 0), 'sub' => 'New clients', 'bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'route' => route('admin.organizations')],
                    ['label' => 'Renewal Sales', 'value' => '₹' . number_format($kpis['renewal_sales'] ?? 0, 0), 'sub' => 'Repeat clients', 'bg' => 'bg-purple-50 text-purple-700 border-purple-200', 'route' => route('admin.credits')],
                    ['label' => 'Prepaid Sales', 'value' => '₹' . number_format($kpis['prepaid_sales'] ?? 0, 0), 'sub' => 'Prepaid packages', 'bg' => 'bg-sky-50 text-sky-700 border-sky-200', 'route' => route('admin.recharge-requests')],
                    ['label' => 'Total Collections', 'value' => '₹' . number_format($kpis['total_collections'] ?? 0, 0), 'sub' => 'Actual payments received', 'bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'route' => route('reports.index')],
                    ['label' => 'Upcoming Payments', 'value' => '₹' . number_format($kpis['upcoming_payments'] ?? 0, 0), 'sub' => 'Expected collections', 'bg' => 'bg-amber-50 text-amber-700 border-amber-200', 'route' => route('admin.organizations')],
                    ['label' => 'Outstanding Payments', 'value' => '₹' . number_format($kpis['outstanding_payments'] ?? 0, 0), 'sub' => 'Overdue: ₹' . number_format($kpis['overdue_payments'] ?? 0, 0), 'bg' => ($kpis['overdue_payments'] ?? 0) > 0 ? 'bg-red-50 text-red-700 border-red-200' : 'bg-slate-50 text-slate-700 border-slate-200', 'route' => route('admin.organizations')],
                    ['label' => 'Pending Lead Delivery', 'value' => number_format($kpis['pending_lead_delivery'] ?? 0), 'sub' => 'Leads to deliver', 'bg' => 'bg-orange-50 text-orange-700 border-orange-200', 'route' => route('admin.organizations')],
                ];
            @endphp
            @foreach($ceoCards as $card)
                <a href="{{ $card['route'] }}" class="bg-surface border border-border rounded-xl p-3.5 hover:border-primary/40 transition block">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-semibold text-muted truncate">{{ $card['label'] }}</span>
                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold border {{ $card['bg'] }} shrink-0">Live</span>
                    </div>
                    <p class="text-lg sm:text-xl font-bold text-ink mt-1.5 tabular-nums truncate">{{ $card['value'] }}</p>
                    <p class="text-[11px] text-muted mt-0.5 truncate">{{ $card['sub'] }}</p>
                </a>
            @endforeach
        </div>
    </div>

    <!-- CEO Action Center + Required Integrations -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-7 bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">CEO Action Center</h3>
                <span class="text-[11px] text-muted">Prioritized live alerts</span>
            </div>
            @if(count($alerts))
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach($alerts as $alert)
                        @php
                            $sevClass = match($alert['severity']) {
                                'red' => 'bg-red-50/70 border-red-200 text-red-800',
                                'orange' => 'bg-orange-50/70 border-orange-200 text-orange-800',
                                'amber' => 'bg-amber-50/70 border-amber-200 text-amber-800',
                                default => 'bg-blue-50/70 border-blue-200 text-blue-800',
                            };
                        @endphp
                        <a href="{{ $alert['route'] }}" class="flex items-center justify-between gap-2 px-3 py-2.5 rounded-lg border {{ $sevClass }} hover:opacity-90 transition">
                            <span class="text-xs font-semibold truncate">{{ $alert['title'] }}</span>
                            <span class="text-xs font-bold shrink-0">{{ $alert['metric'] }} &rarr;</span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="rounded-lg border border-border bg-canvas px-3 py-4 text-center text-xs text-muted">
                    No critical overdue payments, delayed deliveries, or unresolved quality escalations.
                </div>
            @endif
        </div>

        <div class="lg:col-span-5 bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Core Integrations Status</h3>
                <a href="{{ route('settings.integrations') }}" class="text-[11px] font-semibold text-primary hover:underline">Manage &rarr;</a>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach($integrations as $int)
                    <div class="rounded-lg border border-border bg-canvas p-2.5 space-y-1">
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="text-xs font-bold text-ink truncate">{{ $int['name'] }}</span>
                            <span class="px-1.5 py-0.5 rounded-pill text-[10px] font-semibold {{ $int['healthy'] ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">{{ $int['status'] }}</span>
                        </div>
                        <p class="text-[10px] text-muted truncate">{{ $int['detail'] }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- Sales & Revenue Management + Monthly Trend -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-5 bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Sales &amp; Revenue Management</h3>
                <a href="{{ route('reports.index') }}" class="text-[11px] font-semibold text-primary hover:underline">Reports &rarr;</a>
            </div>
            <div class="grid grid-cols-2 gap-2 text-xs">
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">Total Business</span><span class="font-bold text-ink">₹{{ number_format($kpis['total_sales'] ?? 0, 0) }}</span></div>
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">Actual Collections</span><span class="font-bold text-emerald-700">₹{{ number_format($kpis['total_collections'] ?? 0, 0) }}</span></div>
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">Upcoming Collections</span><span class="font-bold text-amber-700">₹{{ number_format($kpis['upcoming_payments'] ?? 0, 0) }}</span></div>
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">Overdue Payments</span><span class="font-bold text-red-700">₹{{ number_format($kpis['overdue_payments'] ?? 0, 0) }}</span></div>
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">New vs Renewal</span><span class="font-bold text-ink">₹{{ number_format($kpis['new_sales'] ?? 0, 0) }} / ₹{{ number_format($kpis['renewal_sales'] ?? 0, 0) }}</span></div>
                <div class="rounded-lg bg-canvas border border-border p-2.5"><span class="text-[10px] text-muted block">Target Achievement</span><span class="font-bold text-ink">{{ $salesRev['target_achievement_pct'] !== null ? $salesRev['target_achievement_pct'] . '%' : 'Target not set' }}</span></div>
            </div>
        </div>
        <div class="lg:col-span-7 bg-surface border border-border rounded-xl p-4 space-y-2">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Monthly Sales vs Collections Trend</h3>
                <span class="text-[11px] text-muted">Last 6 months</span>
            </div>
            <div class="h-52 relative"><canvas id="ceoSalesCollectionChart"></canvas></div>
        </div>
    </div>

    <!-- Smart Renewal Management -->
    <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-ink">Smart Renewal Management</h3>
                <p class="text-[11px] text-muted">Delivery completion alerts (separate from confirmed sales &amp; payment dues).</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="px-2.5 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 font-semibold">Potential: ₹{{ number_format($renewals['summary']['potential_amount'] ?? 0, 0) }}</span>
                <span class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-semibold">Upcoming: {{ $renewals['summary']['upcoming_count'] ?? 0 }}</span>
                <span class="px-2.5 py-1 rounded-lg bg-orange-50 border border-orange-200 text-orange-800 font-semibold">Urgent (&ge;90%): {{ $renewals['summary']['urgent_count'] ?? 0 }}</span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-[10px] uppercase text-muted border-b border-border">
                    <tr>
                        <th class="py-2 pr-3">Client</th>
                        <th class="py-2 pr-3">Project</th>
                        <th class="py-2 pr-3 text-right">Purchased</th>
                        <th class="py-2 pr-3 text-right">Delivered</th>
                        <th class="py-2 pr-3 text-right">Remaining</th>
                        <th class="py-2 pr-3 text-right">Completion</th>
                        <th class="py-2 pr-3 text-right">Expected Renewal</th>
                        <th class="py-2 pr-3">Suggested Status</th>
                        <th class="py-2">Last Payment</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    @forelse($renewals['rows'] as $row)
                        <tr class="hover:bg-canvas/60">
                            <td class="py-2 pr-3 font-semibold text-ink"><a href="{{ route('admin.organizations.show', $row['organization_id']) }}" class="hover:text-primary hover:underline">{{ $row['client_name'] }}</a></td>
                            <td class="py-2 pr-3 text-muted">{{ $row['project_name'] }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($row['purchased_leads']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($row['delivered_leads']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums font-semibold">{{ number_format($row['remaining_leads']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums font-bold">{{ $row['completion_pct'] }}%</td>
                            <td class="py-2 pr-3 text-right tabular-nums">₹{{ number_format($row['expected_renewal_amount'], 0) }}</td>
                            <td class="py-2 pr-3"><x-ui.badge :color="$row['badge_color']">{{ $row['renewal_status'] }}</x-ui.badge></td>
                            <td class="py-2 text-muted">{{ $row['last_payment_date'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-4 text-center text-muted">No clients above 50% delivery completion right now.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Lead Orders & Delivery Control -->
    <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-bold text-ink">Lead Orders &amp; Delivery Control</h3>
            <div class="flex flex-wrap gap-2 text-[11px]">
                <span class="px-2 py-0.5 rounded bg-canvas border border-border">Sold: <strong>{{ number_format($delivery['summary']['total_sold'] ?? 0) }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800">Delivered: <strong>{{ number_format($delivery['summary']['total_delivered'] ?? 0) }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800">Pending: <strong>{{ number_format($delivery['summary']['pending_delivery'] ?? 0) }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-red-50 border border-red-200 text-red-800">Delayed: <strong>{{ $delivery['summary']['delayed_campaigns'] ?? 0 }}</strong></span>
                <span class="px-2 py-0.5 rounded bg-blue-50 border border-blue-200 text-blue-800">Completion: <strong>{{ $delivery['summary']['completion_pct'] ?? 0 }}%</strong></span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-[10px] uppercase text-muted border-b border-border">
                    <tr>
                        <th class="py-2 pr-3">Client</th>
                        <th class="py-2 pr-3">Project / Campaign</th>
                        <th class="py-2 pr-3 text-right">Purchased</th>
                        <th class="py-2 pr-3 text-right">Consumed</th>
                        <th class="py-2 pr-3 text-right">Remaining</th>
                        <th class="py-2 pr-3">Daily Target</th>
                        <th class="py-2 pr-3 text-right">Delivered</th>
                        <th class="py-2 pr-3">Status</th>
                        <th class="py-2">Delay</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    @forelse($delivery['orders'] as $ord)
                        @php($ordColor = $ord['delivery_status'] === 'Delayed' ? 'red' : ($ord['delivery_status'] === 'Completed' ? 'green' : ($ord['delivery_status'] === 'On Track' ? 'blue' : 'gray')))
                        <tr class="hover:bg-canvas/60">
                            <td class="py-2 pr-3 font-semibold text-ink"><a href="{{ route('admin.organizations.show', $ord['organization_id']) }}" class="hover:text-primary hover:underline">{{ $ord['client_name'] }}</a></td>
                            <td class="py-2 pr-3 text-muted">{{ $ord['project_name'] }} &middot; {{ $ord['campaign_name'] }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($ord['purchased_credits']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($ord['consumed_credits']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums font-semibold">{{ number_format($ord['remaining_credits']) }}</td>
                            <td class="py-2 pr-3 text-muted">{{ $ord['daily_commitment'] }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($ord['actual_delivery']) }}</td>
                            <td class="py-2 pr-3"><x-ui.badge :color="$ordColor">{{ $ord['delivery_status'] }}</x-ui.badge></td>
                            <td class="py-2 text-muted">{{ $ord['delay_duration'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-4 text-center text-muted">No active delivery plans found for the selected filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Top 100 Buyers & Client Performance -->
    <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-bold text-ink">Top 100 Buyers &amp; Client Performance</h3>
            <div class="flex flex-wrap gap-1.5">
                @foreach(['top' => 'Top Buyers', 'new' => 'New Clients', 'repeat' => 'Repeat Buyers', 'renewals' => 'Upcoming Renewals', 'outstanding' => 'High Outstanding', 'complaints' => 'High Complaints'] as $segKey => $segLabel)
                    <button type="button" wire:click="setCeoBuyerSegment('{{ $segKey }}')"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition cursor-pointer {{ $ceoBuyerSegment === $segKey ? 'bg-ink text-white border-ink' : 'bg-canvas text-muted border-border hover:text-ink' }}">
                        {{ $segLabel }}
                    </button>
                @endforeach
            </div>
        </div>
        <div class="overflow-x-auto max-h-80">
            <table class="w-full text-xs text-left">
                <thead class="text-[10px] uppercase text-muted border-b border-border sticky top-0 bg-surface">
                    <tr>
                        <th class="py-2 pr-3">#</th>
                        <th class="py-2 pr-3">Client</th>
                        <th class="py-2 pr-3 text-right">Lifetime</th>
                        <th class="py-2 pr-3 text-right">Period</th>
                        <th class="py-2 pr-3 text-right">Leads</th>
                        <th class="py-2 pr-3 text-right">Collections</th>
                        <th class="py-2 pr-3 text-right">Outstanding</th>
                        <th class="py-2 pr-3 text-right">Pending Del.</th>
                        <th class="py-2 pr-3">Renewal</th>
                        <th class="py-2 text-right">Quality</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    @forelse($topBuyers as $idx => $buyer)
                        <tr class="hover:bg-canvas/60">
                            <td class="py-2 pr-3 text-muted">{{ $idx + 1 }}</td>
                            <td class="py-2 pr-3 font-semibold text-ink"><a href="{{ route('admin.organizations.show', $buyer['organization_id']) }}" class="hover:text-primary hover:underline">{{ $buyer['client_name'] }}</a></td>
                            <td class="py-2 pr-3 text-right tabular-nums font-bold">₹{{ number_format($buyer['lifetime_business'], 0) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">₹{{ number_format($buyer['period_business'], 0) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($buyer['leads_purchased']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums text-emerald-700">₹{{ number_format($buyer['collections'], 0) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums {{ $buyer['outstanding'] > 0 ? 'text-red-700 font-semibold' : 'text-muted' }}">₹{{ number_format($buyer['outstanding'], 0) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($buyer['pending_delivery']) }}</td>
                            <td class="py-2 pr-3"><x-ui.badge :color="$buyer['renewal_status'] === 'Urgent Renewal' ? 'orange' : 'blue'">{{ $buyer['renewal_status'] }}</x-ui.badge></td>
                            <td class="py-2 text-right">{{ $buyer['quality_score'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-4 text-center text-muted">No buyers match this filter segment.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Location-wise & Product-wise Business Performance -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
            <h3 class="text-sm font-bold text-ink">Location-wise Business Performance</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-muted border-b border-border">
                        <tr>
                            <th class="py-2 pr-2">Location</th>
                            <th class="py-2 pr-2 text-right">Revenue</th>
                            <th class="py-2 pr-2 text-right">Buyers</th>
                            <th class="py-2 pr-2 text-right">Leads</th>
                            <th class="py-2 pr-2 text-right">Avg Price</th>
                            <th class="py-2 pr-2 text-right">CPL</th>
                            <th class="py-2 text-right">Margin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        @foreach($locations as $loc)
                            <tr>
                                <td class="py-2 pr-2 font-semibold text-ink">{{ $loc['location'] }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($loc['revenue'], 0) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $loc['active_buyers'] }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($loc['leads_sold']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($loc['selling_price_per_lead'], 0) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($loc['cost_per_lead'], 0) }}</td>
                                <td class="py-2 text-right tabular-nums font-semibold">{{ $loc['gross_margin_pct'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Product-wise Sales Performance</h3>
                <div class="w-44">
                    <x-ui.themed-select wire:model.live="ceoLeadProduct" :options="$ceoData['filter_options']['lead_products'] ?? []" />
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-muted border-b border-border">
                        <tr>
                            <th class="py-2 pr-2">Product</th>
                            <th class="py-2 pr-2 text-right">Sales Value</th>
                            <th class="py-2 pr-2 text-right">Leads</th>
                            <th class="py-2 pr-2 text-right">Orders</th>
                            <th class="py-2 pr-2 text-right">Avg Price</th>
                            <th class="py-2 pr-2 text-right">CPL</th>
                            <th class="py-2 text-right">Margin</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        @foreach($products as $prod)
                            <tr>
                                <td class="py-2 pr-2 font-semibold text-ink">{{ $prod['product'] }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($prod['sales_value'], 0) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ number_format($prod['leads_sold']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">{{ $prod['orders'] }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($prod['avg_selling_price'], 0) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums">₹{{ number_format($prod['cost_per_lead'], 0) }}</td>
                                <td class="py-2 text-right tabular-nums font-semibold">{{ $prod['gross_margin_pct'] }}%</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Lead Quality & Client Issues + CEO Profitability Overview -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-7 bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Lead Quality &amp; Client Issues</h3>
                <div class="flex gap-2 text-[11px]">
                    <span class="px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800">Pending Replacements: <strong>{{ $quality['pending_replacements'] ?? 0 }}</strong></span>
                    <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800">Approved: <strong>{{ $quality['approved_replacements'] ?? 0 }}</strong></span>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-center text-xs">
                <div class="rounded-lg bg-emerald-50/70 border border-emerald-200 p-2"><span class="text-[10px] text-emerald-700 block">Positive</span><strong class="text-emerald-900">{{ number_format($quality['distribution']['positive'] ?? 0) }}</strong></div>
                <div class="rounded-lg bg-red-50/70 border border-red-200 p-2"><span class="text-[10px] text-red-700 block">Not Interested</span><strong class="text-red-900">{{ number_format($quality['distribution']['negative'] ?? 0) }}</strong></div>
                <div class="rounded-lg bg-slate-50 border border-slate-200 p-2"><span class="text-[10px] text-slate-600 block">Ringing / NR</span><strong class="text-slate-900">{{ number_format($quality['distribution']['no_response'] ?? 0) }}</strong></div>
                <div class="rounded-lg bg-orange-50/70 border border-orange-200 p-2"><span class="text-[10px] text-orange-700 block">Quality Issues</span><strong class="text-orange-900">{{ number_format($quality['distribution']['quality_issues'] ?? 0) }}</strong></div>
                <div class="rounded-lg bg-canvas border border-border p-2 col-span-2 sm:col-span-1"><span class="text-[10px] text-muted block">Not Received</span><strong class="text-ink">{{ number_format($quality['distribution']['not_received'] ?? 0) }}</strong></div>
            </div>
            @if(!empty($quality['client_rows']))
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="text-[10px] uppercase text-muted border-b border-border">
                            <tr>
                                <th class="py-1.5 pr-2">Client</th>
                                <th class="py-1.5 pr-2 text-right">Feedback</th>
                                <th class="py-1.5 pr-2 text-right">Positive</th>
                                <th class="py-1.5 pr-2 text-right">Negative</th>
                                <th class="py-1.5 text-right">Reported Invalid</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            @foreach($quality['client_rows'] as $qr)
                                <tr>
                                    <td class="py-1.5 pr-2 font-semibold text-ink">{{ $qr['client_name'] }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">{{ $qr['total_feedback'] }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums text-emerald-700">{{ $qr['positive'] }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums text-red-700">{{ $qr['negative'] }}</td>
                                    <td class="py-1.5 text-right tabular-nums font-bold text-orange-700">{{ $qr['reported_invalid'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="lg:col-span-5 bg-surface border border-border rounded-xl p-4 space-y-3">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">CEO Profitability Overview</h3>
                <span class="text-[10px] text-muted">Excl. GST (₹{{ number_format($profit['gst_amount'] ?? 0, 0) }} GST)</span>
            </div>
            <div class="divide-y divide-border/60 text-xs">
                <div class="py-2 flex justify-between"><span class="text-muted">Total Sales (excluding GST)</span><span class="font-bold text-ink tabular-nums">₹{{ number_format($profit['sales_excl_gst'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between"><span class="text-muted">Lead Generation Cost (Meta Ads)</span><span class="font-semibold text-red-700 tabular-nums">-₹{{ number_format($profit['lead_gen_cost'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between"><span class="text-muted">Other Direct Delivery Cost</span><span class="font-semibold text-ink tabular-nums">-₹{{ number_format($profit['other_direct_cost'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between bg-canvas/70 px-2 rounded"><span class="font-bold text-ink">Gross Profit</span><span class="font-bold text-emerald-700 tabular-nums">₹{{ number_format($profit['gross_profit'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between"><span class="text-muted">Operating Expenses (Zoho Books)</span><span class="font-semibold text-ink tabular-nums">-₹{{ number_format($profit['operating_expenses'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between bg-canvas/70 px-2 rounded"><span class="font-bold text-ink">Operating Profit</span><span class="font-bold {{ ($profit['operating_profit'] ?? 0) >= 0 ? 'text-emerald-700' : 'text-red-700' }} tabular-nums">₹{{ number_format($profit['operating_profit'] ?? 0, 2) }}</span></div>
                <div class="py-2 flex justify-between"><span class="font-semibold text-ink">Operating Margin</span><span class="font-bold text-primary tabular-nums">{{ $profit['operating_margin_pct'] ?? 0 }}%</span></div>
            </div>
            @if(!empty($profit['incomplete_cost_notice']))
                <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-3 py-2 text-[11px] text-amber-800">
                    {{ $profit['incomplete_cost_notice'] }}
                </div>
            @endif
        </div>
    </div>

    <!-- User-wise Call Activity Report -->
    <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-ink">User-wise Call Activity Report</h3>
                <p class="text-[11px] text-muted">User-reported CRM call clicks, starts, completions, and duration.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-[10px] uppercase text-muted border-b border-border">
                    <tr>
                        <th class="py-2 pr-3">Executive</th>
                        <th class="py-2 pr-3">Organization</th>
                        <th class="py-2 pr-3 text-right">Number Clicks</th>
                        <th class="py-2 pr-3 text-right">Calls Started</th>
                        <th class="py-2 pr-3 text-right">Completed</th>
                        <th class="py-2 text-right">Total Call Duration</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border/60">
                    @forelse(($ceoData['call_activity'] ?? []) as $ca)
                        <tr class="hover:bg-canvas/60">
                            <td class="py-2 pr-3 font-semibold text-ink">{{ $ca['user_name'] }}</td>
                            <td class="py-2 pr-3 text-muted">{{ $ca['organization_name'] }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($ca['total_clicks']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums">{{ number_format($ca['calls_started']) }}</td>
                            <td class="py-2 pr-3 text-right tabular-nums text-emerald-700 font-semibold">{{ number_format($ca['calls_completed']) }}</td>
                            <td class="py-2 text-right font-mono font-semibold text-ink">{{ $ca['duration_formatted'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-muted">No call activity recorded in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
