<?php

namespace App\Support;

use App\Models\User;

class NavigationConfig
{
    public static function getRoleKey(?User $user): string
    {
        if (!$user) {
            return 'guest';
        }

        $roles = $user->getRoleNames()->map(fn($r) => strtolower(trim(str_replace([' ', '/', '_'], '-', $r))));

        if ($roles->contains('super-admin')) return 'super-admin';
        if ($roles->contains('builder-developer') || $roles->contains('builder') || $roles->contains('developer')) return 'builder';
        if ($roles->contains('team-leader')) return 'team-leader';
        if ($roles->contains('broker')) return 'broker';
        if ($roles->contains('channel-partner') || $roles->contains('partner')) return 'channel-partner';
        if ($roles->contains('sales-executive') || $roles->contains('executive') || $roles->contains('sales')) return 'sales-executive';
        if ($roles->contains('client')) return 'client';

        return 'guest';
    }

    public static function getAllowedItemKeys(?User $user): array
    {
        $roleKey = static::getRoleKey($user);

        $roleMap = [
            'super-admin' => array_merge([
                'dashboard', 'leads', 'followups', 'bulk-import', 'distribution', 'credits',
                'replacements', 'reports', 'integrations',
                'organizations', 'users',
                'audit-logs', 'feedback-review', 'lead-quality-review', 'notifications', 'failed-jobs', 'recharge-queue',
                'backups', 'git-sync', 'archived-leads', 'policy-pages'
            ], app()->environment(['local', 'staging', 'testing']) ? ['dev-tools'] : []),
            'builder' => [
                'dashboard', 'leads', 'credits', 'followups', 'team', 'replacements', 'reports'
            ],
            'team-leader' => ['dashboard','leads','team','followups','reports'],
            'broker' => [
                'dashboard', 'leads', 'credits', 'reports'
            ],
            'channel-partner' => [
                'dashboard', 'leads', 'reports', 'team'
            ],
            'sales-executive' => [
                'dashboard', 'leads', 'followups', 'reports'
            ],
            'client' => [
                'dashboard', 'leads', 'credits', 'replacements', 'reports'
            ],
            'guest' => [],
        ];

        return $roleMap[$roleKey] ?? [];
    }

    public static function getDashboardRouteForUser(?User $user): string
    {
        $roleKey = static::getRoleKey($user);

        return match ($roleKey) {
            'super-admin' => route('admin.dashboard'),
            'builder' => route('builder.dashboard'),
            'broker' => route('broker.dashboard'),
            'channel-partner' => route('partner.dashboard'),
            'sales-executive' => route('sales.dashboard'),
            'team-leader' => route('team-leader.dashboard'),
            'client' => route('client.dashboard'),
            default => route('dashboard'),
        };
    }

