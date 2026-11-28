<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <div class="p-2.5 rounded-xl bg-ink text-white shadow-xs">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-ink tracking-tight">Centralized Master Lead Pool & Dynamic Allocation</h1>
                    <p class="text-xs text-muted mt-0.5">Separate project developer ownership from client recipients, configure automated allocation rules, and fulfill client lead purchase orders.</p>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            <button type="button" wire:click="openCreateOrderModal"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-border bg-surface hover:bg-canvas text-xs font-semibold text-ink transition shadow-2xs cursor-pointer">
                <svg class="w-4 h-4 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>New Client Order</span>
            </button>
            <button type="button" wire:click="openCreateRuleModal"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-ink hover:bg-black text-white text-xs font-bold transition shadow-xs cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                <span>New Allocation Rule</span>
            </button>
        </div>
    </div>

    <!-- Feedback messages -->
    @if (session()->has('message'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between shadow-2xs">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                <span>{{ session('message') }}</span>
            </div>
        </div>
    @endif
    @if (session()->has('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between shadow-2xs">
            <div class="flex items-center gap-2">
                <svg class="w-4 h-4 text-rose-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    <!-- Metrics Cards -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3.5">
        <div class="bg-surface rounded-2xl border border-border p-4 shadow-2xs">
            <span class="text-[11px] font-semibold text-muted uppercase tracking-wider block">Master Pool Leads</span>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-ink">{{ number_format($totalPoolLeads) }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-canvas border border-border text-muted">Total</span>
            </div>
        </div>
        <div class="bg-surface rounded-2xl border border-border p-4 shadow-2xs">
            <span class="text-[11px] font-semibold text-emerald-600 uppercase tracking-wider block">Allocated Leads</span>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-emerald-600">{{ number_format($allocatedLeads) }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Delivered</span>
            </div>
        </div>
        <div class="bg-surface rounded-2xl border border-border p-4 shadow-2xs">
            <span class="text-[11px] font-semibold text-amber-600 uppercase tracking-wider block">Unallocated Leads</span>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-amber-600">{{ number_format($unallocatedLeads) }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-amber-50 text-amber-700 border border-amber-200">Pending Pool</span>
            </div>
        </div>
        <div class="bg-surface rounded-2xl border border-border p-4 shadow-2xs">
            <span class="text-[11px] font-semibold text-purple-600 uppercase tracking-wider block">Active Rules</span>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-purple-600">{{ number_format($activeRulesCount) }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-purple-50 text-purple-700 border border-purple-200">Engine</span>
            </div>
        </div>
        <div class="bg-surface rounded-2xl border border-border p-4 shadow-2xs">
            <span class="text-[11px] font-semibold text-blue-600 uppercase tracking-wider block">Active Orders</span>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-black text-blue-600">{{ number_format($activeOrdersCount) }}</span>
                <span class="text-[10px] px-2 py-0.5 rounded-full font-bold bg-blue-50 text-blue-700 border border-blue-200">Purchased</span>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="bg-surface rounded-2xl border border-border shadow-2xs p-5 space-y-5">
        <div class="flex items-center gap-6 text-xs font-semibold border-b border-border pb-1">
            <button type="button" wire:click="$set('activeTab', 'rules')"
                @class([
                    'pb-3 transition border-b-2 cursor-pointer flex items-center gap-2',
                    'border-ink text-ink font-bold' => $activeTab === 'rules',
                    'border-transparent text-muted hover:text-ink' => $activeTab !== 'rules',
                ])>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                <span>Allocation Rules & Policies</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-canvas border border-border text-ink">{{ $rules->total() }}</span>
            </button>

            <button type="button" wire:click="$set('activeTab', 'orders')"
                @class([
                    'pb-3 transition border-b-2 cursor-pointer flex items-center gap-2',
                    'border-ink text-ink font-bold' => $activeTab === 'orders',
                    'border-transparent text-muted hover:text-ink' => $activeTab !== 'orders',
                ])>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span>Client Lead Orders</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-canvas border border-border text-ink">{{ $orders->total() }}</span>
            </button>

            <button type="button" wire:click="$set('activeTab', 'master_pool')"
                @class([
                    'pb-3 transition border-b-2 cursor-pointer flex items-center gap-2',
                    'border-ink text-ink font-bold' => $activeTab === 'master_pool',
                    'border-transparent text-muted hover:text-ink' => $activeTab !== 'master_pool',
                ])>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"/></svg>
                <span>Master Lead Pool</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-canvas border border-border text-ink">{{ $masterLeads->total() }}</span>
            </button>

            <button type="button" wire:click="$set('activeTab', 'logs')"
                @class([
                    'pb-3 transition border-b-2 cursor-pointer flex items-center gap-2',
                    'border-ink text-ink font-bold' => $activeTab === 'logs',
                    'border-transparent text-muted hover:text-ink' => $activeTab !== 'logs',
                ])>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Allocation Execution Logs</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-canvas border border-border text-ink">{{ $logs->total() }}</span>
            </button>
        </div>

        <!-- TAB 1: RULES -->
        @if ($activeTab === 'rules')
            <div class="space-y-4">
                <!-- Filters -->
                <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
                    <div class="flex flex-1 gap-2.5 items-center w-full flex-wrap">
                        <div class="relative flex-1 min-w-[200px]">
                            <input type="text" wire:model.live.debounce.300ms="searchRule"
                                placeholder="Search rules by name..."
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink placeholder:text-muted focus:ring-1 focus:ring-ink focus:border-ink">
                        </div>
                        <select wire:model.live="filterRuleProjectId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Projects</option>
                            @foreach ($projects as $proj)
                                <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterRuleClientId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Clients</option>
                            @foreach ($clients as $cl)
                                <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->organization?->name ?: 'No Org' }})</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterRuleStatus"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="paused">Paused</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                </div>

                <!-- Rules Table -->
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="w-full text-left text-xs divide-y divide-border">
                        <thead class="bg-canvas/50 text-muted font-bold uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="px-4 py-3">Rule Name & Project</th>
                                <th class="px-4 py-3">Recipient Client</th>
                                <th class="px-4 py-3">Order #</th>
                                <th class="px-4 py-3">Method & Policy</th>
                                <th class="px-4 py-3">Allocated / Target</th>
                                <th class="px-4 py-3">Priority</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface">
                            @forelse ($rules as $rule)
                                <tr class="hover:bg-canvas/30 transition">
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-ink">{{ $rule->name }}</div>
                                        <div class="text-[11px] text-muted flex items-center gap-1.5 mt-0.5">
                                            <span>{{ $rule->project?->name ?: 'Any Project' }}</span>
                                            @if($rule->campaign)
                                                <span>•</span>
                                                <span class="text-indigo-600 font-medium">{{ $rule->campaign->name }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($rule->allocation_method === 'multiple_client')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                Multi-Client ({{ count($rule->config['clients'] ?? []) }})
                                            </span>
                                        @else
                                            <div class="font-semibold text-ink">{{ $rule->client?->name ?: 'Order Client' }}</div>
                                            <div class="text-[10px] text-muted">{{ $rule->organization?->name ?: ($rule->client?->organization?->name ?: 'Direct') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($rule->order)
                                            <span class="font-mono text-[11px] font-semibold text-ink bg-canvas px-2 py-0.5 rounded border border-border">
                                                {{ $rule->order->order_number }}
                                            </span>
                                        @else
                                            <span class="text-muted text-[11px]">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-canvas border border-border text-ink">
                                                {{ str_replace('_', ' ', ucfirst($rule->allocation_method)) }}
                                            </span>
                                            @if($rule->sharing_policy === 'exclusive')
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                                    Exclusive
                                                </span>
                                            @else
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                                    Shared
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="space-y-1 min-w-[120px]">
                                            <div class="flex items-center justify-between text-[11px]">
                                                <span class="font-bold text-ink">{{ $rule->allocated_quantity }}</span>
                                                <span class="text-muted">/ {{ $rule->target_quantity !== null ? $rule->target_quantity : '∞' }}</span>
                                            </div>
                                            @if($rule->target_quantity)
                                                @php $pct = min(100, round(($rule->allocated_quantity / $rule->target_quantity) * 100)); @endphp
                                                <div class="w-full bg-canvas rounded-full h-1.5 border border-border/50 overflow-hidden">
                                                    <div class="bg-ink h-1.5 rounded-full" style="width: {{ $pct }}%"></div>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="font-mono font-bold text-xs text-ink">{{ $rule->priority }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($rule->status === 'active')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                                        @elseif($rule->status === 'paused')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Paused</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-100 text-gray-700 border border-gray-300">Completed</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button type="button" wire:click="openPreviewModal({{ $rule->id }})" title="Preview & Historical Allocation"
                                                class="p-1.5 rounded-lg border border-border bg-canvas hover:bg-surface text-ink text-xs transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            </button>
                                            <button type="button" wire:click="toggleRuleStatus({{ $rule->id }})" title="{{ $rule->status === 'active' ? 'Pause Rule' : 'Activate Rule' }}"
                                                class="p-1.5 rounded-lg border border-border bg-canvas hover:bg-surface text-ink text-xs transition cursor-pointer">
                                                @if($rule->status === 'active')
                                                    <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @else
                                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                @endif
                                            </button>
                                            <button type="button" wire:click="openEditRuleModal({{ $rule->id }})" title="Edit Rule"
                                                class="p-1.5 rounded-lg border border-border bg-canvas hover:bg-surface text-ink text-xs transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                            <button type="button" wire:click="deleteRule({{ $rule->id }})" wire:confirm="Are you sure you want to delete this allocation rule?" title="Delete Rule"
                                                class="p-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="p-8 text-center text-muted">
                                        <p class="font-semibold text-ink text-sm">No allocation rules configured.</p>
                                        <p class="text-xs text-muted mt-1">Create rules to dynamically allocate inbound leads from campaigns to purchasing clients.</p>
                                        <button type="button" wire:click="openCreateRuleModal" class="mt-3 px-3.5 py-1.5 rounded-xl bg-ink text-white text-xs font-bold cursor-pointer">
                                            Add First Rule
                                        </button>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $rules->links() }}</div>
            </div>
        @endif

        <!-- TAB 2: ORDERS -->
        @if ($activeTab === 'orders')
            <div class="space-y-4">
                <!-- Filters -->
                <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
                    <div class="flex flex-1 gap-2.5 items-center w-full flex-wrap">
                        <div class="relative flex-1 min-w-[200px]">
                            <input type="text" wire:model.live.debounce.300ms="searchOrder"
                                placeholder="Search by order # or client..."
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink placeholder:text-muted focus:ring-1 focus:ring-ink focus:border-ink">
                        </div>
                        <select wire:model.live="filterOrderClientId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Clients</option>
                            @foreach ($clients as $cl)
                                <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->organization?->name ?: 'No Org' }})</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterOrderProjectId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Projects</option>
                            @foreach ($projects as $proj)
                                <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterOrderStatus"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                </div>

                <!-- Orders Table -->
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="w-full text-left text-xs divide-y divide-border">
                        <thead class="bg-canvas/50 text-muted font-bold uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="px-4 py-3">Order Number</th>
                                <th class="px-4 py-3">Purchasing Client</th>
                                <th class="px-4 py-3">Project / Campaign</th>
                                <th class="px-4 py-3">Purchased Qty</th>
                                <th class="px-4 py-3">Delivered</th>
                                <th class="px-4 py-3">Remaining</th>
                                <th class="px-4 py-3">Rate / Lead</th>
                                <th class="px-4 py-3">Validity</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface">
                            @forelse ($orders as $order)
                                <tr class="hover:bg-canvas/30 transition">
                                    <td class="px-4 py-3">
                                        <span class="font-mono font-bold text-xs text-ink">{{ $order->order_number }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-ink">{{ $order->client?->name }}</div>
                                        <div class="text-[10px] text-muted">{{ $order->organization?->name ?: 'Direct Client' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-ink">{{ $order->project?->name ?: 'Any Project' }}</div>
                                        @if($order->campaign)
                                            <div class="text-[10px] text-indigo-600 font-medium">{{ $order->campaign->name }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-bold text-ink">
                                        {{ number_format($order->purchased_quantity) }}
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-emerald-600">
                                        {{ number_format($order->delivered_quantity) }}
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-amber-600">
                                        {{ number_format($order->remainingQuantity()) }}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-ink">
                                        {{ number_format($order->rate_per_lead, 1) }} Cr
                                    </td>
                                    <td class="px-4 py-3 text-[11px] text-muted">
                                        @if($order->start_date || $order->end_date)
                                            <div>{{ $order->start_date ? $order->start_date->format('d M Y') : 'Start' }}</div>
                                            <div>{{ $order->end_date ? 'to ' . $order->end_date->format('d M Y') : 'No expiry' }}</div>
                                        @else
                                            <span>Unlimited</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($order->status === 'active')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                                        @elseif($order->status === 'completed')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">Completed</span>
                                        @elseif($order->status === 'pending')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Pending</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Cancelled</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button type="button" wire:click="toggleOrderStatus({{ $order->id }})" title="Toggle Active / Cancelled"
                                                class="p-1.5 rounded-lg border border-border bg-canvas hover:bg-surface text-ink text-xs transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                            </button>
                                            <button type="button" wire:click="openEditOrderModal({{ $order->id }})" title="Edit Order"
                                                class="p-1.5 rounded-lg border border-border bg-canvas hover:bg-surface text-ink text-xs transition cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="p-8 text-center text-muted">
                                        <p class="font-semibold text-ink text-sm">No client lead orders found.</p>
                                        <p class="text-xs text-muted mt-1">Create purchase orders for clients purchasing project leads.</p>
                                        <button type="button" wire:click="openCreateOrderModal" class="mt-3 px-3.5 py-1.5 rounded-xl bg-ink text-white text-xs font-bold cursor-pointer">
                                            Create First Order
                                        </button>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $orders->links() }}</div>
            </div>
        @endif

        <!-- TAB 3: MASTER POOL -->
        @if ($activeTab === 'master_pool')
            <div class="space-y-4">
                <!-- Filters & Batch Actions -->
                <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
                    <div class="flex flex-1 gap-2.5 items-center w-full flex-wrap">
                        <div class="relative flex-1 min-w-[200px]">
                            <input type="text" wire:model.live.debounce.300ms="searchPool"
                                placeholder="Search leads by code, name, phone, email..."
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink placeholder:text-muted focus:ring-1 focus:ring-ink focus:border-ink">
                        </div>
                        <select wire:model.live="filterPoolProjectId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Projects</option>
                            @foreach ($projects as $proj)
                                <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterPoolCampaignId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Campaigns</option>
                            @foreach ($campaigns as $camp)
                                <option value="{{ $camp->id }}">{{ $camp->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterPoolAllocationStatus"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="all">All Pool Leads</option>
                            <option value="unallocated">Unallocated Only</option>
                            <option value="allocated">Allocated Only</option>
                        </select>
                    </div>

                    @if(count($selectedLeadIds) > 0)
                        <div class="shrink-0">
                            <button type="button" wire:click="openManualModal"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold transition shadow-xs cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                <span>Allocate Selected ({{ count($selectedLeadIds) }})</span>
                            </button>
                        </div>
                    @endif
                </div>

                <!-- Master Pool Table -->
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="w-full text-left text-xs divide-y divide-border">
                        <thead class="bg-canvas/50 text-muted font-bold uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="px-4 py-3 w-8">
                                    <input type="checkbox" wire:model.live="selectAllOnPage"
                                        wire:change="toggleSelectAllOnPage({{ json_encode($masterLeads->pluck('id')->all()) }})"
                                        class="rounded border-border text-ink focus:ring-ink">
                                </th>
                                <th class="px-4 py-3">Lead Code & Name</th>
                                <th class="px-4 py-3">Mobile & Email</th>
                                <th class="px-4 py-3">Project & Campaign</th>
                                <th class="px-4 py-3">Lead Source</th>
                                <th class="px-4 py-3">Created Date</th>
                                <th class="px-4 py-3">Delivered Recipients</th>
                                <th class="px-4 py-3 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface">
                            @forelse ($masterLeads as $lead)
                                @php
                                    $deliveredItems = $lead->deliveryItems->whereIn('status', ['sent', 'accepted']);
                                    $isAllocated = $deliveredItems->isNotEmpty();
                                @endphp
                                <tr class="hover:bg-canvas/30 transition">
                                    <td class="px-4 py-3">
                                        <input type="checkbox" value="{{ $lead->id }}" wire:model.live="selectedLeadIds"
                                            class="rounded border-border text-ink focus:ring-ink">
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-mono font-bold text-ink">{{ $lead->lead_code }}</div>
                                        <div class="text-[11px] text-muted">{{ $lead->name }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-ink">{{ $lead->mobile ?: '—' }}</div>
                                        <div class="text-[10px] text-muted">{{ $lead->email ?: '—' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-ink">{{ $lead->campaign?->project?->name ?: 'No Project' }}</div>
                                        <div class="text-[10px] text-indigo-600 font-medium">{{ $lead->campaign?->name ?: 'Direct' }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-canvas border border-border text-ink">
                                            {{ $lead->leadSource?->name ?: 'Inbound' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-[11px] text-muted">
                                        {{ $lead->created_at?->format('d M Y, H:i') }}
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($isAllocated)
                                            <div class="flex flex-col gap-1">
                                                @foreach ($deliveredItems as $di)
                                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                                                        <span>{{ $di->client?->name ?: "Client #{$di->client_id}" }}</span>
                                                        <span class="text-[9px] text-emerald-600">({{ $di->sharing_policy ?: 'delivered' }})</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-[11px] text-amber-600 font-medium">Pool (Unallocated)</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        @if($isAllocated)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Allocated</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">In Pool</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="p-8 text-center text-muted">
                                        <p class="font-semibold text-ink text-sm">No leads match the selected filter criteria.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $masterLeads->links() }}</div>
            </div>
        @endif

        <!-- TAB 4: LOGS -->
        @if ($activeTab === 'logs')
            <div class="space-y-4">
                <!-- Filters -->
                <div class="flex flex-col sm:flex-row gap-3 items-center justify-between">
                    <div class="flex flex-1 gap-2.5 items-center w-full flex-wrap">
                        <div class="relative flex-1 min-w-[200px]">
                            <input type="text" wire:model.live.debounce.300ms="searchLog"
                                placeholder="Search logs by summary..."
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink placeholder:text-muted focus:ring-1 focus:ring-ink focus:border-ink">
                        </div>
                        <select wire:model.live="filterLogRuleId"
                            class="text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink">
                            <option value="">All Rules</option>
                            @foreach ($rules as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Logs Table -->
                <div class="overflow-x-auto rounded-xl border border-border">
                    <table class="w-full text-left text-xs divide-y divide-border">
                        <thead class="bg-canvas/50 text-muted font-bold uppercase text-[10px] tracking-wider">
                            <tr>
                                <th class="px-4 py-3">Timestamp</th>
                                <th class="px-4 py-3">Rule</th>
                                <th class="px-4 py-3">Trigger Type</th>
                                <th class="px-4 py-3">Results</th>
                                <th class="px-4 py-3">Summary</th>
                                <th class="px-4 py-3">Executed By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface">
                            @forelse ($logs as $log)
                                <tr class="hover:bg-canvas/30 transition">
                                    <td class="px-4 py-3 font-mono text-[11px] text-muted whitespace-nowrap">
                                        {{ $log->created_at?->format('d M Y, H:i:s') }}
                                    </td>
                                    <td class="px-4 py-3">
                                        @if($log->rule)
                                            <span class="font-bold text-ink">{{ $log->rule->name }}</span>
                                        @else
                                            <span class="text-muted text-[11px]">Direct Manual</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-canvas border border-border text-ink">
                                            {{ str_replace('_', ' ', $log->trigger_type) }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                +{{ $log->leads_allocated }} allocated
                                            </span>
                                            @if($log->leads_skipped > 0)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                    {{ $log->leads_skipped }} skipped
                                                </span>
                                            @endif
                                            @if($log->leads_failed > 0)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                    {{ $log->leads_failed }} failed
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-ink max-w-md truncate">
                                        {{ $log->summary }}
                                    </td>
                                    <td class="px-4 py-3 text-[11px] text-muted">
                                        {{ $log->executor?->name ?: 'System Job' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="p-8 text-center text-muted">
                                        <p class="font-semibold text-ink text-sm">No allocation logs recorded yet.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $logs->links() }}</div>
            </div>
        @endif
    </div>

    <!-- MODAL 1: RULE FORM (CREATE / EDIT) -->
    @if ($showRuleModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs overflow-y-auto">
            <div class="bg-surface rounded-2xl border border-border shadow-xl max-w-2xl w-full p-6 space-y-5 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-border">
                    <h3 class="text-base font-bold text-ink">
                        {{ $editingRuleId ? 'Edit Allocation Rule' : 'New Allocation Rule' }}
                    </h3>
                    <button type="button" wire:click="$set('showRuleModal', false)" class="text-muted hover:text-ink">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveRule" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-ink mb-1">Rule Name *</label>
                            <input type="text" wire:model="ruleName" placeholder="e.g. Truegrowth Realty - Studio 135 Order Allocation"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            @error('ruleName') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Project *</label>
                            <select wire:model.live="ruleProjectId"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="">Select Project</option>
                                @foreach ($projects as $proj)
                                    <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                                @endforeach
                            </select>
                            @error('ruleProjectId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Campaign (Optional)</label>
                            <select wire:model="ruleCampaignId"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="">Any Campaign under Project</option>
                                @foreach ($campaigns as $camp)
                                    <option value="{{ $camp->id }}">{{ $camp->name }}</option>
                                @endforeach
                            </select>
                            @error('ruleCampaignId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Allocation Method *</label>
                            <select wire:model.live="ruleAllocationMethod"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="fixed_quantity">Fixed Quantity (Cap)</option>
                                <option value="campaign_based">Campaign-Based (Continuous)</option>
                                <option value="date_based">Date-Based Range</option>
                                <option value="multiple_client">Multiple Client Distribution</option>
                                <option value="manual">Manual Batch Trigger</option>
                            </select>
                            @error('ruleAllocationMethod') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Sharing Policy *</label>
                            <select wire:model="ruleSharingPolicy"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="exclusive">Exclusive (Lead delivered to 1 client only)</option>
                                <option value="shared">Shared (Lead can be co-shared with other clients)</option>
                            </select>
                            @error('ruleSharingPolicy') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        @if($ruleAllocationMethod !== 'multiple_client')
                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Recipient Client *</label>
                                <select wire:model.live="ruleClientId"
                                    class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                    <option value="">Select Client User</option>
                                    @foreach ($clients as $cl)
                                        <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->organization?->name ?: 'Direct' }})</option>
                                    @endforeach
                                </select>
                                @error('ruleClientId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink mb-1">Associate Client Order (Optional)</label>
                                <select wire:model="ruleOrderId"
                                    class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                    <option value="">None (Custom or default pricing)</option>
                                    @foreach ($clientOrders as $co)
                                        <option value="{{ $co->id }}">{{ $co->order_number }} - {{ $co->purchased_quantity }} leads (Rem: {{ $co->remainingQuantity() }})</option>
                                    @endforeach
                                </select>
                                @error('ruleOrderId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                            </div>
                        @else
                            <div class="md:col-span-2 space-y-2 border border-border rounded-xl p-3 bg-canvas/40">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-ink">Multi-Client Distribution Config</span>
                                    <button type="button" wire:click="addMultiClientRow" class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer">
                                        + Add Client
                                    </button>
                                </div>
                                <div class="space-y-2">
                                    @foreach ($ruleMultiClients as $index => $mc)
                                        <div class="flex items-center gap-2">
                                            <select wire:model="ruleMultiClients.{{ $index }}.client_id" class="text-xs rounded-xl border border-border bg-canvas px-2.5 py-1.5 flex-1">
                                                <option value="">Select Client</option>
                                                @foreach ($clients as $cl)
                                                    <option value="{{ $cl->id }}">{{ $cl->name }}</option>
                                                @endforeach
                                            </select>
                                            <input type="number" wire:model="ruleMultiClients.{{ $index }}.weight" placeholder="Weight" min="1"
                                                class="w-20 text-xs rounded-xl border border-border bg-canvas px-2.5 py-1.5 text-ink">
                                            <button type="button" wire:click="removeMultiClientRow({{ $index }})" class="text-rose-600 hover:text-rose-800 text-xs p-1">
                                                ✕
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Target Lead Quantity</label>
                            <input type="number" wire:model="ruleTargetQuantity" placeholder="e.g. 100 (leave blank for unlimited)" min="1"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            @error('ruleTargetQuantity') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Rule Priority (Higher runs first)</label>
                            <input type="number" wire:model="rulePriority" min="0" max="1000"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            @error('rulePriority') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Lead Generation Date Start</label>
                            <input type="date" wire:model="ruleDateRangeStart"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Lead Generation Date End</label>
                            <input type="date" wire:model="ruleDateRangeEnd"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Rule Status *</label>
                            <select wire:model="ruleStatus"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="active">Active</option>
                                <option value="paused">Paused</option>
                                <option value="completed">Completed</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-border">
                        <button type="button" wire:click="$set('showRuleModal', false)"
                            class="px-4 py-2 rounded-xl border border-border bg-canvas hover:bg-surface text-xs font-semibold text-ink cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-5 py-2 rounded-xl bg-ink hover:bg-black text-white text-xs font-bold cursor-pointer shadow-xs">
                            {{ $editingRuleId ? 'Update Rule' : 'Create Rule' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 2: ORDER FORM (CREATE / EDIT) -->
    @if ($showOrderModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs overflow-y-auto">
            <div class="bg-surface rounded-2xl border border-border shadow-xl max-w-lg w-full p-6 space-y-5 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-border">
                    <h3 class="text-base font-bold text-ink">
                        {{ $editingOrderId ? 'Edit Client Order' : 'Create Client Lead Order' }}
                    </h3>
                    <button type="button" wire:click="$set('showOrderModal', false)" class="text-muted hover:text-ink">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveOrder" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Order Number *</label>
                        <input type="text" wire:model="orderNumber"
                            class="w-full text-xs font-mono rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        @error('orderNumber') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Purchasing Client *</label>
                        <select wire:model.live="orderClientId"
                            class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            <option value="">Select Client</option>
                            @foreach ($clients as $cl)
                                <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->organization?->name ?: 'Direct' }})</option>
                            @endforeach
                        </select>
                        @error('orderClientId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Project *</label>
                        <select wire:model="orderProjectId"
                            class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            <option value="">Select Project</option>
                            @foreach ($projects as $proj)
                                <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                            @endforeach
                        </select>
                        @error('orderProjectId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Purchased Quantity *</label>
                            <input type="number" wire:model="orderPurchasedQuantity" min="1"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            @error('orderPurchasedQuantity') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Rate per Lead (Cr) *</label>
                            <input type="number" step="0.1" wire:model="orderRatePerLead" min="0"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            @error('orderRatePerLead') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Start Date</label>
                            <input type="date" wire:model="orderStartDate"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">End Date</label>
                            <input type="date" wire:model="orderEndDate"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Status *</label>
                        <select wire:model="orderStatus"
                            class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-border">
                        <button type="button" wire:click="$set('showOrderModal', false)"
                            class="px-4 py-2 rounded-xl border border-border bg-canvas hover:bg-surface text-xs font-semibold text-ink cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                            class="px-5 py-2 rounded-xl bg-ink hover:bg-black text-white text-xs font-bold cursor-pointer shadow-xs">
                            {{ $editingOrderId ? 'Update Order' : 'Create Order' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- MODAL 3: PREVIEW ALLOCATION -->
    @if ($showPreviewModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs overflow-y-auto">
            <div class="bg-surface rounded-2xl border border-border shadow-xl max-w-2xl w-full p-6 space-y-5 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-border">
                    <div>
                        <h3 class="text-base font-bold text-ink">Allocation Rule Preview</h3>
                        <p class="text-xs text-muted">Simulation of eligible leads from Master Pool matching this rule.</p>
                    </div>
                    <button type="button" wire:click="closePreviewModal" class="text-muted hover:text-ink">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                @if($previewActionMessage)
                    <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-900 text-xs font-semibold">
                        {{ $previewActionMessage }}
                    </div>
                @endif

                @if ($previewLoading)
                    <div class="py-12 text-center text-muted text-xs">Loading simulation...</div>
                @elseif ($previewData)
                    <div class="grid grid-cols-4 gap-3 text-center">
                        <div class="bg-canvas rounded-xl p-3 border border-border">
                            <span class="text-[10px] text-muted uppercase font-bold block">Total Matching</span>
                            <span class="text-xl font-bold text-ink mt-1 block">{{ $previewData['total_matching'] ?? 0 }}</span>
                        </div>
                        <div class="bg-canvas rounded-xl p-3 border border-border">
                            <span class="text-[10px] text-muted uppercase font-bold block">Already Delivered</span>
                            <span class="text-xl font-bold text-amber-600 mt-1 block">{{ $previewData['already_delivered'] ?? 0 }}</span>
                        </div>
                        <div class="bg-canvas rounded-xl p-3 border border-border">
                            <span class="text-[10px] text-muted uppercase font-bold block">Insufficient Balance</span>
                            <span class="text-xl font-bold text-rose-600 mt-1 block">{{ $previewData['insufficient_balance'] ?? 0 }}</span>
                        </div>
                        <div class="bg-canvas rounded-xl p-3 border border-border">
                            <span class="text-[10px] text-muted uppercase font-bold block">Eligible for Delivery</span>
                            <span class="text-xl font-bold text-emerald-600 mt-1 block">{{ $previewData['eligible_for_delivery'] ?? 0 }}</span>
                        </div>
                    </div>

                    @if(!empty($previewData['candidate_leads']))
                        <div class="space-y-2">
                            <span class="text-xs font-bold text-ink">Preview Eligible Leads (First {{ count($previewData['candidate_leads']) }})</span>
                            <div class="overflow-x-auto rounded-xl border border-border">
                                <table class="w-full text-left text-xs divide-y divide-border">
                                    <thead class="bg-canvas/50 text-muted font-bold text-[10px]">
                                        <tr>
                                            <th class="px-3 py-2">Lead Code</th>
                                            <th class="px-3 py-2">Name</th>
                                            <th class="px-3 py-2">Mobile</th>
                                            <th class="px-3 py-2">Created</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border">
                                        @foreach ($previewData['candidate_leads'] as $cand)
                                            <tr>
                                                <td class="px-3 py-2 font-mono font-bold">{{ $cand['code'] ?? '—' }}</td>
                                                <td class="px-3 py-2">{{ $cand['name'] ?? '—' }}</td>
                                                <td class="px-3 py-2">{{ $cand['mobile'] ?? '—' }}</td>
                                                <td class="px-3 py-2 text-muted">{{ $cand['created_at'] ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    <div class="flex items-center justify-between pt-4 border-t border-border">
                        <span class="text-xs text-muted">
                            Client Wallet Balance: <span class="font-bold text-ink">{{ $previewData['client_wallet_balance'] ?? 0 }} Cr</span>
                        </span>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="closePreviewModal"
                                class="px-4 py-2 rounded-xl border border-border bg-canvas hover:bg-surface text-xs font-semibold text-ink cursor-pointer">
                                Close
                            </button>
                            @if(($previewData['eligible_for_delivery'] ?? 0) > 0)
                                <button type="button" wire:click="executePreviewAllocation"
                                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-xs cursor-pointer">
                                    Allocate Eligible Leads Now
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- MODAL 4: MANUAL ALLOCATION -->
    @if ($showManualModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs overflow-y-auto">
            <div class="bg-surface rounded-2xl border border-border shadow-xl max-w-lg w-full p-6 space-y-5 my-8">
                <div class="flex items-center justify-between pb-3 border-b border-border">
                    <div>
                        <h3 class="text-base font-bold text-ink">Manual Pool Allocation</h3>
                        <p class="text-xs text-muted">Allocate {{ count($selectedLeadIds) }} selected leads directly to a client.</p>
                    </div>
                    <button type="button" wire:click="closeManualModal" class="text-muted hover:text-ink">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                @if($manualAllocationResult)
                    <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                        Allocation finished: {{ $manualAllocationResult['allocated'] }} allocated, {{ $manualAllocationResult['skipped'] }} skipped, {{ $manualAllocationResult['failed'] }} failed.
                    </div>
                @endif

                <form wire:submit.prevent="executeManualAllocation" class="space-y-4">
                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Target Recipient Client *</label>
                        <select wire:model="manualClientId"
                            class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            <option value="">Select Client</option>
                            @foreach ($clients as $cl)
                                <option value="{{ $cl->id }}">{{ $cl->name }} ({{ $cl->organization?->name ?: 'Direct' }})</option>
                            @endforeach
                        </select>
                        @error('manualClientId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink mb-1">Target Project Context *</label>
                        <select wire:model="manualProjectId"
                            class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                            <option value="">Select Project</option>
                            @foreach ($projects as $proj)
                                <option value="{{ $proj->id }}">{{ $proj->name }}</option>
                            @endforeach
                        </select>
                        @error('manualProjectId') <span class="text-rose-600 text-[10px] mt-0.5 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Custom Rate / Lead (Optional)</label>
                            <input type="number" step="0.1" wire:model="manualRate" placeholder="Default pricing"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink mb-1">Sharing Policy *</label>
                            <select wire:model="manualSharingPolicy"
                                class="w-full text-xs rounded-xl border border-border bg-canvas px-3 py-2 text-ink focus:ring-1 focus:ring-ink">
                                <option value="exclusive">Exclusive</option>
                                <option value="shared">Shared</option>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-border">
                        <button type="button" wire:click="closeManualModal"
                            class="px-4 py-2 rounded-xl border border-border bg-canvas hover:bg-surface text-xs font-semibold text-ink cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled"
                            class="px-5 py-2 rounded-xl bg-ink hover:bg-black text-white text-xs font-bold cursor-pointer shadow-xs disabled:opacity-50">
                            <span wire:loading.remove>Confirm & Allocate</span>
                            <span wire:loading>Processing...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
