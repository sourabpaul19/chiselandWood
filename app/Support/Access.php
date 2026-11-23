<?php

namespace App\Support;

/**
 * Maps route names to permission keys ("module.action") using config/permissions.php.
 *
 *   admin.purchase-orders.approve -> purchase.approve
 *   admin.reports.cashflow        -> reports.view
 *   leads.convert (POST)          -> leads.edit
 */
class Access
{
    private static ?array $segmentMap = null;

    /** Extra route segments that belong to a module but are not listed in config. */
    private const EXTRA = [
        'inventory-vendor-category' => 'inventory_vendors', 'task-priorities' => 'tasks', 'task-statuses' => 'tasks',
        'gstr1' => 'reports', 'approvals' => null, 'notifications' => null, 'company' => null, 'logout' => null, 'dashboard' => 'dashboard',
    ];

    public static function moduleForSegment(string $segment): ?string
    {
        if (static::$segmentMap === null) {
            static::$segmentMap = [];
            foreach (config('permissions.modules') as $module => $def) {
                foreach ($def['routes'] as $seg) {
                    static::$segmentMap[$seg] = $module;
                }
            }
            static::$segmentMap = array_merge(static::$segmentMap, self::EXTRA);
        }

        return static::$segmentMap[$segment] ?? null;
    }

    /** Permission needed for a route, or null when the route is open to every back-office user. */
    public static function permissionForRoute(?string $name, string $method = 'GET'): ?string
    {
        if (!$name) {
            return null;
        }
        $short = preg_replace('/^admin\./', '', $name);
        if (array_key_exists($short, config('permissions.route_overrides', []))) {
            return config('permissions.route_overrides')[$short];
        }
        $parts = explode('.', $short);
        $module = static::moduleForSegment($parts[0]);
        if (!$module) {
            return null;
        }
        $last = end($parts);
        $action = config('permissions.actions')[$last]
            ?? (in_array(strtoupper($method), ['GET', 'HEAD'], true) ? 'view' : 'edit');

        $allowed = config("permissions.modules.$module.actions");
        if (!in_array($action, $allowed, true)) {
            // e.g. "approve" on a module without approvals -> needs edit; "edit" on view-only -> view
            $action = in_array('edit', $allowed, true) ? 'edit' : 'view';
        }

        return "$module.$action";
    }
}