    public static function getNavItemsForUser(?User $user): array
    {
        $allowedKeys = static::getAllowedItemKeys($user);
        $roleKey = static::getRoleKey($user);

        $dashboardRoute = static::getDashboardRouteForUser($user);

        $teamRoute = match ($roleKey) {
            'builder' => route('builder.team'),
            'team-leader' => route('team-leader.team'),
            'channel-partner' => route('partner.team'),
            default => route('dashboard'),
        };

        $leadsRoute = route('leads.index');
        $hasFollowups = \Illuminate\Support\Facades\Route::has('followups.index');
        if (!$hasFollowups) $allowedKeys = array_values(array_diff($allowedKeys,['followups']));

        $replacementsRoute = match ($roleKey) {
            'builder', 'client' => route('replacements.client'),
            default => route('replacements.queue'),
        };

        $creditsRoute = match ($roleKey) {
            'super-admin' => route('admin.credits'),
            default => route('credits.wallet'),
        };

        $devToolsUrl = route('admin.dev-tools');

        $isBuilderOrSales = in_array($roleKey, ['builder', 'sales-executive']);
        $isBuilder = $roleKey === 'builder';

        $allMasterItems = [
            'archived-leads' => [
                'key' => 'archived-leads', 'label' => 'Archived Leads',
                'url' => route('admin.archived-leads'), 'data_nav_route' => 'admin/archived-leads',
                'data_nav_exact' => 'false', 'section' => 'system',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h18v4H3zM5 8v12h14V8M10 12h4"/></svg>',
            ],
            'policy-pages' => [
                'key' => 'policy-pages', 'label' => 'Policy Pages',
                'url' => route('admin.policy-pages.index'), 'data_nav_route' => 'admin/policy-pages',
                'data_nav_exact' => 'false', 'section' => 'system',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
            ],
            'dashboard' => [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'url' => $dashboardRoute,
                'data_nav_route' => 'dashboard',
                'data_nav_exact' => 'true',
                'data_nav_root' => 'true',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>',
            ],
            'leads' => [
                'key' => 'leads',
                'label' => $roleKey === 'team-leader' ? 'Team Leads' : ($isBuilderOrSales ? 'My Leads' : 'Leads'),
                'url' => $leadsRoute,
                'data_nav_route' => 'leads',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>',
            ],
            'followups' => [
                'key' => 'followups',
                'label' => match ($roleKey) {
                    'team-leader' => 'Team Follow-ups',
                    'sales-executive' => 'My Follow-ups',
                    default => 'Follow-ups',
                },
                'url' => $hasFollowups ? route('followups.index') : $leadsRoute,
                'data_nav_route' => 'followups',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            ],
            'bulk-import' => [
                'key' => 'bulk-import',
                'label' => 'Bulk Import',
                'url' => route('leads.upload'),
                'data_nav_route' => 'leads/upload',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>',
            ],
            'distribution' => [
                'key' => 'distribution',
                'label' => 'Distribution',
                'url' => route('settings.lead-filters'),
                'data_nav_route' => 'settings/lead-filters',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>',
            ],
            'credits' => [
                'key' => 'credits',
                'label' => 'Lead Credits',
                'url' => $creditsRoute,
                'data_nav_route' => $roleKey === 'super-admin' ? 'admin/credits' : 'credits',
                'data_nav_exact' => 'true',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>',
            ],
            'replacements' => [
                'key' => 'replacements',
                'label' => $isBuilder ? 'Replacement Requests' : 'Replacements',
                'url' => $replacementsRoute,
                'data_nav_route' => 'replacements',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>',
            ],
            'reports' => [
                'key' => 'reports',
                'label' => $isBuilderOrSales ? 'My Reports' : 'Reports',
                'url' => route('reports.index'),
                'data_nav_route' => 'reports',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>',
            ],
            'team' => [
                'key' => 'team',
                'label' => 'Team Management',
                'url' => $teamRoute,
                'data_nav_route' => 'team',
                'data_nav_exact' => 'false',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>',
            ],
            'integrations' => [
                'key' => 'integrations',
                'label' => 'Integrations',
                'url' => route('settings.integrations'),
                'data_nav_route' => 'settings/integrations',
                'data_nav_exact' => 'true',
                'section' => 'main',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 4a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2V4zm-6 8a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zm12 0a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zM4 18a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zm12 0a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1z"/></svg>',
            ],
            'organizations' => [
                'key' => 'organizations',
                'label' => 'Clients',
                'url' => route('admin.organizations'),
                'data_nav_route' => 'admin/organizations',
                'data_nav_exact' => 'true',
                'section' => 'database',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>',
            ],
            'users' => [
                'key' => 'users',
                'label' => 'Users & Roles',
                'url' => route('admin.users'),
                'data_nav_route' => 'admin/users',
                'data_nav_exact' => 'true',
                'section' => 'database',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>',
            ],
            'feedback-review' => [
                'key' => 'feedback-review', 'label' => 'Feedback Review', 'url' => route('admin.feedback'),
                'data_nav_route' => 'admin/feedback', 'data_nav_exact' => true, 'section' => 'administration',
                'icon' => '<svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M8 10h8m-8 4h5M5 4h14a2 2 0 012 2v12a2 2 0 01-2 2H9l-6 2V6a2 2 0 012-2z"/></svg>',
            ],
            'lead-quality-review' => [
                'key' => 'lead-quality-review', 'label' => 'Lead Quality Feedback Review', 'url' => route('admin.lead-quality-feedback'),
                'data_nav_route' => 'admin/lead-quality-feedback', 'data_nav_exact' => true, 'section' => 'administration',
                'icon' => '<svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-width="2" d="M9 12l2 2 4-4M5 4h14v16H5z"/></svg>',
            ],
            'audit-logs' => [
                'key' => 'audit-logs',
                'label' => 'Audit Logs',
                'url' => route('admin.audit-logs'),
                'data_nav_route' => 'admin/audit-logs',
                'data_nav_exact' => 'true',
                'section' => 'administration',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
            ],
            'notifications' => [
                'key' => 'notifications', 'label' => 'Notifications',
                'url' => \Illuminate\Support\Facades\Route::has('notifications.index') ? route('notifications.index') : url('/notifications'),
                'data_nav_route' => 'notifications', 'data_nav_exact' => 'true', 'section' => 'administration',
                'icon' => '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M18 8a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>',
            ],
            'failed-jobs' => [
                'key' => 'failed-jobs',
                'label' => 'Failed Jobs',
                'url' => route('admin.failed-jobs'),
                'data_nav_route' => 'admin/failed-jobs',
                'data_nav_exact' => 'true',
                'section' => 'administration',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            ],
            'recharge-queue' => [
                'key' => 'recharge-queue',
                'label' => 'Credit Requests',
                'url' => route('admin.recharge-requests'),
                'data_nav_route' => 'admin/recharge-requests',
                'data_nav_exact' => 'true',
                'section' => 'administration',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>',
            ],
            'backups' => [
                'key' => 'backups',
                'label' => 'Backups & Health',
                'url' => route('admin.backups'),
                'data_nav_route' => 'admin/backups',
                'data_nav_exact' => 'true',
                'section' => 'system',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2-2V9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>',
            ],
            'git-sync' => [
                'key' => 'git-sync',
                'label' => 'Git Sync & Deploy',
                'url' => route('admin.git-sync'),
                'data_nav_route' => 'admin/git-sync',
                'data_nav_exact' => 'true',
                'section' => 'system',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>',
            ],
            'dev-tools' => [
                'key' => 'dev-tools',
                'label' => 'Developer Tools',
                'url' => $devToolsUrl,
                'data_nav_route' => 'admin/dev-tools',
                'data_nav_exact' => 'true',
                'section' => 'system',
                'icon' => '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
            ],
        ];

        $sections = [
            'main' => ['label' => 'Main', 'items' => []],
            'database' => ['label' => 'Database', 'items' => []],
            'administration' => ['label' => 'Administration', 'items' => []],
            'system' => ['label' => 'System & Maintenance', 'items' => []],
        ];

        foreach ($allowedKeys as $key) {
            if (isset($allMasterItems[$key])) {
                $item = $allMasterItems[$key];
                $sec = match ($item['section'] ?? 'main') {
                    'primary', 'main' => 'main',
                    'database' => 'database',
                    'administration' => 'administration',
                    'system', 'system-maintenance' => 'system',
                    default => 'main',
                };
                $sections[$sec]['items'][] = $item;
            }
        }

        return [
            'sections' => $sections,
            'primary' => $sections['main']['items'],
            'database' => array_merge(
                $sections['database']['items'],
                $sections['administration']['items'],
                $sections['system']['items']
            ),
        ];
    }
}
