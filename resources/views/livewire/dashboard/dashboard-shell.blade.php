<div wire:poll.30s class="space-y-4 pb-8">
    @if($role === 'admin')
        <!-- ================================================================= -->
        <!-- SUPER ADMIN DASHBOARD (LP360 CEO COMMAND CENTER)                  -->
        <!-- ================================================================= -->

        <!-- A. Dashboard Header & 3 Core Filters -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-3 border-b border-border">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-bold text-ink tracking-tight">CEO Command Center</h1>
                    <span class="sr-only">Super Admin Dashboard</span>
                </div>
                <p class="text-xs text-muted mt-0.5 truncate">
                    Business Overview &bull; Renewals &bull; Lead Quality &bull; Clients &bull;
                    Locations &bull; Properties
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="w-40">
                    <x-ui.date-range-picker wire:model.live="dateRange" wire:custom-from.live="customFrom"
                        wire:custom-to.live="customTo" class="w-full" />
                </div>
                <div class="w-40">
                    <x-ui.themed-select wire:model.live="filterProduct" :options="['' => 'All Products'] + array_combine($ceoData['filter_options']['products'] ?? [], $ceoData['filter_options']['products'] ?? [])" class="w-full" />
                </div>
                <div class="w-44">
                    <livewire:shared.searchable-select wire:model.live="filterCampaignId" model="App\Models\Campaign"
                        placeholder="All Campaigns" class="w-full" :key="'dash-filter-campaign-' . ($filterCampaignId ?? 'none')" />
                </div>
            </div>
        </div>

        @include('livewire.dashboard.partials.super-admin-ceo')

        <!-- Safe Chart.js Initialization for LP360 CEO Command Center -->
        <script>
            function renderAdminDashboardCharts() {
                const lp = @json($ceoData['lp360'] ?? []);
                const trend = lp.sales_renewal_trend || {};
                const breakdown = lp.revenue_breakdown || [];
                const quality = @json($ceoData['quality']['distribution'] ?? []);
                const renHealth = lp.renewal_health || {};

                if (document.getElementById('ceoSalesRenewalTrendChart')) {
                    window.initSafeChart('ceoSalesRenewalTrendChart', {
                        type: 'bar',
                        data: {
                            labels: trend.labels || [],
                            datasets: [
                                { type: 'bar', label: 'New Sales', data: trend.new_sales || [], backgroundColor: '#2563EB', borderRadius: 3, stack: 's' },
                                { type: 'bar', label: 'Renewals', data: trend.renewals || [], backgroundColor: '#10B981', borderRadius: 3, stack: 's' },
                                { type: 'line', label: 'Total Revenue', data: trend.total_revenue || [], borderColor: '#F59E0B', backgroundColor: '#F59E0B', borderWidth: 2, tension: 0.3, pointRadius: 3 }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: true, position: 'top', labels: { font: { family: 'Inter', size: 10 }, color: '#475569', boxWidth: 8 } } },
                            scales: {
                                x: { stacked: true, grid: { display: false }, ticks: { font: { family: 'Inter', size: 10 }, color: '#64748B' } },
                                y: { stacked: true, grid: { color: '#F1F5F9' }, ticks: { font: { family: 'Inter', size: 10 }, color: '#64748B' }, beginAtZero: true }
                            }
                        }
                    });
                }

                if (document.getElementById('ceoRevenueBreakdownChart')) {
                    const vals = breakdown.map(b => b.amount || 0);
                    const hasData = vals.some(v => v > 0);
                    window.initSafeChart('ceoRevenueBreakdownChart', {
                        type: 'doughnut',
                        data: {
                            labels: breakdown.map(b => b.label),
                            datasets: [{
                                data: hasData ? vals : [1],
                                backgroundColor: hasData ? breakdown.map(b => b.color) : ['#E2E8F0'],
                                borderWidth: 2,
                                borderColor: '#FFFFFF'
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } }
                    });
                }

                if (document.getElementById('ceoLeadQualityDonutChart')) {
                    const vals = [quality.positive || 0, quality.negative || 0, quality.no_response || 0, quality.quality_issues || 0, quality.not_received || 0];
                    const hasData = vals.some(v => v > 0);
                    window.initSafeChart('ceoLeadQualityDonutChart', {
                        type: 'doughnut',
                        data: {
                            labels: ['Positive', 'Not Interested', 'No Response', 'Invalid', 'Pending'],
                            datasets: [{
                                data: hasData ? vals : [1],
                                backgroundColor: hasData ? ['#10B981', '#F59E0B', '#3B82F6', '#EF4444', '#CBD5E1'] : ['#E2E8F0'],
                                borderWidth: 2,
                                borderColor: '#FFFFFF'
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, cutout: '68%', plugins: { legend: { display: false } } }
                    });
                }

                if (document.getElementById('ceoRenewalHealthChart')) {
                    const rate = Math.min(100, Math.max(0, renHealth.rate_pct || 0));
                    window.initSafeChart('ceoRenewalHealthChart', {
                        type: 'doughnut',
                        data: {
                            labels: ['Renewed', 'Pending'],
                            datasets: [{
                                data: [rate, 100 - rate],
                                backgroundColor: ['#10B981', '#E2E8F0'],
                                borderWidth: 0
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, cutout: '74%', plugins: { legend: { display: false }, tooltip: { enabled: false } } }
                    });
                }
            }

            document.addEventListener('livewire:navigated', renderAdminDashboardCharts);
            document.addEventListener('DOMContentLoaded', renderAdminDashboardCharts);
            document.addEventListener('livewire:initialized', renderAdminDashboardCharts);
            document.addEventListener('livewire:updated', renderAdminDashboardCharts);
        </script>

    @elseif($role === 'builder')
        <!-- ================================================================= -->
        <!-- BUILDER / DEVELOPER DASHBOARD (LP360 CRM PHASE 1)                 -->
        <!-- ================================================================= -->
        <div class="space-y-4">
            <!-- 1. Top Header & Project / Date Range Filters -->
            <div
                class="rounded-card border border-border bg-surface p-4 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div
                        class="w-10 h-10 rounded-xl bg-canvas text-ink border border-border flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-xl sm:text-2xl font-bold text-ink tracking-tight">Builder Dashboard</h1>
                            <span
                                class="inline-flex items-center space-x-1.5 px-2 py-0.5 bg-surface border border-border rounded-full text-[11px] font-semibold text-ink">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                <span>{{ $builderData['organization']?->name ?? 'Live' }}</span>
                            </span>
                        </div>
                        <p class="text-xs text-muted mt-0.5 truncate">
                            Complete Sales &amp; Lead Performance &bull; Direct Team &bull; Channel Partners &bull; Projects
                        </p>
                    </div>
                </div>

                <!-- Project & Date Range Filters -->
                <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 flex-wrap shrink-0 w-full lg:w-auto">
                    <div class="min-w-0 sm:min-w-[175px]">
                        <x-ui.themed-select wire:model.live="filterProjectId" searchable placeholder="All Projects"
                            class="w-full"
                            trigger-class="h-9 text-xs font-semibold rounded-lg border border-border bg-surface text-ink">
                            <option value="">All Projects</option>
                            @foreach($builderProjects as $projId => $projName)
                                <option value="{{ $projId }}">{{ $projName }}</option>
                            @endforeach
                        </x-ui.themed-select>
                    </div>

                    <div class="min-w-0 sm:min-w-[175px]">
                        <x-ui.date-range-picker wire:model.live="dateRange" wire:custom-from.live="customFrom"
                            wire:custom-to.live="customTo" align="right" class="w-full" />
                    </div>

                    @if($filterProjectId || !in_array($dateRange, ['30_days', 'month']))
                        <button type="button" wire:click="resetFilters"
                            class="h-9 px-3 text-xs font-semibold text-muted hover:text-ink bg-surface border border-border rounded-lg shadow-2xs cursor-pointer transition">
                            Reset
                        </button>
                    @endif
                </div>
            </div>

            <!-- 2. 6 KPI Cards -->
            @php
                $kpis = $builderData['kpis'] ?? [];
                $totalLeadsDelta = $kpis['total_leads']['delta'] ?? ['delta' => '0%', 'isPositive' => null];
                $bookingValDelta = $kpis['booking_value']['delta'] ?? ['delta' => '0%', 'isPositive' => null];
                $convDelta = $kpis['conversion_rate']['delta'] ?? ['delta' => '0%', 'isPositive' => null];
            @endphp
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-2.5 sm:gap-3">
                <a href="{{ route('leads.index') }}?statusFilter=all" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Total Leads</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ number_format($kpis['total_leads']['value'] ?? 0) }}
                        </div>
                        <div
                            class="text-[10px] sm:text-[11px] font-bold mt-0.5 {{ ($totalLeadsDelta['isPositive'] ?? true) ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ ($totalLeadsDelta['isPositive'] ?? true) ? '↑' : '↓' }}
                            {{ $totalLeadsDelta['delta'] ?? '0%' }}
                        </div>
                    </div>
                </a>

                <a href="{{ route('leads.index') }}?statusFilter=qualified" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Qualified Leads</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ number_format($kpis['qualified_leads']['value'] ?? 0) }}
                        </div>
                        <div class="text-[10px] sm:text-[11px] font-medium text-muted mt-0.5">
                            ({{ number_format($kpis['qualified_leads']['pct'] ?? 0, 1) }}%)</div>
                    </div>
                </a>

                <a href="{{ route('leads.index') }}?statusFilter=site_visit" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Site Visits</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ number_format($kpis['site_visits']['value'] ?? 0) }}
                        </div>
                        <div class="text-[10px] sm:text-[11px] font-medium text-muted mt-0.5">
                            ({{ number_format($kpis['site_visits']['pct'] ?? 0, 1) }}%)</div>
                    </div>
                </a>

                <a href="{{ route('leads.index') }}?statusFilter=booking" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Total Bookings</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ number_format($kpis['bookings']['value'] ?? 0) }}
                        </div>
                        <div class="text-[10px] sm:text-[11px] font-medium text-muted mt-0.5">
                            ({{ number_format($kpis['bookings']['pct'] ?? 0, 2) }}%)</div>
                    </div>
                </a>

                <a href="{{ route('leads.index') }}?statusFilter=booking" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform font-bold text-sm sm:text-base">
                        ₹
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Booking Value</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ $kpis['booking_value']['formatted'] ?? '₹0' }}
                        </div>
                        <div
                            class="text-[10px] sm:text-[11px] font-bold mt-0.5 {{ ($bookingValDelta['isPositive'] ?? true) ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ ($bookingValDelta['isPositive'] ?? true) ? '↑' : '↓' }}
                            {{ $bookingValDelta['delta'] ?? '0%' }}
                        </div>
                    </div>
                </a>

                <a href="{{ route('reports.index') }}" wire:navigate
                    class="bg-surface hover:bg-canvas/60 rounded-card border border-border p-2.5 sm:p-3.5 shadow-2xs transition flex items-center gap-2 sm:gap-3 group min-w-0">
                    <div
                        class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-semibold text-muted truncate">Conversion Rate</div>
                        <div class="text-lg sm:text-xl font-extrabold font-mono text-ink leading-tight mt-0.5">
                            {{ $kpis['conversion_rate']['formatted'] ?? '0%' }}
                        </div>
                        <div
                            class="text-[10px] sm:text-[11px] font-bold mt-0.5 {{ ($convDelta['isPositive'] ?? true) ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ ($convDelta['isPositive'] ?? true) ? '↑' : '↓' }} {{ $convDelta['delta'] ?? '0%' }}
                        </div>
                    </div>
                </a>
            </div>

            <!-- 3. Row 2: Sales Split (Direct vs CP Comparison) & Lead Journey Funnel -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Sales Split – Direct Sales vs Channel Partners -->
                @php
                    $split = $builderData['sales_split'] ?? ['total_bookings' => 0, 'direct' => [], 'channel_partner' => []];
                    $dStats = $split['direct'] ?? [];
                    $cpStats = $split['channel_partner'] ?? [];
                @endphp
                <div
                    class="bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                            </svg>
                        </div>
                        <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Sales Split &ndash; Direct vs
                            Channel Partner</h3>
                    </div>

                    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 py-1">
                        <div class="relative w-32 h-32 shrink-0">
                            <canvas id="builderSalesSplitChart"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                                <span
                                    class="text-lg font-extrabold font-mono text-ink leading-none">{{ number_format($split['total_bookings'] ?? 0) }}</span>
                                <span class="text-[10px] font-semibold text-muted mt-0.5">Bookings</span>
                            </div>
                        </div>

                        <div class="flex-1 space-y-2 w-full text-xs">
                            <div class="p-2 rounded-xl bg-canvas/70 border border-border/70">
                                <div class="flex items-center justify-between">
                                    <span class="flex items-center gap-1.5 font-bold text-ink"><span
                                            class="w-2.5 h-2.5 rounded-sm bg-blue-600"></span>Direct Team</span>
                                    <span class="font-mono font-bold text-ink">{{ number_format($dStats['count'] ?? 0) }}
                                        ({{ $dStats['pct'] ?? 0 }}%)</span>
                                </div>
                                <div class="text-[10px] text-muted mt-1 flex flex-wrap gap-x-2">
                                    <span>Leads: <strong>{{ number_format($dStats['leads'] ?? 0) }}</strong></span>
                                    <span>Util: <strong>{{ $dStats['utilization_pct'] ?? 0 }}%</strong></span>
                                    <span>Visits: <strong>{{ number_format($dStats['site_visits'] ?? 0) }}</strong></span>
                                    <span>Val: <strong>{{ $dStats['booking_value_formatted'] ?? '₹0' }}</strong></span>
                                </div>
                            </div>

                            <div class="p-2 rounded-xl bg-canvas/70 border border-border/70">
                                <div class="flex items-center justify-between">
                                    <span class="flex items-center gap-1.5 font-bold text-ink"><span
                                            class="w-2.5 h-2.5 rounded-sm bg-emerald-500"></span>Channel Partners</span>
                                    <span class="font-mono font-bold text-ink">{{ number_format($cpStats['count'] ?? 0) }}
                                        ({{ $cpStats['pct'] ?? 0 }}%)</span>
                                </div>
                                <div class="text-[10px] text-muted mt-1 flex flex-wrap gap-x-2">
                                    <span>Leads: <strong>{{ number_format($cpStats['leads'] ?? 0) }}</strong></span>
                                    <span>Util: <strong>{{ $cpStats['utilization_pct'] ?? 0 }}%</strong></span>
                                    <span>Visits: <strong>{{ number_format($cpStats['site_visits'] ?? 0) }}</strong></span>
                                    <span>Val: <strong>{{ $cpStats['booking_value_formatted'] ?? '₹0' }}</strong></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lead Journey Funnel -->
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <div
                            class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                            </svg>
                        </div>
                        <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Lead Journey Funnel</h3>
                    </div>

                    <div class="space-y-2 flex-1 flex flex-col justify-center">
                        @php $funnelWidths = [100, 86, 72, 58, 44, 34]; @endphp
                        @foreach(($builderData['funnel'] ?? []) as $idx => $stage)
                            <a href="{{ $stage['url'] }}" wire:navigate
                                class="flex items-center justify-between gap-2 group hover:opacity-95 transition">
                                <div class="flex-1 flex justify-center">
                                    <div class="h-6 rounded-md flex items-center justify-center text-[11px] font-bold text-white shadow-2xs"
                                        style="width: {{ $funnelWidths[$idx] ?? 40 }}%; background-color: {{ $stage['color'] }};">
                                        <span class="truncate px-2">{{ $stage['label'] }}</span>
                                    </div>
                                </div>
                                <div class="w-24 text-right shrink-0 text-xs font-mono">
                                    <span class="font-bold text-ink">{{ number_format($stage['count']) }}</span>
                                    @if($idx > 0)<span class="text-[10px] text-muted">({{ $stage['pct'] }}%)</span>@endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- 4. Row 3: Direct Sales Team, Channel Partner Performance & Project-wise Performance -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Team Performance – Direct Sales Team -->
                @php
                    $dt = $builderData['direct_team'] ?? ['summary' => ['tls' => 0, 'executives' => 0, 'leads' => 0, 'bookings' => 0, 'conv_rate' => 0], 'rows' => []];
                @endphp
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div
                                class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider truncate">Team Performance
                                &ndash; Direct Sales Team</h3>
                        </div>
                        <a href="{{ route('builder.team') }}" wire:navigate
                            class="text-[11px] font-semibold text-primary hover:underline shrink-0">View All &rarr;</a>
                    </div>

                    <div
                        class="grid grid-cols-2 sm:grid-cols-5 gap-1.5 p-2 rounded-xl bg-canvas border border-border/70 text-center">
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($dt['summary']['tls'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted">TLs</div>
                        </div>
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($dt['summary']['executives'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted">Executives</div>
                        </div>
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($dt['summary']['leads'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted">Leads</div>
                        </div>
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($dt['summary']['bookings'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted">Bookings</div>
                        </div>
                        <div class="bg-emerald-50 rounded-lg py-0.5">
                            <div class="text-xs font-extrabold font-mono text-emerald-700">
                                {{ number_format($dt['summary']['conv_rate'] ?? 0, 2) }}%
                            </div>
                            <div class="text-[10px] text-emerald-700">Conversion</div>
                        </div>
                    </div>

                    <div class="flex-1 min-h-0">
                        @php
                            $directTeamColumns = [
                                [
                                    'key' => 'name',
                                    'label' => 'TL Name',
                                    'sortable' => false,
                                    'render' => fn($row) => '<button type="button" wire:click="openBuilderTlDrilldown(' . (int) $row['id'] . ')" class="flex items-center gap-2 font-semibold text-ink hover:text-primary cursor-pointer text-left"><span class="w-6 h-6 rounded-full ' . e($row['avatar_class']) . ' flex items-center justify-center text-[10px] font-bold shrink-0">' . e($row['initials']) . '</span><span class="truncate max-w-[95px]">' . e($row['name']) . '</span></button>'
                                ],
                                ['key' => 'team_size', 'label' => 'Team', 'sortable' => false, 'class' => 'font-mono text-muted'],
                                ['key' => 'leads', 'label' => 'Leads', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'site_visits', 'label' => 'Visits', 'sortable' => false, 'class' => 'font-mono text-ink'],
                                ['key' => 'bookings', 'label' => 'Bookings', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'conv_rate', 'label' => 'Conv. %', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono font-bold text-emerald-700">' . number_format($row['conv_rate'], 2) . '%</span>'],
                            ];
                        @endphp
                        <x-ui.advanced-table :columns="$directTeamColumns" :rows="collect($dt['rows'] ?? [])"
                            :showSearch="false" :showFilterDropdown="false" :showConfigurations="false"
                            :showCheckboxes="false" :showSkeleton="false" tableName="builder-direct-team"
                            emptyTitle="No Team Members" emptyMessage="No direct sales team members found." />
                    </div>
                </div>

                <!-- Channel Partner Performance -->
                @php
                    $cp = $builderData['channel_partners'] ?? ['summary' => ['active_partners' => 0, 'leads_assigned' => 0, 'bookings' => 0, 'conv_rate' => 0], 'rows' => []];
                @endphp
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div
                                class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider truncate">Channel Partner
                                Performance</h3>
                        </div>
                        <a href="{{ route('leads.index') }}" wire:navigate
                            class="text-[11px] font-semibold text-primary hover:underline shrink-0">View All &rarr;</a>
                    </div>

                    <div
                        class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 p-2 rounded-xl bg-canvas border border-border/70 text-center">
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($cp['summary']['active_partners'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted truncate">Active Partners</div>
                        </div>
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($cp['summary']['leads_assigned'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted truncate">Leads Assigned</div>
                        </div>
                        <div>
                            <div class="text-xs font-extrabold font-mono text-ink">
                                {{ number_format($cp['summary']['bookings'] ?? 0) }}
                            </div>
                            <div class="text-[10px] text-muted truncate">Bookings</div>
                        </div>
                        <div class="bg-emerald-50 rounded-lg py-0.5">
                            <div class="text-xs font-extrabold font-mono text-emerald-700">
                                {{ number_format($cp['summary']['conv_rate'] ?? 0, 2) }}%
                            </div>
                            <div class="text-[10px] text-emerald-700 truncate">Conversion</div>
                        </div>
                    </div>

                    <div class="flex-1 min-h-0">
                        @php
                            $cpColumns = [
                                [
                                    'key' => 'name',
                                    'label' => 'Partner / Firm',
                                    'sortable' => false,
                                    'render' => fn($row) => '<button type="button" wire:click="openBuilderPartnerDrilldown(' . (int) $row['id'] . ')" class="flex items-center gap-2 font-semibold text-ink hover:text-primary cursor-pointer text-left"><span class="w-6 h-6 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5" /></svg></span><span class="truncate max-w-[115px]">' . e($row['name']) . '</span></button>'
                                ],
                                ['key' => 'leads', 'label' => 'Leads', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'site_visits', 'label' => 'Visits', 'sortable' => false, 'class' => 'font-mono text-ink'],
                                ['key' => 'bookings', 'label' => 'Bookings', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'conv_rate', 'label' => 'Conv. %', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono font-bold text-emerald-700">' . number_format($row['conv_rate'], 2) . '%</span>'],
                            ];
                        @endphp
                        <x-ui.advanced-table :columns="$cpColumns" :rows="collect($cp['rows'] ?? [])" :showSearch="false"
                            :showFilterDropdown="false" :showConfigurations="false" :showCheckboxes="false"
                            :showSkeleton="false" tableName="builder-channel-partners" emptyTitle="No Channel Partners"
                            emptyMessage="No active channel partners found." />
                    </div>
                </div>

                <!-- Project-wise Performance -->
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <div
                                class="w-7 h-7 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider truncate">Project-wise
                                Performance</h3>
                        </div>
                        <a href="{{ route('leads.index') }}" wire:navigate
                            class="text-[11px] font-semibold text-primary hover:underline shrink-0">View All &rarr;</a>
                    </div>

                    <div class="flex-1 min-h-0">
                        @php
                            $projColumns = [
                                [
                                    'key' => 'name',
                                    'label' => 'Project',
                                    'sortable' => false,
                                    'render' => fn($row) => '<button type="button" wire:click="$set(\'filterProjectId\', ' . (int) $row['id'] . ')" class="flex items-center gap-2 font-semibold text-ink hover:text-primary cursor-pointer text-left"><span class="w-6 h-6 rounded-lg bg-amber-50 text-amber-700 flex items-center justify-center shrink-0"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg></span><span class="truncate max-w-[95px]">' . e($row['name']) . '</span></button>'
                                ],
                                ['key' => 'leads', 'label' => 'Leads', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'bookings', 'label' => 'Bookings', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'units', 'label' => 'Units', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono text-[10px] text-muted" title="Available / Booked / Sold">' . (int) $row['inventory']['available'] . '/' . (int) $row['inventory']['booked'] . '/' . (int) $row['inventory']['sold'] . '</span>'],
                                ['key' => 'value_formatted', 'label' => 'Value', 'sortable' => false, 'class' => 'font-mono font-semibold text-ink'],
                                ['key' => 'conv_rate', 'label' => 'Conv. %', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono font-bold text-emerald-700">' . number_format($row['conv_rate'], 2) . '%</span>'],
                            ];
                        @endphp
                        <x-ui.advanced-table :columns="$projColumns" :rows="collect($builderData['project_performance'] ?? [])" :showSearch="false" :showFilterDropdown="false" :showConfigurations="false"
                            :showCheckboxes="false" :showSkeleton="false" tableName="builder-project-performance"
                            emptyTitle="No Projects" emptyMessage="No project records found." />
                    </div>
                </div>
            </div>

            <!-- 5. Row 4: Lead Panther Lead Distribution & Lead Quality / Feedback Control -->
            @php
                $dist = $builderData['lead_distribution'] ?? ['purchased_leads' => 0, 'total_delivered' => 0, 'remaining_leads' => 0, 'allocated_direct' => 0, 'allocated_cp' => 0, 'unallocated_pool' => 0, 'by_campaign' => []];
                $qual = $builderData['quality_overview'] ?? ['direct' => [], 'channel_partner' => []];
            @endphp
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Lead Panther Lead Distribution -->
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Lead Panther Lead Distribution
                            </h3>
                        </div>
                        <a href="{{ route('leads.index') }}" wire:navigate
                            class="text-[11px] font-semibold text-primary hover:underline">Manage Leads &rarr;</a>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-center">
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-ink">
                                {{ number_format($dist['purchased_leads']) }}
                            </div>
                            <div class="text-[10px] text-muted">Purchased</div>
                        </div>
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-blue-600">
                                {{ number_format($dist['total_delivered']) }}
                            </div>
                            <div class="text-[10px] text-muted">Delivered</div>
                        </div>
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-emerald-600">
                                {{ number_format($dist['remaining_leads']) }}
                            </div>
                            <div class="text-[10px] text-muted">Remaining</div>
                        </div>
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-indigo-600">
                                {{ number_format($dist['allocated_direct']) }}
                            </div>
                            <div class="text-[10px] text-muted">Direct Sales</div>
                        </div>
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-purple-600">
                                {{ number_format($dist['allocated_cp']) }}
                            </div>
                            <div class="text-[10px] text-muted">Channel Partners</div>
                        </div>
                        <div class="p-2 rounded-xl bg-canvas border border-border">
                            <div class="text-sm font-extrabold font-mono text-amber-600">
                                {{ number_format($dist['unallocated_pool']) }}
                            </div>
                            <div class="text-[10px] text-muted">Unallocated</div>
                        </div>
                    </div>

                    @if(!empty($dist['by_campaign']))
                        <div class="pt-2 border-t border-border/70">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-muted mb-1.5">Campaign-wise
                                Distribution</div>
                            <div class="space-y-1">
                                @foreach($dist['by_campaign'] as $camp)
                                    <div class="flex items-center justify-between text-xs py-1 px-2 rounded-lg bg-canvas/60">
                                        <span class="font-semibold text-ink truncate">{{ $camp['name'] }} <span
                                                class="text-[10px] text-muted font-normal">({{ $camp['project_name'] }})</span></span>
                                        <span class="font-mono font-bold text-ink shrink-0">{{ number_format($camp['delivered']) }}
                                            leads</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Lead Quality & Feedback Control -->
                <div class="bg-surface rounded-card border border-border p-4 shadow-2xs space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Lead Quality &amp; Feedback
                                Control</h3>
                        </div>
                        <a href="{{ route('replacements.client') }}" wire:navigate
                            class="text-[11px] font-semibold text-primary hover:underline">Quality &amp; Replacements
                            &rarr;</a>
                    </div>

                    <div>
                        @php
                            $qualityRows = collect([
                                array_merge(['channel' => 'Direct Sales Team'], $qual['direct'] ?? []),
                                array_merge(['channel' => 'Channel Partners'], $qual['channel_partner'] ?? []),
                            ]);
                            $qualityColumns = [
                                ['key' => 'channel', 'label' => 'Channel', 'sortable' => false, 'class' => 'font-semibold text-ink'],
                                ['key' => 'positive', 'label' => 'Positive', 'sortable' => false, 'class' => 'font-mono text-emerald-700 font-semibold'],
                                ['key' => 'negative', 'label' => 'Negative', 'sortable' => false, 'class' => 'font-mono text-rose-600 font-semibold'],
                                ['key' => 'call_response', 'label' => 'RNR/NR', 'sortable' => false, 'class' => 'font-mono text-amber-600 font-semibold'],
                                ['key' => 'invalid', 'label' => 'Issues', 'sortable' => false, 'class' => 'font-mono text-red-700 font-semibold'],
                                ['key' => 'not_received', 'label' => 'Pending FB', 'sortable' => false, 'class' => 'font-mono text-muted'],
                                ['key' => 'feedback_rate_pct', 'label' => 'FB Rate', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono font-bold text-ink">' . number_format($row['feedback_rate_pct'] ?? 0, 1) . '%</span>'],
                            ];
                        @endphp
                        <x-ui.advanced-table :columns="$qualityColumns" :rows="$qualityRows" :showSearch="false"
                            :showFilterDropdown="false" :showConfigurations="false" :showCheckboxes="false"
                            :showSkeleton="false" tableName="builder-lead-quality" />
                    </div>
                </div>
            </div>

            <!-- 6. Row 5: Lead Trend & Bookings, Actionable Alerts, Upcoming & Due -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <!-- Lead Trend & Bookings -->
                <div
                    class="lg:col-span-5 bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3 min-h-[19rem]">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <div
                                class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Lead Trend &amp; Bookings</h3>
                        </div>
                    </div>
                    <div class="relative flex-1 min-h-[210px] w-full"><canvas id="builderTrendBookingsChart"></canvas></div>
                </div>

                <!-- Actionable Alerts -->
                @php $alerts = $builderData['actionable_alerts'] ?? []; @endphp
                <div class="lg:col-span-4 bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                        </div>
                        <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Actionable Alerts</h3>
                    </div>

                    <div class="space-y-2 flex-1 flex flex-col justify-center">
                        <a href="{{ route('leads.index') }}?statusFilter=qualified" wire:navigate
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-canvas hover:bg-surface border border-border text-xs transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center font-bold text-[11px] shrink-0">!</span>
                                <span
                                    class="font-semibold text-ink truncate"><strong>{{ number_format($alerts['qualified_no_followup'] ?? 0) }}</strong>
                                    Qualified Leads &ndash; No Follow-up &gt; 3 Days</span>
                            </div>
                            <span class="text-muted font-bold shrink-0">&rsaquo;</span>
                        </a>

                        <a href="{{ route('leads.index') }}?statusFilter=site_visit" wire:navigate
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-canvas hover:bg-surface border border-border text-xs transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg></span>
                                <span
                                    class="font-semibold text-ink truncate"><strong>{{ number_format($alerts['site_visit_pending'] ?? 0) }}</strong>
                                    Site Visit Scheduled &ndash; Pending Confirmation</span>
                            </div>
                            <span class="text-muted font-bold shrink-0">&rsaquo;</span>
                        </a>

                        <a href="{{ route('leads.index') }}?statusFilter=negotiation" wire:navigate
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-canvas hover:bg-surface border border-border text-xs transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full bg-orange-100 text-orange-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg></span>
                                <span
                                    class="font-semibold text-ink truncate"><strong>{{ number_format($alerts['negotiation_stuck'] ?? 0) }}</strong>
                                    Negotiations &ndash; Stuck &gt; 7 Days</span>
                            </div>
                            <span class="text-muted font-bold shrink-0">&rsaquo;</span>
                        </a>

                        <a href="{{ route('leads.index') }}" wire:navigate
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-canvas hover:bg-surface border border-border text-xs transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full bg-sky-100 text-sky-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg></span>
                                <span
                                    class="font-semibold text-ink truncate"><strong>{{ number_format($alerts['low_conv_partners'] ?? 0) }}</strong>
                                    Channel Partners &ndash; Low Conversion (&lt;1%)</span>
                            </div>
                            <span class="text-muted font-bold shrink-0">&rsaquo;</span>
                        </a>

                        <a href="{{ route('builder.team') }}" wire:navigate
                            class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-canvas hover:bg-surface border border-border text-xs transition">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span
                                    class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197" />
                                    </svg></span>
                                <span
                                    class="font-semibold text-ink truncate"><strong>{{ number_format($alerts['tls_below_target'] ?? 0) }}</strong>
                                    TLs &ndash; Below Team Target (This Month)</span>
                            </div>
                            <span class="text-muted font-bold shrink-0">&rsaquo;</span>
                        </a>
                    </div>
                </div>

                <!-- Upcoming & Due -->
                @php $upcoming = $builderData['upcoming_due'] ?? []; @endphp
                <div class="lg:col-span-3 bg-surface rounded-card border border-border p-4 shadow-2xs flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <h3 class="text-xs font-bold text-ink uppercase tracking-wider">Upcoming &amp; Due</h3>
                    </div>

                    <div class="divide-y divide-border/70 flex-1 flex flex-col justify-center">
                        <a href="{{ route('leads.index') }}?statusFilter=site_visit" wire:navigate
                            class="py-2.5 flex items-center justify-between gap-2 hover:bg-canvas/50 rounded-lg px-1 transition text-xs">
                            <div class="flex items-center gap-2 min-w-0"><span
                                    class="w-6 h-6 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    </svg></span><span class="font-medium text-ink truncate">Upcoming Site Visits</span>
                            </div>
                            <span
                                class="font-mono font-bold text-ink shrink-0">{{ number_format($upcoming['upcoming_site_visits'] ?? 0) }}</span>
                        </a>

                        <a href="{{ route('followups.index') }}" wire:navigate
                            class="py-2.5 flex items-center justify-between gap-2 hover:bg-canvas/50 rounded-lg px-1 transition text-xs">
                            <div class="flex items-center gap-2 min-w-0"><span
                                    class="w-6 h-6 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg></span><span class="font-medium text-ink truncate">Follow-ups Due Today</span>
                            </div>
                            <span
                                class="font-mono font-bold text-ink shrink-0">{{ number_format($upcoming['followups_due_today'] ?? 0) }}</span>
                        </a>

                        <a href="{{ route('followups.index') }}" wire:navigate
                            class="py-2.5 flex items-center justify-between gap-2 hover:bg-canvas/50 rounded-lg px-1 transition text-xs">
                            <div class="flex items-center gap-2 min-w-0"><span
                                    class="w-6 h-6 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg></span><span class="font-medium text-ink truncate">Overdue Follow-ups</span></div>
                            <span
                                class="font-mono font-bold text-ink shrink-0">{{ number_format($upcoming['overdue_followups'] ?? 0) }}</span>
                        </a>

                        <button type="button" wire:click="openBuilderRechargeModal"
                            class="w-full py-2.5 flex items-center justify-between gap-2 hover:bg-canvas/50 rounded-lg px-1 transition text-xs text-left cursor-pointer">
                            <div class="flex items-center gap-2 min-w-0"><span
                                    class="w-6 h-6 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg></span><span class="font-medium text-ink truncate">Pending Credit Requests</span>
                            </div>
                            <span
                                class="font-mono font-bold text-ink shrink-0">{{ number_format($upcoming['pending_credit_requests'] ?? 0) }}</span>
                        </button>

                        <a href="{{ route('replacements.client') }}" wire:navigate
                            class="py-2.5 flex items-center justify-between gap-2 hover:bg-canvas/50 rounded-lg px-1 transition text-xs">
                            <div class="flex items-center gap-2 min-w-0"><span
                                    class="w-6 h-6 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0"><svg
                                        class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                    </svg></span><span class="font-medium text-ink truncate">Campaigns with Quality
                                    Issues</span></div>
                            <span
                                class="font-mono font-bold text-ink shrink-0">{{ number_format($upcoming['campaigns_quality_issues'] ?? 0) }}</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- 7. Compact Lead Credit Standing (Shown only if enabled by Super Admin) -->
            @if($builderData['organization']?->show_builder_credit_balance ?? true)
                <div
                    class="bg-surface rounded-card border border-border p-3.5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-4 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-ink uppercase tracking-wider text-[11px]">Available Lead Credits</span>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                        </div>
                        <div class="text-muted">Available Credits: <strong
                                class="font-mono text-emerald-600">{{ number_format($builderData['credits']['available_credits'] ?? 0) }}</strong>
                        </div>
                        <div class="text-muted">Total Credits: <strong
                                class="font-mono text-ink">{{ number_format($builderData['credits']['total_credits'] ?? 0) }}</strong>
                        </div>
                        <div class="text-muted">Consumed: <strong
                                class="font-mono text-ink">{{ number_format($builderData['credits']['credits_consumed'] ?? 0) }}</strong>
                        </div>
                    </div>
                    <x-ui.button wire:click="openBuilderRechargeModal" variant="primary" size="sm"
                        class="flex items-center gap-1.5 text-xs font-bold shadow-2xs cursor-pointer shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                        </svg>
                        <span>Request Lead Credits</span>
                    </x-ui.button>
                </div>
            @endif

            <!-- TL Drill-down Modal -->
            <x-modal name="builder-tl-drilldown" :show="!empty($builderData['direct_team']['drilldown'])" maxWidth="4xl">
                @if(!empty($builderData['direct_team']['drilldown']))
                    @php
                        $tlDrill = $builderData['direct_team']['drilldown'];
                        $tlExecColumns = [
                            [
                                'key' => 'name',
                                'label' => 'Executive',
                                'sortable' => false,
                                'render' => fn($row) => '<a href="' . route('leads.index') . '?executive=' . (int) $row['id'] . '" wire:navigate class="font-semibold text-ink hover:text-primary">' . e($row['name']) . '</a>'
                            ],
                            ['key' => 'leads', 'label' => 'Assigned', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'contacted', 'label' => 'Contacted', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'qualified', 'label' => 'Qualified', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'calls', 'label' => 'Calls', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'pending_followups', 'label' => 'Pending FU', 'sortable' => false, 'class' => 'font-mono text-amber-600'],
                            ['key' => 'site_visits', 'label' => 'Visits', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'bookings', 'label' => 'Bookings', 'sortable' => false, 'class' => 'font-mono font-bold'],
                            ['key' => 'booking_value_formatted', 'label' => 'Value', 'sortable' => false, 'class' => 'font-mono'],
                            ['key' => 'conv_rate', 'label' => 'Conv %', 'sortable' => false, 'render' => fn($row) => '<span class="font-mono font-bold text-emerald-700">' . number_format($row['conv_rate'], 2) . '%</span>'],
                        ];
                    @endphp
                    <div class="p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-border pb-3">
                            <div>
                                <h3 class="text-base font-bold text-ink">{{ $tlDrill['title'] }} &ndash; Sales Executives</h3>
                                <p class="text-xs text-muted">Individual executive performance breakdown</p>
                            </div>
                            <button type="button" wire:click="closeBuilderTlDrilldown"
                                class="text-muted hover:text-ink cursor-pointer">&times;</button>
                        </div>
                        <x-ui.advanced-table :columns="$tlExecColumns" :rows="collect($tlDrill['executives'] ?? [])"
                            :showSearch="false" :showFilterDropdown="false" :showConfigurations="false" :showCheckboxes="false"
                            :showSkeleton="false" tableName="builder-tl-executives" />
                    </div>
                @endif
            </x-modal>

            <!-- Channel Partner Drill-down Modal -->
            <x-modal name="builder-partner-drilldown" :show="!empty($builderData['channel_partners']['drilldown'])"
                maxWidth="lg">
                @if(!empty($builderData['channel_partners']['drilldown']))
                    @php $cpDrill = $builderData['channel_partners']['drilldown']; @endphp
                    <div class="p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-border pb-3">
                            <div>
                                <h3 class="text-base font-bold text-ink">{{ $cpDrill['name'] }}</h3>
                                <p class="text-xs text-muted">Channel Partner Performance Summary</p>
                            </div>
                            <button type="button" wire:click="closeBuilderPartnerDrilldown"
                                class="text-muted hover:text-ink cursor-pointer">&times;</button>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center text-xs">
                            <div class="p-3 rounded-xl bg-canvas border border-border">
                                <div class="text-base font-bold font-mono text-ink">{{ number_format($cpDrill['leads']) }}</div>
                                <div class="text-[10px] text-muted">Leads</div>
                            </div>
                            <div class="p-3 rounded-xl bg-canvas border border-border">
                                <div class="text-base font-bold font-mono text-ink">{{ number_format($cpDrill['site_visits']) }}
                                </div>
                                <div class="text-[10px] text-muted">Site Visits</div>
                            </div>
                            <div class="p-3 rounded-xl bg-canvas border border-border">
                                <div class="text-base font-bold font-mono text-ink">{{ number_format($cpDrill['bookings']) }}
                                </div>
                                <div class="text-[10px] text-muted">Bookings</div>
                            </div>
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                                <div class="text-base font-bold font-mono text-emerald-700">
                                    {{ number_format($cpDrill['conv_rate'], 2) }}%
                                </div>
                                <div class="text-[10px] text-emerald-700">Conversion</div>
                            </div>
                        </div>
                    </div>
                @endif
            </x-modal>

            <!-- BUILDER REQUEST LEAD CREDITS MODAL -->
            @if($builderData['organization']?->show_builder_credit_balance ?? true)
                <x-modal name="builder-request-credits-modal" wire:model="showBuilderRechargeModal"
                    :show="$showBuilderRechargeModal" maxWidth="md">
                    <div class="p-6 space-y-4">
                        <div class="flex items-center justify-between border-b border-border pb-3">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-ink">Request Lead Credits</h3>
                                    <p class="text-[11px] text-muted">Submit a lead credit request to Super Admin for approval.
                                    </p>
                                </div>
                            </div>
                            <button type="button" wire:click="closeBuilderRechargeModal"
                                class="text-muted hover:text-ink cursor-pointer">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                        <div class="grid grid-cols-2 gap-3 p-3 bg-canvas rounded-lg border border-border">
                            <div><span class="text-[10px] uppercase font-bold text-muted block mb-0.5">Available
                                    Credits</span><span
                                    class="font-mono font-bold text-emerald-600 text-sm">{{ number_format($builderData['credits']['available_credits'] ?? 0, 0) }}</span>
                            </div>
                            <div><span class="text-[10px] uppercase font-bold text-muted block mb-0.5">Total Credits</span><span
                                    class="font-mono font-bold text-ink text-sm">{{ number_format($builderData['credits']['total_credits'] ?? 0, 0) }}</span>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Required Credit Quantity <span
                                        class="text-rose-500">*</span></label>
                                <input type="number" min="1" step="1" wire:model="builderRechargeAmount" placeholder="e.g. 500"
                                    class="w-full text-xs rounded-lg border border-border p-2.5 bg-canvas text-ink focus:ring-2 focus:ring-primary/20 focus:border-primary font-mono" />
                                @error('builderRechargeAmount') <span
                                class="text-rose-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Notes / Justification
                                    (Optional)</label>
                                <textarea wire:model="builderRechargeNote" rows="2"
                                    placeholder="Add any allocation details or purchase reference..."
                                    class="w-full text-xs rounded-lg border border-border p-2 bg-canvas text-ink focus:ring-2 focus:ring-primary/20 focus:border-primary"></textarea>
                                @error('builderRechargeNote') <span
                                class="text-rose-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <div class="flex items-center justify-between pt-3 border-t border-border">
                            <button type="button" wire:click="closeBuilderRechargeModal"
                                class="px-3 py-1.5 text-xs text-muted hover:text-ink font-semibold cursor-pointer">Cancel</button>
                            <button type="button" wire:click="submitBuilderRechargeRequest"
                                wire:confirm="Are you sure you want to request {{ number_format($builderRechargeAmount ?: 0) }} lead credits?"
                                class="px-4 py-1.5 text-xs font-bold text-white bg-primary hover:bg-primary-dark rounded-lg shadow-2xs cursor-pointer flex items-center gap-1.5">
                                <span>Confirm &amp; Submit Request</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </x-modal>
            @endif
        </div>

        <!-- 8. Chart.js Initialization for Builder Dashboard -->
        <script>
            function renderBuilderCharts() {
                const split = @json($builderData['sales_split'] ?? ['direct' => ['count' => 0], 'channel_partner' => ['count' => 0]]);
                const splitCanvas = document.getElementById('builderSalesSplitChart');
                if (splitCanvas) {
                    const directCnt = split.direct ? (split.direct.count || 0) : 0;
                    const partnerCnt = split.channel_partner ? (split.channel_partner.count || 0) : 0;
                    const hasData = (directCnt + partnerCnt) > 0;
                    window.initSafeChart('builderSalesSplitChart', {
                        type: 'doughnut',
                        data: {
                            labels: hasData ? ['Direct Team', 'Channel Partners'] : ['No Bookings'],
                            datasets: [{ data: hasData ? [directCnt, partnerCnt] : [1], backgroundColor: hasData ? ['#2563EB', '#10B981'] : ['#E2E8F0'], borderWidth: 0, hoverOffset: 4 }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false }, tooltip: { enabled: hasData } } }
                    });
                }

                const bTrend = @json($builderData['trend_chart'] ?? []);
                const trendCanvas = document.getElementById('builderTrendBookingsChart');
                if (trendCanvas && bTrend && bTrend.labels && bTrend.labels.length > 0) {
                    window.initSafeChart('builderTrendBookingsChart', {
                        data: {
                            labels: bTrend.labels,
                            datasets: [
                                { type: 'bar', label: 'Leads', data: bTrend.leads || [], backgroundColor: 'rgba(147, 197, 253, 0.85)', borderRadius: 4, barPercentage: 0.55, order: 3 },
                                { type: 'line', label: 'Site Visits', data: bTrend.site_visits || [], borderColor: '#8B5CF6', backgroundColor: '#FFFFFF', borderWidth: 2, tension: 0.25, pointRadius: 3.5, pointBorderWidth: 2, pointBorderColor: '#8B5CF6', pointBackgroundColor: '#FFFFFF', order: 2 },
                                { type: 'line', label: 'Bookings', data: bTrend.bookings || [], borderColor: '#10B981', backgroundColor: '#FFFFFF', borderWidth: 2, tension: 0.25, pointRadius: 3.5, pointBorderWidth: 2, pointBorderColor: '#10B981', pointBackgroundColor: '#FFFFFF', order: 1 }
                            ]
                        },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            plugins: { legend: { display: true, position: 'top', labels: { font: { family: 'Inter', size: 11 }, color: '#475569', usePointStyle: true, boxWidth: 8 } } },
                            scales: {
                                x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 10 }, color: '#64748B' } },
                                y: { grid: { color: '#F1F5F9' }, ticks: { font: { family: 'Inter', size: 10 }, color: '#64748B', precision: 0 }, beginAtZero: true }
                            }
                        }
                    });
                }
            }

            document.addEventListener('livewire:navigated', renderBuilderCharts);
            document.addEventListener('DOMContentLoaded', renderBuilderCharts);
            document.addEventListener('livewire:initialized', renderBuilderCharts);
            document.addEventListener('livewire:updated', renderBuilderCharts);
        </script>
    @elseif($role === 'sales')
        <!-- ================================================================= -->
        <!-- SALES EXECUTIVE WORKSPACE                                        -->
        <!-- Focused on My Assigned Leads & Today's Follow-up Actions         -->
        <!-- ================================================================= -->
        <div class="space-y-4">
            <!-- 1. Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-2 border-b border-border">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-bold text-ink tracking-tight">
                            {{ \App\Support\TeamAccess::isLeader(auth()->user()) ? 'Team Leader Dashboard' : 'Sales Executive Dashboard' }}
                        </h1>
                        <span
                            class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                            {{ auth()->user()->name }}
                        </span>
                    </div>
                    <p class="text-xs text-muted mt-0.5">
                        {{ \App\Support\TeamAccess::isLeader(auth()->user()) ? 'Team leads, executive assignments and team follow-up queue' : 'My assigned leads, scheduled calls and daily follow-up queue' }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span
                        class="inline-flex items-center space-x-1.5 px-2.5 py-1 bg-surface border border-border rounded-full text-[11px] font-semibold text-ink shadow-2xs">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span>Live Queue</span>
                    </span>
                </div>
            </div>

            <!-- 2. Quick Actions -->
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1 text-xs">
                <span class="text-[10px] font-bold text-muted uppercase tracking-wider shrink-0 mr-1">Quick Actions:</span>
                <a href="{{ route('leads.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-bold bg-ink text-white hover:bg-neutral-800 transition shadow-2xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span>My Leads</span>
                </a>
                <a href="{{ route('followups.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold bg-surface border border-border text-ink hover:bg-canvas transition shadow-2xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>My Follow-ups</span>
                </a>
                <a href="{{ route('reports.index') }}" wire:navigate
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg font-semibold bg-surface border border-border text-ink hover:bg-canvas transition shadow-2xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    <span>My Reports</span>
                </a>
            </div>

            <!-- 3. KPI Cards (Exactly 6 compact cards) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                <!-- 1. My Total Leads -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-muted uppercase tracking-wider block">My Total Leads</span>
                    <span
                        class="text-xl font-bold text-ink block">{{ number_format($salesData['kpis']['total'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">All assigned</span>
                </div>

                <!-- 2. New Leads -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-blue-700 uppercase tracking-wider block">New Leads</span>
                    <span
                        class="text-xl font-bold text-blue-600 block">{{ number_format($salesData['kpis']['new'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">Awaiting first call</span>
                </div>

                <!-- 3. In Progress -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-amber-700 uppercase tracking-wider block">In Progress</span>
                    <span
                        class="text-xl font-bold text-amber-600 block">{{ number_format($salesData['kpis']['in_progress'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">Active pipeline</span>
                </div>

                <!-- 4. Follow-ups Due -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-rose-700 uppercase tracking-wider block">Follow-ups Due</span>
                    <span
                        class="text-xl font-bold text-rose-600 block">{{ number_format($salesData['kpis']['followups_due'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">Due today / overdue</span>
                </div>

                <!-- 5. Closed Won -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider block">Closed Won</span>
                    <span
                        class="text-xl font-bold text-emerald-600 block">{{ number_format($salesData['kpis']['closed_won'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">Bookings closed</span>
                </div>

                <!-- 6. Lost Leads -->
                <div class="p-3 rounded-xl bg-surface border border-border shadow-2xs space-y-1">
                    <span class="text-[10px] font-bold text-neutral-600 uppercase tracking-wider block">Lost Leads</span>
                    <span
                        class="text-xl font-bold text-neutral-700 block">{{ number_format($salesData['kpis']['lost'] ?? 0) }}</span>
                    <span class="text-[10px] text-muted">Lost / Unreachable</span>
                </div>
            </div>

            <!-- 4. Main Two Sections: Today's Follow-ups & Recently Assigned Leads -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Section A: Today's Follow-ups -->
                <div class="p-4 rounded-xl bg-surface border border-border shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-ink uppercase tracking-wider">Today's Follow-ups</span>
                            <span
                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                {{ count($salesData['today_followups'] ?? []) }} Scheduled
                            </span>
                        </div>
                        <a href="{{ route('followups.index') }}" wire:navigate
                            class="text-xs font-semibold text-primary hover:underline">View All &rarr;</a>
                    </div>

                    <div class="space-y-2 max-h-80 overflow-y-auto">
                        @forelse($salesData['today_followups'] ?? [] as $fu)
                            <div
                                class="p-3 rounded-lg bg-canvas border border-border flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('leads.index') }}?search={{ $fu->lead?->lead_code ?: $fu->lead_id }}"
                                            wire:navigate
                                            class="font-bold text-ink hover:text-primary hover:underline truncate">
                                            {{ $fu->lead?->name ?? 'Lead #' . $fu->lead_id }}
                                        </a>
                                        @if($fu->lead?->mobile)
                                            <span class="font-mono text-[10px] text-muted">{{ $fu->lead->mobile }}</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-muted truncate mt-0.5">
                                        {{ $fu->lead?->project?->name ? $fu->lead->project->name . ' • ' : '' }}{{ $fu->note ?: 'Scheduled customer follow-up call' }}
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span
                                        class="font-mono text-[10px] font-bold text-amber-700 bg-amber-50 px-2 py-1 rounded border border-amber-200">
                                        {{ $fu->due_at ? \Carbon\Carbon::parse($fu->due_at)->format('H:i') : 'Today' }}
                                    </span>
                                    <a href="{{ route('leads.index') }}?search={{ $fu->lead?->lead_code ?: $fu->lead_id }}"
                                        wire:navigate
                                        class="px-2 py-1 rounded bg-surface border border-border text-primary hover:bg-canvas font-semibold text-[11px] transition">
                                        Open &rarr;
                                    </a>
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-xs text-muted">
                                <svg class="w-8 h-8 mx-auto text-muted/40 mb-2" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>No follow-ups due today. Great job!</span>
                            </div>
                        @endforelse
                    </div>
                </div>

                <!-- Section B: Recently Assigned Leads -->
                <div class="p-4 rounded-xl bg-surface border border-border shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold text-ink uppercase tracking-wider">Recently Assigned Leads</span>
                            <span
                                class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                Fresh Inbound
                            </span>
                        </div>
                        <a href="{{ route('leads.index') }}" wire:navigate
                            class="text-xs font-semibold text-primary hover:underline">View My Leads &rarr;</a>
                    </div>

                    <div class="space-y-2 max-h-80 overflow-y-auto">
                        @forelse($salesData['recent_leads'] ?? [] as $lead)
                            <div
                                class="p-3 rounded-lg bg-canvas border border-border flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('leads.index') }}?search={{ $lead->lead_code }}" wire:navigate
                                            class="font-bold text-ink hover:text-primary hover:underline truncate">
                                            {{ $lead->name }}
                                        </a>
                                        <span class="font-mono text-[10px] text-muted">{{ $lead->lead_code }}</span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px] text-muted mt-0.5">
                                        <span class="font-medium text-ink">{{ $lead->project?->name ?: 'Direct' }}</span>
                                        <span>&bull;</span>
                                        <span>{{ $lead->mobile }}</span>
                                        <span>&bull;</span>
                                        <span class="font-mono">{{ $lead->created_at?->diffForHumans() }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <x-ui.badge status="{{ $lead->current_stage }}">
                                        {{ ucfirst(str_replace('_', ' ', $lead->current_stage)) }}
                                    </x-ui.badge>
                                    <a href="{{ route('leads.index') }}?search={{ $lead->lead_code }}" wire:navigate
                                        class="px-2 py-1 rounded bg-surface border border-border text-primary hover:bg-canvas font-semibold text-[11px] transition">
                                        Action &rarr;
                                    </a>
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-xs text-muted">
                                <svg class="w-8 h-8 mx-auto text-muted/40 mb-2" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                                <span>No leads assigned yet.</span>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @else
        <!-- ================================================================= -->
        <!-- TAILORED DASHBOARD VIEW FOR NON-ADMIN ROLES                       -->
        <!-- (Broker, Channel Partner, Client, etc.)                           -->
        <!-- ================================================================= -->
        <!-- Role-Tailored Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-2 border-b border-border">
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="text-2xl sm:text-3xl font-bold text-ink tracking-tight">{{ $headerInfo['title'] }}</h1>
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $headerInfo['badgeClass'] }}">
                        {{ $headerInfo['roleBadge'] }}
                    </span>
                </div>
                <p class="text-xs text-muted mt-1">{{ $headerInfo['subtitle'] }}</p>
            </div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <span
                    class="inline-flex items-center space-x-1.5 px-3 py-1.5 bg-surface border border-border rounded-full text-xs font-semibold text-ink shadow-2xs">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>Live 30s Polling</span>
                </span>
            </div>
        </div>

        <!-- Quick Action Shortcuts Bar -->
        @if(!empty($quickActions))
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1">
                <span class="text-xs font-bold text-muted uppercase tracking-wider shrink-0 mr-1">Quick Actions:</span>
                @foreach($quickActions as $act)
                    <a href="{{ $act['url'] }}" wire:navigate
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition shrink-0 cursor-pointer {{ ($act['primary'] ?? false) ? 'bg-ink text-white hover:bg-neutral-800 shadow-2xs' : 'bg-surface border border-border text-ink hover:bg-canvas' }}">
                        @if(($act['icon'] ?? '') === 'upload')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                            </svg>
                        @elseif(($act['icon'] ?? '') === 'leads')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                        @elseif(($act['icon'] ?? '') === 'wallet')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                            </svg>
                        @elseif(($act['icon'] ?? '') === 'team' || ($act['icon'] ?? '') === 'users')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                        @elseif(($act['icon'] ?? '') === 'building')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                        @elseif(($act['icon'] ?? '') === 'reports')
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                            </svg>
                        @else
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                            </svg>
                        @endif
                        <span>{{ $act['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        <!-- Stat Cards Grid (Row of 4) -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            @foreach ($stats as $stat)
                <livewire:dashboard.stat-card :title="$stat['title']" :label="$stat['label']" :value="$stat['value']"
                    :delta="$stat['delta']" :isPositive="$stat['isPositive']" :icon="$stat['icon']" :key="$stat['title'] . '-' . $stat['value']" />
            @endforeach
        </div>

        <!-- Main Section: Chart + Upcoming Panel -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Revenue & Lead Volume Line Chart (2 Cols) -->
            <div class="lg:col-span-2">
                <x-ui.card title="Lead Volume & Velocity Trends (6 Months)">
                    <div class="relative h-72 w-full">
                        <canvas id="dashboardRevenueChart"></canvas>
                    </div>
                </x-ui.card>
            </div>

            <!-- Upcoming Panel -->
            <div>
                <x-ui.card title="Upcoming Schedule & Follow-ups">
                    <div class="divide-y divide-border">
                        @forelse ($upcomingEvents as $event)
                            <div class="py-3 first:pt-0 last:pb-0 flex items-start justify-between">
                                <div class="space-y-1">
                                    <div class="text-xs font-semibold text-ink">{{ $event['title'] }}</div>
                                    <div class="text-[11px] text-muted">{{ $event['project'] }} &bull; <span
                                            class="font-medium text-ink">{{ $event['due_time'] }}</span></div>
                                </div>
                                <x-ui.badge :status="$event['status']" />
                            </div>
                        @empty
                            <div class="py-6 text-center text-xs text-muted">
                                No immediate follow-ups scheduled.
                            </div>
                        @endforelse
                    </div>
                </x-ui.card>
            </div>
        </div>

        <!-- Recent Activity Feed -->
        <x-ui.card title="Recent Activity Stream">
            <div class="space-y-3">
                @forelse ($auditLogs as $index => $log)
                    <div class="flex items-center space-x-3 text-xs py-1 border-b border-border last:border-0">
                        <div
                            class="h-6 w-6 rounded-full bg-canvas border border-border flex items-center justify-center font-bold text-muted flex-shrink-0 text-[10px]">
                            {{ $index + 1 }}
                        </div>
                        <div class="text-ink flex-1 leading-relaxed">
                            {!! $log !!}
                        </div>
                        <span class="text-[10px] text-muted flex-shrink-0">Recent</span>
                    </div>
                @empty
                    <div class="py-4 text-center text-xs text-muted">
                        No recent activity records found.
                    </div>
                @endforelse
            </div>
        </x-ui.card>

        <!-- Chart.js Initialization for Non-Admin -->
        <script>
            function renderDashboardRevenueChart() {
                const chartData = @json($chartData);
                window.initSafeChart('dashboardRevenueChart', {
                    type: 'line',
                    data: {
                        labels: chartData.labels || [],
                        datasets: [
                            {
                                label: 'Lead Ingestion',
                                data: chartData.leads || [],
                                borderColor: '#0A0A0A',
                                backgroundColor: 'rgba(10, 10, 10, 0.05)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.3,
                                pointRadius: 3,
                                pointBackgroundColor: '#0A0A0A',
                            },
                            @if(\App\Support\FinancialVisibility::allowed())
                                        {
                                    label: 'Closed Revenue (₹ Lacs)',
                                    data: chartData.revenue || [],
                                    borderColor: '#6B7280',
                                    borderWidth: 2,
                                    borderDash: [4, 4],
                                    fill: false,
                                    tension: 0.3,
                                    pointRadius: 3,
                                    pointBackgroundColor: '#6B7280',
                                }
                            @endif
                            ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: true,
                                position: 'top',
                                labels: { font: { family: 'Inter', size: 11 }, color: '#6B7280', boxWidth: 12 }
                            }
                        },
                        scales: {
                            x: { grid: { color: '#F5F5F5' }, ticks: { font: { family: 'Inter', size: 11 }, color: '#6B7280' } },
                            y: { grid: { color: '#E5E7EB' }, ticks: { font: { family: 'Inter', size: 11 }, color: '#6B7280' } }
                        }
                    }
                });
            }

            document.addEventListener('livewire:navigated', renderDashboardRevenueChart);
            document.addEventListener('DOMContentLoaded', renderDashboardRevenueChart);
            document.addEventListener('livewire:initialized', renderDashboardRevenueChart);
        </script>
    @endif
</div>