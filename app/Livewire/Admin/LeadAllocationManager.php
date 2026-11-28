<?php

namespace App\Livewire\Admin;

use App\Models\{
    Campaign,
    ClientProjectOrder,
    Lead,
    LeadAllocationLog,
    LeadAllocationRule,
    LeadDeliveryItem,
    LeadSource,
    Organization,
    Project,
    User
};
use App\Services\LeadAllocationService;
use Carbon\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class LeadAllocationManager extends Component
{
    use WithPagination;

    public string $activeTab = 'rules'; // 'rules', 'orders', 'master_pool', 'logs'

    // Rules filters
    public string $searchRule = '';
    public ?int $filterRuleProjectId = null;
    public ?int $filterRuleClientId = null;
    public string $filterRuleStatus = '';

    // Orders filters
    public string $searchOrder = '';
    public ?int $filterOrderClientId = null;
    public ?int $filterOrderProjectId = null;
    public string $filterOrderStatus = '';

    // Master Pool filters
    public string $searchPool = '';
    public ?int $filterPoolProjectId = null;
    public ?int $filterPoolCampaignId = null;
    public string $filterPoolAllocationStatus = 'all'; // 'all', 'unallocated', 'allocated'
    public array $selectedLeadIds = [];
    public bool $selectAllOnPage = false;

    // Logs filters
    public string $searchLog = '';
    public ?int $filterLogRuleId = null;

    // Rule Form Modal State
    public bool $showRuleModal = false;
    public ?int $editingRuleId = null;
    public string $ruleName = '';
    public ?int $ruleProjectId = null;
    public ?int $ruleCampaignId = null;
    public ?int $ruleLeadSourceId = null;
    public ?int $ruleClientId = null;
    public ?int $ruleOrderId = null;
    public string $ruleAllocationMethod = 'fixed_quantity'; // manual, date_based, campaign_based, fixed_quantity, multiple_client
    public string $ruleSharingPolicy = 'exclusive'; // exclusive, shared
    public string $ruleDistributionStrategy = 'exclusive'; // exclusive, shared, weighted, round_robin
    public array $ruleMultiClients = []; // [['client_id' => ..., 'weight' => ...]]
    public ?int $ruleTargetQuantity = null;
    public int $rulePriority = 10;
    public ?string $ruleDateRangeStart = null;
    public ?string $ruleDateRangeEnd = null;
    public ?string $ruleStartAt = null;
    public ?string $ruleEndAt = null;
    public string $ruleStatus = 'active';

    // Order Form Modal State
    public bool $showOrderModal = false;
    public ?int $editingOrderId = null;
    public string $orderNumber = '';
    public ?int $orderClientId = null;
    public ?int $orderProjectId = null;
    public ?int $orderCampaignId = null;
    public int $orderPurchasedQuantity = 100;
    public float $orderRatePerLead = 1.0;
    public ?string $orderStartDate = null;
    public ?string $orderEndDate = null;
    public string $orderStatus = 'active';
    public string $orderNotes = '';

    // Preview Modal State
    public bool $showPreviewModal = false;
    public ?int $previewRuleId = null;
    public ?array $previewData = null;
    public bool $previewLoading = false;
    public ?string $previewActionMessage = null;

    // Manual Allocation Modal State
    public bool $showManualModal = false;
    public ?int $manualClientId = null;
    public ?int $manualProjectId = null;
    public ?float $manualRate = null;
    public string $manualSharingPolicy = 'exclusive';
    public ?array $manualAllocationResult = null;
    public bool $isExecutingManual = false;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['Super Admin', 'super-admin']), 403);
    }

    public function updatedActiveTab(): void
    {
        $this->resetPage();
        $this->selectedLeadIds = [];
        $this->selectAllOnPage = false;
    }

    public function updatedSearchRule(): void { $this->resetPage(); }
    public function updatedFilterRuleProjectId(): void { $this->resetPage(); }
    public function updatedFilterRuleClientId(): void { $this->resetPage(); }
    public function updatedFilterRuleStatus(): void { $this->resetPage(); }

    public function updatedSearchOrder(): void { $this->resetPage(); }
    public function updatedFilterOrderClientId(): void { $this->resetPage(); }
    public function updatedFilterOrderProjectId(): void { $this->resetPage(); }
    public function updatedFilterOrderStatus(): void { $this->resetPage(); }

    public function updatedSearchPool(): void { $this->resetPage(); }
    public function updatedFilterPoolProjectId(): void { $this->resetPage(); }
    public function updatedFilterPoolCampaignId(): void { $this->resetPage(); }
    public function updatedFilterPoolAllocationStatus(): void { $this->resetPage(); }

    public function updatedRuleProjectId(?int $projectId): void
    {
        // Reset dependent fields if invalid
        if ($this->ruleCampaignId && !Campaign::withoutGlobalScopes()->where('project_id', $projectId)->whereKey($this->ruleCampaignId)->exists()) {
            $this->ruleCampaignId = null;
        }
        if ($this->ruleOrderId && !ClientProjectOrder::where('project_id', $projectId)->whereKey($this->ruleOrderId)->exists()) {
            $this->ruleOrderId = null;
        }
    }

    public function updatedRuleClientId(?int $clientId): void
    {
        if ($this->ruleOrderId && !ClientProjectOrder::where('client_id', $clientId)->whereKey($this->ruleOrderId)->exists()) {
            $this->ruleOrderId = null;
        }
    }

    public function updatedOrderClientId(?int $clientId): void
    {
        if (!$this->orderNumber) {
            $this->orderNumber = ClientProjectOrder::generateOrderNumber();
        }
    }

    // --- RULE MODAL ACTIONS ---
    public function openCreateRuleModal(): void
    {
        $this->resetRuleForm();
        $this->showRuleModal = true;
    }

    public function openEditRuleModal(int $ruleId): void
    {
        $rule = LeadAllocationRule::findOrFail($ruleId);
        $this->editingRuleId = $rule->id;
        $this->ruleName = $rule->name;
        $this->ruleProjectId = $rule->project_id;
        $this->ruleCampaignId = $rule->campaign_id;
        $this->ruleLeadSourceId = $rule->lead_source_id;
        $this->ruleClientId = $rule->client_id;
        $this->ruleOrderId = $rule->order_id;
        $this->ruleAllocationMethod = $rule->allocation_method;
        $this->ruleSharingPolicy = $rule->sharing_policy;
        $this->ruleDistributionStrategy = $rule->distribution_strategy;
        $this->ruleMultiClients = $rule->config['clients'] ?? [];
        $this->ruleTargetQuantity = $rule->target_quantity;
        $this->rulePriority = $rule->priority;
        $this->ruleDateRangeStart = $rule->date_range_start?->format('Y-m-d');
        $this->ruleDateRangeEnd = $rule->date_range_end?->format('Y-m-d');
        $this->ruleStartAt = $rule->start_at?->format('Y-m-d\TH:i');
        $this->ruleEndAt = $rule->end_at?->format('Y-m-d\TH:i');
        $this->ruleStatus = $rule->status;

        $this->showRuleModal = true;
    }

    public function addMultiClientRow(): void
    {
        $this->ruleMultiClients[] = [
            'client_id' => '',
            'weight' => 1,
        ];
    }

    public function removeMultiClientRow(int $index): void
    {
        unset($this->ruleMultiClients[$index]);
        $this->ruleMultiClients = array_values($this->ruleMultiClients);
    }

    public function saveRule(): void
    {
        $this->validate([
            'ruleName' => 'required|string|max:255',
            'ruleProjectId' => 'required|integer|exists:projects,id',
            'ruleCampaignId' => 'nullable|integer|exists:campaigns,id',
            'ruleLeadSourceId' => 'nullable|integer|exists:lead_sources,id',
            'ruleClientId' => 'nullable|integer|exists:users,id',
            'ruleOrderId' => 'nullable|integer|exists:client_project_orders,id',
            'ruleAllocationMethod' => 'required|in:manual,date_based,campaign_based,fixed_quantity,multiple_client',
            'ruleSharingPolicy' => 'required|in:exclusive,shared',
            'ruleDistributionStrategy' => 'required|in:exclusive,shared,weighted,round_robin',
            'ruleTargetQuantity' => 'nullable|integer|min:1',
            'rulePriority' => 'required|integer|min:0|max:1000',
            'ruleDateRangeStart' => 'nullable|date',
            'ruleDateRangeEnd' => 'nullable|date|after_or_equal:ruleDateRangeStart',
            'ruleStartAt' => 'nullable|date',
            'ruleEndAt' => 'nullable|date|after_or_equal:ruleStartAt',
            'ruleStatus' => 'required|in:active,paused,completed',
        ]);

        if ($this->ruleAllocationMethod !== 'multiple_client' && !$this->ruleClientId && !$this->ruleOrderId) {
            $this->addError('ruleClientId', 'Specify a recipient client or associate an active client order.');
            return;
        }

        $organizationId = null;
        if ($this->ruleClientId) {
            $organizationId = User::find($this->ruleClientId)?->organization_id;
        } elseif ($this->ruleOrderId) {
            $organizationId = ClientProjectOrder::find($this->ruleOrderId)?->organization_id;
        }

        $config = [];
        if ($this->ruleAllocationMethod === 'multiple_client') {
            $validClients = [];
            foreach ($this->ruleMultiClients as $mc) {
                if (!empty($mc['client_id'])) {
                    $validClients[] = [
                        'client_id' => (int) $mc['client_id'],
                        'weight' => max(1, (int) ($mc['weight'] ?? 1)),
                    ];
                }
            }
            $config['clients'] = $validClients;
        }

        $data = [
            'name' => $this->ruleName,
            'project_id' => $this->ruleProjectId,
            'campaign_id' => $this->ruleCampaignId,
            'lead_source_id' => $this->ruleLeadSourceId,
            'client_id' => $this->ruleClientId,
            'organization_id' => $organizationId,
            'order_id' => $this->ruleOrderId,
            'allocation_method' => $this->ruleAllocationMethod,
            'sharing_policy' => $this->ruleSharingPolicy,
            'distribution_strategy' => $this->ruleDistributionStrategy,
            'target_quantity' => $this->ruleTargetQuantity,
            'priority' => $this->rulePriority,
            'date_range_start' => $this->ruleDateRangeStart ? Carbon::parse($this->ruleDateRangeStart)->startOfDay() : null,
            'date_range_end' => $this->ruleDateRangeEnd ? Carbon::parse($this->ruleDateRangeEnd)->endOfDay() : null,
            'start_at' => $this->ruleStartAt ? Carbon::parse($this->ruleStartAt) : null,
            'end_at' => $this->ruleEndAt ? Carbon::parse($this->ruleEndAt) : null,
            'status' => $this->ruleStatus,
            'config' => !empty($config) ? $config : null,
        ];

        if ($this->editingRuleId) {
            $rule = LeadAllocationRule::findOrFail($this->editingRuleId);
            $rule->update($data);
            session()->flash('message', "Allocation rule '{$rule->name}' updated successfully.");
        } else {
            $data['created_by'] = auth()->id() ?? 1;
            $data['allocated_quantity'] = 0;
            $rule = LeadAllocationRule::create($data);
            session()->flash('message', "Allocation rule '{$rule->name}' created successfully.");
        }

        $this->showRuleModal = false;
        $this->resetRuleForm();
    }

    public function toggleRuleStatus(int $ruleId): void
    {
        $rule = LeadAllocationRule::findOrFail($ruleId);
        $newStatus = $rule->status === 'active' ? 'paused' : 'active';
        $rule->update(['status' => $newStatus]);
        session()->flash('message', "Rule '{$rule->name}' is now {$newStatus}.");
    }

    public function deleteRule(int $ruleId): void
    {
        $rule = LeadAllocationRule::findOrFail($ruleId);
        $ruleName = $rule->name;
        $rule->delete();
        session()->flash('message', "Rule '{$ruleName}' was deleted.");
    }

    private function resetRuleForm(): void
    {
        $this->editingRuleId = null;
        $this->ruleName = '';
        $this->ruleProjectId = null;
        $this->ruleCampaignId = null;
        $this->ruleLeadSourceId = null;
        $this->ruleClientId = null;
        $this->ruleOrderId = null;
        $this->ruleAllocationMethod = 'fixed_quantity';
        $this->ruleSharingPolicy = 'exclusive';
        $this->ruleDistributionStrategy = 'exclusive';
        $this->ruleMultiClients = [];
        $this->ruleTargetQuantity = 100;
        $this->rulePriority = 10;
        $this->ruleDateRangeStart = null;
        $this->ruleDateRangeEnd = null;
        $this->ruleStartAt = null;
        $this->ruleEndAt = null;
        $this->ruleStatus = 'active';
        $this->resetValidation();
    }

    // --- ORDER MODAL ACTIONS ---
    public function openCreateOrderModal(): void
    {
        $this->resetOrderForm();
        $this->orderNumber = ClientProjectOrder::generateOrderNumber();
        $this->showOrderModal = true;
    }

    public function openEditOrderModal(int $orderId): void
    {
        $order = ClientProjectOrder::findOrFail($orderId);
        $this->editingOrderId = $order->id;
        $this->orderNumber = $order->order_number;
        $this->orderClientId = $order->client_id;
        $this->orderProjectId = $order->project_id;
        $this->orderCampaignId = $order->campaign_id;
        $this->orderPurchasedQuantity = $order->purchased_quantity;
        $this->orderRatePerLead = (float) $order->rate_per_lead;
        $this->orderStartDate = $order->start_date?->format('Y-m-d');
        $this->orderEndDate = $order->end_date?->format('Y-m-d');
        $this->orderStatus = $order->status;
        $this->orderNotes = $order->notes ?? '';

        $this->showOrderModal = true;
    }

    public function saveOrder(): void
    {
        $this->validate([
            'orderNumber' => 'required|string|max:50|unique:client_project_orders,order_number,' . ($this->editingOrderId ?: 'NULL') . ',id',
            'orderClientId' => 'required|integer|exists:users,id',
            'orderProjectId' => 'required|integer|exists:projects,id',
            'orderCampaignId' => 'nullable|integer|exists:campaigns,id',
            'orderPurchasedQuantity' => 'required|integer|min:1',
            'orderRatePerLead' => 'required|numeric|min:0',
            'orderStartDate' => 'nullable|date',
            'orderEndDate' => 'nullable|date|after_or_equal:orderStartDate',
            'orderStatus' => 'required|in:pending,active,completed,cancelled',
            'orderNotes' => 'nullable|string|max:1000',
        ]);

        $clientUser = User::find($this->orderClientId);
        $totalAmount = $this->orderPurchasedQuantity * $this->orderRatePerLead;

        $data = [
            'order_number' => $this->orderNumber,
            'client_id' => $this->orderClientId,
            'organization_id' => $clientUser?->organization_id,
            'project_id' => $this->orderProjectId,
            'campaign_id' => $this->orderCampaignId,
            'purchased_quantity' => $this->orderPurchasedQuantity,
            'rate_per_lead' => $this->orderRatePerLead,
            'total_amount' => $totalAmount,
            'start_date' => $this->orderStartDate ? Carbon::parse($this->orderStartDate) : null,
            'end_date' => $this->orderEndDate ? Carbon::parse($this->orderEndDate) : null,
            'status' => $this->orderStatus,
            'notes' => $this->orderNotes,
        ];

        if ($this->editingOrderId) {
            $order = ClientProjectOrder::findOrFail($this->editingOrderId);
            $order->update($data);
            session()->flash('message', "Client Order #{$order->order_number} updated successfully.");
        } else {
            $data['delivered_quantity'] = 0;
            $data['created_by'] = auth()->id() ?? 1;
            $order = ClientProjectOrder::create($data);
            session()->flash('message', "Client Order #{$order->order_number} created successfully.");
        }

        $this->showOrderModal = false;
        $this->resetOrderForm();
    }

    public function toggleOrderStatus(int $orderId): void
    {
        $order = ClientProjectOrder::findOrFail($orderId);
        $newStatus = $order->status === 'active' ? 'cancelled' : 'active';
        $order->update(['status' => $newStatus]);
        session()->flash('message', "Order #{$order->order_number} status updated to {$newStatus}.");
    }

    private function resetOrderForm(): void
    {
        $this->editingOrderId = null;
        $this->orderNumber = '';
        $this->orderClientId = null;
        $this->orderProjectId = null;
        $this->orderCampaignId = null;
        $this->orderPurchasedQuantity = 100;
        $this->orderRatePerLead = 1.0;
        $this->orderStartDate = null;
        $this->orderEndDate = null;
        $this->orderStatus = 'active';
        $this->orderNotes = '';
        $this->resetValidation();
    }

    // --- PREVIEW MODAL ACTIONS ---
    public function openPreviewModal(int $ruleId): void
    {
        $this->previewRuleId = $ruleId;
        $this->previewLoading = true;
        $this->showPreviewModal = true;
        $this->previewActionMessage = null;

        $rule = LeadAllocationRule::findOrFail($ruleId);
        $allocationService = app(LeadAllocationService::class);

        $this->previewData = $allocationService->previewAllocation([
            'project_id' => $rule->project_id,
            'campaign_id' => $rule->campaign_id,
            'lead_source_id' => $rule->lead_source_id,
            'client_id' => $rule->client_id,
            'order_id' => $rule->order_id,
            'sharing_policy' => $rule->sharing_policy,
            'target_quantity' => $rule->remainingQuantity() ?? $rule->target_quantity,
            'date_range_start' => $rule->date_range_start?->toDateString(),
            'date_range_end' => $rule->date_range_end?->toDateString(),
        ]);

        $this->previewLoading = false;
    }

    public function executePreviewAllocation(): void
    {
        if (!$this->previewRuleId) return;

        $rule = LeadAllocationRule::findOrFail($this->previewRuleId);
        $allocationService = app(LeadAllocationService::class);

        $result = $allocationService->allocateHistoricalLeads($rule, [], auth()->user());

        $this->previewActionMessage = "Allocation execution finished: {$result['allocated']} leads allocated, {$result['skipped']} skipped, {$result['failed']} failed.";
        
        // Refresh preview
        $this->openPreviewModal($this->previewRuleId);
    }

    public function closePreviewModal(): void
    {
        $this->showPreviewModal = false;
        $this->previewRuleId = null;
        $this->previewData = null;
        $this->previewActionMessage = null;
    }

    // --- MASTER POOL & MANUAL ALLOCATION ACTIONS ---
    public function toggleSelectAllOnPage(array $pageLeadIds): void
    {
        if ($this->selectAllOnPage) {
            $this->selectedLeadIds = array_values(array_unique(array_merge($this->selectedLeadIds, $pageLeadIds)));
        } else {
            $this->selectedLeadIds = array_values(array_diff($this->selectedLeadIds, $pageLeadIds));
        }
    }

    public function openManualModal(): void
    {
        if (empty($this->selectedLeadIds)) {
            session()->flash('error', 'Select at least one lead from the Master Pool.');
            return;
        }

        $this->manualClientId = null;
        $this->manualProjectId = $this->filterPoolProjectId;
        $this->manualRate = null;
        $this->manualSharingPolicy = 'exclusive';
        $this->manualAllocationResult = null;
        $this->showManualModal = true;
    }

    public function executeManualAllocation(): void
    {
        $this->validate([
            'manualClientId' => 'required|integer|exists:users,id',
            'manualProjectId' => 'required|integer|exists:projects,id',
            'manualRate' => 'nullable|numeric|min:0',
            'manualSharingPolicy' => 'required|in:exclusive,shared',
        ]);

        $this->isExecutingManual = true;

        $allocationService = app(LeadAllocationService::class);
        $clientConfigs = [
            [
                'client_id' => $this->manualClientId,
                'project_id' => $this->manualProjectId,
                'rate' => $this->manualRate,
            ]
        ];

        $result = $allocationService->manualAllocate(
            $this->selectedLeadIds,
            $clientConfigs,
            auth()->user(),
            $this->manualSharingPolicy
        );

        $this->manualAllocationResult = $result;
        $this->isExecutingManual = false;
        $this->selectedLeadIds = [];
        $this->selectAllOnPage = false;

        session()->flash('message', "Manual allocation finished: {$result['allocated']} lead(s) allocated, {$result['skipped']} skipped, {$result['failed']} failed.");
    }

    public function closeManualModal(): void
    {
        $this->showManualModal = false;
        $this->manualAllocationResult = null;
    }

    public function render()
    {
        // Overview KPIs
        $totalPoolLeads = Lead::withoutGlobalScopes()->count();
        $allocatedLeads = Lead::withoutGlobalScopes()->whereHas('deliveryItems', fn($q) => $q->whereIn('status', ['sent', 'accepted']))->count();
        $unallocatedLeads = max(0, $totalPoolLeads - $allocatedLeads);
        $activeRulesCount = LeadAllocationRule::where('status', 'active')->count();
        $activeOrdersCount = ClientProjectOrder::where('status', 'active')->count();

        // Dropdown references
        $projects = Project::withoutGlobalScopes()->where('status', 'active')->orderBy('name')->get();
        $clients = User::where('status', 'active')
            ->whereHas('organization', fn($q) => $q->where('status', 'active'))
            ->where(function ($q) {
                $q->whereHas('roles', fn($r) => $r->whereIn('name', [
                    'Builder/Developer', 'Builder', 'builder', 'builder-admin', 'Client', 'client', 'Broker', 'broker', 'Channel Partner', 'channel-partner'
                ]))->orWhereIn('id', \App\Models\Client::select('id'));
            })->orderBy('name')->get();

        $campaigns = Campaign::withoutGlobalScopes()
            ->when($this->ruleProjectId || $this->filterPoolProjectId, function ($q) {
                $pId = $this->ruleProjectId ?: $this->filterPoolProjectId;
                $q->where('project_id', $pId);
            })
            ->where('status', 'active')->orderBy('name')->get();

        $leadSources = LeadSource::orderBy('name')->get();

        $clientOrders = ClientProjectOrder::when($this->ruleClientId, fn($q) => $q->where('client_id', $this->ruleClientId))
            ->when($this->ruleProjectId, fn($q) => $q->where('project_id', $this->ruleProjectId))
            ->whereIn('status', ['active', 'pending'])
            ->get();

        // Tab Data Queries
        $rules = LeadAllocationRule::with(['project', 'campaign', 'client.organization', 'order'])
            ->when($this->searchRule !== '', fn($q) => $q->where('name', 'like', "%{$this->searchRule}%"))
            ->when($this->filterRuleProjectId, fn($q) => $q->where('project_id', $this->filterRuleProjectId))
            ->when($this->filterRuleClientId, fn($q) => $q->where('client_id', $this->filterRuleClientId))
            ->when($this->filterRuleStatus !== '', fn($q) => $q->where('status', $this->filterRuleStatus))
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'rulesPage');

        $orders = ClientProjectOrder::with(['client.organization', 'project', 'campaign'])
            ->when($this->searchOrder !== '', function ($q) {
                $q->where('order_number', 'like', "%{$this->searchOrder}%")
                  ->orWhereHas('client', fn($c) => $c->where('name', 'like', "%{$this->searchOrder}%"));
            })
            ->when($this->filterOrderClientId, fn($q) => $q->where('client_id', $this->filterOrderClientId))
            ->when($this->filterOrderProjectId, fn($q) => $q->where('project_id', $this->filterOrderProjectId))
            ->when($this->filterOrderStatus !== '', fn($q) => $q->where('status', $this->filterOrderStatus))
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'ordersPage');

        $masterLeads = Lead::withoutGlobalScopes()->with(['campaign.project', 'leadSource', 'deliveryItems.client.organization'])
            ->when($this->searchPool !== '', function ($q) {
                $q->where(function ($sq) {
                    $sq->where('lead_code', 'like', "%{$this->searchPool}%")
                       ->orWhere('name', 'like', "%{$this->searchPool}%")
                       ->orWhere('mobile', 'like', "%{$this->searchPool}%")
                       ->orWhere('email', 'like', "%{$this->searchPool}%");
                });
            })
            ->when($this->filterPoolProjectId, fn($q) => $q->whereHas('campaign', fn($c) => $c->where('project_id', $this->filterPoolProjectId)))
            ->when($this->filterPoolCampaignId, fn($q) => $q->where('campaign_id', $this->filterPoolCampaignId))
            ->when($this->filterPoolAllocationStatus === 'allocated', fn($q) => $q->whereHas('deliveryItems', fn($di) => $di->whereIn('status', ['sent', 'accepted'])))
            ->when($this->filterPoolAllocationStatus === 'unallocated', fn($q) => $q->whereDoesntHave('deliveryItems', fn($di) => $di->whereIn('status', ['sent', 'accepted'])))
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'poolPage');

        $logs = LeadAllocationLog::with(['rule', 'executor'])
            ->when($this->searchLog !== '', fn($q) => $q->where('summary', 'like', "%{$this->searchLog}%"))
            ->when($this->filterLogRuleId, fn($q) => $q->where('rule_id', $this->filterLogRuleId))
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'logsPage');

        return view('livewire.admin.lead-allocation-manager', [
            'totalPoolLeads' => $totalPoolLeads,
            'allocatedLeads' => $allocatedLeads,
            'unallocatedLeads' => $unallocatedLeads,
            'activeRulesCount' => $activeRulesCount,
            'activeOrdersCount' => $activeOrdersCount,
            'projects' => $projects,
            'clients' => $clients,
            'campaigns' => $campaigns,
            'leadSources' => $leadSources,
            'clientOrders' => $clientOrders,
            'rules' => $rules,
            'orders' => $orders,
            'masterLeads' => $masterLeads,
            'logs' => $logs,
        ]);
    }
}
