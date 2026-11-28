<?php

namespace Tests\Feature\Admin;

use App\Mail\ClientOnboardedMail;
use App\Models\Organization;
use App\Models\User;
use App\Services\ClientOnboardingNotificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;
use App\Livewire\Admin\OrganizationManager;

class ClientOnboardingEmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['name' => 'Admin User']);
        $this->admin->assignRole('Super Admin');
        $this->actingAs($this->admin);
    }

    public function test_onboarding_automatically_sends_email_to_leads_at_leadpanther(): void
    {
        Mail::fake();

        Livewire::test(OrganizationManager::class)
            ->set('name', 'Sobha Realty')
            ->set('status', 'active')
            ->set('billingEmail', 'billing@sobharealty.test')
            ->set('autoSetup', true)
            ->set('mainAccountName', 'Sobha Admin')
            ->set('mainAccountEmail', 'admin@sobharealty.test')
            ->set('mainAccountPhone', '+91 9876543210')
            ->set('teamName', 'Sobha Luxury Team')
            ->set('teamLeaderName', 'Rohan Sharma')
            ->set('teamLeaderEmail', 'rohan@sobharealty.test')
            ->set('teamLeaderPhone', '+91 9876543211')
            ->set('salesExecutives', [
                [
                    'name' => 'Suresh Exec',
                    'email' => 'suresh@sobharealty.test',
                    'phone' => '+91 9876543212',
                    'password' => 'ExecPass123!',
                ],
            ])
            ->call('createOrganization')
            ->assertHasNoErrors();

        Mail::assertSent(ClientOnboardedMail::class, function (ClientOnboardedMail $mail) {
            $hasRecipient = $mail->hasTo(ClientOnboardingNotificationService::RECIPIENT_EMAIL);
            $hasSubject = $mail->hasSubject('New Client Onboarded – Sobha Realty');

            $details = $mail->details;
            $hasClientDetails = ($details['client_name'] === 'Sobha Realty')
                && ($details['main_account_name'] === 'Sobha Admin')
                && ($details['main_account_email'] === 'admin@sobharealty.test')
                && ($details['main_account_phone'] === '+91 9876543210')
                && ($details['team_name'] === 'Sobha Luxury Team')
                && ($details['team_leader_name'] === 'Rohan Sharma')
                && count($details['sales_executives']) === 1
                && ($details['sales_executives'][0]['name'] === 'Suresh Exec')
                && !empty($details['sales_executives'][0]['user_code'])
                && ($details['status'] === 'active');

            return $hasRecipient && $hasSubject && $hasClientDetails;
        });

        // Ensure no follow-up tasks, reminders or additional workflow tasks created
        $this->assertDatabaseCount('followups', 0);
    }

    public function test_duplicate_onboarding_email_is_prevented(): void
    {
        Mail::fake();

        $org = Organization::create([
            'name' => 'Unique Builders',
            'status' => 'active',
        ]);

        $service = app(ClientOnboardingNotificationService::class);

        // First send succeeds
        $firstResult = $service->send($org, ['client_name' => 'Unique Builders']);
        $this->assertTrue($firstResult);

        // Second send is skipped as duplicate
        $secondResult = $service->send($org, ['client_name' => 'Unique Builders']);
        $this->assertFalse($secondResult);

        Mail::assertSent(ClientOnboardedMail::class, 1);
    }

    public function test_email_failure_does_not_interrupt_or_rollback_registration(): void
    {
        // Simulate mail failure by throwing an exception
        Mail::shouldReceive('to->send')->andThrow(new \RuntimeException('SMTP Connection Timeout'));
        Log::shouldReceive('error')->atLeast()->once();
        Log::shouldReceive('info')->zeroOrMoreTimes();

        Livewire::test(OrganizationManager::class)
            ->set('name', 'Resilient Corp')
            ->set('status', 'active')
            ->set('autoSetup', false)
            ->call('createOrganization')
            ->assertHasNoErrors();

        // Organization must be created successfully despite mail failure
        $this->assertDatabaseHas('organizations', ['name' => 'Resilient Corp']);
    }

    public function test_html_email_template_renders_properly(): void
    {
        $org = Organization::create([
            'name' => 'Prestige Estates',
            'status' => 'active',
        ]);

        $mail = new ClientOnboardedMail($org, [
            'client_name' => 'Prestige Estates',
            'client_id' => $org->id,
            'status' => 'active',
            'main_account_name' => 'Prestige Owner',
            'main_account_email' => 'owner@prestige.test',
            'main_account_phone' => '+91 9999988888',
            'team_name' => 'Bangalore Central Team',
            'team_leader_name' => 'Leader Rajesh',
            'team_leader_email' => 'rajesh@prestige.test',
            'team_leader_phone' => '+91 9999977777',
            'sales_executives' => [
                [
                    'name' => 'Executive Sneha',
                    'user_code' => 'LP00123',
                    'email' => 'sneha@prestige.test',
                    'phone' => '+91 9999966666',
                ],
            ],
            'created_by' => 'Super Admin',
            'onboarding_time' => 'Nov 28, 2026 10:00 PM IST',
            'action_url' => url('/admin/organizations/' . $org->id),
        ]);

        $rendered = $mail->render();

        $this->assertStringContainsString('New Client Onboarded – Prestige Estates', $rendered);
        $this->assertStringContainsString('Prestige Estates', $rendered);
        $this->assertStringContainsString('Prestige Owner', $rendered);
        $this->assertStringContainsString('Bangalore Central Team', $rendered);
        $this->assertStringContainsString('Leader Rajesh', $rendered);
        $this->assertStringContainsString('Executive Sneha', $rendered);
        $this->assertStringContainsString('LP00123', $rendered);
        $this->assertStringContainsString('Active', $rendered);
    }
}
