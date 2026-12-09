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
                'short_description' => 'Comprehensive terms and conditions governing access to and use of the Lead Panther lead delivery, credit billing, and CRM platform.',
                'seo_title' => 'Terms & Conditions | Lead Panther',
                'seo_description' => 'Detailed Terms and Conditions for Lead Panther covering lead delivery, credit-based billing, SLA, and platform usage.',
                'seo_keywords' => 'terms and conditions, lead panther, lead delivery platform, crm, lead credits',
                'sections' => [
                    [
                        'section_title' => '1. Acceptance of Terms & Eligibility',
                        'section_content' => '<p>By registering, accessing, or using the <strong>Lead Panther</strong> platform, you agree to be legally bound by these Terms &amp; Conditions. If you access the platform on behalf of a real estate developer, builder, broker, channel partner, or agency, you represent that you are authorized to bind that organization.</p><p>Access is restricted to authorized business users whose accounts and organizations are in <strong>Active</strong> status.</p>',
                    ],
                    [
                        'section_title' => '2. Lead Delivery & Distribution Services',
                        'section_content' => '<p>Lead Panther provides automated, scheduled, and manual lead delivery along with CRM pipeline management, internal verification, and campaign-level distribution.</p><ul><li><strong>Scheduled Delivery Cycles:</strong> Leads are delivered according to your organization\'s configured delivery plan (cycle interval, leads per cycle, daily capacity, and active campaign/project mappings).</li><li><strong>Duplicate Protection:</strong> Leads matching an already-delivered mobile number or email for the same client organization are automatically flagged as duplicate and skipped so you are not charged twice for the same prospect.</li><li><strong>Credit Requirement:</strong> Each delivered lead deducts the configured Lead Credits from your organization\'s wallet. Delivery automatically pauses or holds if your available credit balance is insufficient or your organization is inactive.</li></ul>',
                    ],
                    [
                        'section_title' => '3. User Accounts, Roles & Authentication',
                        'section_content' => '<p>Lead Panther supports authentication via Password, WhatsApp OTP, and Google Sign-In. You are responsible for safeguarding your account credentials and ensuring that only authorized team members (Team Leaders, Sales Executives, Brokers, or Channel Partners) are granted access.</p><ul><li>Role-based permissions govern what data, leads, and actions each user can access.</li><li>All critical actions—including lead handovers, credit adjustments, and status changes—are recorded in the platform\'s Audit Trail.</li></ul>',
                    ],
                    [
                        'section_title' => '4. Acceptable Use & Data Restrictions',
                        'section_content' => '<p>You agree to use delivered prospect leads solely for legitimate sales, follow-up, and customer communication related to your mapped projects and campaigns. You shall not:</p><ul><li>Resell, scrape, or redistribute raw lead data to unauthorized third parties.</li><li>Attempt to bypass rate limits, authentication checks, or organization-level data isolation.</li><li>Use automated bots or spam practices in violation of applicable telemarketing, WhatsApp, or data protection laws.</li></ul>',
                    ],
                    [
                        'section_title' => '5. Service Availability & Limitation of Liability',
                        'section_content' => '<p>Lead Panther strives for high availability and accurate lead routing, but does not guarantee specific sales conversion rates, buyer responsiveness, or uninterrupted availability of third-party integrations (such as Meta Lead Ads, WhatsApp providers, or Zoho Books). To the maximum extent permitted by law, Lead Panther\'s liability is limited to the value of unused Lead Credits in your account.</p>',
                    ],
                    [
                        'section_title' => '6. Changes to Terms & Contact',
                        'section_content' => '<p>We may update these Terms &amp; Conditions from time to time. Continued use of the platform after updates are published constitutes acceptance of the revised terms. For questions, contact your account administrator or Lead Panther support.</p>',
                    ],
                ],
            ],
            [
                'slug' => 'privacy-policy',
                'title' => 'Privacy Policy',
                'short_description' => 'Detailed privacy practices explaining how Lead Panther collects, processes, stores, and protects user and prospect lead data.',
                'seo_title' => 'Privacy Policy | Lead Panther',
                'seo_description' => 'Learn how Lead Panther collects, uses, secures, and retains account information, Meta Lead Ads data, and prospect leads.',
                'seo_keywords' => 'privacy policy, data protection, meta lead ads, lead panther, gdpr',
                'sections' => [
                    [
                        'section_title' => '1. Information We Collect',
                        'section_content' => '<p>Lead Panther collects two categories of information to operate the lead delivery and CRM platform:</p><ul><li><strong>Account &amp; Organization Data:</strong> Name, email address, mobile number, assigned role, organization details, login timestamps, IP addresses, and authentication metadata (including Google OAuth profile IDs when using Google Sign-In).</li><li><strong>Prospect &amp; Lead Data:</strong> Lead name, phone number, email address, city/location, project/campaign interest, call/follow-up notes, and source metadata captured via Meta Lead Ads, webhooks, APIs, or bulk/manual imports.</li></ul>',
                    ],
                    [
                        'section_title' => '2. How We Use Collected Information',
                        'section_content' => '<p>We process collected data strictly to deliver and improve our services:</p><ul><li>Routing, verifying, and delivering prospect leads to the authorized client organization and assigned sales executives.</li><li>Authenticating users securely via Password, WhatsApp OTP, or Google OAuth.</li><li>Managing Lead Credit balances, billing/reconciliation, and replacement/SLA reviews.</li><li>Maintaining security audit logs, preventing duplicate deliveries, and sending browser/in-app notifications.</li></ul>',
                    ],
                    [
                        'section_title' => '3. Meta Lead Ads & Third-Party Integrations',
                        'section_content' => '<p>When you connect Meta Lead Ads, Zoho Books, or messaging providers, Lead Panther accesses only the permissions required to sync lead forms, invoices/credits, or OTP/notification messages. We do not sell, rent, or trade your prospect lead data or user information to third-party data brokers.</p>',
                    ],
                    [
                        'section_title' => '4. Data Security & Organization Isolation',
                        'section_content' => '<p>We implement strict technical and organizational safeguards, including:</p><ul><li>Organization-level tenant isolation so clients only access their own delivered leads and team records.</li><li>Encrypted HTTPS transport, hashed passwords/OTPs, and CSRF/XSS protections.</li><li>Comprehensive audit logging of administrative and lead-level actions.</li></ul>',
                    ],
                    [
                        'section_title' => '5. Data Retention & Deletion Requests',
                        'section_content' => '<p>We retain account and lead records for as long as your organization\'s account is active or as required for billing, audit, and legal compliance. Organization administrators may request data export, correction, or deletion at any time by contacting Lead Panther support.</p>',
                    ],
                ],
            ],
            [
                'slug' => 'refund-and-cancellation-policy',
                'title' => 'Refund & Cancellation Policy',
                'short_description' => 'Detailed policy governing lead credit refunds, invalid lead replacement claims, delivery pauses, and billing cancellations.',
                'seo_title' => 'Refund & Cancellation Policy | Lead Panther',
                'seo_description' => 'Lead Panther Refund & Cancellation Policy covering invalid lead replacements, credit refunds, delivery pauses, and prepaid credits.',
                'seo_keywords' => 'refund policy, cancellation policy, lead credits, lead replacement, lead panther',
                'sections' => [
                    [
                        'section_title' => '1. Credit-Based Lead Delivery Model',
                        'section_content' => '<p>Lead Panther operates on a prepaid <strong>Lead Credits</strong> model. Credits are deducted when a qualified lead is successfully delivered to your client organization. Every deduction, recharge, and refund is recorded transparently in your organization\'s Credit Transactions ledger.</p>',
                    ],
                    [
                        'section_title' => '2. Invalid Lead Replacement & Credit Refund Eligibility',
                        'section_content' => '<p>If a delivered lead is invalid, fake, unreachable, or does not meet agreed campaign criteria, you may submit a Replacement / Refund request directly from the CRM:</p><ul><li><strong>SLA &amp; Follow-up Requirement:</strong> Claims must be submitted within the applicable SLA window and include recorded follow-up/calling attempts where required.</li><li><strong>Super Admin Review:</strong> All replacement requests enter the Super Admin Replacement Review Queue for verification.</li><li><strong>Resolution:</strong> Approved claims result in either a <strong>Lead Credit refund</strong> back to your organization\'s wallet or a free replacement lead delivery.</li></ul>',
                    ],
                    [
                        'section_title' => '3. Pausing or Stopping Lead Delivery',
                        'section_content' => '<p>Authorized organization administrators may pause or stop scheduled lead delivery cycles at any time from the Client Delivery panel. Pausing or stopping delivery immediately halts upcoming scheduled lead deliveries and prevents further credit deductions until resumed.</p>',
                    ],
                    [
                        'section_title' => '4. Prepaid Credits & Monetary Refunds',
                        'section_content' => '<p>Prepaid Lead Credits are non-transferable between unrelated organizations and do not expire unless specified in a custom enterprise agreement. Monetary refunds for unused credit balances or verified billing/recharge errors are reviewed on a case-by-case basis upon written request to our billing support team, and approved refunds are processed to the original payment method within 7–14 business days.</p>',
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
