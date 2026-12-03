<?php

namespace App\Livewire\Dashboard;

use Livewire\Component;
use App\Models\Lead;
use App\Models\CreditWallet;
use App\Models\Booking;
use App\Models\CreditTransaction;
use App\Models\Organization;
use App\Models\Project;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\LeadSource;
use App\Models\Campaign;
use App\Models\SalesTeam;
use App\Models\SalesTeamMember;
use App\Models\LeadReplacement;
use App\Models\RechargeRequest;
use App\Models\Followup;
use App\Models\SiteVisit;
use App\Support\NavigationConfig;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\DashboardReportExport;
use App\Models\Client;
use App\Models\ChannelPartner;
use App\Models\LeadAssignment;
use App\Models\LeadCall;
use App\Models\LeadDeliveryItem;
use App\Models\LeadDeliveryPlan;
use App\Models\LeadQualityFeedback;
use App\Models\Negotiation;
use App\Models\ProjectUnit;
use App\Models\Scopes\ClientScope;
use App\Services\LeadDistributionService;
use App\Support\LeadPropertyAndBudgetExtractor;
use App\Support\LeadQualityCatalog;

class DashboardShell extends Component
{
    public ?string $role = null;

    // Global Dashboard Filter Properties
    public string $dateRange = '30_days'; // 'today', 'yesterday', '7_days', '30_days', 'custom'

    public ?string $customFrom = null;

    public ?string $customTo = null;

    public ?int $filterOrganizationId = null;

    public ?int $filterTeamId = null;

    public ?int $filterProjectId = null;

    public ?int $filterLeadSourceId = null;

    public ?int $filterAssignedUserId = null;

    public ?string $filterStatus = null;

    public ?int $filterCampaignId = null;

    public ?string $filterTransactionType = null;

    // Super Admin CEO Command Center Filters
    public string $filterLocation = '';

    public string $filterProduct = '';

    public string $filterSalesType = 'all';

    public string $ceoBuyerSegment = 'top';

    public string $ceoLeadProduct = 'all';

    public string $ceoRenewalFilter = 'all';

    public string $ceoBuyerSort = 'revenue';

    public string $ceoBuyerDir = 'desc';

    public int $ceoBuyerPage = 1;

    // View Controls
    public string $trendInterval = 'daily'; // 'daily', 'weekly', 'monthly'

    public string $activeActivityTab = 'leads'; // 'leads', 'followups', 'sla', 'transactions', 'replacements', 'notifications'

    public string $activeKpiGroup = 'overview'; // 'overview', 'conversion', 'sla', 'credit'

    // Builder Specific State
    public bool $showBuilderRechargeModal = false;

    public $builderRechargeAmount = 1000;

    public string $builderRechargeNote = '';

    public ?int $selectedBuilderTlId = null;

    public ?int $selectedBuilderPartnerId = null;

    public function mount(?string $role = null): void
    {
        if ($role) {
            $this->role = $role;
            return;
        }

        $prefix = request()->segment(1);
        if (in_array($prefix, ['builder', 'broker', 'partner', 'sales', 'client', 'admin'])) {
            $this->role = $prefix;
            return;
        }

        $user = auth()->user();
        $this->role = NavigationConfig::getRoleKey($user);
    }

    public function applyFilters(): void
    {
        // Triggers reactive query re-evaluation in Livewire
        $this->dispatch('$refresh');
    }

    public function resetFilters(): void
    {
        $this->dateRange = '30_days';
        $this->customFrom = null;
        $this->customTo = null;
        $this->filterOrganizationId = null;
        $this->filterTeamId = null;
        $this->filterProjectId = null;
        $this->filterLeadSourceId = null;
        $this->filterAssignedUserId = null;
        $this->filterStatus = null;
        $this->filterCampaignId = null;
        $this->filterTransactionType = null;
        $this->filterLocation = '';
        $this->filterProduct = '';
        $this->filterSalesType = 'all';
        $this->ceoBuyerSegment = 'top';
        $this->ceoLeadProduct = 'all';
        $this->ceoRenewalFilter = 'all';
        $this->ceoBuyerSort = 'revenue';
        $this->ceoBuyerDir = 'desc';
        $this->ceoBuyerPage = 1;
    }

    public function setTrendInterval(string $interval): void
    {
        if (in_array($interval, ['daily', 'weekly', 'monthly'])) {
            $this->trendInterval = $interval;
        }
    }

    public function setActiveActivityTab(string $tab): void
    {
        $this->activeActivityTab = $tab;
    }

    public function setActiveKpiGroup(string $group): void
    {
        $this->activeKpiGroup = $group;
    }

    /**
     * Resolves current and comparison previous date boundaries.
     *
     * @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: string}
     */
    public function getDateBounds(): array
    {
        $range = strtolower($this->dateRange);

        if ($range === 'today') {
            $start = Carbon::today()->startOfDay();
            $end = Carbon::today()->endOfDay();
            $prevStart = Carbon::yesterday()->startOfDay();
            $prevEnd = Carbon::yesterday()->endOfDay();
            $periodLabel = 'vs yesterday';
        } elseif ($range === 'yesterday') {
            $start = Carbon::yesterday()->startOfDay();
            $end = Carbon::yesterday()->endOfDay();
            $prevStart = Carbon::yesterday()->subDay()->startOfDay();
            $prevEnd = Carbon::yesterday()->subDay()->endOfDay();
            $periodLabel = 'vs day before';
        } elseif (in_array($range, ['7_days', 'last7', 'week'])) {
            $start = Carbon::now()->subDays(6)->startOfDay();
            $end = Carbon::now()->endOfDay();
            $prevStart = Carbon::now()->subDays(13)->startOfDay();
            $prevEnd = Carbon::now()->subDays(7)->endOfDay();
            $periodLabel = 'vs prior 7 days';
        } elseif (in_array($range, ['quarterly', 'quarter'])) {
            $start = Carbon::now()->subDays(89)->startOfDay();
            $end = Carbon::now()->endOfDay();
            $prevStart = Carbon::now()->subDays(179)->startOfDay();
            $prevEnd = Carbon::now()->subDays(90)->endOfDay();
            $periodLabel = 'vs prior quarter';
        } elseif (in_array($range, ['month', 'monthly'])) {
            $start = Carbon::now()->startOfMonth();
            $end = Carbon::now()->endOfDay();
            $prevStart = Carbon::now()->subMonthNoOverflow()->startOfMonth();
            $prevEnd = Carbon::now()->subMonthNoOverflow()->endOfMonth();
            $periodLabel = 'vs prior month';
        } elseif ($range === 'lastmonth') {
            $start = Carbon::now()->subMonthNoOverflow()->startOfMonth();
            $end = Carbon::now()->subMonthNoOverflow()->endOfMonth();
            $prevStart = Carbon::now()->subMonthsNoOverflow(2)->startOfMonth();
            $prevEnd = Carbon::now()->subMonthsNoOverflow(2)->endOfMonth();
            $periodLabel = 'vs prior month';
        } elseif ($range === 'year') {
            $start = Carbon::now()->startOfYear();
            $end = Carbon::now()->endOfDay();
            $prevStart = Carbon::now()->subYear()->startOfYear();
            $prevEnd = Carbon::now()->subYear()->endOfYear();
            $periodLabel = 'vs prior year';
        } elseif ($range === 'all') {
            $start = Carbon::createFromTimestamp(0)->startOfDay();
            $end = Carbon::now()->endOfDay();
            $prevStart = (clone $start);
            $prevEnd = (clone $start);
            $periodLabel = 'all time';
        } elseif ($range === 'custom' && $this->customFrom && $this->customTo) {
            $start = Carbon::parse($this->customFrom)->startOfDay();
            $end = Carbon::parse($this->customTo)->endOfDay();
            $days = max(1, (int) $start->diffInDays($end) + 1);
            $prevEnd = (clone $start)->subSecond();
            $prevStart = (clone $start)->subDays($days)->startOfDay();
            $periodLabel = "vs prior {$days}d";
        } else {
            // Default 30 days
            $start = Carbon::now()->subDays(29)->startOfDay();
            $end = Carbon::now()->endOfDay();
            $prevStart = Carbon::now()->subDays(59)->startOfDay();
            $prevEnd = Carbon::now()->subDays(30)->endOfDay();
            $periodLabel = 'vs prior 30 days';
        }

        return [$start, $end, $prevStart, $prevEnd, $periodLabel];
    }

    /**
     * Centralized query builder for leads respecting all global filters.
     */
    protected function getFilteredLeadsQuery(?Carbon $start = null, ?Carbon $end = null)
    {
        $query = Lead::usesSalesPanel() ? Lead::panelQuery() : Lead::withoutGlobalScopes();

        $user = auth()->user();
        if ($this->role === 'builder' || ($user && ($user->hasRole('builder') || $user->hasRole('Builder') || $user->hasRole('Builder/Developer')))) {
            $orgId = $user?->organization_id;
            if ($orgId) {
                $query->where(function ($q) use ($orgId) {
                    $q->whereHas('client', fn($sq) => $sq->where('organization_id', $orgId))
                      ->orWhereHas('assignedTo', fn($sq) => $sq->where('organization_id', $orgId));
                });
            }
        }

        if ($start && $end) {
            $query->whereBetween('created_at', [$start, $end]);
        }

        if ($this->filterOrganizationId) {
            $orgUserIds = User::where('organization_id', $this->filterOrganizationId)->pluck('id');
            $query->whereIn('client_id', $orgUserIds);
        }

        if ($this->filterProjectId) {
            $query->whereHas('campaign', fn($q) => $q->where('project_id', $this->filterProjectId));
        }

        if ($this->filterTeamId) {
            $teamUserIds = SalesTeamMember::where('sales_team_id', $this->filterTeamId)->pluck('user_id');
            $query->whereIn('assigned_to', $teamUserIds);
        }

        if (\App\Support\LeadSourceVisibility::allowed() && $this->filterLeadSourceId) {
            $query->where('lead_source_id', $this->filterLeadSourceId);
        }

        if ($this->filterAssignedUserId) {
            $query->where('assigned_to', $this->filterAssignedUserId);
        }

        if ($this->filterStatus) {
            if ($this->filterStatus === 'sla_breached') {
                $query->where('executive_response_due_at', '<', now())->where(fn ($q) => $q->whereNull('executive_first_response_at')->orWhereColumn('executive_first_response_at', '>', 'executive_response_due_at'));
            } elseif ($this->filterStatus === 'unassigned') {
                $query->whereNull('assigned_to');
            } elseif ($this->filterStatus === 'assigned') {
                $query->whereNotNull('assigned_to');
            } else {
                $query->where(function ($q) {
                    $q->where('status', $this->filterStatus)
                      ->orWhere('current_stage', $this->filterStatus);
                });
            }
        }

        if ($this->filterCampaignId) {
            $query->where('campaign_id', $this->filterCampaignId);
        }

        return $query;
    }

    /**
     * Calculate percentage delta compared to previous period.
     */
    protected function calculateDelta(float|int $current, float|int $previous): array
    {
        if ($previous == 0) {
            if ($current == 0) {
                return ['delta' => '0%', 'isPositive' => null];
            }
            return ['delta' => '+100%', 'isPositive' => true];
        }

        $diff = $current - $previous;
        $pct = round(($diff / $previous) * 100, 1);
        $formatted = ($pct > 0 ? '+' : '') . $pct . '%';

        return [
            'delta' => $formatted,
            'isPositive' => $pct >= 0,
        ];
    }

    public function setCeoBuyerSegment(string $segment): void
    {
        if (in_array($segment, ['top', 'new', 'repeat', 'renewals', 'outstanding', 'complaints'], true)) {
            $this->ceoBuyerSegment = $segment;
            $this->ceoBuyerPage = 1;
        }
    }

    public function sortCeoBuyers(string $col): void
    {
        if ($this->ceoBuyerSort === $col) {
            $this->ceoBuyerDir = $this->ceoBuyerDir === 'desc' ? 'asc' : 'desc';
        } else {
            $this->ceoBuyerSort = $col;
            $this->ceoBuyerDir = 'desc';
        }
        $this->ceoBuyerPage = 1;
    }

    public function setCeoBuyerPage(int $page): void
    {
        $this->ceoBuyerPage = max(1, $page);
    }

    public function setCeoLeadProduct(string $leadProduct): void
    {
        if (array_key_exists($leadProduct, \App\Services\SuperAdminCeoService::LEAD_PRODUCTS)) {
            $this->ceoLeadProduct = $leadProduct;
        }
    }

