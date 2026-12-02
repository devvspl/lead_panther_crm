<?php

namespace App\Support;

use App\Models\GeneralSetting;

class LeadQualityCatalog
{
    public const CATEGORIES = ['call_response' => 'Call Response / Disposition', 'positive' => 'Positive Feedback', 'negative' => 'Negative Feedback', 'invalid' => 'Reported Invalid Lead'];
    public const GROUPS = [
        'call_response' => ['ringing_not_responding' => 'Ringing Not Responding (RNR)', 'call_not_picked' => 'Call Not Picked (CNP)', 'number_busy' => 'Number Busy (BUSY)', 'switched_off' => 'Switched Off (SWO)', 'not_reachable' => 'Not Reachable (NR)', 'call_back_requested' => 'Call Back Requested (CB)', 'call_disconnected' => 'Call Disconnected (CD)', 'call_connected' => 'Call Connected (CON)', 'responded_whatsapp' => 'Responded on WhatsApp (WA)', 'whatsapp_no_response' => 'WhatsApp — No Response (WNR)'],
        'positive' => ['highly_interested' => 'Highly Interested', 'interested' => 'Interested', 'details_requested' => 'Details Requested', 'brochure_shared' => 'Brochure Shared', 'price_list_shared' => 'Price List Shared', 'payment_plan_requested' => 'Payment Plan Requested', 'family_discussion_pending' => 'Family Discussion Pending', 'meeting_scheduled' => 'Meeting Scheduled', 'meeting_done' => 'Meeting Done', 'site_visit_scheduled' => 'Site Visit Scheduled', 'site_visit_done' => 'Site Visit Done', 'negotiation_in_progress' => 'Negotiation in Progress', 'loan_discussion' => 'Loan Discussion', 'booking_amount_awaited' => 'Booking Amount Awaited', 'booking_done' => 'Booking Done', 'converted' => 'Converted', 'closed_won' => 'Closed Won', 'future_requirement' => 'Future Requirement'],
        'negative' => ['not_interested' => 'Not Interested', 'budget_mismatch' => 'Budget Mismatch', 'location_mismatch' => 'Location Mismatch', 'property_type_mismatch' => 'Property Type Mismatch', 'price_too_high' => 'Price Too High', 'investment_plan_postponed' => 'Investment Plan Postponed', 'loan_eligibility_issue' => 'Loan Eligibility Issue', 'already_purchased_property' => 'Already Purchased Property', 'interested_another_project' => 'Interested in Another Project', 'no_immediate_requirement' => 'No Immediate Requirement', 'family_not_interested' => 'Family Not Interested', 'site_visit_cancelled' => 'Site Visit Cancelled'],
        'invalid' => ['wrong_number' => 'Wrong Number', 'invalid_number' => 'Invalid Number', 'number_does_not_exist' => 'Number Does Not Exist', 'duplicate_lead' => 'Duplicate Lead', 'never_enquired' => 'Never Enquired', 'fake_enquiry' => 'Fake Enquiry', 'broker_channel_partner' => 'Broker / Channel Partner', 'job_seeker' => 'Job Seeker', 'vendor_service_provider' => 'Vendor / Service Provider', 'irrelevant_enquiry' => 'Irrelevant Enquiry', 'spam_lead' => 'Spam Lead'],
    ];
    public const DEFAULT_PROBABILITIES = ['booking_amount_awaited' => 90, 'negotiation_in_progress' => 80, 'site_visit_done' => 70, 'site_visit_scheduled' => 55, 'highly_interested' => 50, 'interested' => 35, 'details_requested' => 25, 'call_back_requested' => 15, 'future_requirement' => 10, 'not_interested' => 0];
    public static function category(string $type): ?string
    {
        foreach (self::GROUPS as $category => $types) if (isset($types[$type])) return $category;
        return null;
    }
    public static function probabilities(): array
    {
        $key = 'lead_quality_probabilities';
        if (! request()->attributes->has($key)) {
            $stored = json_decode(GeneralSetting::where('key', $key)->orderBy('id')->value('value') ?? '{}', true);
            request()->attributes->set($key, array_replace(self::DEFAULT_PROBABILITIES, is_array($stored) ? $stored : []));
        }
        return request()->attributes->get($key);
    }
    public static function probability(string $type): ?int
    {
        // No contact must never be interpreted as a zero-probability opportunity.
        if (in_array($type, ['ringing_not_responding', 'not_reachable', 'call_not_picked'], true)) return null;
        $value = self::probabilities()[$type] ?? null;
        return $value === null || $value === '' ? null : (int) $value;
    }
}
