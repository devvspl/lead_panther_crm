<?php

namespace Tests\Feature\Leads;

use App\Livewire\Leads\LeadKanban;
use App\Models\{GeneralSetting, Lead, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeadListDateRangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unfiltered_admin_list_includes_previous_month_and_explicit_dates_still_filter(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay()->addHours(14));
        Role::findOrCreate('Super Admin', 'web');
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('Super Admin');
        $source = \App\Models\LeadSource::create(['name' => 'Direct']);
        Lead::factory()->create(['lead_source_id' => $source->id, 'name' => 'Previous month customer', 'created_at' => now()->subMonth(), 'internal_processing_pending' => false]);
        Lead::factory()->create(['lead_source_id' => $source->id, 'name' => 'Current month customer', 'created_at' => now()->subHour(), 'internal_processing_pending' => false]);
        GeneralSetting::setValue($admin->id, 'leads_view_mode', 'table');

        Livewire::actingAs($admin)->test(LeadKanban::class)
            ->assertSet('analyticsRange', 'all')
            ->assertSee('Previous month customer')->assertSee('Current month customer')
            ->set('analyticsRange', 'month')
            ->assertDontSee('Previous month customer')->assertSee('Current month customer')
            ->assertSee('Range: Month')
            ->call('resetFilters')->assertSet('analyticsRange', 'all')
            ->assertSee('Previous month customer');

        Livewire::actingAs($admin)->test(LeadKanban::class)->assertSet('analyticsRange', 'all');
    }

    public function test_saved_date_restriction_is_visible_and_reset_clears_it(): void
    {
        Role::findOrCreate('super-admin', 'web');
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super-admin');
        GeneralSetting::setValue($admin->id, 'leads_analytics_range', 'month');

        Livewire::actingAs($admin)->test(LeadKanban::class)
            ->assertSet('analyticsRange', 'month')->assertSee('Date Range')->assertSee('Range: Month')
            ->call('resetFilters')->assertSet('analyticsRange', 'all');
        $this->assertSame('all', GeneralSetting::getValue($admin->id, 'leads_analytics_range'));
    }
}
