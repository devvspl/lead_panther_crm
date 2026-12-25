<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class NavigationConfig
{
    /**
     * Roles with a small menu. Their lead items are shown in the flat top list
     * (no "Lead Management" heading), in the 'flat_order' sequence below.
     */
    protected const FLAT_ROLES = ['client', 'sales-executive'];

    public static function getRoleKey(?User $user): string
    {
        if (!$user) {
            return 'guest';
        }

        $roles = $user->getRoleNames()->map(fn($r) => strtolower(trim(str_replace([' ', '/', '_'], '-', $r))));

        if ($roles->contains('super-admin'))
            return 'super-admin';
        if ($roles->contains('builder-developer') || $roles->contains('builder') || $roles->contains('developer'))
            return 'builder';
        if ($roles->contains('team-leader'))
            return 'team-leader';
        if ($roles->contains('broker'))
            return 'broker';
        if ($roles->contains('channel-partner') || $roles->contains('partner'))
            return 'channel-partner';
        if ($roles->contains('sales-executive') || $roles->contains('executive') || $roles->contains('sales'))
            return 'sales-executive';
        if ($roles->contains('client'))
            return 'client';

        return 'guest';
    }

    /**
     * WHO CAN SEE WHAT (unchanged).
     * Keys without an entry in $master (bulk-import, distribution, credits)
     * are simply not rendered in the sidebar.
     */
    public static function getAllowedItemKeys(?User $user): array
    {
        $roleKey = static::getRoleKey($user);

        $roleMap = [
            'super-admin' => array_merge([
                'custom-forms',
                'dashboard',
                'leads',
                'followups',
                'bulk-import',
                'distribution',
                'credits',
                'replacements',
                'reports',
                'integrations',
                'organizations',
                'users',
                'audit-logs',
                'feedback-review',
                'lead-quality-review',
                'notifications',
                'failed-jobs',
                'recharge-queue',
                'backups',
                'git-sync',
                'system-lock',
                'archived-leads',
                'policy-pages'
            ], app()->environment(['local', 'staging', 'testing']) ? ['dev-tools'] : []),
            'builder' => [
                'dashboard',
                'leads',
                'credits',
                'followups',
                'team',
                'replacements',
                'reports'
            ],
            'team-leader' => ['dashboard', 'leads', 'team', 'followups', 'reports'],
            'broker' => [
                'dashboard',
                'leads',
                'credits',
                'reports'
            ],
            'channel-partner' => [
                'dashboard',
                'leads',
                'reports',
                'team'
            ],
            'sales-executive' => [
                'dashboard',
                'leads',
                'followups',
                'reports'
            ],
            'client' => [
                'dashboard',
                'leads',
                'credits',
                'replacements',
                'reports'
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

    protected static function icon(string|array $paths): string
    {
        $paths = (array) $paths;
        $html = '<svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">';
        foreach ($paths as $d) {
            $html .= '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . $d . '"/>';
        }
        return $html . '</svg>';
    }

    /**
     * REPORTS SUB-MENU
     * Add new reports here later. Each child inherits the access of the
     * 'reports' key, so no other change is needed.
     */
    protected static function reportChildren(): array
    {
        return [
            [
                'key' => 'reports-overview',
                'label' => 'All Reports',
                'url' => route('reports.index'),
                'data_nav_route' => 'reports',
                'data_nav_exact' => 'true',
            ],
            // Future reports, example:
            // [
            //     'key' => 'reports-lead-source',
            //     'label' => 'Lead Source Report',
            //     'url' => route('reports.lead-source'),
            //     'data_nav_route' => 'reports/lead-source',
            //     'data_nav_exact' => 'false',
            // ],
        ];
    }

    public static function getNavItemsForUser(?User $user): array
    {
        $roleKey = static::getRoleKey($user);
        $allowedKeys = static::getAllowedItemKeys($user);
        $isFlatRole = in_array($roleKey, static::FLAT_ROLES, true);

        $hasFollowups = Route::has('followups.index');
        if (!$hasFollowups) {
            $allowedKeys = array_values(array_diff($allowedKeys, ['followups']));
        }

        $isBuilderOrSales = in_array($roleKey, ['builder', 'sales-executive']);
        $isBuilder = $roleKey === 'builder';

        /*
         |--------------------------------------------------------------
         | MASTER ITEMS
         | section    : main | reports | leads | administration | system
         | order      : position inside its section
         | flat_order : position in the top list (client / sales-executive)
         | url        : closure, so route() runs ONLY for items the user can see
         | children   : closure returning sub-items (parent menu)
         |--------------------------------------------------------------
         */
        $master = [

            // ───────── MAIN ─────────
            'dashboard' => [
                'label' => 'Dashboard',
                'section' => 'main',
                'order' => 10,
                'flat_order' => 10,
                'url' => fn() => static::getDashboardRouteForUser($user),
                'data_nav_route' => 'dashboard',
                'data_nav_exact' => 'true',
                'data_nav_root' => 'true',
                'icon' => static::icon('M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'),
            ],
            'organizations' => [
                'label' => 'Clients',
                'section' => 'main',
                'order' => 20,
                'url' => fn() => route('admin.organizations'),
                'data_nav_route' => 'admin/organizations',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4'),
            ],
            'users' => [
                'label' => 'Users & Roles',
                'section' => 'main',
                'order' => 30,
                'url' => fn() => route('admin.users'),
                'data_nav_route' => 'admin/users',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'),
            ],
            'team' => [
                'label' => 'Team Management',
                'section' => 'main',
                'order' => 40,
                'flat_order' => 50,
                'url' => fn() => match ($roleKey) {
                    'builder' => route('builder.team'),
                    'team-leader' => route('team-leader.team'),
                    'channel-partner' => route('partner.team'),
                    default => route('dashboard'),
                },
                'data_nav_route' => 'team',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'),
            ],

            // ───────── REPORTS (new parent group, below Main) ─────────
            'reports' => [
                'label' => $isBuilderOrSales ? 'My Reports' : 'Reports',
                'section' => 'reports',
                'order' => 10,
                'url' => fn() => route('reports.index'),
                'data_nav_route' => 'reports',
                'data_nav_exact' => 'false',
                'children' => fn() => static::reportChildren(),
                'icon' => static::icon('M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'),
            ],

            // ───────── LEAD MANAGEMENT ─────────
            'leads' => [
                'label' => $roleKey === 'team-leader' ? 'Team Leads' : ($isBuilderOrSales ? 'My Leads' : 'Leads'),
                'section' => 'leads',
                'order' => 10,
                'flat_order' => 20,
                'url' => fn() => route('leads.index'),
                'data_nav_route' => 'leads',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z'),
            ],
            'custom-forms' => [
                'label' => 'Custom Forms', 'section' => 'leads', 'order' => 15,
                'url' => fn() => route('admin.custom-forms.index'), 'data_nav_route' => 'admin/custom-forms', 'data_nav_exact' => 'false',
                'icon' => static::icon('M5 4h14v16H5zM8 8h8M8 12h8M8 16h4'),
            ],
            'followups' => [
                'label' => match ($roleKey) {
                    'team-leader' => 'Team Follow-ups',
                    'sales-executive' => 'My Follow-ups',
                    default => 'Follow-ups',
                },
                'section' => 'leads',
                'order' => 20,
                'flat_order' => 30,
                'url' => fn() => $hasFollowups ? route('followups.index') : route('leads.index'),
                'data_nav_route' => 'followups',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'),
            ],
            'replacements' => [
                'label' => $isBuilder ? 'Replacement Requests' : 'Replacements',
                'section' => 'leads',
                'order' => 30,
                'flat_order' => 40,
                'url' => fn() => match ($roleKey) {
                    'builder', 'client' => route('replacements.client'),
                    default => route('replacements.queue'),
                },
                'data_nav_route' => 'replacements',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15'),
            ],
            'lead-quality-review' => [
                'label' => 'Lead Quality Feedback Review',
                'section' => 'leads',
                'order' => 40,
                'flat_order' => 70,
                'url' => fn() => route('admin.lead-quality-feedback'),
                'data_nav_route' => 'admin/lead-quality-feedback',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M9 12l2 2 4-4M5 4h14v16H5z'),
            ],
            'archived-leads' => [
                'label' => 'Archived Leads',
                'section' => 'leads',
                'order' => 50,
                'flat_order' => 80,
                'url' => fn() => route('admin.archived-leads'),
                'data_nav_route' => 'admin/archived-leads',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M3 4h18v4H3zM5 8v12h14V8M10 12h4'),
            ],

            // ───────── ADMINISTRATION ─────────
            'notifications' => [
                'label' => 'Notifications',
                'section' => 'administration',
                'order' => 10,
                'url' => fn() => Route::has('notifications.index') ? route('notifications.index') : url('/notifications'),
                'data_nav_route' => 'notifications',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M18 8a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4'),
            ],
            'recharge-queue' => [
                'label' => 'Credit Requests',
                'section' => 'administration',
                'order' => 20,
                'url' => fn() => route('admin.recharge-requests'),
                'data_nav_route' => 'admin/recharge-requests',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'),
            ],
            'feedback-review' => [
                'label' => 'Feedback Review',
                'section' => 'administration',
                'order' => 30,
                'url' => fn() => route('admin.feedback'),
                'data_nav_route' => 'admin/feedback',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M8 10h8m-8 4h5M5 4h14a2 2 0 012 2v12a2 2 0 01-2 2H9l-6 2V6a2 2 0 012-2z'),
            ],
            'audit-logs' => [
                'label' => 'Audit Logs',
                'section' => 'administration',
                'order' => 40,
                'url' => fn() => route('admin.audit-logs'),
                'data_nav_route' => 'admin/audit-logs',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'),
            ],
            'failed-jobs' => [
                'label' => 'Failed Jobs',
                'section' => 'administration',
                'order' => 50,
                'url' => fn() => route('admin.failed-jobs'),
                'data_nav_route' => 'admin/failed-jobs',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
            ],

            // ───────── SYSTEM & MAINTENANCE ─────────
            'integrations' => [
                'label' => 'Integrations',
                'section' => 'system',
                'order' => 10,
                'url' => fn() => route('settings.integrations'),
                'data_nav_route' => 'settings/integrations',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M11 4a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2V4zm-6 8a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zm12 0a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zM4 18a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1zm12 0a2 2 0 114 0v1a2 2 0 01-2 2 2 2 0 01-2-2v-1z'),
            ],
            'policy-pages' => [
                'label' => 'Policy Pages',
                'section' => 'system',
                'order' => 20,
                'url' => fn() => route('admin.policy-pages.index'),
                'data_nav_route' => 'admin/policy-pages',
                'data_nav_exact' => 'false',
                'icon' => static::icon('M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'),
            ],
            'backups' => [
                'label' => 'Backups & Health',
                'section' => 'system',
                'order' => 30,
                'url' => fn() => route('admin.backups'),
                'data_nav_route' => 'admin/backups',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4'),
            ],
            'git-sync' => [
                'label' => 'Git Sync & Deploy',
                'section' => 'system',
                'order' => 40,
                'url' => fn() => route('admin.git-sync'),
                'data_nav_route' => 'admin/git-sync',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'),
            ],
            'system-lock' => [
                'label' => 'System Lockdown',
                'section' => 'system',
                'order' => 45,
                'url' => fn() => route('admin.system-lock'),
                'data_nav_route' => 'admin/system-lock',
                'data_nav_exact' => 'true',
                'icon' => static::icon('M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z'),
            ],
            'dev-tools' => [
                'label' => 'Developer Tools',
                'section' => 'system',
                'order' => 50,
                'url' => fn() => route('admin.dev-tools'),
                'data_nav_route' => 'admin/dev-tools',
                'data_nav_exact' => 'true',
                'icon' => static::icon([
                    'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z',
                    'M15 12a3 3 0 11-6 0 3 3 0 016 0z',
                ]),
            ],
        ];

        // Section order here = order the groups appear in the menu
        $sections = [
            'main' => ['label' => 'Main', 'items' => []],
            'leads' => ['label' => 'Lead Management', 'items' => []],
            'reports' => ['label' => 'Analytics', 'items' => []],
            'administration' => ['label' => 'Administration', 'items' => []],
            'system' => ['label' => 'System & Maintenance', 'items' => []],
        ];

        foreach ($allowedKeys as $key) {
            if (!isset($master[$key])) {
                continue; // not in sidebar (bulk-import, distribution, credits)
            }

            $def = $master[$key];
            $sectionKey = isset($sections[$def['section']]) ? $def['section'] : 'main';
            $order = $def['order'];

            // Client / Sales Executive: lead items go into the flat top list
            if ($isFlatRole && $sectionKey === 'leads') {
                $sectionKey = 'main';
            }
            if ($isFlatRole && $sectionKey === 'main') {
                $order = $def['flat_order'] ?? $def['order'];
            }

            $item = [
                'key' => $key,
                'label' => $def['label'],
                'url' => ($def['url'])(),
                'data_nav_route' => $def['data_nav_route'],
                'data_nav_exact' => $def['data_nav_exact'],
                'section' => $sectionKey,
                'order' => $order,
                'icon' => $def['icon'],
                'children' => [],
                'has_children' => false,
            ];

            if (isset($def['data_nav_root'])) {
                $item['data_nav_root'] = $def['data_nav_root'];
            }

            if (isset($def['children'])) {
                $item['children'] = ($def['children'])();
                $item['has_children'] = count($item['children']) > 0;
            }

            $sections[$sectionKey]['items'][] = $item;
        }

        foreach ($sections as $sectionKey => $section) {
            usort($sections[$sectionKey]['items'], fn($a, $b) => $a['order'] <=> $b['order']);
        }

        return [
            'sections' => $sections,
            // Legacy keys for older Blade code
            'primary' => array_merge(
                $sections['main']['items'],
                $sections['reports']['items'],
                $sections['leads']['items']
            ),
            'database' => array_merge(
                $sections['administration']['items'],
                $sections['system']['items']
            ),
        ];
    }
}
