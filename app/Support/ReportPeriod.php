<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * The date range a report covers, resolved from ?period=... or ?from=&to=.
 * Default is the current Indian financial year (1 April - 31 March).
 */
class ReportPeriod
{
    public const PRESETS = [
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_quarter' => 'This quarter',
        'this_fy' => 'This financial year',
        'last_fy' => 'Last financial year',
        'last_12' => 'Last 12 months',
    ];

    public function __construct(
        public Carbon $from,
        public Carbon $to,
        public string $key,
    ) {}

    public static function fromRequest(Request $request, string $default = 'this_fy'): self
    {
        if ($request->filled('from') && $request->filled('to') && !$request->filled('period')) {
            try {
                $from = Carbon::parse($request->from)->startOfDay();
                $to   = Carbon::parse($request->to)->endOfDay();
                if ($from->lte($to)) {
                    return new self($from, $to, 'custom');
                }
            } catch (\Throwable) {
                // fall through to the preset
            }
        }

        $key = array_key_exists($request->period, self::PRESETS) ? $request->period : $default;

        return self::preset($key);
    }

    public static function preset(string $key): self
    {
        $now = now();
        $fyStart = self::fyStart($now);

        [$from, $to] = match ($key) {
            'this_month'   => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last_month'   => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [$now->copy()->firstOfQuarter(), $now->copy()->lastOfQuarter()->endOfDay()],
            'last_fy'      => [$fyStart->copy()->subYear(), $fyStart->copy()->subDay()->endOfDay()],
            'last_12'      => [$now->copy()->subMonthsNoOverflow(11)->startOfMonth(), $now->copy()->endOfMonth()],
            default        => [$fyStart->copy(), $fyStart->copy()->addYear()->subDay()->endOfDay()],
        };

        return new self($from, $to, array_key_exists($key, self::PRESETS) ? $key : 'this_fy');
    }

    public static function fyStart(Carbon $date): Carbon
    {
        $year = $date->month >= 4 ? $date->year : $date->year - 1;

        return Carbon::create($year, 4, 1)->startOfDay();
    }

    /** "FY 2026-27" for the FY containing $date. */
    public static function fyLabel(Carbon $date): string
    {
        $start = self::fyStart($date)->year;

        return 'FY ' . $start . '-' . substr((string) ($start + 1), 2);
    }

    public function label(): string
    {
        if ($this->key === 'this_fy' || $this->key === 'last_fy') {
            return self::fyLabel($this->from);
        }

        return $this->from->format('d M Y') . ' – ' . $this->to->format('d M Y');
    }

    public function range(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    /** The equally long period immediately before this one (for comparisons). */
    public function previous(): self
    {
        if (in_array($this->key, ['this_fy', 'last_fy'], true)) {
            return new self($this->from->copy()->subYear(), $this->to->copy()->subYear(), 'custom');
        }

        $days = $this->from->diffInDays($this->to) + 1;

        return new self($this->from->copy()->subDays($days), $this->from->copy()->subDay()->endOfDay(), 'custom');
    }

    /** Month starts covered by the period, e.g. for chart axes. Months in the future are left out. */
    public function months(): array
    {
        $last = $this->to->copy()->min(now()->endOfMonth());
        $months = [];
        for ($m = $this->from->copy()->startOfMonth(); $m->lte($last); $m->addMonth()) {
            $months[] = $m->copy();
        }

        return $months;
    }
}
