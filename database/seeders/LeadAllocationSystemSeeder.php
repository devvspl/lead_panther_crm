<?php

namespace Database\Seeders;

use App\Models\{
    Campaign,
    ClientProjectOrder,
    CreditWallet,
    LeadAllocationRule,
    LeadSource,
    Organization,
    Project,
    User
};
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LeadAllocationSystemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     * Idempotently configures Gulmohar Studio 135 project developer,
     * Truegrowth Realty lead purchasing client, active client order,
     * and dynamic allocation rule.
     */
    public function run(): void
    {
        DB::transaction(function () {
            // 1. Resolve or Create Gulmohar Developer Org & User
            $gulmoharOrg = Organization::firstOrCreate(
                ['id' => 41],
                ['name' => 'Gulmohar Studio 135', 'status' => 'active']
            );

            $gulmoharUser = User::firstOrCreate(
                ['id' => 110],
                [
                    'name' => 'Gulmohar Studio 135',
                    'email' => '8010226226@leadpanther.com',
                    'mobile' => '8010226226',
                    'organization_id' => $gulmoharOrg->id,
                    'status' => 'active',
                    'password' => bcrypt('password123'),
                ]
            );

            // 2. Resolve or Create Truegrowth Realty Purchasing Client Org & User
            $truegrowthOrg = Organization::firstOrCreate(
                ['id' => 43],
                ['name' => 'Truegrowth Realty', 'status' => 'active']
            );

            $truegrowthUser = User::firstOrCreate(
                ['id' => 112],
                [
                    'name' => 'Truegrowth Realty',
                    'email' => 'truegrowthrealty@leadpanther.com',
                    'mobile' => '9999988888',
                    'organization_id' => $truegrowthOrg->id,
                    'status' => 'active',
                    'password' => bcrypt('password123'),
                ]
            );

            // Ensure Truegrowth Realty has a credit wallet with sufficient balance
            $wallet = CreditWallet::firstOrCreate(
                ['client_id' => $truegrowthUser->id],
                [
                    'balance' => 250,
                ]
            );
            if ($wallet->balance < 250) {
                $wallet->update(['balance' => 250]);
            }

            // 3. Resolve or Create Project: Gulmohar Studio 135
            // Owned by developer Gulmohar (client_id = 110)
            $project = Project::withoutGlobalScopes()->where('name', 'Gulmohar Studio 135')->first();
            if (!$project) {
                $project = Project::withoutGlobalScopes()->updateOrCreate(
                    ['id' => 233],
                    [
                        'name' => 'Gulmohar Studio 135',
                        'client_id' => $gulmoharUser->id,
                        'status' => 'active',
                    ]
                );
            }

            // 4. Resolve or Create Meta Campaign
            $leadSource = LeadSource::firstOrCreate(['name' => 'meta'], ['name' => 'meta']);
            $campaign = Campaign::withoutGlobalScopes()->updateOrCreate(
                [
                    'project_id' => $project->id,
                    'name' => 'Studio Noida Exp 50 – 2 gulmohar',
                ],
                [
                    'lead_source_id' => $leadSource->id,
                    'utm_campaign' => 'studio-noida-exp-50-2-gulmohar',
                    'status' => 'active',
                ]
            );

            // 5. Create Client Project Order for Truegrowth Realty
            $order = ClientProjectOrder::updateOrCreate(
                [
                    'order_number' => 'ORD-TG-GULMOHAR-100',
                ],
                [
                    'client_id' => $truegrowthUser->id,
                    'organization_id' => $truegrowthOrg->id,
                    'project_id' => $project->id,
                    'campaign_id' => $campaign->id,
                    'purchased_quantity' => 100,
                    'delivered_quantity' => 0,
                    'rate_per_lead' => 1.0,
                    'total_amount' => 100.0,
                    'start_date' => Carbon::now()->startOfDay(),
                    'end_date' => Carbon::now()->addYear()->endOfDay(),
                    'status' => 'active',
                    'notes' => 'Truegrowth Realty order for 100 leads from Gulmohar Studio 135 project',
                    'created_by' => 1,
                ]
            );

            // 6. Create Lead Allocation Rule: Project Gulmohar Studio 135 -> Truegrowth Realty
            LeadAllocationRule::updateOrCreate(
                [
                    'name' => 'Gulmohar Studio 135 -> Truegrowth Realty Allocation',
                ],
                [
                    'project_id' => $project->id,
                    'campaign_id' => $campaign->id,
                    'lead_source_id' => $leadSource->id,
                    'client_id' => $truegrowthUser->id,
                    'organization_id' => $truegrowthOrg->id,
                    'order_id' => $order->id,
                    'allocation_method' => 'fixed_quantity',
                    'sharing_policy' => 'exclusive',
                    'distribution_strategy' => 'exclusive',
                    'target_quantity' => 100,
                    'allocated_quantity' => 0,
                    'priority' => 100,
                    'status' => 'active',
                    'created_by' => 1,
                ]
            );
        });
    }
}
