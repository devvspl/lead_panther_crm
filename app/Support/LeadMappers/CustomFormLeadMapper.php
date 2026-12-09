<?php

namespace App\Support\LeadMappers;

class CustomFormLeadMapper
{
    public function map(array $raw): array
    {
        return array_merge(array_intersect_key($raw, array_flip(['name', 'mobile', 'email', 'city', 'location', 'budget', 'property_type', 'requirement'])),
            ['source' => 'Custom Form', 'campaign' => $raw['_form_name'] ?? 'Custom Form', 'raw_utm' => ['utm_source' => 'custom_form']]);
    }
}
