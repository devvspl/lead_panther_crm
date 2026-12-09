<?php

namespace App\Services;

use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadDeliveryItem;
use App\Models\LeadDeliveryPlan;
use App\Models\LeadQualityFeedback;
use App\Models\LeadReplacement;
use App\Models\MetaAdRecord;
use App\Models\Organization;
use App\Models\PortalAccount;
use App\Models\Project;
use App\Models\RechargeRequest;
use App\Models\User;
use App\Models\ZohoCustomerSync;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SuperAdminCeoService
{
    public const LOCATIONS = [
        'Noida',
        'Greater Noida',
        'Dholera',
        'Gurugram',
        'Yamuna Expressway',
        'Other Locations',
    ];

    public const PRODUCT_CATEGORIES = [
        'Residential Plots',
        'Residential Flats',
        'Commercial',
        'Farmhouses',
        'Builder Floors',
    ];

    public const LEAD_PRODUCTS = [
        'all' => 'All Lead Products',
        'otp_verified' => 'OTP Verified Leads',
        'caller_qualified' => 'Caller Qualified Leads',
        'shared' => 'Shared Leads',
        'exclusive' => 'Exclusive Leads',
        'lp360' => 'LP360 Campaigns',
    ];

    /**
     * Build the complete CEO Command Center payload for the Super Admin dashboard.
     */
    public function build(
        Carbon $start,
        Carbon $end,
        Carbon $prevStart,
        Carbon $prevEnd,
        string $periodLabel,
        array $filters = []
    ): array {
        $orgId = ! empty($filters['organization_id']) ? (int) $filters['organization_id'] : null;
        $projectId = ! empty($filters['project_id']) ? (int) $filters['project_id'] : null;
        $campaignId = ! empty($filters['campaign_id']) ? (int) $filters['campaign_id'] : null;
        $location = trim((string) ($filters['location'] ?? ''));
        $product = trim((string) ($filters['product'] ?? ''));
        $salesType = trim((string) ($filters['sales_type'] ?? 'all'));
        $buyerSegment = trim((string) ($filters['buyer_segment'] ?? 'top'));
        $leadProduct = trim((string) ($filters['lead_product'] ?? 'all'));
        $renewalFilter = trim((string) ($filters['renewal_filter'] ?? 'all'));
        $buyerSort = trim((string) ($filters['buyer_sort'] ?? 'revenue'));
        $buyerDir = strtolower(trim((string) ($filters['buyer_dir'] ?? 'desc'))) === 'asc' ? 'asc' : 'desc';
        $buyerPage = max(1, (int) ($filters['buyer_page'] ?? 1));

        $orgIds = $this->resolveFilteredOrganizationIds($orgId, $projectId, $location, $product);
        $clientUserIds = $orgIds !== null
            ? User::whereIn('organization_id', $orgIds)->pluck('id')->all()
            : null;

        // 1. Organizations & Credit Wallets baseline
        $orgsQuery = Organization::query()->with(['projects']);
        if ($orgIds !== null) {
            $orgsQuery->whereIn('id', $orgIds);
        }
        $organizations = $orgsQuery->orderBy('name')->get();
        $orgMap = $organizations->keyBy('id');

        $walletsByUser = CreditWallet::query()
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
            ->get()
            ->keyBy('client_id');

        $usersToOrg = User::query()
            ->whereNotNull('organization_id')
            ->when($orgIds !== null, fn ($q) => $q->whereIn('organization_id', $orgIds))
            ->pluck('organization_id', 'id');

        $orgWalletBalance = [];
        foreach ($walletsByUser as $userId => $wallet) {
            $uOrgId = $usersToOrg[$userId] ?? null;
            if ($uOrgId) {
                $orgWalletBalance[$uOrgId] = ($orgWalletBalance[$uOrgId] ?? 0) + max(0, (int) $wallet->balance);
            }
        }

        // 2. Invoices & Actual Collections (strictly separated)
        $invoiceBase = Invoice::query()
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds));

        $currInvoicedSales = (float) (clone $invoiceBase)
            ->whereNotIn('status', ['cancelled', 'void'])
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');

        $prevInvoicedSales = (float) (clone $invoiceBase)
            ->whereNotIn('status', ['cancelled', 'void'])
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->sum('amount');

        // Approved recharge requests (packages / credit orders)
        $approvedRecharges = RechargeRequest::query()
            ->with('package')
            ->where('status', 'approved')
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
            ->get();

        // Determine each org's first order timestamp for New vs Renewal classification
        $firstOrderAtByOrg = [];
        foreach ($approvedRecharges as $req) {
            $uOrgId = $usersToOrg[$req->client_id] ?? null;
            $rawDt = $req->approved_at ?? $req->created_at;
            $dt = $rawDt ? Carbon::parse($rawDt) : null;
            if ($uOrgId && $dt) {
                if (! isset($firstOrderAtByOrg[$uOrgId]) || $dt->lt($firstOrderAtByOrg[$uOrgId])) {
                    $firstOrderAtByOrg[$uOrgId] = $dt;
                }
            }
        }
        $allInvoices = (clone $invoiceBase)->whereNotIn('status', ['cancelled', 'void'])->get();
        foreach ($allInvoices as $inv) {
            $uOrgId = $usersToOrg[$inv->client_id] ?? null;
            if ($uOrgId && $inv->created_at) {
                if (! isset($firstOrderAtByOrg[$uOrgId]) || $inv->created_at->lt($firstOrderAtByOrg[$uOrgId])) {
                    $firstOrderAtByOrg[$uOrgId] = $inv->created_at;
                }
            }
        }

        // Calculate recharge order values (only used for sales breakdown when invoices are not recorded for them)
        $currRechargeSales = 0.0;
        $prevRechargeSales = 0.0;
        $newSales = 0.0;
        $renewalSales = 0.0;
        $prepaidSales = 0.0;

        foreach ($approvedRecharges as $req) {
            $uOrgId = $usersToOrg[$req->client_id] ?? null;
            $org = $uOrgId ? ($orgMap[$uOrgId] ?? null) : null;
            $rawDt = $req->approved_at ?? $req->created_at;
            $dt = $rawDt ? Carbon::parse($rawDt) : null;
            $val = $this->estimateRechargeValue($req, $org);

            if ($dt && $dt->between($start, $end)) {
                $currRechargeSales += $val;
                $isFirst = $uOrgId && isset($firstOrderAtByOrg[$uOrgId]) && $dt->equalTo($firstOrderAtByOrg[$uOrgId]);
                if ($isFirst) {
                    $newSales += $val;
                } else {
                    $renewalSales += $val;
                }
                if ($req->package_id || (($req->approved_quantity ?? $req->amount) <= 250)) {
                    $prepaidSales += $val;
                }
            } elseif ($dt && $dt->between($prevStart, $prevEnd)) {
                $prevRechargeSales += $val;
            }
        }

        // Add invoice-based New vs Renewal if invoices exist
        foreach ($allInvoices as $inv) {
            if ($inv->created_at && $inv->created_at->between($start, $end)) {
                $uOrgId = $usersToOrg[$inv->client_id] ?? null;
                $isFirst = $uOrgId && isset($firstOrderAtByOrg[$uOrgId]) && $inv->created_at->equalTo($firstOrderAtByOrg[$uOrgId]);
                if ($isFirst) {
                    $newSales += (float) $inv->amount;
                } else {
                    $renewalSales += (float) $inv->amount;
                }
            }
        }

        $totalSales = $currInvoicedSales > 0 ? $currInvoicedSales : $currRechargeSales;
        $prevTotalSales = $prevInvoicedSales > 0 ? $prevInvoicedSales : $prevRechargeSales;
        if ($currInvoicedSales > 0 && $currRechargeSales > 0) {
            // Keep confirmed sales as invoiced + non-invoiced approved recharges without double counting
            $totalSales = max($currInvoicedSales, $currRechargeSales);
        }

        if ($salesType === 'new') {
            $totalSales = $newSales;
        } elseif ($salesType === 'renewal') {
            $totalSales = $renewalSales;
        } elseif ($salesType === 'prepaid') {
            $totalSales = $prepaidSales;
        }

        // Actual collections (strictly from payments_received, never invoices)
        $paymentsQuery = DB::table('payments_received')
            ->join('invoices', 'invoices.id', '=', 'payments_received.invoice_id')
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('invoices.client_id', $clientUserIds));

        $totalCollections = (float) (clone $paymentsQuery)
            ->whereBetween('payments_received.received_at', [$start, $end])
            ->sum('payments_received.amount');

        $prevCollections = (float) (clone $paymentsQuery)
            ->whereBetween('payments_received.received_at', [$prevStart, $prevEnd])
            ->sum('payments_received.amount');

        $paidByInvoice = DB::table('payments_received')
            ->selectRaw('invoice_id, SUM(amount) as paid')
            ->groupBy('invoice_id')
            ->pluck('paid', 'invoice_id');

        $upcomingPayments = 0.0;
        $overduePayments = 0.0;
        $today = Carbon::today();

        foreach ($allInvoices as $inv) {
            if (in_array(strtolower((string) $inv->status), ['paid', 'cancelled', 'void'], true)) {
                continue;
            }
            $paid = (float) ($paidByInvoice[$inv->id] ?? 0);
            $balance = max(0.0, (float) $inv->amount - $paid);
            if ($balance <= 0) {
                continue;
            }
            if ($inv->due_date && Carbon::parse($inv->due_date)->lt($today)) {
                $overduePayments += $balance;
            } else {
                $upcomingPayments += $balance;
            }
        }
        $outstandingPayments = $upcomingPayments + $overduePayments;

        // 3. Lead Orders & Delivery Control
        $purchasedByOrg = [];
        $txRows = CreditTransaction::query()
            ->whereIn('transaction_type', ['recharge', 'reconciliation'])
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
            ->get();

        foreach ($txRows as $tx) {
            $uOrgId = $usersToOrg[$tx->client_id] ?? null;
            if ($uOrgId) {
                $purchasedByOrg[$uOrgId] = ($purchasedByOrg[$uOrgId] ?? 0) + max(0, (int) $tx->credit_used);
            }
        }

        $deliveryItemsQuery = LeadDeliveryItem::query()
            ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId));

        $deliveryStats = (clone $deliveryItemsQuery)
            ->selectRaw("
                COUNT(CASE WHEN status IN ('sent', 'accepted') THEN 1 END) as delivered_all,
                COUNT(CASE WHEN status IN ('sent', 'accepted') AND COALESCE(sent_at, created_at) BETWEEN ? AND ? THEN 1 END) as delivered_period,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_items,
                COUNT(CASE WHEN status = 'revoked' THEN 1 END) as revoked_items,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_items
            ", [$start, $end])
            ->first();

        $totalLeadsSold = array_sum($purchasedByOrg);
        $totalRemainingCredits = array_sum($orgWalletBalance);
        $totalDeliveredAll = (int) ($deliveryStats->delivered_all ?? 0);
        $totalDeliveredPeriod = (int) ($deliveryStats->delivered_period ?? 0);
        $pendingDeliveryCount = max($totalRemainingCredits, (int) ($deliveryStats->pending_items ?? 0));
        $deliveryCompletionPct = $totalLeadsSold > 0
            ? min(100.0, round((($totalLeadsSold - $totalRemainingCredits) / $totalLeadsSold) * 100, 1))
            : 0.0;

        // 4. Smart Renewal Management
        $renewals = $this->buildRenewals($organizations, $purchasedByOrg, $orgWalletBalance, $usersToOrg, $allInvoices, $paidByInvoice, $renewalFilter);

        // 5. Order-wise Delivery Table
        $orderDelivery = $this->buildOrderDelivery($organizations, $orgIds, $projectId, $campaignId, $orgWalletBalance, $purchasedByOrg);

        // 6. Top 100 Buyers
        $topBuyers = $this->buildTopBuyers(
            $organizations,
            $purchasedByOrg,
            $orgWalletBalance,
            $usersToOrg,
            $allInvoices,
            $paidByInvoice,
            $approvedRecharges,
            $start,
            $end,
            $buyerSegment,
            $buyerSort,
            $buyerDir,
            $buyerPage
        );

        // 7. Location-wise & Product-wise Performance
        $locationPerformance = $this->buildLocationPerformance($start, $end, $orgIds, $projectId, $location);
        $productPerformance = $this->buildProductPerformance($start, $end, $orgIds, $projectId, $product, $leadProduct);

        // 8. Monthly Sales & Collection Trend (last 6 months)
        $salesTrend = $this->buildSalesTrend($clientUserIds, $usersToOrg, $orgMap);

        // 9. Company-wide Lead Quality & Client Issues
        $qualitySummary = $this->buildQualitySummary($start, $end, $orgIds, $projectId, $campaignId);

        // 10. CEO Profitability Overview
        $profitability = $this->buildProfitability($start, $end, $totalSales, $orgIds, $projectId, $campaignId);

        // 11. CEO Action Center Alerts
        $pendingApprovalsCount = RechargeRequest::where('status', 'pending')->count()
            + LeadReplacement::where('status', 'pending')->count();
        $actionAlerts = $this->buildActionAlerts(
            $overduePayments,
            $upcomingPayments,
            $renewals['summary'],
            $orderDelivery['summary']['delayed_campaigns'],
            $pendingApprovalsCount
        );

        // 12. Integration Health Status
        $integrations = $this->buildIntegrationStatus();

        // 13. User-wise Call Activity Report
        $callActivityReport = $this->buildCallActivityReport($start, $end, $orgIds);

        // Sales Target (configurable via GeneralSetting, fallback to 120% of prior or 0)
        $monthlyTarget = (float) (\App\Models\GeneralSetting::where('key', 'ceo_monthly_sales_target')->value('value') ?? 0);
        $targetAchievementPct = $monthlyTarget > 0 ? round(($totalSales / $monthlyTarget) * 100, 1) : null;

        // Chart presentation payload from the same recorded orders used above.
        // Invoiced months take precedence over recharge estimates, matching buildSalesTrend.
        $chartBuckets = []; $eligibleOrganizations = []; $renewedOrganizations = [];
        foreach (['invoice' => $allInvoices, 'recharge' => $approvedRecharges] as $source => $orders) {
            foreach ($orders as $order) {
                $date = $source === 'invoice' ? $order->created_at : Carbon::parse($order->approved_at ?? $order->created_at);
                $organizationId = $usersToOrg[$order->client_id] ?? null;
                $first = $organizationId ? ($firstOrderAtByOrg[$organizationId] ?? null) : null;
                if ($organizationId && $date && $date->lte($end)) {
                    $eligibleOrganizations[$organizationId] = true;
                    if ($first && $date->gt($first)) $renewedOrganizations[$organizationId] = true;
                }
                if (! $date || ! $date->between($start, $end)) continue;
                $month = $date->format('Y-m');
                $kind = $first && $date->equalTo($first) ? 'new_sales' : 'renewals';
                $amount = $source === 'invoice' ? (float) $order->amount : $this->estimateRechargeValue($order, $organizationId ? ($orgMap[$organizationId] ?? null) : null);
                $chartBuckets[$month][$source][$kind] = ($chartBuckets[$month][$source][$kind] ?? 0) + $amount;
            }
        }
        ksort($chartBuckets);
        $chartTrend = ['labels' => [], 'new_sales' => [], 'renewals' => [], 'total_revenue' => []];
        foreach ($chartBuckets as $month => $sources) {
            $values = array_sum($sources['invoice'] ?? []) > 0 ? $sources['invoice'] : ($sources['recharge'] ?? []);
            $chartTrend['labels'][] = Carbon::parse($month.'-01')->format('M Y');
            $chartTrend['new_sales'][] = round($values['new_sales'] ?? 0, 2);
            $chartTrend['renewals'][] = round($values['renewals'] ?? 0, 2);
            $chartTrend['total_revenue'][] = round(array_sum($values), 2);
        }
        $chartBreakdown = [];
        foreach (['new_sales' => ['New Sales', '#2563EB'], 'renewals' => ['Renewals', '#10B981']] as $key => [$label, $color]) {
            $amount = array_sum($chartTrend[$key]); $total = array_sum($chartTrend['total_revenue']);
            $chartBreakdown[] = ['label' => $label, 'amount' => $amount, 'pct' => $total > 0 ? round(100 * $amount / $total, 1) : 0, 'color' => $color];
        }

        return [
            'chart_data' => ['sales_renewal_trend' => $chartTrend, 'revenue_breakdown' => $chartBreakdown,
                'renewal_health' => ['eligible' => count($eligibleOrganizations), 'renewed' => count($renewedOrganizations),
                    'pending_at_risk' => count($eligibleOrganizations) - count($renewedOrganizations),
                    'rate_pct' => count($eligibleOrganizations) ? round(100 * count($renewedOrganizations) / count($eligibleOrganizations), 1) : 0]],
            'kpis' => [
                'total_sales' => $totalSales,
                'prev_total_sales' => $prevTotalSales,
                'new_sales' => $newSales,
                'renewal_sales' => $renewalSales,
                'prepaid_sales' => $prepaidSales,
                'total_collections' => $totalCollections,
                'prev_collections' => $prevCollections,
                'upcoming_payments' => $upcomingPayments,
                'overdue_payments' => $overduePayments,
                'outstanding_payments' => $outstandingPayments,
                'total_deliveries' => $totalDeliveredAll,
                'delivered_period' => $totalDeliveredPeriod,
                'pending_deliveries' => (int) ($deliveryStats->pending_items ?? 0),
                'pending_lead_delivery' => $pendingDeliveryCount,
                'period_label' => $periodLabel,
            ],
            'sales_revenue' => [
                'target' => $monthlyTarget,
                'target_achievement_pct' => $targetAchievementPct,
                'trend' => $salesTrend,
            ],
            'renewals' => $renewals,
            'delivery' => [
                'summary' => [
                    'total_sold' => $totalLeadsSold,
                    'total_delivered' => $totalDeliveredAll,
                    'delivered_period' => $totalDeliveredPeriod,
                    'pending_delivery' => $pendingDeliveryCount,
                    'delayed_campaigns' => $orderDelivery['summary']['delayed_campaigns'],
                    'completion_pct' => $deliveryCompletionPct,
                ],
                'orders' => $orderDelivery['orders'],
            ],
            'top_buyers' => $topBuyers,
            'locations' => $locationPerformance,
            'products' => $productPerformance,
            'quality' => $qualitySummary,
            'profitability' => $profitability,
            'alerts' => $actionAlerts,
            'integrations' => $integrations,
            'call_activity' => $callActivityReport,
            'filter_options' => [
                'locations' => self::LOCATIONS,
                'products' => self::PRODUCT_CATEGORIES,
                'lead_products' => self::LEAD_PRODUCTS,
            ],
        ];
    }

    protected function resolveFilteredOrganizationIds(?int $orgId, ?int $projectId, string $location, string $product): ?array
    {
        if (! $orgId && ! $projectId && $location === '' && $product === '') {
            return null;
        }

        $ids = null;

        if ($orgId) {
            $ids = [$orgId];
        }

        if ($projectId || $location !== '' || $product !== '') {
            $projQuery = Project::withoutGlobalScopes()->with('client');
            if ($projectId) {
                $projQuery->where('id', $projectId);
            }
            if ($location !== '' && $location !== 'Other Locations') {
                $projQuery->where('location', 'like', "%{$location}%");
            }
            if ($product !== '') {
                $projQuery->where('property_type', 'like', "%{$product}%");
            }
            $projOrgIds = $projQuery->get()
                ->map(fn ($p) => $p->client?->organization_id)
                ->filter()
                ->unique()
                ->values()
                ->all();

            $ids = $ids === null ? $projOrgIds : array_values(array_intersect($ids, $projOrgIds));
        }

        return $ids;
    }

    protected function estimateRechargeValue(RechargeRequest $req, ?Organization $org): float
    {
        if ($req->package && (float) $req->package->legacy_price > 0) {
            return (float) $req->package->legacy_price;
        }
        $qty = (int) ($req->approved_quantity ?? $req->amount ?? 0);
        $rate = (float) ($org?->lead_cost ?? 0);
        if ($rate > 0 && $qty > 0) {
            return $qty * $rate;
        }
        return (float) ($req->legacy_amount ?? 0);
    }

    protected function buildRenewals($organizations, array $purchasedByOrg, array $orgWalletBalance, $usersToOrg, $allInvoices, $paidByInvoice, string $renewalFilter = 'all'): array
    {
        $lastPaymentByOrg = [];
        $paidInvoiceRows = DB::table('payments_received')
            ->join('invoices', 'invoices.id', '=', 'payments_received.invoice_id')
            ->selectRaw('invoices.client_id, MAX(payments_received.received_at) as last_paid_at')
            ->groupBy('invoices.client_id')
            ->get();

        foreach ($paidInvoiceRows as $row) {
            $uOrgId = $usersToOrg[$row->client_id] ?? null;
            if ($uOrgId && $row->last_paid_at) {
                $dt = Carbon::parse($row->last_paid_at);
                if (! isset($lastPaymentByOrg[$uOrgId]) || $dt->gt($lastPaymentByOrg[$uOrgId])) {
                    $lastPaymentByOrg[$uOrgId] = $dt;
                }
            }
        }

        $deliveredByOrg = DB::table('lead_delivery_items')
            ->join('users', 'users.id', '=', 'lead_delivery_items.client_id')
            ->whereIn('lead_delivery_items.status', ['sent', 'accepted'])
            ->selectRaw('users.organization_id as org_id, COUNT(*) as cnt')
            ->groupBy('users.organization_id')
            ->pluck('cnt', 'org_id');

        $rows = [];
        $totalPotentialRenewal = 0.0;
        $upcomingCount = 0;
        $priorityCount = 0;
        $urgentCount = 0;
        $closureCount = 0;

        foreach ($organizations as $org) {
            $purchased = (int) ($purchasedByOrg[$org->id] ?? 0);
            $remaining = (int) ($orgWalletBalance[$org->id] ?? 0);
            $delivered = (int) ($deliveredByOrg[$org->id] ?? max(0, $purchased - $remaining));

            if ($purchased <= 0 && $delivered <= 0) {
                continue;
            }

            $effectivePurchased = max($purchased, $delivered + $remaining);
            $completionPct = $effectivePurchased > 0
                ? min(100.0, round((($effectivePurchased - $remaining) / $effectivePurchased) * 100, 1))
                : 0.0;

            if ($completionPct >= 100) {
                $status = 'Renewal / Order Closure';
                $badge = 'red';
                $closureCount++;
            } elseif ($completionPct >= 90) {
                $status = 'Urgent Renewal';
                $badge = 'orange';
                $urgentCount++;
            } elseif ($completionPct >= 75) {
                $status = 'Priority Follow-up';
                $badge = 'amber';
                $priorityCount++;
            } elseif ($completionPct > 50) {
                $status = 'Renewal Discussion';
                $badge = 'blue';
                $upcomingCount++;
            } else {
                continue;
            }

            $rate = (float) ($org->lead_cost ?? $org->projects->first()?->lead_cost ?? 0);
            $expectedRenewalAmount = $effectivePurchased * $rate;
            $totalPotentialRenewal += $expectedRenewalAmount;

            if ($renewalFilter !== 'all' && $status !== $renewalFilter) {
                continue;
            }

            $agreementsCount = max(1, (int) ($org->projects->count()));
            $renewalsCount = max(0, $agreementsCount - 1);

            $rows[] = [
                'organization_id' => $org->id,
                'client_name' => $org->name,
                'project_name' => $org->projects->first()?->name ?? 'All Projects',
                'total_agreements' => $agreementsCount,
                'renewals_count' => $renewalsCount,
                'order_amount' => $expectedRenewalAmount,
                'purchased_leads' => $effectivePurchased,
                'delivered_leads' => $delivered,
                'remaining_leads' => $remaining,
                'completion_pct' => $completionPct,
                'expected_renewal_amount' => $expectedRenewalAmount,
                'renewal_status' => $status,
                'badge_color' => $badge,
                'last_payment_date' => isset($lastPaymentByOrg[$org->id]) ? $lastPaymentByOrg[$org->id]->format('M d, Y') : '—',
                'last_movement' => isset($lastPaymentByOrg[$org->id]) ? $lastPaymentByOrg[$org->id]->format('M d, Y') : ($org->updated_at ? $org->updated_at->format('M d, Y') : '—'),
                'relationship_manager' => 'Lead Panther Desk',
            ];
        }

        usort($rows, fn ($a, $b) => $b['completion_pct'] <=> $a['completion_pct']);

        return [
            'summary' => [
                'potential_amount' => $totalPotentialRenewal,
                'upcoming_count' => $upcomingCount + $priorityCount + $urgentCount + $closureCount,
                'discussion_pending' => $upcomingCount + $priorityCount,
                'urgent_count' => $urgentCount + $closureCount,
                'closure_count' => $closureCount,
            ],
            'rows' => array_slice($rows, 0, 25),
        ];
    }

    protected function buildOrderDelivery($organizations, ?array $orgIds, ?int $projectId, ?int $campaignId, array $orgWalletBalance, array $purchasedByOrg): array
    {
        $plans = LeadDeliveryPlan::query()
            ->when($orgIds !== null, fn ($q) => $q->whereIn('organization_id', $orgIds))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $orgMap = $organizations->keyBy('id');
        $projectNames = Project::withoutGlobalScopes()->pluck('name', 'id');
        $campaignNames = DB::table('campaigns')->pluck('name', 'id');

        $planItemStats = DB::table('lead_delivery_items')
            ->selectRaw("
                plan_id,
                COUNT(CASE WHEN status IN ('sent', 'accepted') THEN 1 END) as delivered,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
                COUNT(CASE WHEN status = 'sent' AND DATE(COALESCE(sent_at, created_at)) = ? THEN 1 END) as delivered_today,
                MIN(CASE WHEN status = 'pending' THEN created_at END) as oldest_pending_at
            ", [Carbon::today()->toDateString()])
            ->groupBy('plan_id')
            ->get()
            ->keyBy('plan_id');

        $orders = [];
        $delayedCount = 0;

        foreach ($plans as $plan) {
            $org = $orgMap[$plan->organization_id] ?? Organization::find($plan->organization_id);
            $stat = $planItemStats[$plan->id] ?? null;
            $purchased = (int) ($purchasedByOrg[$plan->organization_id] ?? 0);
            $remaining = (int) ($orgWalletBalance[$plan->organization_id] ?? 0);
            $consumed = max(0, $purchased - $remaining);
            $delivered = (int) ($stat->delivered ?? 0);
            $pending = (int) ($stat->pending ?? 0);
            $dailyLimit = (int) ($plan->settings['daily_limit'] ?? 0);
            $deliveredToday = (int) ($stat->delivered_today ?? 0);

            $isDelayed = false;
            $delayDuration = '—';
            if ($plan->state === 'active' && $pending > 0 && $stat?->oldest_pending_at) {
                $hours = Carbon::parse($stat->oldest_pending_at)->diffInHours(now());
                if ($hours >= 24) {
                    $isDelayed = true;
                    $delayDuration = floor($hours / 24) . 'd ' . ($hours % 24) . 'h';
                }
            } elseif ($plan->state === 'active' && $dailyLimit > 0 && $deliveredToday === 0 && $remaining > 0) {
                $isDelayed = true;
                $delayDuration = 'Today 0/' . $dailyLimit;
            }

            if ($isDelayed) {
                $delayedCount++;
            }

            $status = $remaining === 0 && $purchased > 0
                ? 'Completed'
                : ($plan->state !== 'active' ? ucfirst((string) $plan->state) : ($isDelayed ? 'Delayed' : 'On Track'));

            $orders[] = [
                'plan_id' => $plan->id,
                'organization_id' => $plan->organization_id,
                'client_name' => $org?->name ?? 'Unknown Client',
                'project_name' => $plan->project_id ? ($projectNames[$plan->project_id] ?? 'Project #' . $plan->project_id) : 'All Projects',
                'campaign_name' => $plan->campaign_id ? ($campaignNames[$plan->campaign_id] ?? 'Campaign #' . $plan->campaign_id) : 'All Campaigns',
                'order_quantity' => $purchased,
                'purchased_credits' => $purchased,
                'consumed_credits' => $consumed,
                'remaining_credits' => $remaining,
                'daily_commitment' => $dailyLimit > 0 ? $dailyLimit . '/day' : 'Flexible',
                'actual_delivery' => $delivered,
                'pending_delivery' => $pending > 0 ? $pending : $remaining,
                'delivery_status' => $status,
                'delay_duration' => $delayDuration,
            ];
        }

        return [
            'summary' => [
                'delayed_campaigns' => $delayedCount,
            ],
            'orders' => $orders,
        ];
    }

    protected function buildTopBuyers(
        $organizations,
        array $purchasedByOrg,
        array $orgWalletBalance,
        $usersToOrg,
        $allInvoices,
        $paidByInvoice,
        $approvedRecharges,
        Carbon $start,
        Carbon $end,
        string $segment,
        string $sort = 'revenue',
        string $dir = 'desc',
        int $page = 1
    ): array {
        $lifetimeByOrg = [];
        $periodByOrg = [];
        $ordersCountByOrg = [];
        $collectionsByOrg = [];
        $outstandingByOrg = [];
        $lastPaymentByOrg = [];

        foreach ($allInvoices as $inv) {
            $uOrgId = $usersToOrg[$inv->client_id] ?? null;
            if (! $uOrgId) {
                continue;
            }
            $amt = (float) $inv->amount;
            $paid = (float) ($paidByInvoice[$inv->id] ?? 0);
            $lifetimeByOrg[$uOrgId] = ($lifetimeByOrg[$uOrgId] ?? 0) + $amt;
            $collectionsByOrg[$uOrgId] = ($collectionsByOrg[$uOrgId] ?? 0) + $paid;
            $outstandingByOrg[$uOrgId] = ($outstandingByOrg[$uOrgId] ?? 0) + max(0, $amt - $paid);
            $ordersCountByOrg[$uOrgId] = ($ordersCountByOrg[$uOrgId] ?? 0) + 1;
            if ($inv->created_at && $inv->created_at->between($start, $end)) {
                $periodByOrg[$uOrgId] = ($periodByOrg[$uOrgId] ?? 0) + $amt;
            }
        }

        foreach ($approvedRecharges as $req) {
            $uOrgId = $usersToOrg[$req->client_id] ?? null;
            if (! $uOrgId) {
                continue;
            }
            $org = $organizations->firstWhere('id', $uOrgId);
            $val = $this->estimateRechargeValue($req, $org);
            if (($lifetimeByOrg[$uOrgId] ?? 0) == 0) {
                $lifetimeByOrg[$uOrgId] = ($lifetimeByOrg[$uOrgId] ?? 0) + $val;
                $ordersCountByOrg[$uOrgId] = ($ordersCountByOrg[$uOrgId] ?? 0) + 1;
                $rawDt = $req->approved_at ?? $req->created_at;
                $dt = $rawDt ? Carbon::parse($rawDt) : null;
                if ($dt && $dt->between($start, $end)) {
                    $periodByOrg[$uOrgId] = ($periodByOrg[$uOrgId] ?? 0) + $val;
                }
            }
        }

        $qualityByOrg = DB::table('lead_quality_feedbacks')
            ->selectRaw("
                organization_id,
                COUNT(*) as total_fb,
                COUNT(CASE WHEN category = 'positive' THEN 1 END) as positive_fb,
                COUNT(CASE WHEN category = 'invalid' THEN 1 END) as invalid_fb
            ")
            ->groupBy('organization_id')
            ->get()
            ->keyBy('organization_id');

        $rows = [];
        foreach ($organizations as $org) {
            $purchased = (int) ($purchasedByOrg[$org->id] ?? 0);
            $remaining = (int) ($orgWalletBalance[$org->id] ?? 0);
            $lifetime = (float) ($lifetimeByOrg[$org->id] ?? ($purchased * (float) ($org->lead_cost ?? 0)));
            $period = (float) ($periodByOrg[$org->id] ?? 0);
            $ordersCount = max(1, (int) ($ordersCountByOrg[$org->id] ?? 1));
            $collections = (float) ($collectionsByOrg[$org->id] ?? 0);
            $outstanding = (float) ($outstandingByOrg[$org->id] ?? 0);

            $completionPct = $purchased > 0 ? min(100, round((($purchased - $remaining) / $purchased) * 100, 1)) : 0;
            $renewalStatus = $completionPct >= 90 ? 'Urgent Renewal' : ($completionPct >= 75 ? 'Priority Follow-up' : ($completionPct > 50 ? 'Renewal Discussion' : 'Active'));

            $qStat = $qualityByOrg[$org->id] ?? null;
            $qualityScore = ($qStat && $qStat->total_fb > 0)
                ? round(($qStat->positive_fb / $qStat->total_fb) * 100, 1) . '%'
                : 'N/A';
            $complaints = (int) ($qStat->invalid_fb ?? 0);

            $consumed = max(0, $purchased - $remaining);
            $totalLeads = max($purchased, $consumed + $remaining);

            $row = [
                'organization_id' => $org->id,
                'client_name' => $org->name,
                'total_leads' => $totalLeads,
                'lifetime_business' => $lifetime,
                'period_business' => $period,
                'leads_purchased' => $purchased,
                'leads_consumed' => $consumed,
                'credits_available' => $remaining,
                'collections' => $collections,
                'outstanding' => $outstanding,
                'pending_delivery' => $remaining,
                'renewal_status' => $renewalStatus,
                'upcoming_renewals' => $completionPct > 50 ? $renewalStatus : '—',
                'last_payment' => $lastPaymentByOrg[$org->id] ?? '—',
                'avg_order_value' => $lifetime / $ordersCount,
                'quality_score' => $qualityScore,
                'complaints' => $complaints,
                'is_repeat' => $ordersCount > 1,
                'relationship_manager' => 'Lead Panther Desk',
            ];

            if ($segment === 'new' && $row['is_repeat']) {
                continue;
            }
            if ($segment === 'repeat' && ! $row['is_repeat']) {
                continue;
            }
            if ($segment === 'renewals' && $completionPct <= 50) {
                continue;
            }
            if ($segment === 'outstanding' && $outstanding <= 0) {
                continue;
            }
            if ($segment === 'complaints' && $complaints <= 0) {
                continue;
            }

            $rows[] = $row;
        }

        $sortKey = match ($sort) {
            'leads_purchased' => 'leads_purchased',
            'leads_consumed' => 'leads_consumed',
            'credits_available' => 'credits_available',
            'total_leads' => 'total_leads',
            'complaints' => 'complaints',
            default => 'lifetime_business',
        };
        usort($rows, function ($a, $b) use ($sortKey, $dir) {
            $cmp = $a[$sortKey] <=> $b[$sortKey];
            return $dir === 'asc' ? $cmp : -$cmp;
        });

        $top100 = array_slice($rows, 0, 100);
        $perPage = 10;
        $total = count($top100);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        $items = array_slice($top100, ($page - 1) * $perPage, $perPage);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
        ];
    }

    protected function buildLocationPerformance(Carbon $start, Carbon $end, ?array $orgIds, ?int $projectId, string $locationFilter): array
    {
        $projects = Project::withoutGlobalScopes()
            ->with('client')
            ->when($projectId, fn ($q) => $q->where('id', $projectId))
            ->get();

        $leadStatsByProject = DB::table('leads')
            ->join('campaigns', 'campaigns.id', '=', 'leads.campaign_id')
            ->whereBetween('leads.created_at', [$start, $end])
            ->selectRaw("
                campaigns.project_id,
                COUNT(*) as cnt,
                COUNT(CASE WHEN leads.current_stage IN ('qualified', 'interested', 'site_visit', 'meeting', 'negotiation', 'booking', 'payment', 'closed_won') OR leads.lead_score >= 60 THEN 1 END) as qualified_cnt,
                COUNT(CASE WHEN leads.current_stage IN ('booking', 'payment', 'closed_won') OR leads.booking_status IN ('confirmed', 'booked') THEN 1 END) as converted_cnt
            ")
            ->groupBy('campaigns.project_id')
            ->get()
            ->keyBy('project_id');

        $spendByProject = $this->getMetaSpendByProject($start, $end);

        $buckets = [];
        foreach (self::LOCATIONS as $loc) {
            $buckets[$loc] = [
                'location' => $loc,
                'revenue' => 0.0,
                'buyers' => [],
                'projects' => 0,
                'leads_sold' => 0,
                'qualified_leads' => 0,
                'converted_leads' => 0,
                'cost' => 0.0,
            ];
        }

        foreach ($projects as $p) {
            $pOrgId = $p->client?->organization_id;
            if ($orgIds !== null && (! $pOrgId || ! in_array($pOrgId, $orgIds, true))) {
                continue;
            }
            $bucket = $this->normalizeLocation((string) $p->location);
            if ($locationFilter !== '' && $bucket !== $locationFilter) {
                continue;
            }

            $stat = $leadStatsByProject[$p->id] ?? null;
            $leads = (int) ($stat->cnt ?? 0);
            $qualified = (int) ($stat->qualified_cnt ?? 0);
            $converted = (int) ($stat->converted_cnt ?? 0);
            $rate = (float) ($p->lead_cost ?? $p->client?->organization?->lead_cost ?? 0);
            $rev = $leads * $rate;
            $cost = (float) ($spendByProject[$p->id] ?? 0);

            $buckets[$bucket]['projects']++;
            $buckets[$bucket]['leads_sold'] += $leads;
            $buckets[$bucket]['qualified_leads'] += $qualified;
            $buckets[$bucket]['converted_leads'] += $converted;
            $buckets[$bucket]['revenue'] += $rev;
            $buckets[$bucket]['cost'] += $cost;
            if ($pOrgId && $leads > 0) {
                $buckets[$bucket]['buyers'][$pOrgId] = true;
            }
        }

        $totalLocRevenue = max(1.0, array_sum(array_column($buckets, 'revenue')));
        $result = [];
        foreach ($buckets as $b) {
            if ($locationFilter !== '' && $b['location'] !== $locationFilter) {
                continue;
            }
            $leads = $b['leads_sold'];
            $sellingPrice = $leads > 0 ? round($b['revenue'] / $leads, 2) : 0.0;
            $cpl = $leads > 0 ? round($b['cost'] / $leads, 2) : 0.0;
            $margin = $b['revenue'] > 0 ? round((($b['revenue'] - $b['cost']) / $b['revenue']) * 100, 1) : 0.0;
            $convPct = $leads > 0 ? round(($b['converted_leads'] / $leads) * 100, 2) : 0.0;

            $result[] = [
                'location' => $b['location'],
                'revenue' => $b['revenue'],
                'revenue_share_pct' => $b['revenue'] > 0 ? round(($b['revenue'] / $totalLocRevenue) * 100, 1) : 0.0,
                'active_buyers' => count($b['buyers']),
                'projects_count' => $b['projects'],
                'total_leads' => $leads,
                'qualified_leads' => $b['qualified_leads'],
                'conversion_pct' => $convPct,
                'leads_sold' => $leads,
                'selling_price_per_lead' => $sellingPrice,
                'cost_per_lead' => $cpl,
                'gross_margin_pct' => $margin,
            ];
        }

        return $result;
    }

    protected function buildProductPerformance(Carbon $start, Carbon $end, ?array $orgIds, ?int $projectId, string $productFilter, string $leadProduct): array
    {
        $projects = Project::withoutGlobalScopes()
            ->with('client')
            ->when($projectId, fn ($q) => $q->where('id', $projectId))
            ->get();

        $leadStatsByProject = DB::table('leads')
            ->join('campaigns', 'campaigns.id', '=', 'leads.campaign_id')
            ->whereBetween('leads.created_at', [$start, $end])
            ->when($leadProduct === 'shared', fn ($q) => $q->where('leads.do_not_send_to_client', false))
            ->when($leadProduct === 'exclusive', fn ($q) => $q->where('leads.do_not_send_to_client', true))
            ->selectRaw("
                campaigns.project_id,
                COUNT(*) as cnt,
                COUNT(CASE WHEN leads.current_stage IN ('booking', 'payment', 'closed_won') OR leads.booking_status IN ('confirmed', 'booked') THEN 1 END) as converted_cnt
            ")
            ->groupBy('campaigns.project_id')
            ->get()
            ->keyBy('project_id');

        $spendByProject = $this->getMetaSpendByProject($start, $end);

        $buckets = [];
        foreach (self::PRODUCT_CATEGORIES as $cat) {
            $buckets[$cat] = [
                'product' => $cat,
                'sales_value' => 0.0,
                'leads_sold' => 0,
                'converted_leads' => 0,
                'orders' => 0,
                'clients' => [],
                'cost' => 0.0,
            ];
        }

        foreach ($projects as $p) {
            $pOrgId = $p->client?->organization_id;
            if ($orgIds !== null && (! $pOrgId || ! in_array($pOrgId, $orgIds, true))) {
                continue;
            }
            $bucket = $this->normalizeProduct((string) $p->property_type);
            if ($productFilter !== '' && $bucket !== $productFilter) {
                continue;
            }

            $stat = $leadStatsByProject[$p->id] ?? null;
            $leads = (int) ($stat->cnt ?? 0);
            $converted = (int) ($stat->converted_cnt ?? 0);
            $rate = (float) ($p->lead_cost ?? $p->client?->organization?->lead_cost ?? 0);
            $rev = $leads * $rate;
            $cost = (float) ($spendByProject[$p->id] ?? 0);

            $buckets[$bucket]['leads_sold'] += $leads;
            $buckets[$bucket]['converted_leads'] += $converted;
            $buckets[$bucket]['sales_value'] += $rev;
            $buckets[$bucket]['cost'] += $cost;
            if ($leads > 0) {
                $buckets[$bucket]['orders']++;
            }
            if ($pOrgId && $leads > 0) {
                $buckets[$bucket]['clients'][$pOrgId] = true;
            }
        }

        $totalProdRev = max(1.0, array_sum(array_column($buckets, 'sales_value')));
        $result = [];
        foreach ($buckets as $b) {
            if ($productFilter !== '' && $b['product'] !== $productFilter) {
                continue;
            }
            $leads = $b['leads_sold'];
            $avgPrice = $leads > 0 ? round($b['sales_value'] / $leads, 2) : 0.0;
            $cpl = $leads > 0 ? round($b['cost'] / $leads, 2) : 0.0;
            $margin = $b['sales_value'] > 0 ? round((($b['sales_value'] - $b['cost']) / $b['sales_value']) * 100, 1) : 0.0;
            $convPct = $leads > 0 ? round(($b['converted_leads'] / $leads) * 100, 2) : 0.0;
            $revShare = $b['sales_value'] > 0 ? round(($b['sales_value'] / $totalProdRev) * 100, 1) : 0.0;

            $result[] = [
                'product' => $b['product'],
                'sales_value' => $b['sales_value'],
                'leads_sold' => $leads,
                'orders' => $b['orders'],
                'conversion_pct' => $convPct,
                'revenue_share_pct' => $revShare,
                'active_clients' => count($b['clients']),
                'avg_selling_price' => $avgPrice,
                'cost_per_lead' => $cpl,
                'gross_margin_pct' => $margin,
            ];
        }

        return $result;
    }

    protected function buildSalesTrend(?array $clientUserIds, $usersToOrg, $orgMap): array
    {
        $labels = [];
        $sales = [];
        $collections = [];

        for ($i = 5; $i >= 0; $i--) {
            $mStart = Carbon::now()->subMonthsNoOverflow($i)->startOfMonth();
            $mEnd = Carbon::now()->subMonthsNoOverflow($i)->endOfMonth();
            $labels[] = $mStart->format('M Y');

            $invSum = (float) Invoice::query()
                ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
                ->whereNotIn('status', ['cancelled', 'void'])
                ->whereBetween('created_at', [$mStart, $mEnd])
                ->sum('amount');

            if ($invSum == 0.0) {
                $reqs = RechargeRequest::with('package')
                    ->where('status', 'approved')
                    ->when($clientUserIds !== null, fn ($q) => $q->whereIn('client_id', $clientUserIds))
                    ->whereBetween(DB::raw('COALESCE(approved_at, created_at)'), [$mStart, $mEnd])
                    ->get();
                foreach ($reqs as $req) {
                    $uOrgId = $usersToOrg[$req->client_id] ?? null;
                    $invSum += $this->estimateRechargeValue($req, $uOrgId ? ($orgMap[$uOrgId] ?? null) : null);
                }
            }

            $colSum = (float) DB::table('payments_received')
                ->join('invoices', 'invoices.id', '=', 'payments_received.invoice_id')
                ->when($clientUserIds !== null, fn ($q) => $q->whereIn('invoices.client_id', $clientUserIds))
                ->whereBetween('payments_received.received_at', [$mStart, $mEnd])
                ->sum('payments_received.amount');

            $sales[] = round($invSum, 2);
            $collections[] = round($colSum, 2);
        }

        return [
            'labels' => $labels,
            'sales' => $sales,
            'collections' => $collections,
        ];
    }

    protected function buildQualitySummary(Carbon $start, Carbon $end, ?array $orgIds, ?int $projectId, ?int $campaignId): array
    {
        $fbQuery = LeadQualityFeedback::query()
            ->whereBetween('created_at', [$start, $end])
            ->when($orgIds !== null, fn ($q) => $q->whereIn('organization_id', $orgIds))
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId));

        $counts = (clone $fbQuery)
            ->selectRaw("
                COUNT(CASE WHEN category = 'positive' THEN 1 END) as positive,
                COUNT(CASE WHEN category = 'negative' THEN 1 END) as negative,
                COUNT(CASE WHEN category = 'call_response' THEN 1 END) as no_response,
                COUNT(CASE WHEN category = 'invalid' THEN 1 END) as quality_issues
            ")
            ->first();

        $totalLeadsInPeriod = Lead::withoutGlobalScopes()
            ->whereBetween('created_at', [$start, $end])
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->count();

        $totalReviewed = (int) (($counts->positive ?? 0) + ($counts->negative ?? 0) + ($counts->no_response ?? 0) + ($counts->quality_issues ?? 0));
        $notReceived = max(0, $totalLeadsInPeriod - $totalReviewed);

        $replacements = LeadReplacement::query()
            ->selectRaw("
                COUNT(*) as total,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending,
                COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved,
                COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected
            ")
            ->first();

        $clientIssues = DB::table('lead_quality_feedbacks')
            ->join('organizations', 'organizations.id', '=', 'lead_quality_feedbacks.organization_id')
            ->when($orgIds !== null, fn ($q) => $q->whereIn('lead_quality_feedbacks.organization_id', $orgIds))
            ->whereBetween('lead_quality_feedbacks.created_at', [$start, $end])
            ->selectRaw("
                organizations.id as organization_id,
                organizations.name as client_name,
                COUNT(*) as total_feedback,
                COUNT(CASE WHEN category = 'positive' THEN 1 END) as positive,
                COUNT(CASE WHEN category = 'negative' THEN 1 END) as negative,
                COUNT(CASE WHEN category = 'call_response' THEN 1 END) as no_response,
                COUNT(CASE WHEN category = 'invalid' THEN 1 END) as reported_invalid
            ")
            ->groupBy('organizations.id', 'organizations.name')
            ->orderByDesc('reported_invalid')
            ->limit(15)
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $highComplaintClients = collect($clientIssues)->where('reported_invalid', '>=', 3)->count();

        return [
            'distribution' => [
                'positive' => (int) ($counts->positive ?? 0),
                'negative' => (int) ($counts->negative ?? 0),
                'no_response' => (int) ($counts->no_response ?? 0),
                'quality_issues' => (int) ($counts->quality_issues ?? 0),
                'not_received' => $notReceived,
            ],
            'pending_replacements' => (int) ($replacements->pending ?? 0),
            'approved_replacements' => (int) ($replacements->approved ?? 0),
            'rejected_replacements' => (int) ($replacements->rejected ?? 0),
            'high_complaint_clients' => $highComplaintClients,
            'client_rows' => $clientIssues,
        ];
    }

    protected function buildProfitability(Carbon $start, Carbon $end, float $totalSalesInclGst, ?array $orgIds, ?int $projectId, ?int $campaignId): array
    {
        // Keep GST separate from revenue and profitability (18% standard GST when sales > 0)
        $salesExclGst = $totalSalesInclGst > 0 ? round($totalSalesInclGst / 1.18, 2) : 0.0;
        $gstAmount = round($totalSalesInclGst - $salesExclGst, 2);

        // Actual Meta Ads expenditure from synced insight records
        $insights = MetaAdRecord::query()
            ->where('kind', 'insight')
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))
            ->when($campaignId, fn ($q) => $q->where('crm_campaign_id', $campaignId))
            ->whereBetween(DB::raw('DATE(COALESCE(report_date, created_at))'), [$start->toDateString(), $end->toDateString()])
            ->get(['data', 'client_id', 'project_id']);

        $leadGenCost = 0.0;
        foreach ($insights as $rec) {
            $leadGenCost += (float) data_get($rec->data, 'spend', 0);
        }

        $otherDirectCost = 0.0;
        $operatingExpenses = 0.0;

        $grossProfit = $salesExclGst - $leadGenCost - $otherDirectCost;
        $operatingProfit = $grossProfit - $operatingExpenses;
        $operatingMargin = $salesExclGst > 0 ? round(($operatingProfit / $salesExclGst) * 100, 1) : 0.0;

        $zohoConnected = PortalAccount::where('type', 'zoho_books')->where('status', 'active')->exists();

        return [
            'sales_excl_gst' => $salesExclGst,
            'gst_amount' => $gstAmount,
            'lead_gen_cost' => round($leadGenCost, 2),
            'other_direct_cost' => $otherDirectCost,
            'gross_profit' => round($grossProfit, 2),
            'operating_expenses' => $operatingExpenses,
            'operating_profit' => round($operatingProfit, 2),
            'operating_margin_pct' => $operatingMargin,
            'incomplete_cost_notice' => ! $zohoConnected
                ? 'Zoho Books expenses not yet synced — Operating Expenses shown as ₹0. Connect Zoho Books to include full overhead expenses.'
                : null,
        ];
    }

    protected function buildActionAlerts(
        float $overduePayments,
        float $upcomingPayments,
        array $renewalSummary,
        int $delayedCampaigns,
        int $pendingApprovals
    ): array {
        $alerts = [];

        $alerts[] = [
            'title' => 'Renewal Calls Required',
            'metric' => ($renewalSummary['upcoming_count'] ?? 0) . ' clients',
            'count' => (int) ($renewalSummary['upcoming_count'] ?? 0),
            'severity' => ($renewalSummary['urgent_count'] ?? 0) > 0 ? 'orange' : 'blue',
            'route' => route('admin.credits'),
        ];

        $alerts[] = [
            'title' => 'Delivery Delayed',
            'metric' => $delayedCampaigns . ' campaign(s)',
            'count' => $delayedCampaigns,
            'severity' => $delayedCampaigns > 0 ? 'red' : 'emerald',
            'route' => route('admin.organizations'),
        ];

        $alerts[] = [
            'title' => 'Pending Approvals',
            'metric' => $pendingApprovals . ' pending',
            'count' => $pendingApprovals,
            'severity' => $pendingApprovals > 0 ? 'amber' : 'emerald',
            'route' => route('admin.recharge-requests'),
        ];

        if ($overduePayments > 0) {
            $alerts[] = [
                'title' => 'Overdue Payments',
                'metric' => '₹' . number_format($overduePayments, 0),
                'count' => 1,
                'severity' => 'red',
                'route' => route('admin.organizations'),
            ];
        }

        return $alerts;
    }

    protected function buildIntegrationStatus(): array
    {
        $zoho = PortalAccount::where('type', 'zoho_books')->first();
        $meta = PortalAccount::where('type', 'meta')->first();
        $zohoSyncCount = ZohoCustomerSync::count();
        $zohoErrors = ZohoCustomerSync::whereNotNull('error_message')->count();
        $lastMetaSync = MetaAdRecord::max('synced_at');

        $zohoStatus = ! $zoho || $zoho->status !== 'active'
            ? 'Disconnected'
            : ($zohoErrors > 0 || $zoho->health_status === 'reconnect_required' ? 'Error' : 'Connected');

        $metaStatus = ! $meta || $meta->status !== 'active'
            ? 'Disconnected'
            : ($meta->health_status === 'error' ? 'Error' : 'Connected');

        return [
            [
                'name' => 'Zoho Books',
                'purpose' => 'Billing, invoices, collections, expenses',
                'status' => $zohoStatus,
                'healthy' => $zohoStatus === 'Connected',
                'detail' => $zoho ? ($zohoSyncCount . ' synced' . ($zohoErrors ? " · {$zohoErrors} errors" : '')) : 'Not configured',
            ],
            [
                'name' => 'Meta Ads Integration',
                'purpose' => 'Campaign expenditure & lead sync',
                'status' => $metaStatus,
                'healthy' => $metaStatus === 'Connected',
                'detail' => $lastMetaSync ? 'Last sync ' . Carbon::parse($lastMetaSync)->diffForHumans() : 'No syncs recorded',
            ],
            [
                'name' => 'CRM Database',
                'purpose' => 'Orders, credits & lead delivery',
                'status' => 'Connected',
                'healthy' => true,
                'detail' => CreditTransaction::count() . ' ledger · ' . LeadDeliveryItem::count() . ' deliveries',
            ],
            [
                'name' => 'Client Feedback Integration',
                'purpose' => 'Lead quality & replacements',
                'status' => 'Connected',
                'healthy' => true,
                'detail' => LeadQualityFeedback::count() . ' feedback · ' . LeadReplacement::count() . ' replacements',
            ],
        ];
    }

    protected function buildCallActivityReport(Carbon $start, Carbon $end, ?array $orgIds): array
    {
        return DB::table('lead_calls')
            ->join('users', 'users.id', '=', 'lead_calls.user_id')
            ->leftJoin('organizations', 'organizations.id', '=', 'lead_calls.organization_id')
            ->when($orgIds !== null, fn ($q) => $q->whereIn('lead_calls.organization_id', $orgIds))
            ->whereBetween(DB::raw('COALESCE(lead_calls.clicked_at, lead_calls.called_at, lead_calls.created_at)'), [$start, $end])
            ->selectRaw("
                users.id as user_id,
                users.name as user_name,
                COALESCE(organizations.name, 'Platform') as organization_name,
                COUNT(*) as total_clicks,
                COUNT(CASE WHEN lead_calls.status IN ('started', 'completed') THEN 1 END) as calls_started,
                COUNT(CASE WHEN lead_calls.status = 'completed' THEN 1 END) as calls_completed,
                COALESCE(SUM(lead_calls.duration_seconds), 0) as total_seconds
            ")
            ->groupBy('users.id', 'users.name', 'organizations.name')
            ->orderByDesc('total_seconds')
            ->orderByDesc('calls_started')
            ->limit(25)
            ->get()
            ->map(function ($row) {
                $arr = (array) $row;
                $arr['duration_formatted'] = \App\Support\PhoneMasker::formatDuration((int) $arr['total_seconds']);
                return $arr;
            })
            ->all();
    }

    protected function getMetaSpendByProject(Carbon $start, Carbon $end): array
    {
        $records = MetaAdRecord::query()
            ->where('kind', 'insight')
            ->whereNotNull('project_id')
            ->whereBetween(DB::raw('DATE(COALESCE(report_date, created_at))'), [$start->toDateString(), $end->toDateString()])
            ->get(['project_id', 'data']);

        $spend = [];
        foreach ($records as $rec) {
            $spend[$rec->project_id] = ($spend[$rec->project_id] ?? 0) + (float) data_get($rec->data, 'spend', 0);
        }
        return $spend;
    }

    protected function normalizeLocation(string $raw): string
    {
        $lower = strtolower($raw);
        if (str_contains($lower, 'greater noida')) return 'Greater Noida';
        if (str_contains($lower, 'noida')) return 'Noida';
        if (str_contains($lower, 'dholera')) return 'Dholera';
        if (str_contains($lower, 'gurugram') || str_contains($lower, 'gurgaon')) return 'Gurugram';
        if (str_contains($lower, 'yamuna')) return 'Yamuna Expressway';
        return 'Other Locations';
    }

    protected function normalizeProduct(string $raw): string
    {
        $lower = strtolower($raw);
        if (str_contains($lower, 'plot')) return 'Residential Plots';
        if (str_contains($lower, 'flat') || str_contains($lower, 'apartment') || str_contains($lower, 'studio')) return 'Residential Flats';
        if (str_contains($lower, 'commercial') || str_contains($lower, 'shop') || str_contains($lower, 'office')) return 'Commercial';
        if (str_contains($lower, 'farm')) return 'Farmhouses';
        if (str_contains($lower, 'floor') || str_contains($lower, 'villa')) return 'Builder Floors';
        return 'Residential Flats';
    }
}
