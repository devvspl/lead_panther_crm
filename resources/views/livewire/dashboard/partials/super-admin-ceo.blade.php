@php
    $kpis = $ceoData['kpis'] ?? [];
    $lp360 = $ceoData['lp360'] ?? $ceoData['chart_data'] ?? [];
    $quality = $ceoData['quality'] ?? ['distribution' => []];
    $topBuyers = array_slice($ceoData['top_buyers']['items'] ?? [], 0, 5);
    $topProps = $lp360['top_properties'] ?? [];
    $locations = $ceoData['locations'] ?? [];
    $renHealth = $lp360['renewal_health'] ?? ['eligible' => 0, 'renewed' => 0, 'pending_at_risk' => 0, 'rate_pct' => 0];
    $revBreakdown = $lp360['revenue_breakdown'] ?? [];
    $funnelRows = $this->adminFunnel;
    $funnel = $lp360['funnel'] ?? ['stages' => array_map(fn ($row) => ['label' => $row['name'], 'count' => $row['count']], $funnelRows),
        'conversions' => array_map(fn ($row) => ['label' => $row['name'], 'pct' => $row['conversion_pct']], array_values(array_filter($funnelRows, fn ($row) => in_array($row['key'], ['contacted', 'site_visit', 'booking', 'closed_won']))))];
    $qDist = $quality['distribution'] ?? [];
    $totalLeads = (int) ($lp360['total_period_leads'] ?? ($funnelRows[0]['count'] ?? 0));
    $qDenom = max(1, (int) (($qDist['positive'] ?? 0) + ($qDist['negative'] ?? 0) + ($qDist['no_response'] ?? 0) + ($qDist['quality_issues'] ?? 0) + ($qDist['not_received'] ?? 0)));
    $qPct = fn (int $v) => $qDenom > 0 ? round(($v / $qDenom) * 100, 1) : 0.0;
    $trend = $lp360['sales_renewal_trend'] ?? [];
    $trendChart = ['type' => 'bar', 'data' => ['labels' => $trend['labels'] ?? [], 'datasets' => [
        ['label' => 'New Sales', 'data' => $trend['new_sales'] ?? [], 'backgroundColor' => '#2563EB', 'stack' => 'sales', 'borderRadius' => 3],
        ['label' => 'Renewals', 'data' => $trend['renewals'] ?? [], 'backgroundColor' => '#10B981', 'stack' => 'sales', 'borderRadius' => 3],
        ['type' => 'line', 'label' => 'Total Revenue', 'data' => $trend['total_revenue'] ?? [], 'borderColor' => '#F59E0B', 'tension' => 0.3, 'pointRadius' => 2, 'fill' => false],
    ]], 'options' => ['plugins' => ['legend' => ['position' => 'top']], 'scales' => ['x' => ['stacked' => true, 'grid' => ['display' => false]], 'y' => ['beginAtZero' => true]]]];
    $donut = fn ($labels, $values, $colors) => ['type' => 'doughnut', 'data' => ['labels' => $labels, 'datasets' => [['data' => $values, 'backgroundColor' => $colors, 'borderWidth' => 0]]], 'options' => ['cutout' => '70%', 'plugins' => ['legend' => ['display' => false]]]];
    $breakdownValues = array_map(fn ($row) => (float) $row['amount'], $revBreakdown);
    $breakdownChart = $donut(array_column($revBreakdown, 'label'), $breakdownValues, array_column($revBreakdown, 'color'));
    $qualityValues = array_map(fn ($key) => (int) ($qDist[$key] ?? 0), ['positive', 'negative', 'no_response', 'quality_issues', 'not_received']);
    $qualityChart = $donut(['Positive', 'Not Interested', 'No Response', 'Reported Invalid', 'Feedback Pending'], $qualityValues, ['#10B981', '#F59E0B', '#3B82F6', '#EF4444', '#94A3B8']);
    $renewalChart = $donut(['Renewed', 'Pending / At Risk'], [(int) $renHealth['renewed'], (int) $renHealth['pending_at_risk']], ['#10B981', '#CBD5E1']);
    $funnelChart = ['type' => 'bar', 'data' => ['labels' => array_column($funnel['stages'], 'label'), 'datasets' => [['label' => 'Leads', 'data' => array_column($funnel['stages'], 'count'), 'backgroundColor' => '#6366F1', 'borderRadius' => 4]]], 'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'y' => ['grid' => ['display' => false]]]]];
    $locationChart = ['type' => 'bar', 'data' => ['labels' => array_column($locations, 'location'), 'datasets' => [['label' => 'Revenue Share (%)', 'data' => array_column($locations, 'revenue_share_pct'), 'backgroundColor' => '#2563EB', 'borderRadius' => 4]]], 'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true, 'max' => 100], 'y' => ['grid' => ['display' => false]]]]];

    $formatInrShort = function (float $amt): string {
        if ($amt >= 10000000) return '₹' . number_format($amt / 10000000, 2) . ' Cr';
        if ($amt >= 100000) return '₹' . number_format($amt / 100000, 2) . ' L';
        return '₹' . number_format($amt, 0);
    };
@endphp

<div class="space-y-4 relative">
    <!-- Loading Indicator -->
    <div wire:loading.flex wire:target="dateRange,customFrom,customTo,filterProduct,filterCampaignId,resetFilters"
        class="fixed bottom-4 right-4 z-40 items-center gap-2 px-3 py-1.5 rounded-full bg-ink text-white text-xs font-semibold shadow-lg">
        <svg class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
        </svg>
        <span>Updating dashboard...</span>
    </div>

    <!-- B. Top KPI Cards (6 Cards) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        @php
            $salesDelta = $lp360['sales_delta_pct'] ?? null;
            $topCards = [
                [
                    'label' => 'Total Revenue',
                    'value' => $formatInrShort((float) ($kpis['total_sales'] ?? 0)),
                    'sub' => $salesDelta !== null ? (($salesDelta >= 0 ? '↑ +' : '↓ ') . abs($salesDelta) . '% ' . ($kpis['period_label'] ?? '')) : 'Confirmed business',
                    'subClass' => $salesDelta !== null ? ($salesDelta >= 0 ? 'text-emerald-600 font-semibold' : 'text-red-600 font-semibold') : 'text-muted',
                    'iconBg' => 'bg-blue-50 text-blue-600',
                    'icon' => 'layers',
                    'route' => route('reports.index'),
                ],
                [
                    'label' => 'New Sales',
                    'value' => $formatInrShort((float) ($kpis['new_sales'] ?? 0)),
                    'sub' => 'New client business',
                    'subClass' => 'text-muted',
                    'iconBg' => 'bg-emerald-50 text-emerald-600',
                    'icon' => 'check',
                    'route' => route('admin.organizations'),
                ],
                [
                    'label' => 'Renewals',
                    'value' => $formatInrShort((float) ($kpis['renewal_sales'] ?? 0)),
                    'sub' => 'Repeat client orders',
                    'subClass' => 'text-muted',
                    'iconBg' => 'bg-sky-50 text-sky-600',
                    'icon' => 'refresh',
                    'route' => route('admin.credits'),
                ],
                [
                    'label' => 'Upcoming Payments',
                    'value' => $formatInrShort((float) ($kpis['upcoming_payments'] ?? 0)),
                    'sub' => ($lp360['upcoming_clients_count'] ?? 0) . ' Clients',
                    'subClass' => 'text-muted',
                    'iconBg' => 'bg-amber-50 text-amber-600',
                    'icon' => 'calendar',
                    'route' => route('admin.organizations'),
                ],
                [
                    'label' => 'Lead Issues',
                    'value' => ($lp360['lead_issues_pct'] ?? 0) . '%',
                    'sub' => '(' . number_format($lp360['lead_issues_count'] ?? 0) . ' Leads)',
                    'subClass' => 'text-muted',
                    'iconBg' => 'bg-red-50 text-red-600',
                    'icon' => 'alert',
                    'route' => route('admin.lead-quality-feedback'),
                ],
                [
                    'label' => 'Overall Lead Quality',
                    'value' => ($lp360['overall_quality_pct'] ?? 0) . '%',
                    'sub' => 'Positive / Qualified',
                    'subClass' => 'text-emerald-600 font-semibold',
                    'iconBg' => 'bg-rose-50 text-rose-600',
                    'icon' => 'target',
                    'route' => route('admin.lead-quality-feedback'),
                ],
            ];
        @endphp
        @foreach($topCards as $card)
            <a href="{{ $card['route'] }}" class="bg-surface border border-border rounded-xl p-3 flex items-center gap-2.5 hover:border-primary/40 transition shadow-2xs">
                <div class="w-9 h-9 rounded-full {{ $card['iconBg'] }} flex items-center justify-center shrink-0">
                    @if($card['icon'] === 'layers')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                    @elseif($card['icon'] === 'check')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    @elseif($card['icon'] === 'refresh')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    @elseif($card['icon'] === 'calendar')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    @elseif($card['icon'] === 'alert')
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    @else
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                    @endif
                </div>
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted block truncate">{{ $card['label'] }}</span>
                    <span class="text-base sm:text-lg font-bold text-ink tabular-nums block leading-tight">{{ $card['value'] }}</span>
                    <span class="text-[10px] block truncate {{ $card['subClass'] }}">{{ $card['sub'] }}</span>
                </div>
            </a>
        @endforeach
    </div>

    <!-- C. Sales & Revenue Analytics (3 Panels) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- 1. Sales & Renewal Trend -->
        <div class="bg-surface border border-border rounded-xl p-4 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-bold text-ink">Sales &amp; Renewal Trend</h3>
                <span class="text-[10px] text-muted">New Sales &middot; Renewals &middot; Total</span>
            </div>
            <div class="h-44 relative"><x-ui.dashboard-chart id="ceoSalesRenewalTrendChart" :config="$trendChart" label="Sales and renewal trend" :has-data="array_sum($trend['total_revenue'] ?? []) > 0" /></div>
        </div>

        <!-- 2. Revenue Breakdown -->
        <div class="bg-surface border border-border rounded-xl p-4 flex flex-col justify-between">
            <h3 class="text-sm font-bold text-ink mb-2">Revenue Breakdown</h3>
            <div class="grid grid-cols-12 gap-3 items-center my-auto">
                <div class="col-span-5 h-40 relative flex items-center justify-center">
                    <x-ui.dashboard-chart id="ceoRevenueBreakdownChart" :config="$breakdownChart" label="Revenue breakdown" :has-data="array_sum($breakdownValues) > 0" />
                    @if(array_sum($breakdownValues) > 0)
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center">
                        <span class="text-xs font-bold text-ink">{{ $formatInrShort(array_sum($breakdownValues)) }}</span>
                        <span class="text-[9px] text-muted">Total Revenue</span>
                    </div>
                    @endif
                </div>
                <div class="col-span-7 space-y-2 text-xs">
                    @foreach($revBreakdown as $rb)
                        <div class="flex items-start gap-2">
                            <span class="w-2.5 h-2.5 rounded-full mt-1 shrink-0" style="background-color: {{ $rb['color'] }}"></span>
                            <div class="min-w-0 leading-tight">
                                <span class="font-semibold text-ink block">{{ $rb['label'] }} – {{ $rb['pct'] }}%</span>
                                <span class="text-[11px] text-muted tabular-nums">{{ $formatInrShort((float) $rb['amount']) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- 3. Lead Funnel & Conversion -->
        <div class="bg-surface border border-border rounded-xl p-4 flex flex-col justify-between">
            <h3 class="text-sm font-bold text-ink mb-2">Lead Funnel &amp; Conversion</h3>
            <div class="grid grid-cols-12 gap-3 items-center my-auto">
                <div class="col-span-7 h-52 relative"><x-ui.dashboard-chart id="ceoLeadFunnelChart" :config="$funnelChart" label="Lead funnel by stage" :has-data="array_sum(array_column($funnel['stages'], 'count')) > 0" /></div>
                <div class="col-span-5 space-y-2 border-l border-border/70 pl-2.5">
                    <span class="text-[10px] font-bold uppercase text-muted block">Key Conversions</span>
                    @foreach($funnel['conversions'] as $conv)
                        <div class="flex items-center justify-between gap-1 text-[11px]">
                            <span class="text-muted truncate">{{ $conv['label'] }}</span>
                            <span class="font-bold text-ink tabular-nums shrink-0">{{ $conv['pct'] }}%</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <!-- D. Business Performance (3 Panels) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- 1. Lead Quality Analysis -->
        <div class="bg-surface border border-border rounded-xl p-4 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-bold text-ink">Lead Quality Analysis</h3>
                <span class="text-[11px] text-muted">({{ number_format($totalLeads) }} Leads)</span>
            </div>
            <div class="grid grid-cols-12 gap-3 items-center my-auto">
                <div class="col-span-5 h-36 relative flex items-center justify-center">
                    <x-ui.dashboard-chart id="ceoLeadQualityDonutChart" :config="$qualityChart" label="Lead quality distribution" :has-data="array_sum($qualityValues) > 0" />
                    @if(array_sum($qualityValues) > 0)
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center">
                        <span class="text-sm font-bold text-ink tabular-nums">{{ number_format($totalLeads) }}</span>
                        <span class="text-[9px] text-muted">Total Leads</span>
                    </div>
                    @endif
                </div>
                <div class="col-span-7 space-y-1.5 text-[11px]">
                    @php
                        $qRows = [
                            ['label' => 'Positive / Interested', 'count' => (int) ($qDist['positive'] ?? 0), 'dot' => 'bg-emerald-500'],
                            ['label' => 'Not Interested', 'count' => (int) ($qDist['negative'] ?? 0), 'dot' => 'bg-amber-500'],
                            ['label' => 'Ringing / No Response', 'count' => (int) ($qDist['no_response'] ?? 0), 'dot' => 'bg-blue-500'],
                            ['label' => 'Invalid / Quality Issue', 'count' => (int) ($qDist['quality_issues'] ?? 0), 'dot' => 'bg-red-500'],
                            ['label' => 'Feedback Pending', 'count' => (int) ($qDist['not_received'] ?? 0), 'dot' => 'bg-slate-400'],
                        ];
                    @endphp
                    @foreach($qRows as $qr)
                        <div class="flex items-center justify-between gap-1.5">
                            <span class="flex items-center gap-1.5 text-ink truncate">
                                <span class="w-2 h-2 rounded-full {{ $qr['dot'] }} shrink-0"></span>
                                <span class="truncate">{{ $qr['label'] }}</span>
                            </span>
                            <span class="font-bold text-ink tabular-nums shrink-0">{{ $qPct($qr['count']) }}% <span class="font-normal text-muted">({{ number_format($qr['count']) }})</span></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- 2. Top Buyers / Clients -->
        <div class="bg-surface border border-border rounded-xl p-4">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-bold text-ink">Top Buyers / Clients</h3>
                <a href="{{ route('admin.organizations') }}" class="text-[11px] font-semibold text-primary hover:underline">View all &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-muted border-b border-border">
                        <tr>
                            <th class="py-1.5 pr-2">#</th>
                            <th class="py-1.5 pr-2">Client / Builder</th>
                            <th class="py-1.5 pr-2 text-right">Revenue</th>
                            <th class="py-1.5 text-right">Type</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        @forelse($topBuyers as $i => $buyer)
                            <tr class="hover:bg-canvas/60">
                                <td class="py-2 pr-2 font-bold text-muted">{{ $i + 1 }}</td>
                                <td class="py-2 pr-2 font-semibold text-ink truncate max-w-[140px]">
                                    <a href="{{ route('admin.organizations.show', $buyer['organization_id']) }}" class="hover:text-primary hover:underline">{{ $buyer['client_name'] }}</a>
                                </td>
                                <td class="py-2 pr-2 text-right font-bold tabular-nums text-ink">{{ $formatInrShort((float) $buyer['lifetime_business']) }}</td>
                                <td class="py-2 text-right">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold {{ ($buyer['is_repeat'] ?? false) ? 'bg-blue-50 text-blue-700' : 'bg-emerald-50 text-emerald-700' }}">
                                        {{ ($buyer['is_repeat'] ?? false) ? 'Renewal' : 'New Sales' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-muted">No client revenue recorded in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Top Properties / Projects -->
        <div class="bg-surface border border-border rounded-xl p-4">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h3 class="text-sm font-bold text-ink">Top Properties / Projects</h3>
                <span class="text-[10px] text-muted">By Lead Demand</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="text-[10px] uppercase text-muted border-b border-border">
                        <tr>
                            <th class="py-1.5 pr-2">#</th>
                            <th class="py-1.5 pr-2">Project / Property</th>
                            <th class="py-1.5 pr-2 text-right">Leads</th>
                            <th class="py-1.5 pr-2 text-right">Share</th>
                            <th class="py-1.5 text-right">Conv.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border/60">
                        @forelse($topProps as $i => $prop)
                            <tr class="hover:bg-canvas/60">
                                <td class="py-2 pr-2 font-bold text-muted">{{ $i + 1 }}</td>
                                <td class="py-2 pr-2 font-semibold text-ink truncate max-w-[140px]">{{ $prop['project_name'] }}</td>
                                <td class="py-2 pr-2 text-right font-bold tabular-nums text-ink">{{ number_format($prop['leads']) }}</td>
                                <td class="py-2 pr-2 text-right tabular-nums text-muted">{{ $prop['share_pct'] }}%</td>
                                <td class="py-2 text-right tabular-nums font-semibold text-emerald-700">{{ $prop['conversion_pct'] }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-muted">No project lead demand in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- E. Business Overview (4 Panels) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <!-- 1. Top Locations -->
        <div class="bg-surface border border-border rounded-xl p-4 space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink">Top Locations</h3>
                <span class="text-[10px] text-muted">Contribution</span>
            </div>
            <div class="h-44 relative"><x-ui.dashboard-chart id="ceoLocationChart" :config="$locationChart" label="Revenue contribution by location" :has-data="array_sum(array_column($locations, 'revenue_share_pct')) > 0" /></div>
        </div>

        <!-- 2. Client Renewal Health -->
        <div class="bg-surface border border-border rounded-xl p-4 space-y-3">
            <h3 class="text-sm font-bold text-ink">Client Renewal Health</h3>
            <div class="grid grid-cols-12 gap-3 items-center">
                <div class="col-span-5 h-28 relative flex items-center justify-center">
                    <x-ui.dashboard-chart id="ceoRenewalHealthChart" :config="$renewalChart" label="Client renewal health" :has-data="(int) $renHealth['eligible'] > 0" />
                    @if((int) $renHealth['eligible'] > 0)
                    <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none text-center">
                        <span class="text-base font-bold text-ink tabular-nums">{{ $renHealth['rate_pct'] }}%</span>
                        <span class="text-[9px] text-muted">Renewal Rate</span>
                    </div>
                    @endif
                </div>
                <div class="col-span-7 space-y-2 text-xs">
                    <div class="flex justify-between"><span class="text-muted">Total Eligible</span><strong class="text-ink tabular-nums">{{ number_format($renHealth['eligible']) }}</strong></div>
                    <div class="flex justify-between"><span class="text-muted">Renewed</span><strong class="text-emerald-700 tabular-nums">{{ number_format($renHealth['renewed']) }}</strong></div>
                    <div class="flex justify-between"><span class="text-muted">Pending / At Risk</span><strong class="text-red-600 tabular-nums">{{ number_format($renHealth['pending_at_risk']) }}</strong></div>
                </div>
            </div>
        </div>

        <!-- 3. Payments Overview -->
        <div class="bg-surface border border-border rounded-xl p-4 space-y-2.5">
            <h3 class="text-sm font-bold text-ink">Payments Overview</h3>
            <div class="divide-y divide-border/60 text-xs">
                <div class="py-1.5 flex justify-between"><span class="text-muted">Payments Received</span><strong class="text-ink tabular-nums">{{ $formatInrShort((float) ($kpis['total_collections'] ?? 0)) }}</strong></div>
                <div class="py-1.5 flex justify-between"><span class="text-muted">Upcoming Payments</span><strong class="text-ink tabular-nums">{{ $formatInrShort((float) ($kpis['upcoming_payments'] ?? 0)) }}</strong></div>
                <div class="py-1.5 flex justify-between"><span class="text-muted">Overdue Payments</span><strong class="text-red-600 tabular-nums">{{ $formatInrShort((float) ($kpis['overdue_payments'] ?? 0)) }}</strong></div>
            </div>
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 flex items-center justify-between text-xs">
                <span class="font-semibold text-emerald-900">Payment Compliance</span>
                <strong class="text-emerald-700 tabular-nums">{{ $lp360['payment_compliance_pct'] ?? 100 }}%</strong>
            </div>
        </div>

        <!-- 4. Action Center -->
        <div class="bg-surface border border-border rounded-xl p-4 space-y-2.5">
            <h3 class="text-sm font-bold text-ink">Action Center</h3>
            @php
                $actionItems = [
                    ['label' => ($lp360['lead_issues_count'] ?? 0) . ' Lead quality issues (' . ($lp360['lead_issues_pct'] ?? 0) . '%)', 'dot' => 'bg-red-500', 'route' => route('admin.lead-quality-feedback')],
                    ['label' => $formatInrShort((float) ($kpis['upcoming_payments'] ?? 0)) . ' upcoming payments (' . ($lp360['upcoming_clients_count'] ?? 0) . ' clients)', 'dot' => 'bg-amber-500', 'route' => route('admin.organizations')],
                    ['label' => ($renHealth['pending_at_risk'] ?? 0) . ' renewals pending / at risk', 'dot' => 'bg-blue-500', 'route' => route('admin.credits')],
                    ['label' => ($quality['high_complaint_clients'] ?? 0) . ' clients with high complaints', 'dot' => 'bg-purple-500', 'route' => route('admin.lead-quality-feedback')],
                    ['label' => ($lp360['low_conversion_campaigns'] ?? 0) . ' campaigns with low conversion (<1%)', 'dot' => 'bg-emerald-500', 'route' => route('reports.index')],
                ];
            @endphp
            <div class="divide-y divide-border/60 text-xs">
                @foreach($actionItems as $item)
                    <a href="{{ $item['route'] }}" class="py-1.5 flex items-center justify-between gap-2 hover:text-primary transition">
                        <span class="flex items-center gap-2 min-w-0">
                            <span class="w-2 h-2 rounded-full {{ $item['dot'] }} shrink-0"></span>
                            <span class="truncate text-ink">{{ $item['label'] }}</span>
                        </span>
                        <span class="text-muted shrink-0">&rsaquo;</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</div>
