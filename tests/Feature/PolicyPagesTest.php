<?php

namespace Tests\Feature;

use App\Models\PolicyPage;
use App\Models\User;
use Database\Seeders\PolicyPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function createSuperAdmin(): User
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('Super Admin');

        return $user;
    }

    public function test_seeder_is_idempotent_and_preserves_admin_edits(): void
    {
        (new PolicyPageSeeder())->run();
        $this->assertSame(3, PolicyPage::count());

        $privacy = PolicyPage::where('slug', 'privacy-policy')->firstOrFail();
        $privacy->update(['title' => 'Custom Privacy Policy']);

        (new PolicyPageSeeder())->run();
        $this->assertSame(3, PolicyPage::count());
        $this->assertSame('Custom Privacy Policy', $privacy->fresh()->title);
    }

    public function test_admin_can_manage_all_three_pages_and_sections(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)
            ->get(route('admin.policy-pages.index'))
            ->assertOk()
            ->assertSee('Terms & Conditions')
            ->assertSee('Privacy Policy')
            ->assertSee('Refund & Cancellation Policy');

        $terms = PolicyPage::where('slug', 'terms-and-conditions')->firstOrFail();

        // Save Draft with reordered/edited sections and XSS script stripped
        $this->actingAs($admin)
            ->put(route('admin.policy-pages.update', $terms), [
                'title' => 'Updated Terms & Conditions',
                'short_description' => 'Updated summary',
                'status' => 'active',
                'seo_title' => 'Terms SEO Title',
                'seo_description' => 'Terms SEO Description',
                'seo_keywords' => 'terms, lead panther',
                'canonical_url' => 'https://crm.leadpanther.com/terms-and-conditions',
                'action_type' => 'save_draft',
                'sections' => [
                    [
                        'section_title' => 'Second First',
                        'section_content' => '<p>Clean body</p><script>alert(1)</script>',
                        'sort_order' => 1,
                        'status' => 'active',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.policy-pages.index', ['page' => 'terms-and-conditions']));

        $terms->refresh();
        $this->assertSame('draft', $terms->publication_status);
        $this->assertStringNotContainsString('<script>', (string) $terms->sections()->first()?->section_content);

        // Draft page is 404 publicly, but visible in admin preview
        $this->get('/terms-and-conditions')->assertNotFound();
        $this->actingAs($admin)
            ->get(route('admin.policy-pages.preview', $terms))
            ->assertOk()
            ->assertSee('Updated Terms & Conditions')
            ->assertSee('Second First');

        // Publish Changes makes it live publicly with SEO tags
        $this->actingAs($admin)
            ->put(route('admin.policy-pages.update', $terms), [
                'title' => 'Updated Terms & Conditions',
                'short_description' => 'Updated summary',
                'status' => 'active',
                'seo_title' => 'Terms SEO Title',
                'seo_description' => 'Terms SEO Description',
                'seo_keywords' => 'terms, lead panther',
                'canonical_url' => 'https://crm.leadpanther.com/terms-and-conditions',
                'action_type' => 'publish',
                'sections' => [
                    [
                        'section_title' => 'Published Section',
                        'section_content' => '<p>Published <strong>content</strong>.</p>',
                        'sort_order' => 1,
                        'status' => 'active',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->get('/terms-and-conditions')
            ->assertOk()
            ->assertSee('Updated Terms & Conditions')
            ->assertSee('Published Section')
            ->assertSee('Terms SEO Title', false)
            ->assertSee('Terms SEO Description', false);
    }

    public function test_non_admin_cannot_access_policy_admin_panel(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $this->actingAs($user)->get(route('admin.policy-pages.index'))->assertForbidden();
    }

    public function test_landing_footer_contains_all_three_policy_links(): void
    {
        (new PolicyPageSeeder())->run();

        $this->get('/')
            ->assertOk()
            ->assertSee(route('terms-and-conditions'), false)
            ->assertSee(route('privacy-policy'), false)
            ->assertSee(route('refund-and-cancellation-policy'), false);
    }
}