    public function getCeoDashboardDataProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end, $prevStart, $prevEnd, $periodLabel] = $this->getDateBounds();

        return app(\App\Services\SuperAdminCeoService::class)->build(
            $start,
            $end,
            $prevStart,
            $prevEnd,
            $periodLabel,
            [
                'organization_id' => $this->filterOrganizationId,
                'project_id' => $this->filterProjectId,
                'campaign_id' => $this->filterCampaignId,
                'location' => $this->filterLocation,
                'product' => $this->filterProduct,
                'sales_type' => $this->filterSalesType,
                'buyer_segment' => $this->ceoBuyerSegment,
                'lead_product' => $this->ceoLeadProduct,
                'renewal_filter' => $this->ceoRenewalFilter,
                'buyer_sort' => $this->ceoBuyerSort,
                'buyer_dir' => $this->ceoBuyerDir,
                'buyer_page' => $this->ceoBuyerPage,
            ]
        );
    }

    /**
     * Computes the 17 Super Admin Main KPI cards with previous period comparisons.
     */
    public function getAdminKpisProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end, $prevStart, $prevEnd, $periodLabel] = $this->getDateBounds();
        $todayStr = now()->toDateString();

        // 1. Current period aggregated lead metrics
        $currStats = $this->getFilteredLeadsQuery($start, $end)
            ->selectRaw("
                COUNT(*) as total_leads,
                COUNT(CASE WHEN DATE(created_at) = '{$todayStr}' THEN 1 END) as leads_today,
                COUNT(CASE WHEN status = 'new' OR current_stage = 'new' THEN 1 END) as new_leads,
                COUNT(CASE WHEN status = 'duplicate' OR current_stage = 'duplicate' THEN 1 END) as duplicate_leads,
                COUNT(CASE WHEN lead_score >= 60 OR current_stage IN ('qualified', 'interested', 'site_visit', 'negotiation', 'booking', 'closed_won') THEN 1 END) as qualified_leads,
                COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned_leads,
                COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned_leads,
                COUNT(CASE WHEN current_stage IN ('in_progress', 'contacted', 'followup') THEN 1 END) as in_progress_leads,
                COUNT(CASE WHEN current_stage IN ('booking', 'payment', 'closed_won') OR booking_status IN ('confirmed', 'booked') THEN 1 END) as converted_leads,
                COUNT(CASE WHEN current_stage = 'closed_won' OR status = 'closed_won' THEN 1 END) as closed_won_leads,
                COUNT(CASE WHEN current_stage IN ('lost', 'closed_lost', 'dead', 'rejected') OR status IN ('lost', 'closed_lost', 'rejected') THEN 1 END) as lost_leads,
                COUNT(CASE WHEN (executive_first_response_at IS NULL AND executive_response_due_at < ?) OR executive_first_response_at > executive_response_due_at THEN 1 END) as sla_breached_leads
            ", [Carbon::now()])
            ->first();

        // 2. Previous period aggregated lead metrics
        $prevStats = $this->getFilteredLeadsQuery($prevStart, $prevEnd)
            ->selectRaw("
                COUNT(*) as total_leads,
                COUNT(CASE WHEN DATE(created_at) = DATE(?) THEN 1 END) as leads_today,
                COUNT(CASE WHEN status = 'new' OR current_stage = 'new' THEN 1 END) as new_leads,
                COUNT(CASE WHEN status = 'duplicate' OR current_stage = 'duplicate' THEN 1 END) as duplicate_leads,
                COUNT(CASE WHEN lead_score >= 60 OR current_stage IN ('qualified', 'interested', 'site_visit', 'negotiation', 'booking', 'closed_won') THEN 1 END) as qualified_leads,
                COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned_leads,
                COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned_leads,
                COUNT(CASE WHEN current_stage IN ('in_progress', 'contacted', 'followup') THEN 1 END) as in_progress_leads,
                COUNT(CASE WHEN current_stage IN ('booking', 'payment', 'closed_won') OR booking_status IN ('confirmed', 'booked') THEN 1 END) as converted_leads,
                COUNT(CASE WHEN current_stage = 'closed_won' OR status = 'closed_won' THEN 1 END) as closed_won_leads,
                COUNT(CASE WHEN current_stage IN ('lost', 'closed_lost', 'dead', 'rejected') OR status IN ('lost', 'closed_lost', 'rejected') THEN 1 END) as lost_leads,
                COUNT(CASE WHEN (executive_first_response_at IS NULL AND executive_response_due_at < ?) OR executive_first_response_at > executive_response_due_at THEN 1 END) as sla_breached_leads
            ", [$prevStart, Carbon::now()->subDays(max(1, $start->diffInDays($end) + 1))])
            ->first();

        // 3. Replacements
        $currReplacements = LeadReplacement::whereBetween('created_at', [$start, $end])->count();
        $prevReplacements = LeadReplacement::whereBetween('created_at', [$prevStart, $prevEnd])->count();

        // 4. Credit Engine Metrics
        $walletQuery = CreditWallet::query();
        if ($this->filterOrganizationId) {
            $orgUserIds = User::where('organization_id', $this->filterOrganizationId)->pluck('id');
            $walletQuery->whereIn('client_id', $orgUserIds);
        }
        $totalCreditsAvailable = (int) $walletQuery->sum('balance');

        $creditTxQuery = CreditTransaction::query();
        if ($this->filterOrganizationId) {
            $orgUserIds = User::where('organization_id', $this->filterOrganizationId)->pluck('id');
            $creditTxQuery->whereIn('client_id', $orgUserIds);
        }
        if ($this->filterTransactionType) {
            $creditTxQuery->where('transaction_type', $this->filterTransactionType);
        }

        $currConsumed = (int) (clone $creditTxQuery)->whereBetween('created_at', [$start, $end])
            ->whereIn('transaction_type', ['reserve', 'deduct'])->sum('credit_used');
        $prevConsumed = (int) (clone $creditTxQuery)->whereBetween('created_at', [$prevStart, $prevEnd])
            ->whereIn('transaction_type', ['reserve', 'deduct'])->sum('credit_used');

        $currRefunded = (int) (clone $creditTxQuery)->whereBetween('created_at', [$start, $end])
            ->where('transaction_type', 'refund')->sum('credit_used');
        $prevRefunded = (int) (clone $creditTxQuery)->whereBetween('created_at', [$prevStart, $prevEnd])
            ->where('transaction_type', 'refund')->sum('credit_used');

        // 5. Total Revenue (Bookings + Completed Payments + Approved Recharges)
        $currRevenue = (float) (
            Booking::whereBetween('created_at', [$start, $end])->sum('booking_amount') +
            DB::table('payments')->where('status', 'completed')->whereBetween('paid_at', [$start, $end])->sum('amount') +
            RechargeRequest::where('status', 'approved')->whereBetween('approved_at', [$start, $end])->sum('amount')
        );

        $prevRevenue = (float) (
            Booking::whereBetween('created_at', [$prevStart, $prevEnd])->sum('booking_amount') +
            DB::table('payments')->where('status', 'completed')->whereBetween('paid_at', [$prevStart, $prevEnd])->sum('amount') +
            RechargeRequest::where('status', 'approved')->whereBetween('approved_at', [$prevStart, $prevEnd])->sum('amount')
        );

        // Build array of 17 KPI definitions
        $kpiDefs = [
            [
                'id' => 'total_leads',
                'title' => 'Total Leads',
                'value' => number_format($currStats->total_leads ?? 0),
                'curr' => (int) ($currStats->total_leads ?? 0),
                'prev' => (int) ($prevStats->total_leads ?? 0),
                'icon' => 'users',
                'color' => 'blue',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'leads_today',
                'title' => 'Leads Received Today',
                'value' => number_format($currStats->leads_today ?? 0),
                'curr' => (int) ($currStats->leads_today ?? 0),
                'prev' => (int) ($prevStats->leads_today ?? 0),
                'icon' => 'calendar',
                'color' => 'blue',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'new_leads',
                'title' => 'New Leads',
                'value' => number_format($currStats->new_leads ?? 0),
                'curr' => (int) ($currStats->new_leads ?? 0),
                'prev' => (int) ($prevStats->new_leads ?? 0),
                'icon' => 'sparkles',
                'color' => 'blue',
                'route' => route('leads.index', ['status' => 'new']),
            ],
            [
                'id' => 'duplicate_leads',
                'title' => 'Duplicate Leads',
                'value' => number_format($currStats->duplicate_leads ?? 0),
                'curr' => (int) ($currStats->duplicate_leads ?? 0),
                'prev' => (int) ($prevStats->duplicate_leads ?? 0),
                'icon' => 'copy',
                'color' => 'neutral',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'qualified_leads',
                'title' => 'Qualified Leads',
                'value' => number_format($currStats->qualified_leads ?? 0),
                'curr' => (int) ($currStats->qualified_leads ?? 0),
                'prev' => (int) ($prevStats->qualified_leads ?? 0),
                'icon' => 'badge-check',
                'color' => 'emerald',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'assigned_leads',
                'title' => 'Assigned Leads',
                'value' => number_format($currStats->assigned_leads ?? 0),
                'curr' => (int) ($currStats->assigned_leads ?? 0),
                'prev' => (int) ($prevStats->assigned_leads ?? 0),
                'icon' => 'user-check',
                'color' => 'emerald',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'unassigned_leads',
                'title' => 'Unassigned Leads',
                'value' => number_format($currStats->unassigned_leads ?? 0),
                'curr' => (int) ($currStats->unassigned_leads ?? 0),
                'prev' => (int) ($prevStats->unassigned_leads ?? 0),
                'icon' => 'user-x',
                'color' => 'amber',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'in_progress_leads',
                'title' => 'In Progress Leads',
                'value' => number_format($currStats->in_progress_leads ?? 0),
                'curr' => (int) ($currStats->in_progress_leads ?? 0),
                'prev' => (int) ($prevStats->in_progress_leads ?? 0),
                'icon' => 'clock',
                'color' => 'blue',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'converted_leads',
                'title' => 'Converted Leads',
                'value' => number_format($currStats->converted_leads ?? 0),
                'curr' => (int) ($currStats->converted_leads ?? 0),
                'prev' => (int) ($prevStats->converted_leads ?? 0),
                'icon' => 'trending-up',
                'color' => 'emerald',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'closed_won',
                'title' => 'Closed Won',
                'value' => number_format($currStats->closed_won_leads ?? 0),
                'curr' => (int) ($currStats->closed_won_leads ?? 0),
                'prev' => (int) ($prevStats->closed_won_leads ?? 0),
                'icon' => 'trophy',
                'color' => 'emerald',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'lost_leads',
                'title' => 'Lost Leads',
                'value' => number_format($currStats->lost_leads ?? 0),
                'curr' => (int) ($currStats->lost_leads ?? 0),
                'prev' => (int) ($prevStats->lost_leads ?? 0),
                'icon' => 'x-circle',
                'color' => 'rose',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'replacement_claims',
                'title' => 'Replacement Claims',
                'value' => number_format($currReplacements),
                'curr' => $currReplacements,
                'prev' => $prevReplacements,
                'icon' => 'refresh-cw',
                'color' => 'amber',
                'route' => route('replacements.queue'),
            ],
            [
                'id' => 'sla_breached',
                'title' => 'SLA Breached',
                'value' => number_format($currStats->sla_breached_leads ?? 0),
                'curr' => (int) ($currStats->sla_breached_leads ?? 0),
                'prev' => (int) ($prevStats->sla_breached_leads ?? 0),
                'icon' => 'alert-triangle',
                'color' => 'rose',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'credits_available',
                'title' => 'Total Credits Available',
                'value' => number_format($totalCreditsAvailable, 0) . ' Cr',
                'curr' => $totalCreditsAvailable,
                'prev' => $totalCreditsAvailable, // Snapshot value
                'icon' => 'wallet',
                'color' => 'blue',
                'route' => route('admin.credits'),
            ],
            [
                'id' => 'credits_consumed',
                'title' => 'Credits Consumed',
                'value' => number_format($currConsumed, 0) . ' Cr',
                'curr' => $currConsumed,
                'prev' => $prevConsumed,
                'icon' => 'arrow-down-circle',
                'color' => 'neutral',
                'route' => route('admin.credits'),
            ],
            [
                'id' => 'credits_refunded',
                'title' => 'Credits Refunded',
                'value' => number_format($currRefunded, 0) . ' Cr',
                'curr' => $currRefunded,
                'prev' => $prevRefunded,
                'icon' => 'shield-check',
                'color' => 'emerald',
                'route' => route('admin.credits'),
            ],
            [
                'id' => 'total_revenue',
                'title' => 'Total Revenue',
                'value' => '₹' . number_format($currRevenue, 2),
                'curr' => $currRevenue,
                'prev' => $prevRevenue,
                'icon' => 'dollar-sign',
                'color' => 'emerald',
                'route' => route('reports.index'),
            ],
        ];

        return array_map(function ($kpi) use ($periodLabel) {
            $deltaInfo = $this->calculateDelta($kpi['curr'], $kpi['prev']);
            return [
                'id' => $kpi['id'],
                'title' => $kpi['title'],
                'value' => $kpi['value'],
                'raw_value' => $kpi['curr'],
                'delta' => $deltaInfo['delta'],
                'isPositive' => $deltaInfo['isPositive'],
                'period' => $periodLabel,
                'icon' => $kpi['icon'],
                'color' => $kpi['color'],
                'route' => $kpi['route'],
            ];
        }, $kpiDefs);
    }

    /**
     * Groups KPIs into 5 Hero Headlines and 4 Logical Summary Categories
     * (Lead Overview, Lead Conversion, SLA & Performance, Credit & Revenue).
     */
    public function getGroupedKpisProperty(): array
    {
        $kpis = collect($this->adminKpis)->keyBy('id');
        [$start, $end] = $this->getDateBounds();

        // Calculate Average First Response Time
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        $timeDiffSql = $isSqlite
            ? 'AVG((strftime("%s", executive_first_response_at) - strftime("%s", executive_assigned_at)) / 60.0) as avg_min'
            : 'AVG(TIMESTAMPDIFF(SECOND, executive_assigned_at, executive_first_response_at) / 60.0) as avg_min';

        $avgResponseMin = Lead::withoutGlobalScopes()
            ->whereBetween('created_at', [$start, $end])
            ->whereNotNull('executive_first_response_at')
            ->selectRaw($timeDiffSql)
            ->value('avg_min');

        $avgResponseFormatted = $avgResponseMin !== null
            ? ($avgResponseMin < 60 ? round($avgResponseMin) . ' min' : round($avgResponseMin / 60, 1) . ' hrs')
            : 'No responses yet';

        // Conversion Rate %
        $totalLeads = $kpis['total_leads']['raw_value'] ?? 0;
        $closedWon = $kpis['closed_won']['raw_value'] ?? 0;
        $converted = $kpis['converted_leads']['raw_value'] ?? 0;
        $conversionRate = $totalLeads > 0 ? round((($closedWon + $converted) / $totalLeads) * 100, 1) : 0.0;

        // 1. Five Primary Hero KPI Cards
        $hero = [
            [
                'id' => 'total_inbound',
                'title' => 'Total Leads',
                'value' => $kpis['total_leads']['value'] ?? '0',
                'delta' => $kpis['total_leads']['delta'] ?? '0%',
                'isPositive' => $kpis['total_leads']['isPositive'] ?? true,
                'period' => $kpis['total_leads']['period'] ?? 'vs prior',
                'subtext' => ($kpis['leads_today']['value'] ?? '0') . ' today',
                'icon' => 'users',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'closed_deals',
                'title' => 'Won Deals',
                'value' => $kpis['closed_won']['value'] ?? '0',
                'delta' => $conversionRate . '%',
                'isPositive' => $conversionRate > 0,
                'period' => 'conv. rate',
                'subtext' => ($kpis['in_progress_leads']['value'] ?? '0') . ' in progress',
                'icon' => 'trophy',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'sla_speed',
                'title' => 'SLA Breaches',
                'value' => $kpis['sla_breached']['value'] ?? '0',
                'delta' => $kpis['sla_breached']['delta'] ?? '0%',
                'isPositive' => ($kpis['sla_breached']['raw_value'] ?? 0) === 0,
                'period' => '>30m delay',
                'subtext' => 'Avg: ' . $avgResponseFormatted,
                'icon' => 'alert-triangle',
                'route' => route('leads.index'),
            ],
            [
                'id' => 'credit_supply',
                'title' => 'Available Credits',
                'value' => $kpis['credits_available']['value'] ?? '0 Credits',
                'delta' => '-' . ($kpis['credits_consumed']['value'] ?? '0 Credits'),
                'isPositive' => true,
                'period' => 'consumed',
                'subtext' => 'Refunded: ' . ($kpis['credits_refunded']['value'] ?? '0 Credits'),
                'icon' => 'wallet',
                'route' => route('admin.credits'),
            ],
            [
                'id' => 'platform_revenue',
                'title' => 'Revenue',
                'value' => $kpis['total_revenue']['value'] ?? '₹0.00',
                'delta' => $kpis['total_revenue']['delta'] ?? '0%',
                'isPositive' => $kpis['total_revenue']['isPositive'] ?? true,
                'period' => $kpis['total_revenue']['period'] ?? 'vs prior',
                'subtext' => 'Bookings & credits',
                'icon' => 'dollar-sign',
                'route' => route('reports.index'),
            ],
        ];

        // 2. The Four Logical Metric Groups
        $groups = [
            'overview' => [
                'title' => 'Lead Overview',
                'icon' => 'users',
                'metrics' => [
                    ['label' => 'Total Leads', 'value' => $kpis['total_leads']['value'] ?? '0', 'delta' => $kpis['total_leads']['delta'] ?? '0%', 'isPositive' => $kpis['total_leads']['isPositive'] ?? true, 'route' => route('leads.index')],
                    ['label' => 'New', 'value' => $kpis['new_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => null, 'route' => route('leads.index', ['status' => 'new'])],
                    ['label' => 'Duplicate', 'value' => $kpis['duplicate_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => null, 'route' => route('leads.index')],
                    ['label' => 'Qualified', 'value' => $kpis['qualified_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => true, 'route' => route('leads.index')],
                    ['label' => 'Assigned', 'value' => $kpis['assigned_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => true, 'route' => route('leads.index')],
                    ['label' => 'Unassigned', 'value' => $kpis['unassigned_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => ($kpis['unassigned_leads']['raw_value'] ?? 0) === 0, 'route' => route('leads.index')],
                ],
            ],
            'conversion' => [
                'title' => 'Lead Conversion',
                'icon' => 'trending-up',
                'metrics' => [
                    ['label' => 'In Progress', 'value' => $kpis['in_progress_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => null, 'route' => route('leads.index')],
                    ['label' => 'Converted', 'value' => $kpis['converted_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => true, 'route' => route('leads.index')],
                    ['label' => 'Closed Won', 'value' => $kpis['closed_won']['value'] ?? '0', 'delta' => $kpis['closed_won']['delta'] ?? '0%', 'isPositive' => $kpis['closed_won']['isPositive'] ?? true, 'route' => route('leads.index')],
                    ['label' => 'Lost', 'value' => $kpis['lost_leads']['value'] ?? '0', 'delta' => null, 'isPositive' => false, 'route' => route('leads.index')],
                    ['label' => 'Replacement', 'value' => $kpis['replacement_claims']['value'] ?? '0', 'delta' => null, 'isPositive' => ($kpis['replacement_claims']['raw_value'] ?? 0) === 0, 'route' => route('replacements.queue')],
                ],
            ],
            'sla' => [
                'title' => 'SLA & Speed',
                'icon' => 'clock',
                'metrics' => [
                    ['label' => 'SLA Breached (>30m)', 'value' => $kpis['sla_breached']['value'] ?? '0', 'delta' => $kpis['sla_breached']['delta'] ?? '0%', 'isPositive' => ($kpis['sla_breached']['raw_value'] ?? 0) === 0, 'route' => route('leads.index')],
                    ['label' => 'Avg Response Time', 'value' => $avgResponseFormatted, 'delta' => '< 15m', 'isPositive' => true, 'route' => route('leads.index')],
                    ['label' => 'Conversion Rate', 'value' => $conversionRate . '%', 'delta' => $conversionRate > 0 ? 'Active' : '0.0%', 'isPositive' => $conversionRate > 0, 'route' => route('reports.index')],
                ],
            ],
            'credit' => [
                'title' => 'Credit & Revenue',
                'icon' => 'dollar-sign',
                'metrics' => [
                    ['label' => 'Available Credits', 'value' => $kpis['credits_available']['value'] ?? '0 Credits', 'delta' => null, 'isPositive' => true, 'route' => route('admin.credits')],
                    ['label' => 'Credits Consumed', 'value' => $kpis['credits_consumed']['value'] ?? '0 Credits', 'delta' => null, 'isPositive' => null, 'route' => route('admin.credits')],
                    ['label' => 'Credits Refunded', 'value' => $kpis['credits_refunded']['value'] ?? '0 Credits', 'delta' => null, 'isPositive' => true, 'route' => route('admin.credits')],
                    ['label' => 'Revenue', 'value' => $kpis['total_revenue']['value'] ?? '₹0.00', 'delta' => $kpis['total_revenue']['delta'] ?? '0%', 'isPositive' => true, 'route' => route('reports.index')],
                ],
            ],
        ];

        return [
            'hero' => $hero,
            'groups' => $groups,
        ];
    }

    /**
     * Visualizes the Complete 13-Stage Lead Journey Funnel with counts, conversion %, drop-offs, and avg time.
     */
    public function getAdminFunnelProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        $leadsQuery = $this->getFilteredLeadsQuery($start, $end);
        $totalLeads = (int) (clone $leadsQuery)->count();

        // Stage 1: Received
        $stage1 = $totalLeads;

        // Stage 2: Duplicate Check Passed
        $duplicatesCount = (clone $leadsQuery)->where(function ($q) {
            $q->where('status', 'duplicate')->orWhere('current_stage', 'duplicate');
        })->count();
        $stage2 = max(0, $stage1 - $duplicatesCount);

        // Stage 3: Credit Check Passed (Credit reserved or deducted)
        $creditCheckedCount = (int) CreditTransaction::whereIn('transaction_type', ['reserve', 'deduct'])
            ->whereIn('lead_id', (clone $leadsQuery)->pluck('id'))
            ->distinct('lead_id')
            ->count();
        $stage3 = $creditCheckedCount > 0 ? $creditCheckedCount : (clone $leadsQuery)->where('current_stage', '!=', 'pending_credit')->count();

        // Stage 4: Lead Assigned
        $stage4 = (int) (clone $leadsQuery)->whereNotNull('assigned_to')->count();

        // Stage 5: Notification Sent (WhatsApp, SMS, Email, CRM)
        $leadIds = (clone $leadsQuery)->pluck('id');
        $notificationsSentCount = (int) DB::table('notification_logs')
            ->whereIn('status', ['sent', 'delivered'])
            ->whereIn('notifiable_id', $leadIds)
            ->distinct('notifiable_id')
            ->count();
        $stage5 = $notificationsSentCount > 0 ? $notificationsSentCount : $stage4;

        // Stage 6: First Response
        $stage6 = (int) (clone $leadsQuery)->whereNotNull('first_response_at')->count();

        // Stage 7: Follow-up Logged
        $followupsCount = (int) Followup::whereIn('lead_id', $leadIds)->distinct('lead_id')->count();
        $stage7 = $followupsCount > 0 ? $followupsCount : (clone $leadsQuery)->whereIn('current_stage', ['contacted', 'followup', 'interested', 'site_visit', 'negotiation', 'booking', 'closed_won'])->count();

        // Stage 8: Interested
        $stage8 = (int) (clone $leadsQuery)->where(function ($q) {
            $q->whereIn('current_stage', ['interested', 'site_visit', 'negotiation', 'booking', 'closed_won'])
              ->orWhere('lead_score', '>=', 60);
        })->count();

        // Stage 9: Site Visit
        $siteVisitsCount = (int) SiteVisit::whereIn('lead_id', $leadIds)->distinct('lead_id')->count();
        $stage9 = $siteVisitsCount > 0 ? $siteVisitsCount : (clone $leadsQuery)->whereIn('current_stage', ['site_visit', 'negotiation', 'booking', 'closed_won'])->count();

        // Stage 10: Negotiation / Proposal
        $negotiationsCount = (int) DB::table('negotiations')->whereIn('lead_id', $leadIds)->distinct('lead_id')->count();
        $stage10 = $negotiationsCount > 0 ? $negotiationsCount : (clone $leadsQuery)->whereIn('current_stage', ['negotiation', 'booking', 'closed_won'])->count();

        // Stage 11: Booking Form
        $bookingsCount = (int) Booking::whereIn('lead_id', $leadIds)->distinct('lead_id')->count();
        $stage11 = $bookingsCount > 0 ? $bookingsCount : (clone $leadsQuery)->whereIn('current_stage', ['booking', 'closed_won'])->count();

        // Stage 12: Payment
        $paymentsCount = (int) DB::table('payments')->where('status', 'completed')
            ->whereIn('booking_id', Booking::whereIn('lead_id', $leadIds)->pluck('id'))
            ->count();
        $stage12 = $paymentsCount > 0 ? $paymentsCount : (clone $leadsQuery)->where('booking_status', 'confirmed')->count();

        // Stage 13: Closed Won
        $stage13 = (int) (clone $leadsQuery)->where(function ($q) {
            $q->where('current_stage', 'closed_won')->orWhere('status', 'closed_won');
        })->count();

        $rawStages = [
            ['key' => 'all', 'name' => 'Lead Received', 'count' => $stage1, 'avg_time' => 'Instant', 'icon' => 'inbox'],
            ['key' => 'duplicate', 'name' => 'Duplicate Check', 'count' => $stage2, 'avg_time' => '< 1 sec', 'icon' => 'shield'],
            ['key' => 'pending_credit', 'name' => 'Credit Check', 'count' => $stage3, 'avg_time' => '< 5 sec', 'icon' => 'credit-card'],
            ['key' => 'assigned', 'name' => 'Lead Assigned', 'count' => $stage4, 'avg_time' => '< 1 min', 'icon' => 'user-plus'],
            ['key' => 'assigned', 'name' => 'Notification Sent', 'count' => $stage5, 'avg_time' => '< 2 min', 'icon' => 'send'],
            ['key' => 'contacted', 'name' => 'First Response', 'count' => $stage6, 'avg_time' => '15 min', 'icon' => 'phone-call'],
            ['key' => 'followup', 'name' => 'Follow-up', 'count' => $stage7, 'avg_time' => '4 hrs', 'icon' => 'calendar'],
            ['key' => 'interested', 'name' => 'Interested', 'count' => $stage8, 'avg_time' => '1 day', 'icon' => 'thumbs-up'],
            ['key' => 'site_visit', 'name' => 'Site Visit', 'count' => $stage9, 'avg_time' => '2 days', 'icon' => 'map-pin'],
            ['key' => 'negotiation', 'name' => 'Negotiation', 'count' => $stage10, 'avg_time' => '4 days', 'icon' => 'file-text'],
            ['key' => 'booking', 'name' => 'Booking', 'count' => $stage11, 'avg_time' => '6 days', 'icon' => 'check-square'],
            ['key' => 'payment', 'name' => 'Payment', 'count' => $stage12, 'avg_time' => '7 days', 'icon' => 'dollar-sign'],
            ['key' => 'closed_won', 'name' => 'Closed Won', 'count' => $stage13, 'avg_time' => '10 days', 'icon' => 'trophy'],
        ];

        $prevCount = $stage1 > 0 ? $stage1 : 1;
        $totalBase = max(1, $stage1);
        $funnel = [];

        foreach ($rawStages as $idx => $stg) {
            $c = $stg['count'];
            $convPct = round(($c / $totalBase) * 100, 1);
            $stepPct = $prevCount > 0 ? round(($c / $prevCount) * 100, 1) : 0;
            $dropOff = max(0, $prevCount - $c);
            $dropOffPct = $prevCount > 0 ? round(($dropOff / $prevCount) * 100, 1) : 0;

            $funnel[] = [
                'index' => $idx + 1,
                'key' => $stg['key'],
                'name' => $stg['name'],
                'count' => $c,
                'conversion_pct' => $convPct,
                'step_pct' => $stepPct,
                'drop_off' => $dropOff,
                'drop_off_pct' => $dropOffPct,
                'avg_time' => $stg['avg_time'],
                'icon' => $stg['icon'],
                'drill_route' => route('leads.index', ['statusFilter' => $stg['key']]),
            ];

            $prevCount = $c;
        }

        return $funnel;
    }

    /**
     * Interactive Chart Data and Breakdown Analytics.
     */
    public function getAdminLeadAnalyticsProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        // 1. Time Series Trend (Daily, Weekly, Monthly)
        $trendLabels = [];
        $trendLeads = [];
        $trendWon = [];

        if ($this->trendInterval === 'monthly') {
            $periods = collect(range(5, 0))->map(fn($i) => Carbon::now()->subMonths($i));
            foreach ($periods as $p) {
                $trendLabels[] = $p->format('M Y');
                $q = $this->getFilteredLeadsQuery($p->copy()->startOfMonth(), $p->copy()->endOfMonth());
                $trendLeads[] = (int) (clone $q)->count();
                $trendWon[] = (int) (clone $q)->where(function ($sub) {
                    $sub->where('current_stage', 'closed_won')->orWhere('status', 'closed_won');
                })->count();
            }
        } elseif ($this->trendInterval === 'weekly') {
            $periods = collect(range(7, 0))->map(fn($i) => Carbon::now()->subWeeks($i));
            foreach ($periods as $p) {
                $trendLabels[] = 'Wk ' . $p->format('W');
                $q = $this->getFilteredLeadsQuery($p->copy()->startOfWeek(), $p->copy()->endOfWeek());
                $trendLeads[] = (int) (clone $q)->count();
                $trendWon[] = (int) (clone $q)->where(function ($sub) {
                    $sub->where('current_stage', 'closed_won')->orWhere('status', 'closed_won');
                })->count();
            }
        } else {
            // Daily (last 14 days or filtered span)
            $spanDays = min(30, max(7, (int) $start->diffInDays($end) + 1));
            for ($i = $spanDays - 1; $i >= 0; $i--) {
                $day = Carbon::now()->subDays($i);
                $trendLabels[] = $day->format('d M');
                $q = $this->getFilteredLeadsQuery($day->copy()->startOfDay(), $day->copy()->endOfDay());
                $trendLeads[] = (int) (clone $q)->count();
                $trendWon[] = (int) (clone $q)->where(function ($sub) {
                    $sub->where('current_stage', 'closed_won')->orWhere('status', 'closed_won');
                })->count();
            }
        }

        // 2. Lead Source Performance (with percentages for Donut chart)
        $sources = \App\Support\LeadSourceVisibility::allowed() ? LeadSource::all() : collect();
        $sourceLabels = [];
        $sourceCounts = [];
        $sourceWon = [];
        $sourcePercentages = [];
        $sourceColors = ['#2563EB', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#06B6D4', '#64748B'];

        $totalFilteredLeads = max(1, (int) $this->getFilteredLeadsQuery($start, $end)->count());

        foreach ($sources as $idx => $src) {
            $cnt = (int) $this->getFilteredLeadsQuery($start, $end)->where('lead_source_id', $src->id)->count();
            if ($cnt > 0 || $sources->count() <= 6) {
                $sourceLabels[] = ucfirst($src->name);
                $sourceCounts[] = $cnt;
                $sourcePercentages[] = round(($cnt / $totalFilteredLeads) * 100, 1);
                $won = (int) $this->getFilteredLeadsQuery($start, $end)
                    ->where('lead_source_id', $src->id)
                    ->where(fn($q) => $q->where('current_stage', 'closed_won')->orWhere('status', 'closed_won'))
                    ->count();
                $sourceWon[] = $won;
            }
        }

        // 3. Lead Status Distribution
        $statusCounts = $this->getFilteredLeadsQuery($start, $end)
            ->selectRaw("COALESCE(current_stage, status, 'new') as stage, COUNT(*) as count")
            ->groupBy('stage')
            ->pluck('count', 'stage')
            ->toArray();

        $statusLabels = [];
        $statusData = [];
        $statusColorPalette = [
            'new' => '#3B82F6',
            'assigned' => '#6366F1',
            'contacted' => '#0EA5E9',
            'in_progress' => '#F59E0B',
            'qualified' => '#10B981',
            'site_visit' => '#8B5CF6',
            'negotiation' => '#EC4899',
            'booking' => '#14B8A6',
            'closed_won' => '#059669',
            'lost' => '#EF4444',
            'duplicate' => '#9CA3AF',
        ];

        foreach ($statusCounts as $st => $c) {
            $statusLabels[] = ucfirst(str_replace('_', ' ', $st));
            $statusData[] = (int) $c;
        }

        // 4. Team & Sales Executive Performance (Top agents)
        $topAgents = User::whereHas('roles', function ($q) {
            $q->whereIn('name', ['sales-executive', 'Sales Executive', 'broker', 'partner']);
        })->orWhereHas('salesTeamMembers')->take(6)->get()->map(function ($agent) use ($start, $end) {
            $leadsQuery = $this->getFilteredLeadsQuery($start, $end)->where('assigned_to', $agent->id);
            $totalAssigned = (int) (clone $leadsQuery)->count();
            $contacted = (int) (clone $leadsQuery)->whereNotNull('first_response_at')->count();
            $won = (int) (clone $leadsQuery)->where(fn($q) => $q->where('current_stage', 'closed_won')->orWhere('status', 'closed_won'))->count();
            $convRate = $totalAssigned > 0 ? round(($won / $totalAssigned) * 100, 1) : 0;

            return [
                'name' => $agent->name,
                'email' => $agent->email,
                'assigned' => $totalAssigned,
                'contacted' => $contacted,
                'won' => $won,
                'conversion_rate' => $convRate,
            ];
        })->filter(fn($a) => $a['assigned'] > 0)->values()->toArray();

        // 5. Organization Performance Comparison Chart Data (Top 5 orgs)
        $topOrgsList = collect($this->adminOrgPerformance)->take(5);
        $orgCompLabels = $topOrgsList->pluck('name')->toArray();
        $orgCompLeads = $topOrgsList->pluck('total_leads')->toArray();
        $orgCompCredits = $topOrgsList->pluck('credits_consumed')->toArray();
        $orgCompConv = $topOrgsList->pluck('conversion_rate')->toArray();

        // 6. Distribution Method Performance
        $distributionStats = [
            'round_robin' => 0,
            'manual' => 0,
            'rule_based' => 0,
            'priority' => 0,
            'capacity' => 0,
        ];

        $assignments = DB::table('lead_assignments')
            ->whereIn('lead_id', $this->getFilteredLeadsQuery($start, $end)->pluck('id'))
            ->get();

        if ($assignments->isNotEmpty()) {
            $distributionStats['round_robin'] = (int) $assignments->count();
        }

        return [
            'trend' => [
                'labels' => $trendLabels,
                'leads' => $trendLeads,
                'won' => $trendWon,
            ],
            'sources' => [
                'labels' => $sourceLabels,
                'counts' => $sourceCounts,
                'won' => $sourceWon,
                'percentages' => $sourcePercentages,
                'colors' => array_slice($sourceColors, 0, count($sourceLabels)),
            ],
            'statuses' => [
                'labels' => $statusLabels,
                'counts' => $statusData,
                'colors' => array_values(array_slice($statusColorPalette, 0, count($statusLabels))),
            ],
            'org_comparison' => [
                'labels' => $orgCompLabels,
                'leads' => $orgCompLeads,
                'credits' => $orgCompCredits,
                'conversion' => $orgCompConv,
            ],
            'agents' => $topAgents,
            'distribution' => $distributionStats,
        ];
    }

    /**
     * Organization & Project Performance Data Tables.
     */
    public function getAdminOrgPerformanceProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        $orgQuery = Organization::with(['users' => fn($q) => $q->select('id', 'organization_id')]);
        if ($this->filterOrganizationId) {
            $orgQuery->where('id', $this->filterOrganizationId);
        }

        return $orgQuery->take(15)->get()->map(function ($org) use ($start, $end) {
            $userIds = $org->users->pluck('id');
            $slaThreshold = now()->toDateTimeString();

            $leadStats = Lead::withoutGlobalScopes()
                ->whereIn('client_id', $userIds)
                ->whereBetween('created_at', [$start, $end])
                ->selectRaw("
                    COUNT(*) as total,
                    COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned,
                    COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned,
                    COUNT(CASE WHEN current_stage IN ('booking', 'payment', 'closed_won') THEN 1 END) as converted,
                    COUNT(CASE WHEN (executive_first_response_at IS NULL AND executive_response_due_at < '{$slaThreshold}') OR executive_first_response_at > executive_response_due_at THEN 1 END) as sla_breached
                ")
                ->first();

            $creditsConsumed = DB::table('credit_transactions')
                ->whereIn('client_id', $userIds)
                ->whereBetween('created_at', [$start, $end])
                ->whereIn('transaction_type', ['reserve', 'deduct'])
                ->sum('credit_used');

            $walletBalance = DB::table('client_wallets')
                ->whereIn('client_id', $userIds)
                ->sum('balance');

            $totalLeads = (int) ($leadStats->total ?? 0);
            $converted = (int) ($leadStats->converted ?? 0);
            $convRate = $totalLeads > 0 ? round(($converted / $totalLeads) * 100, 1) : 0;

            return [
                'id' => $org->id,
                'name' => $org->name,
                'status' => $org->status ?? 'active',
                'total_leads' => $totalLeads,
                'assigned_leads' => (int) ($leadStats->assigned ?? 0),
                'unassigned_leads' => (int) ($leadStats->unassigned ?? 0),
                'converted_leads' => $converted,
                'conversion_rate' => $convRate,
                'sla_breaches' => (int) ($leadStats->sla_breached ?? 0),
                'credits_consumed' => (int) $creditsConsumed,
                'wallet_balance' => (int) $walletBalance,
                'active_users' => $org->users->count(),
            ];
        })->toArray();
    }

    public function getAdminProjectPerformanceProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        $projQuery = Project::with('client');
        if ($this->filterProjectId) {
            $projQuery->where('id', $this->filterProjectId);
        }

        return $projQuery->take(10)->get()->map(function ($project) use ($start, $end) {
            $slaThreshold = now()->toDateTimeString();

            $leadStats = Lead::withoutGlobalScopes()
                ->whereHas('campaign', fn($q) => $q->where('project_id', $project->id))
                ->whereBetween('created_at', [$start, $end])
                ->selectRaw("
                    COUNT(*) as total,
                    COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned,
                    COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned,
                    COUNT(CASE WHEN current_stage IN ('booking', 'payment', 'closed_won') THEN 1 END) as converted,
                    COUNT(CASE WHEN (executive_first_response_at IS NULL AND executive_response_due_at < '{$slaThreshold}') OR executive_first_response_at > executive_response_due_at THEN 1 END) as sla_breached
                ")
                ->first();

            $totalLeads = (int) ($leadStats->total ?? 0);
            $converted = (int) ($leadStats->converted ?? 0);
            $convRate = $totalLeads > 0 ? round(($converted / $totalLeads) * 100, 1) : 0;
            $creditsCharged = (int) CreditTransaction::withoutGlobalScopes()->whereIn('lead_id', Lead::withoutGlobalScopes()->whereHas('campaign', fn ($q) => $q->where('project_id', $project->id))->select('id'))->where('is_legacy', false)->where('transaction_type', 'lead_consumption')->sum('credit_used');

            return [
                'id' => $project->id,
                'name' => $project->name,
                'client_name' => $project->client?->name ?: 'Platform HQ',
                'location' => $project->location ?: 'Metro',
                'status' => $project->status ?: 'active',
                'total_leads' => $totalLeads,
                'assigned_leads' => (int) ($leadStats->assigned ?? 0),
                'unassigned_leads' => (int) ($leadStats->unassigned ?? 0),
                'converted_leads' => $converted,
                'conversion_rate' => $convRate,
                'lead_cost' => (int) app(\App\Services\LeadPricingService::class)->resolveCost($project)['cost'],
                'total_credits_charged' => $creditsCharged,
                'sla_breaches' => (int) ($leadStats->sla_breached ?? 0),
            ];
        })->toArray();
    }

    /**
     * Credit Protection & Wallet Ledger Analytics.
     */
    public function getAdminCreditAnalyticsProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        $globalBalance = (int) CreditWallet::sum('balance');
        $creditsPurchased = (int) RechargeRequest::where('status', 'approved')
            ->whereBetween('approved_at', [$start, $end])->sum('amount');
        $creditsConsumed = (int) CreditTransaction::whereIn('transaction_type', ['reserve', 'deduct'])
            ->whereBetween('created_at', [$start, $end])->sum('credit_used');
        $creditsRefunded = (int) CreditTransaction::where('transaction_type', 'refund')
            ->whereBetween('created_at', [$start, $end])->sum('credit_used');

        $totalLeads = (int) $this->getFilteredLeadsQuery($start, $end)->count();
        $costPerLead = $totalLeads > 0 ? round($creditsConsumed / $totalLeads, 1) : 10.0;

        $pendingRecharges = (int) RechargeRequest::where('status', 'pending')->count();

        // Organization wallet breakdown
        $orgBalances = Organization::with('users')->take(6)->get()->map(function ($org) {
            $balance = (int) DB::table('client_wallets')
                ->whereIn('client_id', $org->users->pluck('id'))
                ->sum('balance');
            return [
                'name' => $org->name,
                'balance' => $balance,
                'is_low' => $balance < 100,
            ];
        })->toArray();

        return [
            'global_balance' => $globalBalance,
            'credits_purchased' => $creditsPurchased,
            'credits_consumed' => $creditsConsumed,
            'credits_refunded' => $creditsRefunded,
            'cost_per_lead' => $costPerLead,
            'pending_recharges' => $pendingRecharges,
            'org_balances' => $orgBalances,
        ];
    }

    /**
     * Distribution Engine Telemetry.
     */
    public function getAdminDistributionMonitoringProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();
        $totalLeads = (int) $this->getFilteredLeadsQuery($start, $end)->count();
        $assignedCount = (int) $this->getFilteredLeadsQuery($start, $end)->whereNotNull('assigned_to')->count();
        $unassignedCount = (int) $this->getFilteredLeadsQuery($start, $end)->whereNull('assigned_to')->count();

        $successRate = $totalLeads > 0 ? round(($assignedCount / $totalLeads) * 100, 1) : 100;

        return [
            'round_robin' => $assignedCount,
            'manual' => 0,
            'rule_based' => 0,
            'priority' => 0,
            'capacity' => 0,
            'unassigned' => $unassignedCount,
            'failed' => 0,
            'success_rate' => $successRate,
        ];
    }

    /**
     * Multi-Channel Notification Delivery Health.
     */
    public function getAdminNotificationMonitoringProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        [$start, $end] = $this->getDateBounds();

        $channels = ['whatsapp', 'sms', 'email', 'crm'];
        $results = [];
        $totalAll = 0;
        $deliveredAll = 0;

        foreach ($channels as $chan) {
            $stats = DB::table('notification_logs')
                ->where('channel', $chan)
                ->whereBetween('created_at', [$start, $end])
                ->selectRaw("
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending
                ")->first();

            $total = (int) ($stats->total ?? 0);
            $sent = (int) ($stats->sent ?? 0);
            $delivered = (int) ($stats->delivered ?? 0);
            $failed = (int) ($stats->failed ?? 0);
            $pending = (int) ($stats->pending ?? 0);
            $success = $total > 0 ? round((($sent + $delivered) / $total) * 100, 1) : 100;

            $totalAll += $total;
            $deliveredAll += ($sent + $delivered);

            $results[$chan] = [
                'channel' => $chan,
                'name' => match ($chan) {
                    'whatsapp' => 'WhatsApp Cloud API',
                    'sms' => 'SMS Gateway (DLT)',
                    'email' => 'Transactional Email',
                    'crm' => 'In-App CRM Alerts',
                },
                'total' => $total,
                'sent' => $sent,
                'delivered' => $delivered,
                'failed' => $failed,
                'pending' => $pending,
                'success_rate' => $success,
            ];
        }

        $overallRate = $totalAll > 0 ? round(($deliveredAll / $totalAll) * 100, 1) : 100;

        return [
            'channels' => $results,
            'overall_rate' => $overallRate,
            'total_delivered' => $deliveredAll,
        ];
    }

    /**
     * Recent Activities, SLA Breaches & Alerts stream across 6 distinct categories.
     */
    public function getAdminRecentActivitiesProperty(): array
    {
        abort_if(Lead::usesSalesPanel(), 403);
        // 1. Recently Received Leads
        $recentLeads = Lead::withoutGlobalScopes()
            ->with(['client.organization', 'leadSource', 'campaign'])
            ->latest()
            ->take(8)
            ->get();

        // 2. Upcoming Follow-ups (Real follow-up / site visit queue)
        $upcomingFollowups = Followup::with(['lead.project', 'lead.assignedTo', 'lead.client'])
            ->latest('due_at')
            ->take(8)
            ->get();

        if ($upcomingFollowups->isEmpty()) {
            $upcomingFollowups = Lead::withoutGlobalScopes()
                ->with(['client.organization', 'assignedTo'])
                ->whereIn('current_stage', ['site_visit', 'meeting', 'contacted', 'in_progress', 'followup'])
                ->latest('updated_at')
                ->take(8)
                ->get()
                ->map(function ($lead) {
                    return (object) [
                        'id' => $lead->id,
                        'lead' => $lead,
                        'due_at' => $lead->updated_at,
                        'note' => 'Client call and project discovery scheduled',
                        'status' => $lead->current_stage,
                    ];
                });
        }

        // 3. SLA Breached Leads
        $slaBreached = Lead::withoutGlobalScopes()
            ->with(['client', 'assignedTo'])
            ->whereNull('first_response_at')
            ->where('created_at', '<=', Carbon::now()->subMinutes(30))
            ->latest('created_at')
            ->take(8)
            ->get();

        // 4. Recent Credit Transactions
        $recentTransactions = CreditTransaction::with(['client.organization', 'lead'])
            ->latest('id')
            ->take(8)
            ->get();

        // 5. Replacement Claims
        $replacementClaims = LeadReplacement::with(['lead', 'requester'])
            ->latest()
            ->take(8)
            ->get();

        // 6. System Audit Logs
        $auditLogs = AuditLog::with('user')->latest()->take(8)->get();

        // 7. Low Balance Organizations
        $lowBalanceOrgs = Organization::with('users')->get()->filter(function ($org) {
            $bal = DB::table('client_wallets')->whereIn('client_id', $org->users->pluck('id'))->sum('balance');
            return $bal < 100;
        })->take(5);

        return [
            'recent_leads' => $recentLeads,
            'upcoming_followups' => $upcomingFollowups,
            'sla_breached' => $slaBreached,
            'transactions' => $recentTransactions,
            'replacements' => $replacementClaims,
            'audit_logs' => $auditLogs,
            'low_balance_orgs' => $lowBalanceOrgs,
        ];
    }

    /**
     * Export Complete Dashboard Performance Report to Excel using BaseStyledExport.
     */
    public function exportExcel()
    {
        return $this->exportDashboardReport();
    }

    /**
     * Export Complete Dashboard Performance Report using existing Excel export component.
     */
    public function exportDashboardReport()
    {
        [$start, $end] = $this->getDateBounds();
        $filename = 'LeadPanther_Dashboard_Report_' . Carbon::now()->format('Y-m-d_His') . '.xlsx';
        $periodString = $start->format('d M Y') . ' to ' . $end->format('d M Y');

        $leads = $this->getFilteredLeadsQuery($start, $end)
            ->with(['client', 'project', 'leadSource', 'assignedTo'])
            ->latest()
            ->limit(1000)
            ->get();

        $this->dispatch('toast', type: 'success', message: 'Dashboard Excel report generated — downloading now.');

        return Excel::download(
            new DashboardReportExport(
                kpis: $this->adminKpis,
                funnel: $this->adminFunnel,
                orgs: $this->adminOrgPerformance,
                projects: $this->adminProjectPerformance,
                leads: $leads,
                periodString: $periodString
            ),
            $filename
        );
    }

    // =========================================================================
    // FALLBACK HELPERS FOR NON-ADMIN ROLES (BUILDER, BROKER, SALES, PARTNER, CLIENT)
    // =========================================================================
    protected function getScopedLeadsQuery()
    {
        if (Lead::usesSalesPanel()) {
            return Lead::panelQuery();
        }
        $user = auth()->user();
        $query = Lead::withoutGlobalScope(ClientScope::class);

        if (!$user) {
            return $query;
        }

        switch ($this->role) {
            case 'builder':
                return $query->where(function ($q) use ($user) {
                    $q->where('client_id', $user->id);
                    if ($user->organization_id) {
                        $q->orWhere('client_id', $user->organization_id)
                          ->orWhereHas('client', fn($cq) => $cq->where('organization_id', $user->organization_id));
                    }
                });
            case 'broker':
                return $query->where(function ($q) use ($user) {
                    $q->where('assigned_to', $user->id)->orWhere('client_id', $user->id);
                });
            case 'partner':
                return $query->where(function ($q) use ($user) {
                    $q->where('assigned_to', $user->id);
                    if ($user->organization_id) {
                        $q->orWhereHas('assignedTo', fn($aq) => $aq->where('organization_id', $user->organization_id));
                    }
                });
            case 'sales':
                return $query->where('assigned_to', $user->id);
            case 'client':
                return $query->where('client_id', $user->id);
            case 'admin':
            default:
                return $query;
        }
    }

    public function getHeaderInfoProperty(): array
    {
        $user = auth()->user();
        $orgName = $user?->organization?->name;

        return match ($this->role) {
            'builder' => [
                'title' => 'Builder / Developer Dashboard',
                'subtitle' => $orgName ? "Portfolio performance, organization leads & credits for {$orgName}" : 'Portfolio performance, lead distribution & credit balance',
                'roleBadge' => 'Builder / Developer',
                'badgeClass' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            ],
            'broker' => [
                'title' => 'Broker Performance Dashboard',
                'subtitle' => 'My active buyer enquiries, scheduled site visits & personal credit wallet',
                'roleBadge' => 'Broker',
                'badgeClass' => 'bg-blue-50 text-blue-700 border-blue-200',
            ],
            'partner' => [
                'title' => 'Channel Partner Command Center',
                'subtitle' => $orgName ? "Agency lead pipeline & sub-agent productivity for {$orgName}" : 'Agency lead pipeline, sub-agent productivity & deal closures',
                'roleBadge' => 'Channel Partner',
                'badgeClass' => 'bg-purple-50 text-purple-700 border-purple-200',
            ],
            'sales' => [
                'title' => 'Sales Executive Workspace',
                'subtitle' => 'My assigned leads, urgent SLA response countdowns & daily call queue',
                'roleBadge' => 'Sales Executive',
                'badgeClass' => 'bg-amber-50 text-amber-700 border-amber-200',
            ],
            'client' => [
                'title' => 'Client Account Overview',
                'subtitle' => 'Project leads, replacement queue status & credit ledger',
                'roleBadge' => 'Client',
                'badgeClass' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            ],
            default => [
                'title' => 'Super Admin Command Centre',
                'subtitle' => 'Complete Lead Management Lifecycle, Distribution Telemetry & Credit Protection Workflow',
                'roleBadge' => 'Super Admin',
                'badgeClass' => 'bg-rose-50 text-rose-700 border-rose-200',
            ],
        };
    }

    public function getQuickActionsProperty(): array
    {
        return match ($this->role) {
            'builder' => [
                ['label' => 'My Leads', 'url' => route('leads.index'), 'icon' => 'leads', 'primary' => true],
                ['label' => 'Team Management', 'url' => route('builder.team'), 'icon' => 'team', 'primary' => false],
                ['label' => 'Replacement Requests', 'url' => route('replacements.client'), 'icon' => 'refresh', 'primary' => false],
            ],
            'broker' => [
                ['label' => 'My Buyer Leads', 'url' => route('leads.index'), 'icon' => 'leads', 'primary' => true],
                ['label' => 'Lead Credits', 'url' => route('credits.wallet'), 'icon' => 'wallet', 'primary' => false],
                ['label' => 'Performance Reports', 'url' => route('reports.index'), 'icon' => 'reports', 'primary' => false],
            ],
            'partner' => [
                ['label' => 'Partner Team', 'url' => route('partner.team'), 'icon' => 'team', 'primary' => true],
                ['label' => 'Agency Leads', 'url' => route('leads.index'), 'icon' => 'leads', 'primary' => false],
                ['label' => 'Performance Reports', 'url' => route('reports.index'), 'icon' => 'reports', 'primary' => false],
            ],
            'sales' => [
                ['label' => 'My Lead Kanban', 'url' => route('leads.index'), 'icon' => 'leads', 'primary' => true],
                ['label' => 'My Availability', 'url' => route('distribution.availability'), 'icon' => 'clock', 'primary' => false],
            ],
            'client' => [
                ['label' => 'My Leads', 'url' => route('leads.index'), 'icon' => 'leads', 'primary' => true],
                ['label' => 'Wallet & Credits', 'url' => route('credits.wallet'), 'icon' => 'wallet', 'primary' => false],
                ['label' => 'Replacements', 'url' => route('replacements.client'), 'icon' => 'replacements', 'primary' => false],
            ],
            default => [
                ['label' => '+ Register Client', 'url' => route('admin.organizations'), 'icon' => 'building', 'primary' => true],
                ['label' => 'Users & Roles', 'url' => route('admin.users'), 'icon' => 'users', 'primary' => false],
                ['label' => 'Credits Ledger', 'url' => route('admin.credits'), 'icon' => 'wallet', 'primary' => false],
                ['label' => 'Audit Logs', 'url' => route('admin.audit-logs'), 'icon' => 'shield', 'primary' => false],
            ],
        };
    }

    public function getRoleStatsProperty(): array
    {
        $user = auth()->user();
        $scopedQuery = $this->getScopedLeadsQuery();

        if ($this->role === 'builder') {
            $leadsToday = (clone $scopedQuery)->whereDate('created_at', today())->count();
            $userWallet = CreditWallet::where('client_id', $user?->id)->value('balance');
            if ($userWallet === null && $user?->organization_id) {
                $orgPrimaryUserId = User::where('organization_id', $user->organization_id)->orderBy('id')->value('id');
                $userWallet = CreditWallet::where('client_id', $orgPrimaryUserId)->value('balance') ?? 0;
            }
            $walletBalance = (int) ($userWallet ?? 0);
            $projectsCount = Project::withoutGlobalScope(ClientScope::class)
                ->where(function ($q) use ($user) {
                    $q->where('client_id', $user?->id);
                    if ($user?->organization_id) {
                        $q->orWhere('client_id', $user->organization_id)
                          ->orWhereHas('client', fn($cq) => $cq->where('organization_id', $user->organization_id));
                    }
                })->count();
            $bookingsCount = Booking::whereHas('lead', fn ($q) => $q->withoutGlobalScope(ClientScope::class)->where(function ($sub) use ($user) {
                $sub->where('client_id', $user?->id);
                if ($user?->organization_id) {
                    $sub->orWhere('client_id', $user->organization_id)
                        ->orWhereHas('client', fn($cq) => $cq->where('organization_id', $user->organization_id));
                }
            }))->count();

            return [
                ['title' => 'Org Leads Today', 'label' => 'Org Leads Today', 'value' => number_format($leadsToday), 'delta' => 'Today', 'isPositive' => true, 'icon' => 'users'],
                ['title' => 'Active Credits', 'label' => 'Active Credits', 'value' => number_format($walletBalance), 'delta' => 'Live', 'isPositive' => $walletBalance > 0, 'icon' => 'wallet'],
                ['title' => 'Active Projects', 'label' => 'Active Projects', 'value' => number_format($projectsCount), 'delta' => 'Portfolio', 'isPositive' => true, 'icon' => 'chart'],
                ['title' => 'Closed Bookings', 'label' => 'Closed Bookings', 'value' => number_format($bookingsCount), 'delta' => 'This month', 'isPositive' => true, 'icon' => 'check-circle'],
            ];
        }

        if ($this->role === 'broker') {
            $leadsToday = (clone $scopedQuery)->whereDate('created_at', today())->count();
            $walletBalance = (int) ($user?->wallet?->balance ?? 0);
            $siteVisits = (clone $scopedQuery)->where('current_stage', 'site_visit')->count();
            $closedDeals = (clone $scopedQuery)->whereIn('current_stage', ['booking', 'closed_won'])->count();

            return [
                ['title' => 'My Buyer Leads Today', 'label' => 'My Buyer Leads Today', 'value' => number_format($leadsToday), 'delta' => 'Live', 'isPositive' => true, 'icon' => 'users'],
                ['title' => 'Available Lead Credits', 'label' => 'Available Lead Credits', 'value' => number_format($walletBalance), 'delta' => 'Credits', 'isPositive' => $walletBalance > 0, 'icon' => 'wallet'],
                ['title' => 'Site Visits Scheduled', 'label' => 'Site Visits Scheduled', 'value' => number_format($siteVisits), 'delta' => 'Active', 'isPositive' => true, 'icon' => 'chart'],
                ['title' => 'Closed Bookings', 'label' => 'Closed Bookings', 'value' => number_format($closedDeals), 'delta' => 'Pipeline', 'isPositive' => true, 'icon' => 'check-circle'],
            ];
        }

        if ($this->role === 'partner') {
            $leadsToday = (clone $scopedQuery)->whereDate('created_at', today())->count();
            $agentsCount = $user?->organization_id ? User::where('organization_id', $user->organization_id)->count() : 1;
            $siteVisits = (clone $scopedQuery)->where('current_stage', 'site_visit')->count();
            $bookingsCount = (clone $scopedQuery)->whereIn('current_stage', ['booking', 'closed_won'])->count();

            return [
                ['title' => 'Agency Leads Today', 'label' => 'Agency Leads Today', 'value' => number_format($leadsToday), 'delta' => 'Today', 'isPositive' => true, 'icon' => 'users'],
                ['title' => 'Active Agents', 'label' => 'Active Agents', 'value' => number_format($agentsCount), 'delta' => 'Team', 'isPositive' => true, 'icon' => 'chart'],
                ['title' => 'Site Visits Pipeline', 'label' => 'Site Visits Pipeline', 'value' => number_format($siteVisits), 'delta' => 'Pipeline', 'isPositive' => true, 'icon' => 'alert-triangle'],
                ['title' => 'Total Bookings', 'label' => 'Total Bookings', 'value' => number_format($bookingsCount), 'delta' => 'Deals', 'isPositive' => true, 'icon' => 'check-circle'],
            ];
        }

        if ($this->role === 'sales') {
            $myLeadsToday = Lead::where('assigned_to', $user?->id)->whereDate('created_at', today())->count();
            $followupsPending = Lead::where('assigned_to', $user?->id)->whereIn('current_stage', ['new', 'contacted', 'in_progress'])->count();
            $slaCritical = Lead::where('assigned_to', $user?->id)->where('executive_response_due_at', '<', now())->where(fn ($q) => $q->whereNull('executive_first_response_at')->orWhereColumn('executive_first_response_at', '>', 'executive_response_due_at'))->count();
            $myBookings = Lead::where('assigned_to', $user?->id)->whereIn('current_stage', ['site_visit', 'booking', 'closed_won'])->count();

            return [
                ['title' => 'Assigned Leads Today', 'label' => 'Assigned Leads Today', 'value' => number_format($myLeadsToday), 'delta' => 'Assigned', 'isPositive' => true, 'icon' => 'users'],
                ['title' => 'Follow-ups Pending', 'label' => 'Follow-ups Pending', 'value' => number_format($followupsPending), 'delta' => 'Queue', 'isPositive' => $followupsPending === 0, 'icon' => 'chart'],
                ['title' => 'SLA Critical Leads', 'label' => 'SLA Critical Leads', 'value' => number_format($slaCritical), 'delta' => '< 15m timer', 'isPositive' => $slaCritical === 0, 'icon' => 'alert-triangle'],
                ['title' => 'My Conversions', 'label' => 'My Conversions', 'value' => number_format($myBookings), 'delta' => 'Deals', 'isPositive' => true, 'icon' => 'check-circle'],
            ];
        }

        // Super admin legacy 4-card fallback
        $newLeads = Lead::whereDate('created_at', today())->count();
        $activeCredits = (int) CreditWallet::sum('balance');
        $activeOrgs = Organization::where('status', 'active')->count();
        $slaBreaches = Lead::whereNull('first_response_at')
            ->where('created_at', '<=', now()->subMinutes(30))
            ->whereDate('created_at', today())
            ->count();

        return [
            ['title' => 'Platform Leads Today', 'label' => 'Platform Leads Today', 'value' => number_format($newLeads), 'delta' => 'Global', 'isPositive' => true, 'icon' => 'users'],
            ['title' => 'System Credits Supply', 'label' => 'System Credits Supply', 'value' => number_format($activeCredits), 'delta' => 'Circulation', 'isPositive' => true, 'icon' => 'wallet'],
            ['title' => 'Active Organizations', 'label' => 'Active Organizations', 'value' => number_format($activeOrgs), 'delta' => 'Clients', 'isPositive' => true, 'icon' => 'chart'],
            ['title' => 'Platform SLA Breaches', 'label' => 'Platform SLA Breaches', 'value' => number_format($slaBreaches), 'delta' => 'Today', 'isPositive' => $slaBreaches === 0, 'icon' => 'alert-triangle'],
        ];
    }

    public function getUpcomingEventsProperty(): array
    {
        $realLeads = $this->getScopedLeadsQuery()
            ->with(['project'])
            ->whereIn('current_stage', ['site_visit', 'meeting', 'contacted', 'new', 'in_progress'])
            ->latest('updated_at')
            ->take(5)
            ->get();

        if ($realLeads->isNotEmpty()) {
            return $realLeads->map(function ($lead) {
                return [
                    'title' => "Follow-up: {$lead->name}",
                    'project' => $lead->project?->name ?: 'General Project',
                    'type' => ucfirst(str_replace('_', ' ', $lead->current_stage)),
                    'due_time' => $lead->updated_at ? $lead->updated_at->diffForHumans() : 'Today',
                    'status' => $lead->current_stage ?: 'new',
                ];
            })->toArray();
        }

        return [];
    }

    public function getAuditLogsProperty(): array
    {
        if ($this->role === 'admin') {
            $logs = AuditLog::with('user')->latest()->take(8)->get();
            if ($logs->isNotEmpty()) {
                return $logs->map(function ($log) {
                    $userName = $log->user?->name ?: 'System';
                    $action = ucfirst(str_replace('_', ' ', $log->action));
                    return "{$userName} executed {$action} on {$log->subject_type} #{$log->subject_id}";
                })->toArray();
            }
        }

        $recentLeads = $this->getScopedLeadsQuery()->with(['project', 'assignedTo'])->latest()->take(8)->get();
        if ($recentLeads->isNotEmpty()) {
            return $recentLeads->map(function ($lead) {
                $assigned = $lead->assignedTo?->name ?: 'Unassigned';
                $stage = ucfirst(str_replace('_', ' ', $lead->current_stage));
                $projectName = $lead->project?->name ?: 'Project';
                return "Lead #{$lead->lead_code} ({$lead->name}) in {$projectName} • Stage: {$stage} • Assigned to {$assigned}";
            })->toArray();
        }

        return [];
    }

    public function openBuilderRechargeModal(): void
    {
        $this->builderRechargeAmount = 1000;
        $this->builderRechargeNote = '';
        $this->showBuilderRechargeModal = true;
    }

    public function closeBuilderRechargeModal(): void
    {
        $this->showBuilderRechargeModal = false;
    }

    public function openBuilderTlDrilldown(?int $tlId): void
    {
        $this->selectedBuilderTlId = $tlId;
    }

    public function closeBuilderTlDrilldown(): void
    {
        $this->selectedBuilderTlId = null;
    }

    public function openBuilderPartnerDrilldown(?int $partnerId): void
    {
        $this->selectedBuilderPartnerId = $partnerId;
    }

    public function closeBuilderPartnerDrilldown(): void
    {
        $this->selectedBuilderPartnerId = null;
    }

    public function submitBuilderRechargeRequest(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        $this->validate([
            'builderRechargeAmount' => 'required|integer|min:1|max:100000000',
            'builderRechargeNote' => 'nullable|string|max:500',
        ]);

        $clientId = $user->id;
        if ($user->organization_id) {
            $orgClient = Client::where('organization_id', $user->organization_id)->whereHas('wallet')->first();
            if ($orgClient) {
                $clientId = $orgClient->id;
            }
        }

        CreditWallet::firstOrCreate(['client_id' => $clientId], ['balance' => 0, 'opening_balance' => 0]);

        $existingPending = RechargeRequest::where('client_id', $clientId)
            ->where('status', 'pending')
            ->where('amount', (int) $this->builderRechargeAmount)
            ->exists();


        if ($existingPending) {
            $this->addError('builderRechargeAmount', 'A pending credit request for ' . number_format((int) $this->builderRechargeAmount) . ' credits was recently submitted. Please wait for Super Admin approval.');
            return;
        }

        RechargeRequest::create([
            'client_id' => $clientId,
            'package_id' => null,
            'amount' => (int) $this->builderRechargeAmount,
            'status' => 'pending',
            'reference_note' => $this->builderRechargeNote ?: 'Credit recharge request from Builder Dashboard',
            'requested_at' => now(),
        ]);

        $this->closeBuilderRechargeModal();
        $this->dispatch('toast', type: 'success', message: 'Recharge request submitted to Super Admin for approval.');
    }

    public function toggleAutoAssign(): void
    {
        $user = auth()->user();
        if (!$user?->hasRole('Super Admin') && !$user?->hasRole('super-admin')) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: Auto-distribution settings are centrally managed by Super Admin.');
            return;
        }

        if (!$user?->organization_id) return;

        $org = Organization::find($user->organization_id);
        if ($org) {
            $newVal = !$org->auto_assign_enabled;
            $org->update(['auto_assign_enabled' => $newVal]);
            $this->dispatch('toast', type: 'success', message: 'Automatic assignment ' . ($newVal ? 'enabled' : 'disabled') . '.');
        }
    }

    public function setDistributionMethod(string $method): void
    {
        $user = auth()->user();
        if (!$user?->hasRole('Super Admin') && !$user?->hasRole('super-admin')) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: Distribution rules are centrally configured by Super Admin.');
            return;
        }

        if (!$user?->organization_id) return;

        $org = Organization::find($user->organization_id);
        if ($org && in_array($method, ['round_robin', 'capacity', 'team', 'priority', 'manual'])) {
            $org->update(['distribution_method' => $method]);
            $this->dispatch('toast', type: 'success', message: 'Distribution method updated to ' . ucwords(str_replace('_', ' ', $method)) . '.');
        }
    }

    public function autoDistributeBuilderLeads(): void
    {
        abort_if(Lead::usesSalesPanel(), 403);
        $user = auth()->user();
        $orgId = $user?->organization_id;
        if (! $orgId) {
            return;
        }

        $unassigned = Lead::withoutGlobalScopes()
            ->whereNull('assigned_to')
            ->where(function ($q) use ($orgId) {
                $q->whereHas('client', fn($sq) => $sq->where('organization_id', $orgId))
                  ->orWhereHas('assignedTo', fn($sq) => $sq->where('organization_id', $orgId));
            })
            ->take(50)
            ->get();

        if ($unassigned->isEmpty()) {
            $this->dispatch('toast', type: 'info', message: 'No unassigned leads found in organization queue.');

            return;
        }

        $service = app(LeadDistributionService::class);
        $count = 0;
        foreach ($unassigned as $lead) {
            $res = $service->distribute($lead);
            if (!empty($res['assigned_user'])) {
                $count++;
            }
        }

        $this->dispatch('toast', type: 'success', message: "Auto-distributed {$count} lead(s) to active team members according to Super Admin configured rule.");
    }

    /**
     * Complete Builder / Developer Dashboard Data: 11 Operational Metrics, Team Assignment, Replacements & Visual Analytics.
     */
    public function getBuilderDashboardDataProperty(): array
    {
        $user = auth()->user();
        $orgId = $user?->organization_id;
        $org = $orgId ? Organization::find($orgId) : null;
        [$start, $end, $prevStart, $prevEnd, $periodLabel] = $this->getDateBounds();

        // 1. Organization Users & Clients
        $orgUsers = $orgId ? User::where('organization_id', $orgId)->get() : collect([$user]);
        $orgUserIds = $orgUsers->pluck('id')->toArray();

        // 2. Filtered Leads Query
        $baseQuery = Lead::panelQuery();

        // Current & Previous Period Queries
        $currQuery = (clone $baseQuery)->whereBetween('created_at', [$start, $end]);
        $prevQuery = (clone $baseQuery)->whereBetween('created_at', [$prevStart, $prevEnd]);

        // Filters applied
        if ($this->filterProjectId) {
            $currQuery->whereHas('campaign', fn($q) => $q->where('project_id', $this->filterProjectId));
            $prevQuery->whereHas('campaign', fn($q) => $q->where('project_id', $this->filterProjectId));
        }
        if ($this->filterTeamId) {
            $teamMembers = SalesTeamMember::where('sales_team_id', $this->filterTeamId)->pluck('user_id');
            $currQuery->whereIn('assigned_to', $teamMembers);
            $prevQuery->whereIn('assigned_to', $teamMembers);
        }
        if ($this->filterAssignedUserId) {
            $currQuery->where('assigned_to', $this->filterAssignedUserId);
            $prevQuery->where('assigned_to', $this->filterAssignedUserId);
        }
        if (\App\Support\LeadSourceVisibility::allowed() && $this->filterLeadSourceId) {
            $currQuery->where('lead_source_id', $this->filterLeadSourceId);
            $prevQuery->where('lead_source_id', $this->filterLeadSourceId);
        }
        if ($this->filterStatus) {
            if ($this->filterStatus === 'unassigned') {
                $currQuery->whereNull('assigned_to');
                $prevQuery->whereNull('assigned_to');
            } elseif ($this->filterStatus === 'assigned') {
                $currQuery->whereNotNull('assigned_to');
                $prevQuery->whereNotNull('assigned_to');
            } else {
                $currQuery->where(fn($q) => $q->where('status', $this->filterStatus)->orWhere('current_stage', $this->filterStatus));
                $prevQuery->where(fn($q) => $q->where('status', $this->filterStatus)->orWhere('current_stage', $this->filterStatus));
            }
        }

        // Aggregate Operational KPI values from actual database records
        $currStats = (clone $currQuery)->selectRaw("
            COUNT(*) as total_leads,
            COUNT(CASE WHEN current_stage IN ('new', 'lead_received') THEN 1 END) as new_leads,
            COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned_leads,
            COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned_leads,
            COUNT(CASE WHEN current_stage IN ('contacted', 'connected', 'interested', 'qualified', 'follow_up', 'meeting_scheduled', 'meeting', 'site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 END) as contacted_leads,
            COUNT(CASE WHEN current_stage IN ('interested', 'qualified', 'follow_up', 'meeting_scheduled', 'meeting', 'site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') OR lead_score >= 60 THEN 1 END) as qualified_leads,
            COUNT(CASE WHEN current_stage IN ('in_progress', 'contacted', 'connected', 'interested', 'negotiation', 'meeting') THEN 1 END) as in_progress_leads,
            COUNT(CASE WHEN current_stage IN ('site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 END) as site_visits_stage,
            COUNT(CASE WHEN current_stage IN ('negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 END) as negotiation_stage,
            COUNT(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 END) as bookings_stage,
            COUNT(CASE WHEN current_stage IN ('closed_won', 'won') THEN 1 END) as closed_won_leads
        ")->first();

        $prevStats = (clone $prevQuery)->selectRaw("
            COUNT(*) as total_leads,
            COUNT(CASE WHEN current_stage IN ('new', 'lead_received') THEN 1 END) as new_leads,
            COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned_leads,
            COUNT(CASE WHEN assigned_to IS NULL THEN 1 END) as unassigned_leads,
            COUNT(CASE WHEN current_stage IN ('in_progress', 'contacted', 'connected', 'interested', 'negotiation', 'meeting') THEN 1 END) as in_progress_leads,
            COUNT(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 END) as bookings_stage,
            COUNT(CASE WHEN current_stage IN ('closed_won', 'won') THEN 1 END) as closed_won_leads
        ")->first();

        $currLeadIds = (clone $currQuery)->pluck('id');
        $prevLeadIds = (clone $prevQuery)->pluck('id');

        // Operational counts
        $followupsDue = Followup::whereIn('lead_id', $currLeadIds)->where('status', 'pending')->where('due_at', '<=', now()->endOfDay())->count();

        $siteVisitsCount = SiteVisit::whereIn('lead_id', $currLeadIds)->count();
        $siteVisits = $siteVisitsCount > 0 ? $siteVisitsCount : (int) ($currStats->site_visits_stage ?? 0);

        $currBookingsQuery = Booking::whereIn('lead_id', $currLeadIds);
        $bookingsCount = (clone $currBookingsQuery)->count();
        $bookings = $bookingsCount > 0 ? $bookingsCount : (int) ($currStats->bookings_stage ?? 0);

        $prevBookingsCount = Booking::whereIn('lead_id', $prevLeadIds)->count();
        $prevBookings = $prevBookingsCount > 0 ? $prevBookingsCount : (int) ($prevStats->bookings_stage ?? 0);

        $bookingValue = (float) (clone $currBookingsQuery)->sum('booking_amount');
        $prevBookingValue = (float) Booking::whereIn('lead_id', $prevLeadIds)->sum('booking_amount');
        $bookingValueFormatted = $bookingValue > 0 ? LeadPropertyAndBudgetExtractor::formatShortBudget($bookingValue) : '₹0';

        $closedWon = (int) ($currStats->closed_won_leads ?? 0);
        $qualifiedLeads = (int) ($currStats->qualified_leads ?? 0);
        $contactedLeads = (int) ($currStats->contacted_leads ?? 0);
        $negotiationCount = max(
            (int) ($currStats->negotiation_stage ?? 0),
            Negotiation::whereIn('lead_id', $currLeadIds)->count()
        );

        $replacementRequests = LeadReplacement::whereIn('lead_id', $currLeadIds)->count();
        $approvedReplacements = LeadReplacement::whereIn('lead_id', $currLeadIds)->where('status', 'approved')->count();

        $totalLeads = (int) ($currStats->total_leads ?? 0);
        $prevTotalLeads = (int) ($prevStats->total_leads ?? 0);

        $convRate = $totalLeads > 0 ? round(($bookings / $totalLeads) * 100, 1) : 0.0;
        $prevConvRate = $prevTotalLeads > 0 ? round(($prevBookings / $prevTotalLeads) * 100, 1) : 0.0;
        $convRateDiff = round($convRate - $prevConvRate, 1);
        $convRateDelta = [
            'delta' => ($convRateDiff > 0 ? '+' : '') . $convRateDiff . '%',
            'isPositive' => $convRateDiff >= 0,
        ];

        // 3. Organization Credit Standing (Read-Only)
        $userWallet = CreditWallet::where('client_id', $user?->id)->value('balance');
        if ($userWallet === null && $orgId) {
            $orgPrimaryUserId = User::where('organization_id', $orgId)->orderBy('id')->value('id');
            $userWallet = CreditWallet::where('client_id', $orgPrimaryUserId)->value('balance') ?? 0;
        }
        $availableCredits = (int) ($userWallet ?? 0);

        $creditsConsumed = (int) CreditTransaction::where(function ($q) use ($orgUserIds, $baseQuery) {
            $q->whereIn('client_id', $orgUserIds)
              ->orWhereIn('lead_id', (clone $baseQuery)->pluck('id'));
        })
        ->whereIn('transaction_type', ['lead_consumption', 'deduct', 'reserve'])
        ->sum('credit_used');

        $totalLeadsAllTime = (clone $baseQuery)->count();
        $totalCredits = $availableCredits + $creditsConsumed;

        $recentRechargeRequests = RechargeRequest::where(function ($q) use ($orgUserIds, $user) {
            if (!empty($orgUserIds)) {
                $q->whereIn('client_id', $orgUserIds);
            } else {
                $q->where('client_id', $user?->id);
            }
        })
        ->latest('requested_at')
        ->take(5)
        ->get();

        $creditHistory = CreditTransaction::where(function ($q) use ($orgUserIds, $baseQuery) {
            $q->whereIn('client_id', $orgUserIds)
              ->orWhereIn('lead_id', (clone $baseQuery)->pluck('id'));
        })
        ->with('lead')
        ->latest('created_at')
        ->take(8)
        ->get();

        // 4. Team Performance Table (7 Required Operational Metrics)
        $activeMembers = $orgUsers->where('status', 'active');
        $memberStats = Lead::panelQuery()->whereIn('assigned_to', $activeMembers->pluck('id'))
            ->select('assigned_to')->selectRaw("COUNT(*) as assigned_leads,
                SUM(CASE WHEN current_stage IN ('contacted','connected') THEN 1 ELSE 0 END) as contacted_leads,
                SUM(CASE WHEN current_stage IN ('interested','qualified') OR lead_score >= 60 THEN 1 ELSE 0 END) as interested_leads,
                SUM(CASE WHEN current_stage = 'site_visit' THEN 1 ELSE 0 END) as site_visits,
                SUM(CASE WHEN current_stage = 'booking' THEN 1 ELSE 0 END) as bookings,
                SUM(CASE WHEN current_stage IN ('closed_won','won') THEN 1 ELSE 0 END) as closed_won")
            ->groupBy('assigned_to')->get()->keyBy('assigned_to');
        $teamPerformance = $activeMembers->map(function ($member) use ($memberStats) {
            $stats = $memberStats->get($member->id);
            $row = ['name' => $member->name, 'email' => $member->email];
            foreach (['assigned_leads','contacted_leads','interested_leads','site_visits','bookings','closed_won'] as $metric) $row[$metric] = (int) ($stats?->$metric ?? 0);
            return $row;
        })->sortByDesc('assigned_leads')->values();

        // 5. Monthly Trend Chart Data (6 Months)
        $trendMonths = collect(range(5, 0))->map(fn($i) => now()->subMonths($i));
        $monthlyLabels = $trendMonths->map(fn($m) => $m->format('M Y'))->toArray();
        $monthlyReceived = [];
        $monthlyAssigned = [];
        $monthlyConverted = [];

        foreach ($trendMonths as $m) {
            $monthlyReceived[] = (clone $baseQuery)->whereMonth('created_at', $m->month)->whereYear('created_at', $m->year)->count();
            $monthlyAssigned[] = (clone $baseQuery)->whereMonth('created_at', $m->month)->whereYear('created_at', $m->year)->whereNotNull('assigned_to')->count();
            $monthlyConverted[] = (clone $baseQuery)->whereMonth('created_at', $m->month)->whereYear('created_at', $m->year)->whereIn('current_stage', ['booking', 'closed_won', 'won'])->count();
        }

        // 6. Upcoming Follow-ups Widget Data
        $allOrgLeadIds = (clone $baseQuery)->pluck('id');
        $todaysFollowups = Followup::with(['lead.assignedTo', 'lead.campaign.project'])
            ->whereIn('lead_id', $allOrgLeadIds)
            ->whereDate('due_at', Carbon::today())
            ->latest('due_at')
            ->take(6)
            ->get();

        $upcomingFollowups = Followup::with(['lead.assignedTo', 'lead.campaign.project'])
            ->whereIn('lead_id', $allOrgLeadIds)
            ->where('due_at', '>', Carbon::today()->endOfDay())
            ->orderBy('due_at')
            ->take(6)
            ->get();

        $overdueFollowups = Followup::with(['lead.assignedTo', 'lead.campaign.project'])
            ->whereIn('lead_id', $allOrgLeadIds)
            ->where('due_at', '<', Carbon::today()->startOfDay())
            ->where('status', '!=', 'completed')
            ->latest('due_at')
            ->take(6)
            ->get();

        // 7. Direct Sales vs Channel Partner Performance Comparison
        $partnerUserIds = $orgUsers->filter(fn ($u) => $u->hasAnyRole(['Channel Partner', 'channel-partner', 'Broker', 'broker']))->pluck('id')->all();
        $partnerSourceIds = LeadSource::whereRaw('LOWER(name) LIKE ? OR LOWER(name) LIKE ? OR LOWER(name) LIKE ?', ['%partner%', '%broker%', '%channel%'])->pluck('id')->all();

        $isPartnerQuery = function ($q) use ($partnerUserIds, $partnerSourceIds) {
            $q->where(function ($sub) use ($partnerUserIds, $partnerSourceIds) {
                $sub->whereRaw('1 = 0');
                if (!empty($partnerUserIds)) {
                    $sub->orWhereIn('assigned_to', $partnerUserIds);
                }
                if (!empty($partnerSourceIds)) {
                    $sub->orWhereIn('lead_source_id', $partnerSourceIds);
                }
            });

            return $q;
        };

        $cpLeadIds = $isPartnerQuery(clone $currQuery)->pluck('id');
        $directLeadIds = $currLeadIds->diff($cpLeadIds)->values();

        $computeChannelStats = function ($leadIdsCollection) {
            if ($leadIdsCollection->isEmpty()) {
                return [
                    'leads' => 0, 'utilized' => 0, 'utilization_pct' => 0.0,
                    'site_visits' => 0, 'bookings' => 0, 'conv_rate' => 0.0,
                    'booking_value' => 0.0, 'booking_value_formatted' => '₹0',
                ];
            }
            $lCnt = $leadIdsCollection->count();
            $utilized = Lead::withoutGlobalScopes()->whereIn('id', $leadIdsCollection)
                ->whereNotIn('current_stage', ['new', 'lead_received', 'assigned'])
                ->count();
            $svCnt = SiteVisit::whereIn('lead_id', $leadIdsCollection)->count();
            if ($svCnt === 0) {
                $svCnt = Lead::withoutGlobalScopes()->whereIn('id', $leadIdsCollection)
                    ->whereIn('current_stage', ['site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won'])
                    ->count();
            }
            $bkCnt = Booking::whereIn('lead_id', $leadIdsCollection)->count();
            if ($bkCnt === 0) {
                $bkCnt = Lead::withoutGlobalScopes()->whereIn('id', $leadIdsCollection)
                    ->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])
                    ->count();
            }
            $bkVal = (float) Booking::whereIn('lead_id', $leadIdsCollection)->sum('booking_amount');

            return [
                'leads' => $lCnt,
                'utilized' => $utilized,
                'utilization_pct' => $lCnt > 0 ? round(($utilized / $lCnt) * 100, 1) : 0.0,
                'site_visits' => $svCnt,
                'bookings' => $bkCnt,
                'conv_rate' => $lCnt > 0 ? round(($bkCnt / $lCnt) * 100, 2) : 0.0,
                'booking_value' => $bkVal,
                'booking_value_formatted' => $bkVal > 0 ? LeadPropertyAndBudgetExtractor::formatShortBudget($bkVal) : '₹0',
            ];
        };

        $directChannelStats = $computeChannelStats($directLeadIds);
        $cpChannelStats = $computeChannelStats($cpLeadIds);
        $salesSplitTotal = $directChannelStats['bookings'] + $cpChannelStats['bookings'];
        $directChannelStats['count'] = $directChannelStats['bookings'];
        $directChannelStats['pct'] = $salesSplitTotal > 0 ? round(($directChannelStats['bookings'] / $salesSplitTotal) * 100) : 0;
        $cpChannelStats['count'] = $cpChannelStats['bookings'];
        $cpChannelStats['pct'] = $salesSplitTotal > 0 ? round(($cpChannelStats['bookings'] / $salesSplitTotal) * 100) : 0;

        // 8. Lead Panther Lead Distribution (Purchased, Delivered, Remaining, Direct vs CP, Campaigns)
        $deliveredTotalAll = $allOrgLeadIds->count();
        $remainingCapacity = $availableCredits;
        $purchasedLeadsTotal = $deliveredTotalAll + $remainingCapacity;
        $allocatedDirectAll = (clone $baseQuery)->whereNotNull('assigned_to')
            ->when(!empty($partnerUserIds), fn ($q) => $q->whereNotIn('assigned_to', $partnerUserIds))
            ->count();
        $allocatedCpAll = (clone $baseQuery)->where(function ($q) use ($partnerUserIds, $partnerSourceIds) {
            $q->whereRaw('1 = 0');
            if (!empty($partnerUserIds)) {
                $q->orWhereIn('assigned_to', $partnerUserIds);
            }
            if (!empty($partnerSourceIds)) {
                $q->orWhereIn('lead_source_id', $partnerSourceIds);
            }
        })->count();
        $unallocatedPoolAll = max(0, $deliveredTotalAll - $allocatedDirectAll - $allocatedCpAll);

        $campaignDistRows = (clone $currQuery)
            ->select('campaign_id')
            ->selectRaw('COUNT(*) as delivered_count')
            ->whereNotNull('campaign_id')
            ->groupBy('campaign_id')
            ->orderByDesc('delivered_count')
            ->take(5)
            ->get();
        $campaignModels = Campaign::withoutGlobalScopes()->with('project')->whereIn('id', $campaignDistRows->pluck('campaign_id'))->get()->keyBy('id');
        $campaignDistribution = $campaignDistRows->map(function ($row) use ($campaignModels) {
            $camp = $campaignModels->get($row->campaign_id);
            return [
                'id' => $row->campaign_id,
                'name' => $camp?->name ?? 'Campaign #' . $row->campaign_id,
                'project_name' => $camp?->project?->name ?? 'General',
                'delivered' => (int) $row->delivered_count,
            ];
        })->all();

        // 9. Lead Journey Funnel (6 Stages)
        $funnelPct = fn (int $cnt): float => $totalLeads > 0 ? round(($cnt / $totalLeads) * 100, $cnt > 0 && ($cnt / $totalLeads) * 100 < 10 ? 2 : 1) : 0.0;
        $leadFunnel = [
            ['label' => 'Leads Received', 'count' => $totalLeads, 'pct' => 100, 'url' => route('leads.index', ['statusFilter' => 'all']), 'color' => '#6366F1'],
            ['label' => 'Contacted', 'count' => $contactedLeads, 'pct' => $funnelPct($contactedLeads), 'url' => route('leads.index', ['statusFilter' => 'contacted']), 'color' => '#3B82F6'],
            ['label' => 'Qualified', 'count' => $qualifiedLeads, 'pct' => $funnelPct($qualifiedLeads), 'url' => route('leads.index', ['statusFilter' => 'qualified']), 'color' => '#06B6D4'],
            ['label' => 'Site Visit', 'count' => $siteVisits, 'pct' => $funnelPct($siteVisits), 'url' => route('leads.index', ['statusFilter' => 'site_visit']), 'color' => '#10B981'],
            ['label' => 'Negotiation', 'count' => $negotiationCount, 'pct' => $funnelPct($negotiationCount), 'url' => route('leads.index', ['statusFilter' => 'negotiation']), 'color' => '#F59E0B'],
            ['label' => 'Booking', 'count' => $bookings, 'pct' => $funnelPct($bookings), 'url' => route('leads.index', ['statusFilter' => 'booking']), 'color' => '#F97316'],
        ];

        // 10. Lead Source Performance
        $sourceDots = ['#2563EB', '#10B981', '#8B5CF6', '#F97316', '#EC4899', '#06B6D4'];
        $sourceRows = (clone $currQuery)
            ->select('lead_source_id')
            ->selectRaw("COUNT(*) as leads_count")
            ->selectRaw("SUM(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as bookings_count")
            ->groupBy('lead_source_id')
            ->orderByDesc('leads_count')
            ->get();
        $sourceNames = LeadSource::whereIn('id', $sourceRows->pluck('lead_source_id')->filter())->pluck('name', 'id');
        $leadSourcePerformance = $sourceRows->values()->take(5)->map(function ($row, $idx) use ($sourceNames, $sourceDots) {
            $leadsCnt = (int) $row->leads_count;
            $bookingsCnt = (int) $row->bookings_count;
            $name = $row->lead_source_id ? ($sourceNames[$row->lead_source_id] ?? 'Other') : 'Direct / Unattributed';
            return [
                'id' => $row->lead_source_id,
                'name' => ucwords(str_replace('_', ' ', $name)),
                'color' => $sourceDots[$idx % count($sourceDots)],
                'leads' => $leadsCnt,
                'bookings' => $bookingsCnt,
                'conv_rate' => $leadsCnt > 0 ? round(($bookingsCnt / $leadsCnt) * 100, 2) : 0.0,
            ];
        })->all();

        // 11. Direct Sales Team Performance (TLs + Executives + Drill-down)
        $orgTeams = SalesTeam::with(['leader', 'members.user'])
            ->where(function ($q) use ($orgId, $user) {
                $q->whereRaw('1 = 0');
                if ($orgId) {
                    $q->orWhere(fn ($sq) => $sq->where('ownable_type', Organization::class)->where('ownable_id', $orgId));
                }
                if ($user) {
                    $q->orWhere(fn ($sq) => $sq->where('ownable_type', User::class)->where('ownable_id', $user->id));
                }
            })
            ->get();

        $avatarColors = ['bg-blue-100 text-blue-700', 'bg-indigo-100 text-indigo-700', 'bg-emerald-100 text-emerald-700', 'bg-purple-100 text-purple-700', 'bg-amber-100 text-amber-700'];
        $directTeamRows = [];
        $totalTls = 0;
        $totalExecs = 0;
        $directTeamLeads = 0;
        $directTeamBookings = 0;

        if ($orgTeams->isNotEmpty()) {
            $totalTls = $orgTeams->pluck('leader_id')->filter()->unique()->count() ?: $orgTeams->count();
            $allMemberIds = $orgTeams->flatMap(fn ($t) => $t->members->where('is_active', true)->pluck('user_id'))->unique()->values();
            $totalExecs = $allMemberIds->count();

            $teamLeadStats = (clone $currQuery)
                ->select('assigned_to')
                ->selectRaw("COUNT(*) as leads_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as site_visits_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as bookings_count")
                ->whereNotNull('assigned_to')
                ->groupBy('assigned_to')
                ->get()
                ->keyBy('assigned_to');

            foreach ($orgTeams->take(5) as $idx => $t) {
                $memberIds = $t->members->where('is_active', true)->pluck('user_id')->push($t->leader_id)->filter()->unique();
                $tLeads = $memberIds->sum(fn ($uid) => (int) ($teamLeadStats->get($uid)?->leads_count ?? 0));
                $tVisits = $memberIds->sum(fn ($uid) => (int) ($teamLeadStats->get($uid)?->site_visits_count ?? 0));
                $tBookings = $memberIds->sum(fn ($uid) => (int) ($teamLeadStats->get($uid)?->bookings_count ?? 0));
                $tlName = $t->leader?->name ?? $t->name;
                $parts = preg_split('/\s+/', trim($tlName));
                $initials = strtoupper(substr($parts[0] ?? 'T', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'L'), 0, 1));

                $directTeamLeads += $tLeads;
                $directTeamBookings += $tBookings;

                $directTeamRows[] = [
                    'id' => $t->leader_id ?: $t->id,
                    'team_id' => $t->id,
                    'name' => $tlName,
                    'initials' => $initials,
                    'avatar_class' => $avatarColors[$idx % count($avatarColors)],
                    'team_size' => $t->members->where('is_active', true)->count(),
                    'leads' => $tLeads,
                    'site_visits' => $tVisits,
                    'bookings' => $tBookings,
                    'conv_rate' => $tLeads > 0 ? round(($tBookings / $tLeads) * 100, 2) : 0.0,
                ];
            }
        } else {
            $directMembers = $activeMembers->reject(fn ($m) => in_array($m->id, $partnerUserIds))->values();
            $totalTls = $directMembers->filter(fn ($m) => $m->hasAnyRole(['Team Leader', 'team-leader']))->count();
            $totalExecs = $directMembers->count();
            $currMemberStats = (clone $currQuery)->whereIn('assigned_to', $directMembers->pluck('id'))
                ->select('assigned_to')
                ->selectRaw("COUNT(*) as leads_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as site_visits_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as bookings_count")
                ->groupBy('assigned_to')
                ->get()
                ->keyBy('assigned_to');

            foreach ($directMembers->take(5) as $idx => $m) {
                $st = $currMemberStats->get($m->id);
                $mLeads = (int) ($st?->leads_count ?? 0);
                $mVisits = (int) ($st?->site_visits_count ?? 0);
                $mBookings = (int) ($st?->bookings_count ?? 0);
                $parts = preg_split('/\s+/', trim($m->name));
                $initials = strtoupper(substr($parts[0] ?? 'U', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'S'), 0, 1));
                $directTeamLeads += $mLeads;
                $directTeamBookings += $mBookings;

                $directTeamRows[] = [
                    'id' => $m->id,
                    'team_id' => null,
                    'name' => $m->name,
                    'initials' => $initials,
                    'avatar_class' => $avatarColors[$idx % count($avatarColors)],
                    'team_size' => 1,
                    'leads' => $mLeads,
                    'site_visits' => $mVisits,
                    'bookings' => $mBookings,
                    'conv_rate' => $mLeads > 0 ? round(($mBookings / $mLeads) * 100, 2) : 0.0,
                ];
            }
        }
        $directTeamConv = $directTeamLeads > 0 ? round(($directTeamBookings / $directTeamLeads) * 100, 2) : 0.0;

        // TL Drill-down Executives Performance
        $tlDrilldown = null;
        if ($this->selectedBuilderTlId) {
            $selectedTeam = $orgTeams->first(fn ($t) => $t->leader_id === $this->selectedBuilderTlId || $t->id === $this->selectedBuilderTlId);
            $execIds = $selectedTeam
                ? $selectedTeam->members->where('is_active', true)->pluck('user_id')->push($selectedTeam->leader_id)->filter()->unique()
                : collect([$this->selectedBuilderTlId]);
            $execUsers = User::whereIn('id', $execIds)->get();
            $execRows = $execUsers->map(function ($eu) use ($currQuery) {
                $eQuery = (clone $currQuery)->where('assigned_to', $eu->id);
                $eLeadIds = (clone $eQuery)->pluck('id');
                $eLeads = $eLeadIds->count();
                $eContacted = (clone $eQuery)->whereNotIn('current_stage', ['new', 'lead_received', 'assigned'])->count();
                $eQualified = (clone $eQuery)->where(fn ($q) => $q->whereIn('current_stage', ['interested', 'qualified', 'follow_up', 'meeting_scheduled', 'site_visit', 'negotiation', 'booking', 'closed_won', 'won'])->orWhere('lead_score', '>=', 60))->count();
                $eCalls = LeadCall::whereIn('lead_id', $eLeadIds)->count();
                $ePendingFu = Followup::whereIn('lead_id', $eLeadIds)->where('status', 'pending')->count();
                $eVisits = SiteVisit::whereIn('lead_id', $eLeadIds)->count() ?: (clone $eQuery)->whereIn('current_stage', ['site_visit', 'negotiation', 'booking', 'closed_won', 'won'])->count();
                $eBookings = Booking::whereIn('lead_id', $eLeadIds)->count() ?: (clone $eQuery)->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
                $eValue = (float) Booking::whereIn('lead_id', $eLeadIds)->sum('booking_amount');

                return [
                    'id' => $eu->id,
                    'name' => $eu->name,
                    'leads' => $eLeads,
                    'contacted' => $eContacted,
                    'qualified' => $eQualified,
                    'calls' => $eCalls,
                    'pending_followups' => $ePendingFu,
                    'site_visits' => $eVisits,
                    'bookings' => $eBookings,
                    'booking_value_formatted' => $eValue > 0 ? LeadPropertyAndBudgetExtractor::formatShortBudget($eValue) : '₹0',
                    'conv_rate' => $eLeads > 0 ? round(($eBookings / $eLeads) * 100, 2) : 0.0,
                ];
            })->all();

            $tlDrilldown = [
                'title' => $selectedTeam ? ($selectedTeam->leader?->name ?? $selectedTeam->name) : (User::find($this->selectedBuilderTlId)?->name ?? 'Team Leader'),
                'executives' => $execRows,
            ];
        }

        // 12. Channel Partner Performance + Drill-down
        $cpRecords = $orgId ? ChannelPartner::where('organization_id', $orgId)->where('status', 'active')->get() : collect();
        $partnerUsers = $orgUsers->filter(fn ($u) => in_array($u->id, $partnerUserIds))->values();
        $cpRows = [];
        $cpLeadsTotal = 0;
        $cpBookingsTotal = 0;

        if ($partnerUsers->isNotEmpty()) {
            $cpStats = (clone $currQuery)->whereIn('assigned_to', $partnerUsers->pluck('id'))
                ->select('assigned_to')
                ->selectRaw("COUNT(*) as leads_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as site_visits_count")
                ->selectRaw("SUM(CASE WHEN current_stage IN ('booking', 'payment_received', 'closed_won', 'won') THEN 1 ELSE 0 END) as bookings_count")
                ->groupBy('assigned_to')
                ->get()
                ->keyBy('assigned_to');

            foreach ($partnerUsers->take(5) as $pu) {
                $st = $cpStats->get($pu->id);
                $lCnt = (int) ($st?->leads_count ?? 0);
                $vCnt = (int) ($st?->site_visits_count ?? 0);
                $bCnt = (int) ($st?->bookings_count ?? 0);
                $cpLeadsTotal += $lCnt;
                $cpBookingsTotal += $bCnt;
                $cpRows[] = [
                    'id' => $pu->id,
                    'type' => 'user',
                    'name' => $pu->name,
                    'leads' => $lCnt,
                    'site_visits' => $vCnt,
                    'bookings' => $bCnt,
                    'conv_rate' => $lCnt > 0 ? round(($bCnt / $lCnt) * 100, 2) : 0.0,
                ];
            }
        } elseif ($cpRecords->isNotEmpty()) {
            foreach ($cpRecords->take(5) as $cp) {
                $cpQuery = (clone $currQuery)->when($cp->project_id, fn ($q) => $q->whereHas('campaign', fn ($cq) => $cq->where('project_id', $cp->project_id)));
                if (!empty($partnerSourceIds)) {
                    $cpQuery->whereIn('lead_source_id', $partnerSourceIds);
                }
                $lCnt = (clone $cpQuery)->count();
                $vCnt = (clone $cpQuery)->whereIn('current_stage', ['site_visit', 'negotiation', 'proposal', 'booking', 'payment_received', 'closed_won', 'won'])->count();
                $bCnt = (clone $cpQuery)->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
                $cpLeadsTotal += $lCnt;
                $cpBookingsTotal += $bCnt;
                $cpRows[] = [
                    'id' => $cp->id,
                    'type' => 'firm',
                    'name' => $cp->name,
                    'leads' => $lCnt,
                    'site_visits' => $vCnt,
                    'bookings' => $bCnt,
                    'conv_rate' => $lCnt > 0 ? round(($bCnt / $lCnt) * 100, 2) : 0.0,
                ];
            }
        }
        $activePartnersCount = max($cpRecords->count(), $partnerUsers->count());
        $cpConv = $cpLeadsTotal > 0 ? round(($cpBookingsTotal / $cpLeadsTotal) * 100, 2) : 0.0;

        $partnerDrilldown = null;
        if ($this->selectedBuilderPartnerId) {
            $selectedRow = collect($cpRows)->firstWhere('id', $this->selectedBuilderPartnerId);
            $partnerDrilldown = [
                'name' => $selectedRow['name'] ?? 'Channel Partner',
                'leads' => $selectedRow['leads'] ?? 0,
                'site_visits' => $selectedRow['site_visits'] ?? 0,
                'bookings' => $selectedRow['bookings'] ?? 0,
                'conv_rate' => $selectedRow['conv_rate'] ?? 0.0,
            ];
        }

        // 13. Lead Quality & Feedback Control (Direct Sales vs Channel Partners)
        $buildQualityBreakdown = function ($leadIdsCollection) {
            $total = $leadIdsCollection->count();
            if ($total === 0) {
                return [
                    'total' => 0, 'positive' => 0, 'negative' => 0, 'call_response' => 0,
                    'invalid' => 0, 'not_received' => 0, 'feedback_rate_pct' => 0.0, 'utilization_pct' => 0.0,
                ];
            }
            $feedbacks = LeadQualityFeedback::whereIn('lead_id', $leadIdsCollection)->get();
            $feedbackedLeadIds = $feedbacks->pluck('lead_id')->unique();
            $counts = ['positive' => 0, 'negative' => 0, 'call_response' => 0, 'invalid' => 0];
            foreach ($feedbacks->groupBy('lead_id') as $leadFb) {
                $latest = $leadFb->sortByDesc('id')->first();
                $cat = $latest->category ?? LeadQualityCatalog::category((string) $latest->type) ?? 'call_response';
                if (isset($counts[$cat])) {
                    $counts[$cat]++;
                }
            }
            $notReceived = max(0, $total - $feedbackedLeadIds->count());
            $utilized = Lead::withoutGlobalScopes()->whereIn('id', $leadIdsCollection)
                ->whereNotIn('current_stage', ['new', 'lead_received', 'assigned'])
                ->count();

            return [
                'total' => $total,
                'positive' => $counts['positive'],
                'negative' => $counts['negative'],
                'call_response' => $counts['call_response'],
                'invalid' => $counts['invalid'],
                'not_received' => $notReceived,
                'feedback_rate_pct' => round(($feedbackedLeadIds->count() / $total) * 100, 1),
                'utilization_pct' => round(($utilized / $total) * 100, 1),
            ];
        };

        $qualityOverview = [
            'direct' => $buildQualityBreakdown($directLeadIds),
            'channel_partner' => $buildQualityBreakdown($cpLeadIds),
        ];

        // 14. Project-wise Performance (with Inventory, Direct vs CP, Campaigns & Quality)
        $orgProjectsQuery = Project::whereIn('client_id', $orgUserIds ?: [$user?->id]);
        if ($this->filterProjectId) {
            $orgProjectsQuery->where('id', $this->filterProjectId);
        }
        $orgProjects = $orgProjectsQuery->orderBy('name')->get();
        $projectPerformance = $orgProjects->map(function ($proj) use ($currQuery, $cpLeadIds) {
            $pQuery = (clone $currQuery)->whereHas('campaign', fn ($cq) => $cq->where('project_id', $proj->id));
            $pLeads = (clone $pQuery)->count();
            $pLeadIds = (clone $pQuery)->pluck('id');
            $pBookingsCount = Booking::whereIn('lead_id', $pLeadIds)->count();
            if ($pBookingsCount === 0) {
                $pBookingsCount = (clone $pQuery)->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
            }
            $pCpLeadIds = $pLeadIds->intersect($cpLeadIds);
            $pDirectLeadIds = $pLeadIds->diff($pCpLeadIds);
            $pCpBookings = Booking::whereIn('lead_id', $pCpLeadIds)->count()
                ?: Lead::withoutGlobalScopes()->whereIn('id', $pCpLeadIds)->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
            $pDirectBookings = max(0, $pBookingsCount - $pCpBookings);

            $pValue = (float) Booking::whereIn('lead_id', $pLeadIds)->sum('booking_amount');

            $unitCounts = ProjectUnit::where('project_id', $proj->id)
                ->selectRaw("
                    SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available_units,
                    SUM(CASE WHEN status = 'booked' THEN 1 ELSE 0 END) as booked_units,
                    SUM(CASE WHEN status = 'sold' THEN 1 ELSE 0 END) as sold_units
                ")->first();

            $campaignsCount = Campaign::withoutGlobalScopes()->where('project_id', $proj->id)->where('status', 'active')->count();
            $qualityIssues = LeadQualityFeedback::whereIn('lead_id', $pLeadIds)->where('category', 'invalid')->count()
                ?: LeadReplacement::whereIn('lead_id', $pLeadIds)->count();

            return [
                'id' => $proj->id,
                'name' => $proj->name,
                'location' => $proj->location ?? '',
                'leads' => $pLeads,
                'bookings' => $pBookingsCount,
                'direct_bookings' => $pDirectBookings,
                'cp_bookings' => $pCpBookings,
                'inventory' => [
                    'available' => (int) ($unitCounts?->available_units ?? 0),
                    'booked' => (int) ($unitCounts?->booked_units ?? 0),
                    'sold' => (int) ($unitCounts?->sold_units ?? 0),
                ],
                'campaigns_count' => $campaignsCount,
                'quality_issues' => $qualityIssues,
                'value' => $pValue,
                'value_formatted' => $pValue > 0 ? LeadPropertyAndBudgetExtractor::formatShortBudget($pValue) : '₹0',
                'conv_rate' => $pLeads > 0 ? round(($pBookingsCount / $pLeads) * 100, 2) : 0.0,
            ];
        })->sortByDesc('leads')->take(5)->values()->all();

        // 15. Lead Trend & Bookings (Bucketed across selected date range)
        $trendDays = max(1, (int) $start->diffInDays($end) + 1);
        $trendLabels = [];
        $trendLeads = [];
        $trendSiteVisits = [];
        $trendBookings = [];

        if ($trendDays <= 14) {
            for ($d = 0; $d < $trendDays; $d++) {
                $day = (clone $start)->addDays($d);
                $trendLabels[] = $day->format('j M');
                $dayLeadIds = (clone $currQuery)->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->pluck('id');
                $trendLeads[] = $dayLeadIds->count();
                $sv = SiteVisit::whereIn('lead_id', $dayLeadIds)->count();
                $trendSiteVisits[] = $sv > 0 ? $sv : (clone $currQuery)->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->whereIn('current_stage', ['site_visit', 'negotiation', 'booking', 'closed_won', 'won'])->count();
                $bk = Booking::whereIn('lead_id', $dayLeadIds)->count();
                $trendBookings[] = $bk > 0 ? $bk : (clone $currQuery)->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
            }
        } else {
            $bucketSize = max(3, (int) ceil($trendDays / 10));
            $cursor = (clone $start)->startOfDay();
            while ($cursor->lte($end)) {
                $bucketEnd = (clone $cursor)->addDays($bucketSize - 1)->endOfDay();
                if ($bucketEnd->gt($end)) {
                    $bucketEnd = (clone $end)->endOfDay();
                }
                $trendLabels[] = $cursor->format('j M');
                $bLeadIds = (clone $currQuery)->whereBetween('created_at', [$cursor, $bucketEnd])->pluck('id');
                $trendLeads[] = $bLeadIds->count();
                $sv = SiteVisit::whereIn('lead_id', $bLeadIds)->count();
                $trendSiteVisits[] = $sv > 0 ? $sv : (clone $currQuery)->whereBetween('created_at', [$cursor, $bucketEnd])->whereIn('current_stage', ['site_visit', 'negotiation', 'booking', 'closed_won', 'won'])->count();
                $bk = Booking::whereIn('lead_id', $bLeadIds)->count();
                $trendBookings[] = $bk > 0 ? $bk : (clone $currQuery)->whereBetween('created_at', [$cursor, $bucketEnd])->whereIn('current_stage', ['booking', 'payment_received', 'closed_won', 'won'])->count();
                $cursor->addDays($bucketSize);
            }
        }

        // 16. Actionable Alerts (Dynamic Counts)
        $qualifiedNoFollowup = (clone $baseQuery)
            ->whereIn('current_stage', ['qualified', 'interested', 'follow_up'])
            ->where('updated_at', '<', now()->subDays(3))
            ->whereDoesntHave('followups', fn ($fq) => $fq->where('created_at', '>=', now()->subDays(3)))
            ->count();

        $siteVisitPending = SiteVisit::whereIn('lead_id', $allOrgLeadIds)
            ->where(fn ($q) => $q->whereNull('attendance')->orWhere('attendance', 'pending')->orWhere('attendance', 'scheduled'))
            ->count();
        if ($siteVisitPending === 0) {
            $siteVisitPending = (clone $baseQuery)->where('current_stage', 'site_visit')->count();
        }

        $negotiationStuck = (clone $baseQuery)
            ->whereIn('current_stage', ['negotiation', 'proposal'])
            ->where('updated_at', '<', now()->subDays(7))
            ->count();

        $lowConvPartners = collect($cpRows)->filter(fn ($cp) => $cp['leads'] > 0 && $cp['conv_rate'] < 1.0)->count();
        $tlsBelowTarget = collect($directTeamRows)->filter(fn ($tl) => $tl['leads'] > 0 && $tl['conv_rate'] < 2.0)->count();

        // 17. Upcoming & Due (Dynamic Counts)
        $upcomingSiteVisits = SiteVisit::whereIn('lead_id', $allOrgLeadIds)
            ->where('visit_date', '>=', Carbon::today()->startOfDay())
            ->count();

        $followupsDueTodayCount = Followup::whereIn('lead_id', $allOrgLeadIds)
            ->whereDate('due_at', Carbon::today())
            ->where('status', '!=', 'completed')
            ->count();

        $overdueFollowupsCount = Followup::whereIn('lead_id', $allOrgLeadIds)
            ->where('due_at', '<', Carbon::today()->startOfDay())
            ->where('status', '!=', 'completed')
            ->count();

        $pendingCreditRequestsCount = RechargeRequest::whereIn('client_id', $orgUserIds ?: [$user?->id])
            ->where('status', 'pending')
            ->count();

        $campaignsWithQualityIssues = LeadQualityFeedback::whereIn('lead_id', $allOrgLeadIds)
            ->distinct('lead_id')
            ->count('lead_id');
        if ($campaignsWithQualityIssues === 0) {
            $campaignsWithQualityIssues = LeadReplacement::whereIn('lead_id', $allOrgLeadIds)->where('status', 'pending')->count();
        }

        return [
            'organization' => $org,
            'kpis' => [
                'total_leads' => ['value' => $totalLeads, 'delta' => $this->calculateDelta($totalLeads, $prevTotalLeads)],
                'qualified_leads' => ['value' => $qualifiedLeads, 'pct' => $funnelPct($qualifiedLeads)],
                'new_leads' => ['value' => (int) ($currStats->new_leads ?? 0), 'delta' => $this->calculateDelta((int) ($currStats->new_leads ?? 0), (int) ($prevStats->new_leads ?? 0))],
                'unassigned_leads' => ['value' => (int) ($currStats->unassigned_leads ?? 0), 'delta' => null],
                'assigned_leads' => ['value' => (int) ($currStats->assigned_leads ?? 0), 'delta' => $this->calculateDelta((int) ($currStats->assigned_leads ?? 0), (int) ($prevStats->assigned_leads ?? 0))],
                'in_progress_leads' => ['value' => (int) ($currStats->in_progress_leads ?? 0), 'delta' => $this->calculateDelta((int) ($currStats->in_progress_leads ?? 0), (int) ($prevStats->in_progress_leads ?? 0))],
                'followups_due' => ['value' => $followupsDue, 'delta' => null],
                'site_visits' => ['value' => $siteVisits, 'pct' => $funnelPct($siteVisits)],
                'bookings' => ['value' => $bookings, 'pct' => $funnelPct($bookings)],
                'booking_value' => ['value' => $bookingValue, 'formatted' => $bookingValueFormatted, 'delta' => $this->calculateDelta($bookingValue, $prevBookingValue)],
                'conversion_rate' => ['value' => $convRate, 'formatted' => $convRate . '%', 'delta' => $convRateDelta],
                'closed_won' => ['value' => $closedWon, 'delta' => $this->calculateDelta($closedWon, (int) ($prevStats->closed_won_leads ?? 0))],
                'replacement_requests' => ['value' => $replacementRequests, 'delta' => null],
            ],
            'sales_split' => [
                'total_bookings' => $bookings,
                'direct' => $directChannelStats,
                'channel_partner' => $cpChannelStats,
            ],
            'lead_distribution' => [
                'purchased_leads' => $purchasedLeadsTotal,
                'total_delivered' => $deliveredTotalAll,
                'remaining_leads' => $remainingCapacity,
                'allocated_direct' => $allocatedDirectAll,
                'allocated_cp' => $allocatedCpAll,
                'unallocated_pool' => $unallocatedPoolAll,
                'by_campaign' => $campaignDistribution,
            ],
            'funnel' => $leadFunnel,
            'source_performance' => $leadSourcePerformance,
            'direct_team' => [
                'summary' => [
                    'tls' => $totalTls,
                    'executives' => $totalExecs,
                    'leads' => $directTeamLeads,
                    'bookings' => $directTeamBookings,
                    'conv_rate' => $directTeamConv,
                ],
                'rows' => $directTeamRows,
                'drilldown' => $tlDrilldown,
            ],
            'channel_partners' => [
                'summary' => [
                    'active_partners' => $activePartnersCount,
                    'leads_assigned' => $cpLeadsTotal,
                    'bookings' => $cpBookingsTotal,
                    'conv_rate' => $cpConv,
                ],
                'rows' => $cpRows,
                'drilldown' => $partnerDrilldown,
            ],
            'quality_overview' => $qualityOverview,
            'project_performance' => $projectPerformance,
            'trend_chart' => [
                'labels' => $trendLabels,
                'leads' => $trendLeads,
                'site_visits' => $trendSiteVisits,
                'bookings' => $trendBookings,
            ],
            'actionable_alerts' => [
                'qualified_no_followup' => $qualifiedNoFollowup,
                'site_visit_pending' => $siteVisitPending,
                'negotiation_stuck' => $negotiationStuck,
                'low_conv_partners' => $lowConvPartners,
                'tls_below_target' => $tlsBelowTarget,
            ],
            'upcoming_due' => [
                'upcoming_site_visits' => $upcomingSiteVisits,
                'followups_due_today' => $followupsDueTodayCount,
                'overdue_followups' => $overdueFollowupsCount,
                'pending_credit_requests' => $pendingCreditRequestsCount,
                'campaigns_quality_issues' => $campaignsWithQualityIssues,
            ],
            'credits' => ($org?->show_builder_credit_balance ?? true) ? [
                'available_credits' => $availableCredits,
                'total_credits' => $totalCredits,
                'credits_consumed' => $creditsConsumed,
                'total_leads_received' => $totalLeadsAllTime,
                'history' => $creditHistory,
                'recent_requests' => $recentRechargeRequests,
            ] : [],
            'team_performance' => $teamPerformance,
            'monthly_trend' => [
                'labels' => $monthlyLabels,
                'received' => $monthlyReceived,
                'assigned' => $monthlyAssigned,
                'converted' => $monthlyConverted,
            ],
            'followups' => [
                'today' => $todaysFollowups,
                'upcoming' => $upcomingFollowups,
                'overdue' => $overdueFollowups,
            ],
        ];
    }

    protected function buildBuilderTrendData($baseQuery, Carbon $start, Carbon $end): array
    {
        $days = max(1, (int) $start->diffInDays($end));
        $labels = [];
        $received = [];
        $assigned = [];
        $credits = [];

        if ($this->trendInterval === 'monthly' || $days > 60) {
            $periods = collect(range(min(6, (int) ($days / 30)), 0))->map(fn($i) => now()->subMonths($i));
            foreach ($periods as $p) {
                $labels[] = $p->format('M Y');
                $received[] = (clone $baseQuery)->whereMonth('created_at', $p->month)->whereYear('created_at', $p->year)->count();
                $assigned[] = (clone $baseQuery)->whereMonth('created_at', $p->month)->whereYear('created_at', $p->year)->whereNotNull('assigned_to')->count();
                $credits[] = (int) CreditTransaction::whereIn('transaction_type', ['lead_consumption', 'deduct', 'reserve'])
                    ->whereMonth('created_at', $p->month)->whereYear('created_at', $p->year)->sum('credit_used');
            }
        } elseif ($this->trendInterval === 'weekly' || $days > 14) {
            $weeks = collect(range(min(8, (int) ($days / 7)), 0))->map(fn($i) => now()->subWeeks($i));
            foreach ($weeks as $w) {
                $labels[] = 'Wk ' . $w->format('W');
                $wStart = (clone $w)->startOfWeek();
                $wEnd = (clone $w)->endOfWeek();
                $received[] = (clone $baseQuery)->whereBetween('created_at', [$wStart, $wEnd])->count();
                $assigned[] = (clone $baseQuery)->whereBetween('created_at', [$wStart, $wEnd])->whereNotNull('assigned_to')->count();
                $credits[] = (int) CreditTransaction::whereIn('transaction_type', ['lead_consumption', 'deduct', 'reserve'])
                    ->whereBetween('created_at', [$wStart, $wEnd])->sum('credit_used');
            }
        } else {
            // Daily aggregated in 2 single queries instead of 3 queries per day
            $minDays = min($days, 30);
            $dates = collect(range($minDays, 0))->map(fn($i) => (clone $end)->subDays($i));
            $earliest = (clone $end)->subDays($minDays)->startOfDay();
            $latest = (clone $end)->endOfDay();

            $dailyLeads = (clone $baseQuery)
                ->whereBetween('created_at', [$earliest, $latest])
                ->selectRaw("DATE(created_at) as date_val, COUNT(*) as received, COUNT(CASE WHEN assigned_to IS NOT NULL THEN 1 END) as assigned")
                ->groupBy('date_val')
                ->get()
                ->keyBy('date_val');

            $dailyCredits = CreditTransaction::whereIn('transaction_type', ['lead_consumption', 'deduct', 'reserve'])
                ->whereBetween('created_at', [$earliest, $latest])
                ->selectRaw("DATE(created_at) as date_val, SUM(credit_used) as credits")
                ->groupBy('date_val')
                ->get()
                ->keyBy('date_val');

            foreach ($dates as $d) {
                $dateKey = $d->toDateString();
                $labels[] = $d->format('d M');
                $received[] = (int) ($dailyLeads->get($dateKey)?->received ?? 0);
                $assigned[] = (int) ($dailyLeads->get($dateKey)?->assigned ?? 0);
                $credits[] = (int) ($dailyCredits->get($dateKey)?->credits ?? 0);
            }
        }

        return [
            'labels' => $labels,
            'received' => $received,
            'assigned' => $assigned,
            'credits' => $credits,
        ];
    }

    public function getChartDataProperty(): array
    {
        $months = collect(range(5, 0))->map(fn($i) => now()->subMonths($i));
        $labels = $months->map(fn($m) => $m->format('M'))->toArray();

        $leadCounts = $months->map(function ($m) {
            return (clone $this->getScopedLeadsQuery())
                ->whereMonth('created_at', $m->month)
                ->whereYear('created_at', $m->year)
                ->count();
        })->toArray();

        $revenueCounts = \App\Support\FinancialVisibility::allowed() ? $months->map(fn ($month) => (float) \App\Models\PaymentReceived::whereIn('booking_id', \App\Models\Booking::whereIn('lead_id', (clone $this->getScopedLeadsQuery())->select('id'))->select('id'))->where('status', 'completed')->whereMonth('paid_at', $month->month)->whereYear('paid_at', $month->year)->sum('amount') / 100000)->all() : [];

        return [
            'labels' => $labels,
            'leads' => $leadCounts,
            'revenue' => $revenueCounts,
        ];
    }

    public function getSalesDashboardDataProperty(): array
    {
        $user = auth()->user();
        $userId = $user?->id;

        $leadsQuery = \App\Support\TeamAccess::isLeader($user) ? Lead::panelQuery() : Lead::withoutGlobalScopes()->where('assigned_to', $userId);

        $totalLeads = (clone $leadsQuery)->count();
        $newLeads = (clone $leadsQuery)->whereIn('current_stage', array_merge(Lead::stageValues('new'), Lead::stageValues('assigned')))->count();
        $inProgress = (clone $leadsQuery)->whereIn('current_stage', array_merge(...array_map([Lead::class, 'stageValues'], ['contacted', 'interested', 'follow_up', 'meeting_scheduled', 'site_visit', 'negotiation', 'booking', 'payment_received'])))->count();

        $leadIdsQuery = (clone $leadsQuery)->select('id');

        $followupsDue = Followup::where('status', 'pending')
            ->whereIn('lead_id', (clone $leadIdsQuery))
            ->where('due_at', '<=', now()->endOfDay())
            ->count();

        $closedWon = (clone $leadsQuery)->where('current_stage', 'closed_won')->count();
        $lostLeads = (clone $leadsQuery)->whereIn('current_stage', ['lost', 'closed_lost', 'invalid', 'unreachable'])->count();

        $todayFollowups = Followup::where('status', 'pending')
            ->whereIn('lead_id', (clone $leadIdsQuery))
            ->whereBetween('due_at', [now()->startOfDay(), now()->endOfDay()])
            ->with(['lead' => fn ($q) => $q->withoutGlobalScopes()->with(['project' => fn ($p) => $p->withoutGlobalScopes()])])
            ->orderBy('due_at', 'asc')
            ->take(10)
            ->get();

        $recentLeads = (clone $leadsQuery)
            ->with(['project', 'leadSource'])
            ->orderByDesc(LeadAssignment::select('assigned_at')->whereColumn('lead_id', 'leads.id')->latest('assigned_at')->limit(1))->latest('created_at')
            ->take(8)
            ->get();

        return [
            'kpis' => [
                'total' => $totalLeads,
                'new' => $newLeads,
                'in_progress' => $inProgress,
                'followups_due' => $followupsDue,
                'closed_won' => $closedWon,
                'lost' => $lostLeads,
            ],
            'today_followups' => $todayFollowups,
            'recent_leads' => $recentLeads,
        ];
    }

    public function render()
    {
        if (Lead::usesSalesPanel()) {
            $this->role = NavigationConfig::getRoleKey(auth()->user()) === 'builder' ? 'builder' : 'sales';
        }
        $sourceOptions = \App\Support\LeadSourceVisibility::allowed() ? LeadSource::pluck('name', 'id')->map(fn($name) => ucfirst($name))->toArray() : [];

        $user = auth()->user();
        $orgId = $user?->organization_id;

        $builderProjects = [];
        $builderTeams = [];
        $builderTeamMembers = [];

        if ($this->role === 'builder' && $orgId) {
            $builderProjects = Project::whereHas('client', function ($q) use ($orgId) {
                $q->where('organization_id', $orgId);
            })->pluck('name', 'id')->toArray();

            if (empty($builderProjects)) {
                $builderProjects = Project::where('client_id', $user->id)->pluck('name', 'id')->toArray();
            }

            $builderTeams = SalesTeam::where(function ($q) use ($orgId, $user) {
                $q->where('ownable_type', 'App\\Models\\Organization')->where('ownable_id', $orgId)
                  ->orWhere(function ($sq) use ($user) {
                      $sq->where('ownable_type', 'App\\Models\\User')->where('ownable_id', $user->id);
                  });
            })->pluck('name', 'id')->toArray();

            $builderTeamMembers = User::where('organization_id', $orgId)
                ->where('status', 'active')
                ->get(['id', 'name', 'user_code'])
                ->mapWithKeys(fn($u) => [$u->id => $u->user_code ? "{$u->name} ({$u->user_code})" : $u->name])
                ->toArray();
        }

        return view('livewire.dashboard.dashboard-shell', [
            'headerInfo' => $this->headerInfo,
            'quickActions' => $this->quickActions,
            'stats' => \App\Support\FinancialVisibility::allowed() ? $this->roleStats : array_values(array_filter($this->roleStats, fn ($stat) => !preg_match('/revenue|payment|deal.value|commission|earning/i', ($stat['id'] ?? '').' '.($stat['title'] ?? '').' '.($stat['label'] ?? '')))),
            'upcomingEvents' => $this->upcomingEvents,
            'auditLogs' => Lead::usesSalesPanel() ? collect() : $this->auditLogs,
            'chartData' => Lead::usesSalesPanel() ? [] : $this->chartData,

            // Super Admin Command Centre Data (Sections A-M only)
            'ceoData' => $this->role === 'admin' ? $this->ceoDashboardData : [],
            'adminKpis' => [],
            'groupedKpis' => [],
            'adminFunnel' => [],
            'adminLeadAnalytics' => [],
            'adminOrgPerformance' => [],
            'adminProjectPerformance' => [],
            'adminCreditAnalytics' => [],
            'adminDistributionMonitoring' => [],
            'adminNotificationMonitoring' => [],
            'adminRecentActivities' => [],
            'sourceOptions' => $sourceOptions,

            // Builder / Developer Dashboard Data
            'builderData' => $this->role === 'builder' ? $this->builderDashboardData : [],
            'builderProjects' => $builderProjects,
            'builderTeams' => $builderTeams,
            'builderTeamMembers' => $builderTeamMembers,

            // Sales Executive Dashboard Data
            'salesData' => $this->role === 'sales' ? $this->salesDashboardData : [],
        ]);
    }
}
