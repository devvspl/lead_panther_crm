<?php

namespace App\Services;

use App\Models\{Lead, User};
use Illuminate\Support\Facades\DB;

class LeadQualityReportService
{
    /** One assessment per lead/recipient organization, using its latest feedback only. */
    public function rows(User $user, string $group = 'organization', array $filters = [])
    {
        $visible = Lead::panelQuery($user)->select('leads.id');
        $owners = DB::table('leads as l')->leftJoin('users as owner', 'owner.id', '=', 'l.client_id')
            ->whereIn('l.id', clone $visible)->selectRaw('l.id as lead_id, owner.organization_id');
        $deliveries = DB::table('lead_delivery_items as di')->join('users as recipient', 'recipient.id', '=', 'di.client_id')
            ->whereIn('di.status', ['sent', 'accepted'])->whereIn('di.lead_id', clone $visible)
            ->selectRaw('di.lead_id, recipient.organization_id');
        $pairs = $owners->union($deliveries);
        $latest = DB::table('lead_quality_feedbacks')->selectRaw('lead_id, organization_id, MAX(id) as latest_id')->groupBy('lead_id', 'organization_id');
        $q = DB::query()->fromSub($pairs, 'cohort')->join('leads as l', 'l.id', '=', 'cohort.lead_id')
            ->leftJoin('campaigns as c', 'c.id', '=', 'l.campaign_id')->leftJoin('projects as p', 'p.id', '=', 'c.project_id')
            ->leftJoin('organizations as o', 'o.id', '=', 'cohort.organization_id')
            ->leftJoinSub($latest, 'latest', fn ($join) => $join->on('latest.lead_id', '=', 'cohort.lead_id')->on('latest.organization_id', '=', 'cohort.organization_id'))
            ->leftJoin('lead_quality_feedbacks as f', 'f.id', '=', 'latest.latest_id');
        if (! $user->hasAnyRole(['Super Admin', 'super-admin'])) $q->where('cohort.organization_id', $user->organization_id);
        foreach (['organization' => 'cohort.organization_id', 'project' => 'p.id', 'campaign' => 'c.id'] as $key => $column) {
            if (! empty($filters[$key])) $q->where($column, $filters[$key]);
        }
        // Report dates describe the received lead cohort, not the latest feedback timestamp.
        if (! empty($filters['from'])) $q->where('l.created_at', '>=', $filters['from'].' 00:00:00');
        if (! empty($filters['to'])) $q->where('l.created_at', '<=', $filters['to'].' 23:59:59');
        [$id, $name] = match ($group) { 'project' => ['p.id', 'p.name'], 'campaign' => ['c.id', 'c.name'], default => ['o.id', 'o.name'] };
        return $q->selectRaw("{$id} as group_id, {$name} as name, COUNT(*) as total,
            SUM(CASE WHEN f.category = 'positive' THEN 1 ELSE 0 END) as positive,
            SUM(CASE WHEN f.category = 'negative' THEN 1 ELSE 0 END) as negative,
            SUM(CASE WHEN f.category = 'call_response' THEN 1 ELSE 0 END) as contact_pending,
            SUM(CASE WHEN f.category = 'invalid' THEN 1 ELSE 0 END) as reported_invalid,
            SUM(CASE WHEN f.id IS NULL THEN 1 ELSE 0 END) as not_received,
            SUM(CASE WHEN f.id IS NOT NULL THEN 1 ELSE 0 END) as reviewed")
            ->groupBy($id, $name)->orderBy($name)->get()->map(function ($row) {
                $data = (array) $row;
                foreach (['total', 'positive', 'negative', 'contact_pending', 'reported_invalid', 'not_received', 'reviewed'] as $key) $data[$key] = (int) $data[$key];
                $data['name'] = $data['name'] ?: 'Unallocated';
                $data['received_percentage'] = $data['total'] ? round(100 * $data['reviewed'] / $data['total'], 2) : 0;
                $data['positive_percentage'] = $data['reviewed'] ? round(100 * $data['positive'] / $data['reviewed'], 2) : 0;
                return $data;
            });
    }
}
