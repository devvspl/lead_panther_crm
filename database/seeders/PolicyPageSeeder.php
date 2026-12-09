<?php

namespace Database\Seeders;

use App\Models\PolicyPage;
use Illuminate\Database\Seeder;

class PolicyPageSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            [
                'slug' => 'terms-and-conditions',
                'title' => 'Terms & Conditions',
                'short_description' => 'Placeholder terms and conditions for Lead Panther. Please review and update before publishing.',
                'seo_title' => 'Terms & Conditions | Lead Panther',
                'seo_description' => 'Terms and conditions governing access to and use of the Lead Panther platform.',
                'seo_keywords' => 'terms and conditions, lead panther, user agreement',
                'sections' => [
                    [
                        'section_title' => '1. Acceptance of Terms (Placeholder — Review Required)',
                        'section_content' => '<p>This is placeholder content for <strong>Terms &amp; Conditions</strong>. Administrators should review, customize, and publish your organization\'s official terms before relying on this page.</p>',
                    ],
                    [
                        'section_title' => '2. Account & Platform Usage (Placeholder — Review Required)',
                        'section_content' => '<p>Describe user responsibilities, account security, and acceptable use policies here.</p>',
                    ],
                ],
            ],
            [
                'slug' => 'privacy-policy',
                'title' => 'Privacy Policy',
                'short_description' => 'Placeholder privacy policy for Lead Panther. Please review and update before publishing.',
                'seo_title' => 'Privacy Policy | Lead Panther',
                'seo_description' => 'How Lead Panther collects, uses, and protects user and lead data.',
                'seo_keywords' => 'privacy policy, data protection, lead panther',
                'sections' => [
                    [
                        'section_title' => '1. Information We Collect (Placeholder — Review Required)',
                        'section_content' => '<p>This is placeholder content for <strong>Privacy Policy</strong>. Administrators should review and update this section with your data collection and processing practices.</p>',
                    ],
                    [
                        'section_title' => '2. Data Security & Retention (Placeholder — Review Required)',
                        'section_content' => '<p>Describe how data is secured, retained, and how users can request data deletion.</p>',
                    ],
                ],
            ],
            [
                'slug' => 'refund-and-cancellation-policy',
                'title' => 'Refund & Cancellation Policy',
                'short_description' => 'Placeholder refund and cancellation policy for Lead Panther. Please review and update before publishing.',
                'seo_title' => 'Refund & Cancellation Policy | Lead Panther',
                'seo_description' => 'Guidelines for subscription cancellations, lead credit refunds, and billing.',
                'seo_keywords' => 'refund policy, cancellation policy, lead panther',
                'sections' => [
                    [
                        'section_title' => '1. Cancellation Policy (Placeholder — Review Required)',
                        'section_content' => '<p>This is placeholder content for <strong>Refund &amp; Cancellation Policy</strong>. Administrators should review and update this section with your billing and cancellation terms.</p>',
                    ],
                    [
                        'section_title' => '2. Refund Eligibility (Placeholder — Review Required)',
                        'section_content' => '<p>Describe refund eligibility, timelines, and support contact details here.</p>',
                    ],
                ],
            ],
        ];

        foreach ($pages as $data) {
            $sections = $data['sections'];
            unset($data['sections']);

            $page = PolicyPage::firstOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, [
                    'status' => 'active',
                    'publication_status' => 'published',
                    'canonical_url' => url('/' . $data['slug']),
                    'published_at' => now(),
                ])
            );

            // Only seed default sections if the page has no sections yet (never overwrite admin edits)
            if ($page->sections()->count() === 0) {
                foreach ($sections as $index => $section) {
                    $page->sections()->create([
                        'section_title' => $section['section_title'],
                        'section_content' => $section['section_content'],
                        'sort_order' => $index + 1,
                        'status' => 'active',
                    ]);
                }
            }
        }
    }
}
