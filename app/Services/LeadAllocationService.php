<?php

namespace App\Services;

use App\Models\{
    AuditLog,
    Campaign,
    ClientProjectOrder,
    CreditTransaction,
    CreditWallet,
    Lead,
    LeadAllocationLog,
    LeadAllocationRule,
    LeadDeliveryItem,
    LeadDeliveryPlan,
    Organization,
    Project,
    User
};
use App\Services\Concerns\ProcessesClientDelivery;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LeadAllocationService
{
    use ProcessesClientDelivery;

    /**
     * Allocate an inbound or unallocated lead from the Master Lead Pool.
     * Evaluates active allocation rules in priority order.
     */
    public function allocateInboundLead(Lead $lead): array
    {
        $projectId = $lead->project_id ?? $lead->campaign?->project_id ?? $lead->project?->id;
        if (!$projectId) {
            return [
                'status' => 'unallocated',
                'reason' => 'Lead has no associated project.',
                'lead_id' => $lead->id,
            ];
        }

        // Fetch candidate active rules for this project ordered by priority DESC, id ASC
        $rules = LeadAllocationRule::with(['order', 'client', 'organization'])
            ->where('project_id', $projectId)
            ->where('status', 'active')
            ->orderByDesc('priority')
            ->orderBy('id')
            ->get();

        foreach ($rules as $rule) {
            if (!$rule->isActive() || !$rule->matchesLead($lead)) {
                continue;
            }

            $allocationResult = $this->applyRuleToLead($rule, $lead, 'inbound_lead');
            if ($allocationResult['success']) {
                return $allocationResult;
            }
        }

        return [
            'status' => 'unallocated',
            'reason' => 'No matching active allocation rules fulfilled eligibility criteria.',
            'lead_id' => $lead->id,
            'project_id' => $projectId,
        ];
    }

    /**
     * Apply a specific allocation rule to a single lead.
     */
    public function applyRuleToLead(LeadAllocationRule $rule, Lead $lead, string $triggerType = 'inbound_lead', ?User $actor = null): array
    {
        $actorId = $actor?->id ?? $rule->created_by ?? 1;
        $actorUser = User::find($actorId) ?? User::role('Super Admin')->first();

        // 1. Sharing Policy Checks
        // Check if lead was previously delivered with exclusive policy to any client
        $deliveredItems = LeadDeliveryItem::where('lead_id', $lead->id)
            ->whereIn('status', ['sent', 'accepted'])
            ->get();

        $alreadyExclusive = $deliveredItems->contains(fn($item) => $item->sharing_policy === 'exclusive');
        if ($alreadyExclusive) {
            return [
                'success' => false,
                'status' => 'skipped',
                'reason' => 'Lead was already allocated exclusively to another client.',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        }

        if ($rule->sharing_policy === 'exclusive' && $deliveredItems->isNotEmpty()) {
            return [
                'success' => false,
                'status' => 'skipped',
                'reason' => 'Rule is exclusive, but this lead has already been allocated to one or more clients.',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        }

        // 2. Multi-Client Rule vs Single Recipient Rule
        if ($rule->allocation_method === 'multiple_client' && !empty($rule->config['clients'])) {
            return $this->applyMultiClientRule($rule, $lead, $triggerType, $actorUser);
        }

        // Single client recipient
        $recipientClientId = $rule->client_id;
        if (!$recipientClientId && $rule->order) {
            $recipientClientId = $rule->order->client_id;
        }

        if (!$recipientClientId) {
            return [
                'success' => false,
                'status' => 'skipped',
                'reason' => 'Rule has no recipient client configured.',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        }

        // Check if lead was already delivered to this client
        if ($deliveredItems->contains('client_id', $recipientClientId)) {
            return [
                'success' => false,
                'status' => 'skipped',
                'reason' => 'Lead was already delivered to this client.',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        }

        // 3. Client Order Validation
        $order = $rule->order;
        if ($order) {
            if (!$order->isValid()) {
                return [
                    'success' => false,
                    'status' => 'skipped',
                    'reason' => 'Associated client order is inactive, expired, or fulfilled.',
                    'lead_id' => $lead->id,
                    'rule_id' => $rule->id,
                    'order_id' => $order->id,
                ];
            }
        }

        // 4. Rate and Credit Validation
        $rate = $order?->rate_per_lead !== null ? (float) $order->rate_per_lead : null;
        if ($rate === null) {
            $project = Project::withoutGlobalScopes()->find($rule->project_id);
            $clientOrg = Organization::find($rule->organization_id ?? User::find($recipientClientId)?->organization_id);
            $resolution = app(\App\Services\LeadPricingService::class)->resolveCost($project, null, $clientOrg);
            $rate = (float) $resolution['cost'];
        }

        $wallet = CreditWallet::where('client_id', $recipientClientId)->first();
        if ($rate > 0 && (!$wallet || (float) $wallet->balance < $rate)) {
            return [
                'success' => false,
                'status' => 'skipped',
                'reason' => "Client has insufficient credits ({$wallet?->balance} available, {$rate} required).",
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
                'client_id' => $recipientClientId,
            ];
        }

        // 5. Execute Allocation via Database Transaction
        try {
            $clientConfigs = [
                [
                    'client_id' => $recipientClientId,
                    'project_id' => $rule->project_id,
                    'campaign_id' => $rule->campaign_id,
                    'rate' => $rate,
                ]
            ];

            $results = $this->distributeLeadToMultipleClients($lead, $clientConfigs, $actorUser);
            $clientResult = $results[$recipientClientId] ?? null;

            if ($clientResult && $clientResult['status'] === 'sent') {
                // Update LeadDeliveryItem with allocation metadata
                $deliveryItem = LeadDeliveryItem::find($clientResult['item_id']);
                if ($deliveryItem) {
                    $deliveryItem->update([
                        'allocation_rule_id' => $rule->id,
                        'order_id' => $order?->id,
                        'allocation_method' => $rule->allocation_method,
                        'sharing_policy' => $rule->sharing_policy,
                    ]);
                }

                // Increment counters
                $rule->increment('allocated_quantity');
                if ($rule->target_quantity !== null && $rule->allocated_quantity >= $rule->target_quantity) {
                    $rule->update(['status' => 'completed']);
                }

                if ($order) {
                    $order->recordDelivery(1);
                }

                // Log execution
                LeadAllocationLog::create([
                    'rule_id' => $rule->id,
                    'executed_by' => $actorUser->id,
                    'trigger_type' => $triggerType,
                    'leads_evaluated' => 1,
                    'leads_allocated' => 1,
                    'leads_skipped' => 0,
                    'leads_failed' => 0,
                    'summary' => "Lead {$lead->lead_code} allocated to client #{$recipientClientId} under rule '{$rule->name}'",
                    'details' => [
                        'lead_id' => $lead->id,
                        'lead_code' => $lead->lead_code,
                        'client_id' => $recipientClientId,
                        'order_id' => $order?->id,
                        'rate' => $rate,
                        'sharing_policy' => $rule->sharing_policy,
                    ],
                ]);

                return [
                    'success' => true,
                    'status' => 'allocated',
                    'lead_id' => $lead->id,
                    'rule_id' => $rule->id,
                    'client_id' => $recipientClientId,
                    'order_id' => $order?->id,
                    'sharing_policy' => $rule->sharing_policy,
                    'delivery_item_id' => $clientResult['item_id'],
                ];
            }

            return [
                'success' => false,
                'status' => 'failed',
                'reason' => $clientResult['reason'] ?? 'Delivery execution failed.',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        } catch (\Throwable $e) {
            Log::error("[LeadAllocationService] Execution error: " . $e->getMessage(), ['exception' => $e]);
            return [
                'success' => false,
                'status' => 'failed',
                'reason' => $e->getMessage(),
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
            ];
        }
    }

    /**
     * Apply a multi-client allocation rule to a lead.
     */
    protected function applyMultiClientRule(LeadAllocationRule $rule, Lead $lead, string $triggerType, User $actor): array
    {
        $rawClients = $rule->config['clients'] ?? [];
        if (empty($rawClients)) {
            return ['success' => false, 'status' => 'skipped', 'reason' => 'No clients configured in multi-client rule.'];
        }

        $strategy = $rule->distribution_strategy ?? 'shared'; // shared, round_robin, weighted

        // Resolve candidate client list
        $candidates = [];
        foreach ($rawClients as $cfg) {
            $cid = (int) ($cfg['client_id'] ?? 0);
            $client = User::find($cid);
            if (!$client || $client->status !== 'active') continue;

            // Check if already delivered
            $already = LeadDeliveryItem::where('lead_id', $lead->id)->where('client_id', $cid)->whereIn('status', ['sent', 'accepted'])->exists();
            if ($already) continue;

            // Order check if specified
            $orderId = !empty($cfg['order_id']) ? (int) $cfg['order_id'] : $rule->order_id;
            $order = $orderId ? ClientProjectOrder::find($orderId) : null;
            if ($order && !$order->isValid()) continue;

            $rate = isset($cfg['rate']) && is_numeric($cfg['rate']) ? (float) $cfg['rate'] : ($order?->rate_per_lead ? (float) $order->rate_per_lead : 0.00);

            // Credit check
            $wallet = CreditWallet::where('client_id', $cid)->first();
            if ($rate > 0 && (!$wallet || (float) $wallet->balance < $rate)) continue;

            $candidates[] = [
                'client_id' => $cid,
                'project_id' => $rule->project_id,
                'campaign_id' => $rule->campaign_id,
                'rate' => $rate,
                'order' => $order,
                'weight' => (int) ($cfg['weight'] ?? 1),
            ];
        }

        if (empty($candidates)) {
            return ['success' => false, 'status' => 'skipped', 'reason' => 'No eligible candidate clients with valid orders/credits available.'];
        }

        // Apply strategy
        $selectedConfigs = [];
        if ($strategy === 'round_robin' || $strategy === 'weighted' || $rule->sharing_policy === 'exclusive') {
            // Pick a single client based on strategy
            if ($strategy === 'weighted') {
                $totalWeight = array_sum(array_column($candidates, 'weight'));
                $rand = random_int(1, max(1, $totalWeight));
                $current = 0;
                $picked = $candidates[0];
                foreach ($candidates as $cand) {
                    $current += $cand['weight'];
                    if ($rand <= $current) {
                        $picked = $cand;
                        break;
                    }
                }
                $selectedConfigs = [$picked];
            } else {
                // Round-robin based on least delivered under this rule
                usort($candidates, function ($a, $b) use ($rule) {
                    $countA = LeadDeliveryItem::where('allocation_rule_id', $rule->id)->where('client_id', $a['client_id'])->count();
                    $countB = LeadDeliveryItem::where('allocation_rule_id', $rule->id)->where('client_id', $b['client_id'])->count();
                    return $countA <=> $countB;
                });
                $selectedConfigs = [$candidates[0]];
            }
        } else {
            // Shared: deliver to all valid candidate clients
            $selectedConfigs = $candidates;
        }

        $results = $this->distributeLeadToMultipleClients($lead, $selectedConfigs, $actor);
        $deliveredCount = 0;

        foreach ($selectedConfigs as $cfg) {
            $cid = $cfg['client_id'];
            $res = $results[$cid] ?? null;
            if ($res && $res['status'] === 'sent') {
                $deliveredCount++;
                $deliveryItem = LeadDeliveryItem::find($res['item_id']);
                if ($deliveryItem) {
                    $deliveryItem->update([
                        'allocation_rule_id' => $rule->id,
                        'order_id' => $cfg['order']?->id,
                        'allocation_method' => $rule->allocation_method,
                        'sharing_policy' => $rule->sharing_policy,
                    ]);
                }
                if ($cfg['order']) {
                    $cfg['order']->recordDelivery(1);
                }
            }
        }

        if ($deliveredCount > 0) {
            $rule->increment('allocated_quantity', 1);
            if ($rule->target_quantity !== null && $rule->allocated_quantity >= $rule->target_quantity) {
                $rule->update(['status' => 'completed']);
            }

            LeadAllocationLog::create([
                'rule_id' => $rule->id,
                'executed_by' => $actor->id,
                'trigger_type' => $triggerType,
                'leads_evaluated' => 1,
                'leads_allocated' => $deliveredCount,
                'leads_skipped' => count($selectedConfigs) - $deliveredCount,
                'leads_failed' => 0,
                'summary' => "Lead {$lead->lead_code} multi-allocated to {$deliveredCount} client(s) via {$strategy} strategy.",
                'details' => ['results' => $results, 'rule_id' => $rule->id],
            ]);

            return [
                'success' => true,
                'status' => 'allocated',
                'lead_id' => $lead->id,
                'rule_id' => $rule->id,
                'allocated_count' => $deliveredCount,
                'results' => $results,
            ];
        }

        return [
            'success' => false,
            'status' => 'failed',
            'reason' => 'All candidate client deliveries failed or were skipped.',
            'results' => $results,
        ];
    }

    /**
     * Preview allocation for a rule configuration without saving or altering data.
     */
    public function previewAllocation(array $ruleConfig): array
    {
        $projectId = (int) ($ruleConfig['project_id'] ?? 0);
        $campaignId = !empty($ruleConfig['campaign_id']) ? (int) $ruleConfig['campaign_id'] : null;
        $leadSourceId = !empty($ruleConfig['lead_source_id']) ? (int) $ruleConfig['lead_source_id'] : null;
        $clientId = !empty($ruleConfig['client_id']) ? (int) $ruleConfig['client_id'] : null;
        $orderId = !empty($ruleConfig['order_id']) ? (int) $ruleConfig['order_id'] : null;
        $dateStart = !empty($ruleConfig['date_range_start']) ? Carbon::parse($ruleConfig['date_range_start']) : null;
        $dateEnd = !empty($ruleConfig['date_range_end']) ? Carbon::parse($ruleConfig['date_range_end']) : null;
        $sharingPolicy = $ruleConfig['sharing_policy'] ?? 'exclusive';
        $targetQuantity = !empty($ruleConfig['quantity']) ? (int) $ruleConfig['quantity'] : (!empty($ruleConfig['target_quantity']) ? (int) $ruleConfig['target_quantity'] : null);

        $client = $clientId ? User::with('organization')->find($clientId) : null;
        $order = $orderId ? ClientProjectOrder::find($orderId) : null;
        $project = Project::withoutGlobalScopes()->find($projectId);

        // Fetch candidate master pool leads
        $leadQuery = Lead::withoutGlobalScopes()
            ->whereHas('campaign', fn($c) => $c->where('project_id', $projectId));

        if ($campaignId) {
            $leadQuery->where('campaign_id', $campaignId);
        }

        if ($leadSourceId) {
            $leadQuery->where('lead_source_id', $leadSourceId);
        }

        if ($dateStart) {
            $leadQuery->where('created_at', '>=', $dateStart);
        }

        if ($dateEnd) {
            $leadQuery->where('created_at', '<=', $dateEnd);
        }

        $allMatchingLeads = $leadQuery->orderByDesc('id')->get();
        $totalMatching = $allMatchingLeads->count();

        // Evaluate leads against policies and client
        $eligibleLeads = [];
        $skippedLeads = [];

        // Check client wallet credits
        $rate = $order?->rate_per_lead !== null ? (float) $order->rate_per_lead : 0.00;
        if ($rate <= 0 && $project && $client) {
            $res = app(\App\Services\LeadPricingService::class)->resolveCost($project, null, $client->organization);
            $rate = (float) $res['cost'];
        }

        $wallet = $clientId ? CreditWallet::where('client_id', $clientId)->first() : null;
        $availableCredits = $wallet ? (float) $wallet->balance : 0.00;
        $remainingOrderQty = $order ? $order->remainingQuantity() : null;

        $maxCanAfford = $rate > 0 ? (int) floor($availableCredits / $rate) : PHP_INT_MAX;
        $quotaRemaining = $targetQuantity !== null ? $targetQuantity : PHP_INT_MAX;
        if ($remainingOrderQty !== null) {
            $quotaRemaining = min($quotaRemaining, $remainingOrderQty);
        }

        $allocatedCount = 0;

        foreach ($allMatchingLeads as $lead) {
            // Check existing deliveries
            $deliveries = LeadDeliveryItem::where('lead_id', $lead->id)->whereIn('status', ['sent', 'accepted'])->get();

            // Already delivered to this client?
            if ($clientId && $deliveries->contains('client_id', $clientId)) {
                $skippedLeads[] = [
                    'lead_id' => $lead->id,
                    'lead_code' => $lead->lead_code,
                    'name' => $lead->name,
                    'mobile' => $lead->mobile,
                    'reason' => 'Already delivered to selected client',
                ];
                continue;
            }

            // Exclusive collision?
            if ($deliveries->contains(fn($d) => $d->sharing_policy === 'exclusive')) {
                $skippedLeads[] = [
                    'lead_id' => $lead->id,
                    'lead_code' => $lead->lead_code,
                    'name' => $lead->name,
                    'mobile' => $lead->mobile,
                    'reason' => 'Lead has already been allocated exclusively to another client',
                ];
                continue;
            }

            if ($sharingPolicy === 'exclusive' && $deliveries->isNotEmpty()) {
                $skippedLeads[] = [
                    'lead_id' => $lead->id,
                    'lead_code' => $lead->lead_code,
                    'name' => $lead->name,
                    'mobile' => $lead->mobile,
                    'reason' => 'Rule is exclusive, but lead is already shared with another client',
                ];
                continue;
            }

            // Quota / order limit
            if ($allocatedCount >= $quotaRemaining) {
                $skippedLeads[] = [
                    'lead_id' => $lead->id,
                    'lead_code' => $lead->lead_code,
                    'name' => $lead->name,
                    'mobile' => $lead->mobile,
                    'reason' => 'Order / rule target quantity limit reached',
                ];
                continue;
            }

            // Credit check
            if ($allocatedCount >= $maxCanAfford) {
                $skippedLeads[] = [
                    'lead_id' => $lead->id,
                    'lead_code' => $lead->lead_code,
                    'name' => $lead->name,
                    'mobile' => $lead->mobile,
                    'reason' => 'Client credit balance depleted for remaining leads',
                ];
                continue;
            }

            $eligibleLeads[] = [
                'lead_id' => $lead->id,
                'lead_code' => $lead->lead_code,
                'name' => $lead->name,
                'mobile' => $lead->mobile,
                'created_at' => $lead->created_at?->format('Y-m-d H:i'),
            ];
            $allocatedCount++;
        }

        return [
            'project_name' => $project?->name ?? 'N/A',
            'campaign_name' => $campaignId ? Campaign::withoutGlobalScopes()->find($campaignId)?->name : 'All Campaigns',
            'client_name' => $client?->name ?? 'N/A',
            'order_number' => $order?->order_number ?? 'N/A',
            'rate_per_lead' => $rate,
            'available_credits' => $availableCredits,
            'client_wallet_balance' => $availableCredits,
            'remaining_order_quantity' => $remainingOrderQty,
            'total_matching' => $totalMatching,
            'total_matching_leads' => $totalMatching,
            'eligible_for_delivery' => count($eligibleLeads),
            'eligible_leads_count' => count($eligibleLeads),
            'skipped_leads_count' => count($skippedLeads),
            'already_delivered' => count(array_filter($skippedLeads, fn($s) => str_contains($s['reason'] ?? '', 'Already delivered'))),
            'insufficient_balance' => count(array_filter($skippedLeads, fn($s) => str_contains($s['reason'] ?? '', 'balance depleted'))),
            'candidate_leads' => array_slice($eligibleLeads, 0, 50),
            'eligible_leads' => array_slice($eligibleLeads, 0, 50),
            'skipped_leads' => array_slice($skippedLeads, 0, 50),
            'will_allocate_count' => count($eligibleLeads),
        ];
    }

    /**
     * Allocate historical leads according to a rule.
     */
    public function allocateHistoricalLeads(LeadAllocationRule $rule, array $leadIds = [], ?User $actor = null): array
    {
        $actorUser = $actor ?? User::role('Super Admin')->first();

        $query = Lead::withoutGlobalScopes()
            ->whereHas('campaign', fn($c) => $c->where('project_id', $rule->project_id));

        if (!empty($leadIds)) {
            $query->whereIn('id', $leadIds);
        } else {
            if ($rule->campaign_id) $query->where('campaign_id', $rule->campaign_id);
            if ($rule->date_range_start) $query->where('created_at', '>=', $rule->date_range_start);
            if ($rule->date_range_end) $query->where('created_at', '<=', $rule->date_range_end);
        }

        $leads = $query->orderBy('id')->get();

        $allocated = 0;
        $skipped = 0;
        $failed = 0;
        $results = [];

        foreach ($leads as $lead) {
            if ($rule->target_quantity !== null && $rule->allocated_quantity >= $rule->target_quantity) {
                $skipped++;
                $results[] = ['lead_id' => $lead->id, 'status' => 'skipped', 'reason' => 'Target quantity reached.'];
                break;
            }

            $res = $this->applyRuleToLead($rule, $lead, 'historical_allocation', $actorUser);
            if ($res['success']) {
                $allocated++;
                $results[] = ['lead_id' => $lead->id, 'status' => 'allocated'];
            } elseif ($res['status'] === 'skipped') {
                $skipped++;
                $results[] = ['lead_id' => $lead->id, 'status' => 'skipped', 'reason' => $res['reason']];
            } else {
                $failed++;
                $results[] = ['lead_id' => $lead->id, 'status' => 'failed', 'reason' => $res['reason'] ?? 'Unknown error'];
            }
        }

        LeadAllocationLog::create([
            'rule_id' => $rule->id,
            'executed_by' => $actorUser->id,
            'trigger_type' => 'historical_allocation',
            'leads_evaluated' => $leads->count(),
            'leads_allocated' => $allocated,
            'leads_skipped' => $skipped,
            'leads_failed' => $failed,
            'summary' => "Historical allocation batch: {$allocated} allocated, {$skipped} skipped, {$failed} failed.",
            'details' => ['results' => array_slice($results, 0, 100)],
        ]);

        return [
            'total_evaluated' => $leads->count(),
            'total_allocated' => $allocated,
            'total_skipped' => $skipped,
            'total_failed' => $failed,
            'results' => $results,
        ];
    }

    /**
     * Manual allocation of selected leads to one or multiple clients.
     */
    public function manualAllocate(array $leadIds, array $clientConfigs, User $actor, string $sharingPolicy = 'exclusive'): array
    {
        $this->deliveryAdmin($actor);

        $leads = Lead::withoutGlobalScopes()->whereIn('id', $leadIds)->get();
        $totalDelivered = 0;
        $totalSkipped = 0;
        $totalFailed = 0;
        $details = [];

        foreach ($leads as $lead) {
            $deliveries = LeadDeliveryItem::where('lead_id', $lead->id)->whereIn('status', ['sent', 'accepted'])->get();

            // Check exclusive collision
            if ($deliveries->contains(fn($d) => $d->sharing_policy === 'exclusive')) {
                $totalSkipped++;
                $details[] = ['lead_id' => $lead->id, 'status' => 'skipped', 'reason' => 'Lead is already allocated exclusively.'];
                continue;
            }

            if ($sharingPolicy === 'exclusive' && $deliveries->isNotEmpty()) {
                $totalSkipped++;
                $details[] = ['lead_id' => $lead->id, 'status' => 'skipped', 'reason' => 'Exclusive allocation not allowed for already-shared lead.'];
                continue;
            }

            $res = $this->distributeLeadToMultipleClients($lead, $clientConfigs, $actor);
            $leadDelivered = false;

            foreach ($clientConfigs as $cfg) {
                $cid = (int)$cfg['client_id'];
                $orderId = !empty($cfg['order_id']) ? (int)$cfg['order_id'] : null;
                $clientRes = $res[$cid] ?? null;

                if ($clientRes && $clientRes['status'] === 'sent') {
                    $leadDelivered = true;
                    $item = LeadDeliveryItem::find($clientRes['item_id']);
                    if ($item) {
                        $item->update([
                            'allocation_method' => 'manual',
                            'sharing_policy' => $sharingPolicy,
                            'order_id' => $orderId,
                        ]);
                    }
                    if ($orderId) {
                        ClientProjectOrder::find($orderId)?->recordDelivery(1);
                    }
                }
            }

            if ($leadDelivered) {
                $totalDelivered++;
                $details[] = ['lead_id' => $lead->id, 'status' => 'allocated', 'results' => $res];
            } else {
                $totalFailed++;
                $details[] = ['lead_id' => $lead->id, 'status' => 'failed', 'results' => $res];
            }
        }

        LeadAllocationLog::create([
            'rule_id' => null,
            'executed_by' => $actor->id,
            'trigger_type' => 'manual_batch',
            'leads_evaluated' => count($leadIds),
            'leads_allocated' => $totalDelivered,
            'leads_skipped' => $totalSkipped,
            'leads_failed' => $totalFailed,
            'summary' => "Manual allocation batch: {$totalDelivered} leads delivered, {$totalSkipped} skipped, {$totalFailed} failed.",
            'details' => ['details' => array_slice($details, 0, 100)],
        ]);

        return [
            'total_leads' => count($leadIds),
            'total_evaluated' => count($leadIds),
            'allocated' => $totalDelivered,
            'total_allocated' => $totalDelivered,
            'skipped' => $totalSkipped,
            'total_skipped' => $totalSkipped,
            'failed' => $totalFailed,
            'total_failed' => $totalFailed,
            'details' => $details,
        ];
    }
}
