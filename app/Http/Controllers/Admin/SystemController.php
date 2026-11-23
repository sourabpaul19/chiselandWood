<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\CompanyContext;
use Illuminate\Http\Request;

/**
 * Audit log viewer, notifications (header bell) and the company switcher.
 */
class SystemController extends Controller
{
    public function audit(Request $request)
    {
        $q = AuditLog::with(['user:id,name,role', 'company:id,code'])
            ->when($request->filled('user'), fn ($w) => $w->where('user_id', $request->user))
            ->when($request->filled('event'), fn ($w) => $w->where('event', $request->event))
            ->when($request->filled('model'), fn ($w) => $w->where('auditable_type', $request->model))
            ->when($request->filled('q'), fn ($w) => $w->where('label', 'like', '%' . $request->q . '%'))
            ->when($request->filled('from'), fn ($w) => $w->where('created_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn ($w) => $w->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->when($request->filled('record'), fn ($w) => $w->where('auditable_id', $request->record))
            ->when(CompanyContext::filterId(), fn ($w, $id) => $w->where(fn ($x) => $x->where('company_id', $id)->orWhereNull('company_id')))
            ->latest('id');

        $today = AuditLog::where('created_at', '>=', now()->startOfDay());

        return view('admin.system.audit', [
            'logs' => $q->paginate(40)->withQueryString(),
            'users' => User::whereIn('id', AuditLog::select('user_id')->distinct())->orderBy('name')->get(['id', 'name']),
            'models' => AuditLog::select('auditable_type')->whereNotNull('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type'),
            'events' => AuditLog::select('event')->distinct()->orderBy('event')->pluck('event'),
            'stats' => [
                'today' => (clone $today)->count(),
                'changes' => (clone $today)->whereIn('event', ['created', 'updated', 'trashed', 'deleted', 'restored'])->count(),
                'logins' => (clone $today)->where('event', 'login')->count(),
                'failed' => AuditLog::where('event', 'login_failed')->where('created_at', '>=', now()->subDay())->count(),
            ],
        ]);
    }

    /* ------------------------------ Notifications ------------------------------ */

    public function openNotification(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = $n->data['url'] ?? null;

        // only follow links back into this app
        return $url && str_starts_with($url, url('/')) ? redirect($url) : redirect()->route('admin.notifications.index');
    }

    public function notifications(Request $request)
    {
        return view('admin.system.notifications', [
            'items' => $request->user()->notifications()->latest()->paginate(30),
        ]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }

    /* ------------------------------ Company switcher ------------------------------ */

    public function switchCompany(Request $request)
    {
        $request->validate(['company' => 'required']);
        $id = $request->company === 'all' ? 'all' : (int) $request->company;
        if ($id !== 'all' && !CompanyContext::all()->contains('id', $id)) {
            abort(422, 'Unknown company');
        }
        CompanyContext::set($id);
        $name = $id === 'all' ? 'all companies' : CompanyContext::all()->firstWhere('id', $id)->displayName();

        return back()->with('success', 'Now showing ' . $name . '.');
    }
}
