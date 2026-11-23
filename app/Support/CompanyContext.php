<?php

namespace App\Support;

use App\Models\Company;

/**
 * Which company the signed-in back-office user is working in.
 *
 *   session('company_id') = a company id  -> lists show that company only; new records are stamped with it
 *   session('company_id') = 'all' / unset -> lists show every company; new records go to the user's default company
 */
class CompanyContext
{
    private static array $cache = [];

    /** Company new records are stamped with. */
    public static function id(): ?int
    {
        if ($f = static::filterId()) {
            return $f;
        }
        $user = auth()->user();

        return $user?->default_company_id ?: static::defaultId();
    }

    /** Company the lists are narrowed to, or null for "all companies". */
    public static function filterId(): ?int
    {
        if (app()->runningInConsole() || !auth()->check() || auth()->user()->role !== 'admin') {
            return null;
        }
        $v = session('company_id');

        return is_numeric($v) ? (int) $v : null;
    }

    public static function current(): ?Company
    {
        $id = static::id();

        return $id ? (static::$cache[$id] ??= Company::find($id)) : null;
    }

    public static function defaultId(): ?int
    {
        return static::$cache['default'] ??= Company::where('is_default', true)->value('id') ?? Company::orderBy('id')->value('id');
    }

    /** Active companies, for the header switcher. */
    public static function all()
    {
        return static::$cache['all'] ??= Company::where('status', 'active')->orderByDesc('is_default')->orderBy('code')->get();
    }

    public static function set($companyId): void
    {
        session(['company_id' => $companyId === 'all' || $companyId === null ? 'all' : (int) $companyId]);
        static::$cache = [];
    }
}
