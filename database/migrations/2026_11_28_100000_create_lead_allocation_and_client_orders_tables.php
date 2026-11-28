<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('client_project_orders')) {
            Schema::create('client_project_orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number')->unique();
                $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
                $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
                $table->unsignedInteger('purchased_quantity')->default(0);
                $table->unsignedInteger('delivered_quantity')->default(0);
                $table->decimal('rate_per_lead', 10, 2)->default(0.00);
                $table->decimal('total_amount', 10, 2)->default(0.00);
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('status')->default('active'); // active, completed, paused, cancelled
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['client_id', 'project_id', 'status']);
                $table->index(['organization_id', 'status']);
            });
        }

        if (!Schema::hasTable('lead_allocation_rules')) {
            Schema::create('lead_allocation_rules', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
                $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->nullOnDelete();
                $table->string('ad_set_id')->nullable();
                $table->string('ad_id')->nullable();
                $table->foreignId('lead_source_id')->nullable()->constrained('lead_sources')->nullOnDelete();
                $table->timestamp('date_range_start')->nullable();
                $table->timestamp('date_range_end')->nullable();
                $table->foreignId('client_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('client_project_orders')->nullOnDelete();
                $table->string('allocation_method')->default('campaign_based'); // manual, date_based, campaign_based, fixed_quantity, multiple_client
                $table->string('sharing_policy')->default('exclusive'); // exclusive, shared
                $table->string('distribution_strategy')->nullable(); // exclusive, shared, weighted, round_robin
                $table->unsignedInteger('target_quantity')->nullable();
                $table->unsignedInteger('allocated_quantity')->default(0);
                $table->integer('priority')->default(0);
                $table->timestamp('start_at')->nullable();
                $table->timestamp('end_at')->nullable();
                $table->string('status')->default('active'); // active, paused, stopped
                $table->json('config')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['project_id', 'status', 'priority']);
                $table->index(['client_id', 'status']);
            });
        }

        if (!Schema::hasTable('lead_allocation_logs')) {
            Schema::create('lead_allocation_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rule_id')->nullable()->constrained('lead_allocation_rules')->nullOnDelete();
                $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('trigger_type')->default('inbound_lead'); // inbound_lead, manual_batch, historical_allocation, scheduled_cycle
                $table->unsignedInteger('leads_evaluated')->default(0);
                $table->unsignedInteger('leads_allocated')->default(0);
                $table->unsignedInteger('leads_skipped')->default(0);
                $table->unsignedInteger('leads_failed')->default(0);
                $table->text('summary')->nullable();
                $table->json('details')->nullable();
                $table->timestamps();

                $table->index(['rule_id', 'created_at']);
            });
        }

        if (Schema::hasTable('lead_delivery_items')) {
            Schema::table('lead_delivery_items', function (Blueprint $table) {
                if (!Schema::hasColumn('lead_delivery_items', 'allocation_rule_id')) {
                    $table->foreignId('allocation_rule_id')->nullable()->after('campaign_id')->constrained('lead_allocation_rules')->nullOnDelete();
                }
                if (!Schema::hasColumn('lead_delivery_items', 'order_id')) {
                    $table->foreignId('order_id')->nullable()->after('allocation_rule_id')->constrained('client_project_orders')->nullOnDelete();
                }
                if (!Schema::hasColumn('lead_delivery_items', 'allocation_method')) {
                    $table->string('allocation_method')->nullable()->after('order_id');
                }
                if (!Schema::hasColumn('lead_delivery_items', 'sharing_policy')) {
                    $table->string('sharing_policy')->default('exclusive')->after('allocation_method');
                }
                if (!Schema::hasColumn('lead_delivery_items', 'client_feedback')) {
                    $table->text('client_feedback')->nullable()->after('failure_reason');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lead_delivery_items')) {
            Schema::table('lead_delivery_items', function (Blueprint $table) {
                $cols = array_filter(['client_feedback', 'sharing_policy', 'allocation_method', 'order_id', 'allocation_rule_id'], fn($c) => Schema::hasColumn('lead_delivery_items', $c));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('lead_allocation_logs');
        Schema::dropIfExists('lead_allocation_rules');
        Schema::dropIfExists('client_project_orders');
    }
};
