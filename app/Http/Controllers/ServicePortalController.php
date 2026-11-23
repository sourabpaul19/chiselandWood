<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\ServiceDeskController;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ServiceTicket;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Services\ServiceDesk;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** After-sales for clients (raise, track, give feedback) and technicians (my visits). */
class ServicePortalController extends Controller
{
    public function __construct(private ServiceDesk $desk) {}

    /* ---------------- client portal ---------------- */

    public function client()
    {
        $client = Portal::client();
        $this->desk->syncWarranties();

        return view('client.service', ['tickets' => ServiceTicket::withoutGlobalScope('company')->with(['project', 'technician.user', 'visits'])->where('client_id', $client->id)->latest('id')->get(),
            'projects' => Project::whereIn('id', Portal::projectIds())->orderBy('name')->get(['id', 'name']),
            'warranties' => \App\Models\Warranty::with('project')->where('client_id', $client->id)->orderByDesc('ends_on')->get(),
            'amcs' => \App\Models\AmcContract::withoutGlobalScope('company')->where('client_id', $client->id)->latest('starts_on')->get()]);
    }

    public function raise(Request $r)
    {
        $client = Portal::client();
        $d = $r->validate(['project_id' => ['nullable', Rule::in(Portal::projectIds())], 'category' => ['required', Rule::in(array_keys(ServiceTicket::CATEGORIES))],
            'title' => 'required|string|max:255', 'description' => 'required|string|max:3000', 'photo' => 'nullable|image|max:8192']);
        $t = $this->desk->open(['client_id' => $client->id, 'project_id' => $d['project_id'] ?? null, 'category' => $d['category'], 'priority' => 'medium',
            'title' => $d['title'], 'description' => $d['description'], 'company_id' => \Illuminate\Support\Facades\DB::table('companies')->where('is_default', true)->value('id')], 'portal');
        if ($r->hasFile('photo')) {
            $t->photos()->create(['path' => $r->file('photo')->store('service/' . $t->id, 'local'), 'caption' => 'From client', 'uploaded_by' => auth()->id()]);
        }

        return back()->with('success', 'Request ' . $t->ticket_no . ' raised' . ($t->coverage === 'chargeable' ? ' - this falls outside warranty / AMC, so the visit is chargeable; we will confirm the cost first.' : ' - covered under your ' . ($t->coverage === 'amc' ? 'AMC' : 'warranty') . '.'));
    }

    public function feedback(Request $r, ServiceTicket $ticket)
    {
        abort_unless($ticket->client_id === Portal::client()->id, 404);
        $d = $r->validate(['decision' => 'required|in:close,reopen', 'feedback_rating' => 'nullable|required_if:decision,close|integer|min:1|max:5', 'comment' => 'nullable|required_if:decision,reopen|string|max:1000'],
            ['feedback_rating.required_if' => 'Pick a rating.', 'comment.required_if' => 'Tell us what is still not right.']);
        $d['decision'] === 'close' ? $this->desk->feedback($ticket, (int) $d['feedback_rating'], $d['comment'] ?? null) : $this->desk->reopen($ticket, $d['comment']);

        return back()->with('success', $d['decision'] === 'close' ? 'Thank you for the feedback.' : 'Sorry about that - we have reopened ' . $ticket->ticket_no . '.');
    }

    public function photo(\App\Models\SitePhoto $photo)
    {
        $t = $photo->photoable;
        abort_unless($t instanceof ServiceTicket, 404);
        $u = auth()->user();
        abort_unless(($u->role === 'client' && $t->client_id === Portal::client()?->id) || $u->hasPermission('service.view') || Staff::forUser($u)?->id === $t->technician_staff_id, 403);

        return response()->file(Storage::disk('local')->path($photo->path));
    }

    /* ---------------- technician (staff portal / back office) ---------------- */

    public function mine()
    {
        $me = Staff::forUser(auth()->user());
        abort_unless($me, 404, 'No employee record for your login.');

        return view('service.mine', ['tickets' => ServiceTicket::withoutGlobalScope('company')->with(['client.user', 'project', 'visits', 'parts.item', 'photos'])
            ->where('technician_staff_id', $me->id)->whereNotIn('status', ['closed', 'cancelled'])->orderBy('scheduled_for')->get(),
            'done' => ServiceTicket::withoutGlobalScope('company')->where('technician_staff_id', $me->id)->whereIn('status', ['closed'])->latest('closed_at')->limit(10)->get(),
            'items' => InventoryItem::where('status', 'active')->orderBy('name')->get(['id', 'name']), 'warehouses' => Warehouse::where('status', 'active')->orderBy('name')->get()]);
    }

    public function visit(Request $r, ServiceTicket $ticket)
    {
        $me = Staff::forUser($r->user());
        abort_unless($me && $ticket->technician_staff_id === $me->id, 403, 'This request is assigned to someone else.');
        $this->desk->visit($ticket, ServiceDeskController::visitData($r), $me);

        return back()->with('success', 'Visit recorded on ' . $ticket->ticket_no . '.');
    }
}
