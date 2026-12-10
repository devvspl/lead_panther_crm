<?php

namespace App\Support;

/** Ready-to-use form configuration only; never seeds customer or lead records. */
class CustomFormTemplates
{
    public static function all(): array
    {
        $contact = [self::field('name', 'full_name', 'Full name', true), self::field('mobile', 'mobile_number', 'Mobile number', true, ['column' => 2]), self::field('email', 'email_address', 'Email address', false, ['column' => 2])];
        $mapping = ['full_name' => 'name', 'mobile_number' => 'mobile', 'email_address' => 'email'];

        return [
            'general' => self::template('General Enquiry', 'A welcoming contact form for any website.', 'Enquiries', '#4f46e5', 'card', 'Let’s start a conversation', 'Leave your details and tell us what you have in mind.', [...$contact, self::field('textarea', 'message', 'How can we help?', false, ['placeholder' => 'Tell us a little about your enquiry…'])], $mapping + ['message' => 'requirement'], 'Send Enquiry'),
            'property' => self::template('Property Enquiry', 'Capture property preferences, location and budget.', 'Enquiries', '#0f766e', 'split', 'Find a place to call home', 'Share your preferences. Our team can help you explore the right options.', [...$contact, self::field('select', 'property_type', 'Property preference', false, ['options' => "Apartment\nVilla\nPlot\nCommercial", 'column' => 2]), self::field('text', 'preferred_location', 'Preferred location', false, ['column' => 2, 'placeholder' => 'City or locality']), self::field('text', 'budget', 'Your budget', false, ['placeholder' => 'For example: 50 lakh']), self::field('textarea', 'requirements', 'Anything else we should know?')], $mapping + ['property_type' => 'property_type', 'preferred_location' => 'location', 'budget' => 'budget', 'requirements' => 'requirement'], 'Explore My Options'),
            'site_visit' => self::template('Site Visit Request', 'Collect a preferred date and convenient visiting time.', 'Appointments', '#1d4ed8', 'card', 'Plan your site visit', 'Tell us when you would like to visit. Our team will contact you to confirm availability.', [...$contact, self::field('date', 'visit_date', 'Preferred date', true, ['column' => 2]), self::field('time', 'visit_time', 'Preferred time', false, ['column' => 2]), self::field('textarea', 'visit_notes', 'Questions or special requests')], $mapping + ['visit_notes' => 'requirement'], 'Request a Visit'),
            'callback' => self::template('Request a Callback', 'A short, focused form for fast enquiries.', 'Appointments', '#7c3aed', 'minimal', 'Let’s talk', 'Leave your number and a convenient time. We’ll take it from there.', [...array_slice($contact, 0, 2), self::field('select', 'preferred_time', 'Best time to call', false, ['options' => "Morning\nAfternoon\nEvening"]), self::field('textarea', 'callback_notes', 'What would you like to discuss?')], ['full_name' => 'name', 'mobile_number' => 'mobile', 'callback_notes' => 'requirement'], 'Request Callback'),
            'guided' => self::template('Guided Property Enquiry', 'A two-step experience with contact details first.', 'Multi-step', '#b45309', 'card', 'Your next property starts here', 'A few details will help us understand what you are looking for.', [...$contact, self::field('select', 'interest', 'What are you looking for?', true, ['step' => 2, 'options' => "A home to live in\nAn investment\nCommercial property"]), self::field('text', 'city', 'Preferred city', false, ['step' => 2]), self::field('textarea', 'notes', 'Tell us more', false, ['step' => 2])], $mapping + ['city' => 'city', 'notes' => 'requirement'], 'Send My Preferences'),
        ];
    }

    private static function field(string $type, string $key, string $label, bool $required = false, array $extra = []): array
    {
        return array_replace(['type' => $type, 'key' => $key, 'label' => $label, 'required' => $required, 'placeholder' => '', 'default' => '', 'help' => '', 'min' => null, 'max' => null, 'validation' => '', 'options' => '', 'error' => '', 'condition_field' => '', 'condition_value' => '', 'css_class' => '', 'column' => 1, 'step' => 1, 'section' => ''], $extra);
    }

    private static function template(string $title, string $summary, string $category, string $color, string $layout, string $name, string $description, array $fields, array $mapping, string $button): array
    {
        return compact('title', 'summary', 'category', 'name', 'description', 'fields', 'mapping') + ['design' => array_replace(CustomFormSchema::DESIGN, ['layout' => $layout, 'primary_color' => $color, 'button_color' => $color, 'radius' => 14, 'input_height' => 46, 'spacing' => 20, 'width' => $layout === 'split' ? 940 : 680, 'button_text' => $button])];
    }
}
