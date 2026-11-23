<?php

namespace App\Services;

use App\Models\AttendanceMark;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Month register per employee (blueprint §41 / §53): each day is a weekly off, holiday, leave (paid or LOP),
 * absent / half day (marked by HR or the manager), or present (default; site check-ins confirm it).
 * Paid days = days in month - LOP days; payroll reads it from here.
 */
class AttendanceService
{
    /** Working days (no weekly offs or holidays) between two dates. */
    public function workingDays(Carbon $from, Carbon $to, ?int $companyId = null): array
    {
        $off = array_map('strtolower', config('payroll.weekly_off', ['Sunday']));
        $hol = Holiday::whereBetween('holiday_date', [$from->toDateString(), $to->toDateString()])->where('optional', false)->pluck('holiday_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $d) {
            if (!in_array(strtolower($d->format('l')), $off, true) && !in_array($d->toDateString(), $hol, true)) {
                $days[] = $d->toDateString();
            }
        }

        return $days;
    }

    /** Leave days a request takes (weekly offs and holidays in between do not count). */
    public function leaveDays(Carbon $from, Carbon $to, bool $halfDay): float
    {
        $n = count($this->workingDays($from, $to));

        return $halfDay ? ($n ? 0.5 : 0) : (float) $n;
    }

    /** Per-day status for one employee and month, with totals. */
    public function month(Staff $s, string $ym): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym . '-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $off = array_map('strtolower', config('payroll.weekly_off', ['Sunday']));
        $hol = Holiday::whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])->get()->keyBy(fn ($h) => $h->holiday_date->toDateString());
        $marks = AttendanceMark::where('staff_id', $s->id)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get()->keyBy(fn ($m) => $m->work_date->toDateString());
        $leaves = LeaveRequest::with('type')->where('staff_id', $s->id)->where('status', 'approved')
            ->where('from_date', '<=', $end->toDateString())->where('to_date', '>=', $start->toDateString())->get();
        $site = $s->user_id ? DB::table('site_attendance')->where('user_id', $s->user_id)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->pluck('work_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->flip() : collect();

        $days = [];
        $t = ['present' => 0.0, 'paid_leave' => 0.0, 'lop' => 0.0, 'off' => 0, 'holiday' => 0, 'not_joined' => 0, 'site' => 0];
        foreach (CarbonPeriod::create($start, $end) as $d) {
            $k = $d->toDateString();
            $st = ['code' => 'P', 'label' => 'Present', 'tone' => 'pos'];
            if (($s->date_of_joining && $d->lt($s->date_of_joining)) || ($s->date_of_exit && $d->gt($s->date_of_exit))) {
                $st = ['code' => '–', 'label' => 'Not on payroll', 'tone' => 'muted'];
                $t['not_joined']++;
                $t['lop']++;
            } elseif (in_array(strtolower($d->format('l')), $off, true)) {
                $st = ['code' => 'W', 'label' => 'Weekly off', 'tone' => 'muted'];
                $t['off']++;
            } elseif (isset($hol[$k]) && !$hol[$k]->optional) {
                $st = ['code' => 'H', 'label' => $hol[$k]->name, 'tone' => 'info'];
                $t['holiday']++;
            } elseif ($lv = $leaves->first(fn ($l) => $d->between($l->from_date, $l->to_date))) {
                $part = $lv->half_day ? 0.5 : 1;
                $st = ['code' => $lv->type->code . ($lv->half_day ? '½' : ''), 'label' => $lv->type->name . ($lv->half_day ? ' (half day)' : ''), 'tone' => $lv->type->paid ? 'warn' : 'neg'];
                $lv->type->paid ? $t['paid_leave'] += $part : $t['lop'] += $part;
                $t['present'] += 1 - $part;
            } elseif ($m = $marks[$k] ?? null) {
                $st = match ($m->status) {
                    'absent' => ['code' => 'A', 'label' => 'Absent' . ($m->note ? ': ' . $m->note : ''), 'tone' => 'neg'],
                    'half_day' => ['code' => '½', 'label' => 'Half day' . ($m->note ? ': ' . $m->note : ''), 'tone' => 'warn'],
                    'wfh' => ['code' => 'WFH', 'label' => 'Work from home', 'tone' => 'pos'],
                    default => ['code' => 'P', 'label' => 'Present', 'tone' => 'pos'],
                };
                $t['lop'] += ['absent' => 1, 'half_day' => 0.5][$m->status] ?? 0;
                $t['present'] += ['absent' => 0, 'half_day' => 0.5][$m->status] ?? 1;
            } elseif ($d->gt(today())) {
                $st = ['code' => '', 'label' => '', 'tone' => 'muted'];
            } else {
                $t['present']++;
            }
            if (isset($site[$k])) {
                $t['site']++;
                $st['label'] .= ' · site check-in';
            }
            $days[$d->day] = $st + ['date' => $d->copy()];
        }
        $dim = $start->daysInMonth;

        return ['days' => $days, 'totals' => $t, 'days_in_month' => $dim, 'paid_days' => max(0, $dim - $t['lop']), 'lop' => $t['lop']];
    }

    /** Leave balance per type for the financial year containing $on. */
    public function balances(Staff $s, ?Carbon $on = null): array
    {
        [$from, $to] = FinancialStatements::fy($on ?? today());
        $out = [];
        foreach (LeaveType::where('status', 'active')->orderBy('id')->get() as $lt) {
            $q = LeaveRequest::where('staff_id', $s->id)->where('leave_type_id', $lt->id)->whereBetween('from_date', [$from->toDateString(), $to->toDateString()]);
            $taken = (float) (clone $q)->where('status', 'approved')->sum('days');
            $pending = (float) (clone $q)->where('status', 'pending')->sum('days');
            $out[$lt->code] = (object) ['type' => $lt, 'quota' => (float) $lt->annual_quota, 'taken' => $taken, 'pending' => $pending,
                'left' => $lt->paid ? round((float) $lt->annual_quota - $taken - $pending, 1) : null];
        }

        return $out;
    }

    /** Apply for leave (self-service or by HR). */
    public function apply(Staff $s, array $d): LeaveRequest
    {
        $from = Carbon::parse($d['from_date']);
        $to = Carbon::parse($d['to_date']);
        $half = !empty($d['half_day']);
        if ($half) {
            $to = $from->copy();
        }
        $days = $this->leaveDays($from, $to, $half);
        if ($days <= 0) {
            throw ValidationException::withMessages(['from_date' => 'Those dates are weekly offs or holidays - no leave needed.']);
        }
        if (LeaveRequest::where('staff_id', $s->id)->whereIn('status', ['pending', 'approved'])->where('from_date', '<=', $to->toDateString())->where('to_date', '>=', $from->toDateString())->exists()) {
            throw ValidationException::withMessages(['from_date' => 'You already have leave on some of those days.']);
        }
        $type = LeaveType::findOrFail($d['leave_type_id']);
        $bal = $this->balances($s, $from)[$type->code] ?? null;
        if ($type->paid && $bal && $days > $bal->left) {
            throw ValidationException::withMessages(['leave_type_id' => $type->name . ': only ' . $bal->left . ' day(s) left this year. Apply the rest as leave without pay.']);
        }
        $lr = LeaveRequest::create(['staff_id' => $s->id, 'leave_type_id' => $type->id, 'from_date' => $from, 'to_date' => $to, 'half_day' => $half, 'days' => $days,
            'reason' => $d['reason'], 'status' => 'pending']);
        $approver = $s->manager?->user;
        $approver?->notify(new \App\Notifications\AppNotification('approval', $s->name() . ' applied for ' . $days . ' day(s) ' . strtolower($type->name),
            $from->format('d M') . ($days > 1 ? ' - ' . $to->format('d M') : '') . ' · ' . $d['reason'], route('me.index') . '#team'));

        return $lr;
    }

    /** The reporting manager, or HR, decides. */
    public function canDecide(LeaveRequest $lr, \App\Models\User $u): bool
    {
        if ($lr->staff?->user_id === $u->id) {
            return false;   // never your own leave
        }

        return $u->hasPermission('hr.approve') || ($lr->staff?->manager && $lr->staff->manager->user_id === $u->id);
    }

    public function decide(LeaveRequest $lr, \App\Models\User $u, string $decision, ?string $note): void
    {
        abort_unless($lr->status === 'pending', 422, 'Already ' . $lr->status . '.');
        abort_unless($this->canDecide($lr, $u), 403, 'Only the reporting manager or HR can decide this leave.');
        $lr->update(['status' => $decision, 'decided_by' => $u->id, 'decided_at' => now(), 'decision_note' => $note]);
        $lr->staff?->user?->notify(new \App\Notifications\AppNotification($decision === 'approved' ? 'approved' : 'rejected',
            'Leave ' . $decision . ': ' . $lr->from_date->format('d M') . ($lr->days > 1 ? ' - ' . $lr->to_date->format('d M') : ''), $note ?? '', route('me.index')));
    }
}
