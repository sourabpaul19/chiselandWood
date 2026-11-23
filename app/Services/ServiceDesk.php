<?php

namespace App\Services;

use App\Models\AmcContract;
use App\Models\ClientLedger;
use App\Models\Project;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\ServiceTicket;
use App\Models\Staff;
use App\Models\User;
use App\Models\Warranty;
use App\Notifications\AppNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * After-sales (blueprint §66): warranty database, AMC, complaint -> technician -> visit -> resolution -> parts & cost -> feedback -> closure.
 * Coverage is decided from the client's AMC and warranties; chargeable work is invoiced.
 */
class ServiceDesk
{
    public const LABOUR_RATE = 450;   // ₹ per technician hour, for costing visits

    /** Warranty for every completed project that does not have one (contract warranty months, else 12, from handover). */
    public function syncWarranties(): int
    {
        $n = 0;
        foreach (Project::with('contract')->whereHas('projectStatus', fn ($q) => $q->where('name', 'Completed'))->whereNotNull('client_id')->get() as $p) {
            if (Warranty::where('project_id', $p->id)->exists()) {
                continue;
            }
            $start = Carbon::parse($p->contract?->handover_date ?? $p->actual_end_date ?? $p->estimated_end_date ?? today());
            Warranty::create(['client_id' => $p->client_id, 'project_id' => $p->id, 'title' => 'Workmanship warranty - ' . $p->name, 'starts_on' => $start,
                'ends_on' => $start->copy()->addMonths((int) ($p->contract?->warranty_months ?: 12))->subDay(),
                'scope' => 'Carpentry, hardware fitting, electrical and plumbing work done by us. Excludes misuse, water damage and consumables.']);
            $n++;
        }

        return $n;
    }

    /** Which cover applies today: an active AMC, else an active warranty on the project / client, else chargeable. */
    public function coverage(int $clientId, ?int $projectId): array
    {
        $amc = AmcContract::where('client_id', $clientId)->where('status', 'active')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())
            ->when($projectId, fn ($q) => $q->where(fn ($w) => $w->whereNull('project_id')->orWhere('project_id', $projectId)))->first();
        if ($amc) {
            return ['amc', null, $amc];
        }
        $w = Warranty::where('client_id', $clientId)->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())
            ->when($projectId, fn ($q) => $q->where('project_id', $projectId))->first();

        return $w ? ['warranty', $w, null] : ['chargeable', null, null];
    }

    public function open(array $d, string $source): ServiceTicket
    {
        [$cov, $w, $amc] = $this->coverage((int) $d['client_id'], $d['project_id'] ?? null);
        $t = ServiceTicket::create($d + ['coverage' => $cov, 'warranty_id' => $w?->id, 'amc_contract_id' => $amc?->id, 'source' => $source, 'status' => 'open']);
        foreach (User::where('status', 'active')->where('role', 'admin')->get()->filter(fn ($u) => $u->hasPermission('service.edit'))->take(3) as $u) {
            $u->notify(new AppNotification('task', 'Service request ' . $t->ticket_no . ' · ' . $t->title, ($t->client?->user?->name ?? '') . ' · ' . ServiceTicket::CATEGORIES[$t->category] . ' · ' . $cov, route('admin.service.show', $t)));
        }

        return $t;
    }

    public function assign(ServiceTicket $t, Staff $tech, ?string $date): void
    {
        abort_unless($t->isOpen(), 422, 'The ticket is ' . $t->status . '.');
        $t->update(['technician_staff_id' => $tech->id, 'scheduled_for' => $date, 'status' => $date ? 'scheduled' : 'assigned']);
        $tech->user?->notify(new AppNotification('task', 'Service visit: ' . $t->ticket_no, $t->title . ' · ' . ($t->project?->name ?? $t->client?->user?->name) . ($date ? ' · ' . Carbon::parse($date)->format('d M') : ''), route('tech.mine')));
        $t->client?->user?->notify(new AppNotification('task', 'Technician assigned for ' . $t->ticket_no, $tech->name() . ($date ? ' will visit on ' . Carbon::parse($date)->format('d M') : ' will call you to fix a visit'), route('client.service')));
    }

    /** A technician visit: notes, hours (costed at the labour rate), parts from a store; may resolve the ticket. */
    public function visit(ServiceTicket $t, array $d, ?Staff $by): void
    {
        abort_unless($t->isOpen(), 422, 'The ticket is ' . $t->status . '.');
        DB::transaction(function () use ($t, $d, $by) {
            $t->visits()->create(['staff_id' => $by?->id ?? $t->technician_staff_id, 'visit_date' => $d['visit_date'], 'hours' => $d['hours'], 'notes' => $d['notes'], 'outcome' => $d['outcome']]);
            $parts = 0;
            foreach ($d['parts'] ?? [] as $p) {
                if (empty($p['inventory_item_id']) || (float) ($p['quantity'] ?? 0) <= 0) {
                    continue;
                }
                $rate = app(StockService::class)->consume((int) $p['inventory_item_id'], (int) $d['warehouse_id'], (float) $p['quantity'], 'service_issue',
                    ['project_id' => $t->project_id, 'reference_type' => 'service_ticket', 'reference_id' => $t->id, 'reference_no' => $t->ticket_no, 'note' => 'After-sales ' . $t->ticket_no]);
                $t->parts()->create(['inventory_item_id' => $p['inventory_item_id'], 'warehouse_id' => $d['warehouse_id'], 'quantity' => $p['quantity'], 'rate' => $rate, 'value' => round($rate * $p['quantity'], 2)]);
                $parts += round($rate * $p['quantity'], 2);
            }
            $t->update(['labour_cost' => round((float) $t->labour_cost + (float) $d['hours'] * self::LABOUR_RATE, 2), 'parts_cost' => round((float) $t->parts_cost + $parts, 2),
                'status' => $d['outcome'] === 'resolved' ? 'resolved' : 'in_progress'] + ($d['outcome'] === 'resolved' ? ['resolved_at' => now(), 'resolution' => $d['notes']] : []));
            if ($d['outcome'] === 'resolved') {
                $t->client?->user?->notify(new AppNotification('approved', $t->ticket_no . ' resolved', 'Please tell us how we did', route('client.service')));
            }
        });
    }

    /** Chargeable ticket -> GST service invoice (labour + parts at the set charge). */
    public function invoice(ServiceTicket $t, float $amount): ServiceInvoice
    {
        abort_unless($t->coverage === 'chargeable' && !$t->service_invoice_id && in_array($t->status, ['resolved', 'closed'], true), 422, 'Only a resolved chargeable ticket can be invoiced once.');
        if ($amount <= 0) {
            throw ValidationException::withMessages(['charge_amount' => 'Enter the amount to charge (before GST).']);
        }

        return DB::transaction(function () use ($t, $amount) {
            $client = $t->client;
            $gstType = gst_type_for($client->client_state);
            $gst = round($amount * 0.18, 2);
            $inv = ServiceInvoice::create(['company_id' => $t->company_id, 'project_id' => $t->project_id, 'client_id' => $t->client_id, 'invoice_no' => next_invoice_no('SRV'),
                'invoice_date' => today(), 'due_date' => today()->addDays(7), 'gst_type' => $gstType, 'subtotal' => $amount, 'taxable_amount' => $amount, 'discount' => 0,
                'cgst' => $gstType === 'cgst_sgst' ? $gst / 2 : 0, 'sgst' => $gstType === 'cgst_sgst' ? $gst / 2 : 0, 'igst' => $gstType === 'cgst_sgst' ? 0 : $gst,
                'grand_total' => $amount + $gst, 'status' => 'active', 'is_final' => 0, 'payment_status' => 'unpaid']);
            ServiceInvoiceItem::create(['service_invoice_id' => $inv->id, 'service_name' => 'After-sales service ' . $t->ticket_no . ' - ' . $t->title, 'unit_price' => $amount, 'taxable_amount' => $amount,
                'gst_rate' => 18, 'cgst' => $inv->cgst, 'sgst' => $inv->sgst, 'igst' => $inv->igst, 'total_price' => $amount + $gst]);
            $inv->update(['is_final' => 1, 'finalized_at' => now()]);
            ClientLedger::create(['client_id' => $t->client_id, 'date' => today(), 'type' => 'service_invoice', 'reference_type' => 'service_invoice', 'reference_id' => $inv->id, 'debit' => $inv->grand_total]);
            LedgerService::recalculate($t->client_id);
            $inv->recalcInvoiceStatus();
            $t->update(['charge_amount' => $amount, 'service_invoice_id' => $inv->id]);

            return $inv;
        });
    }

    public function feedback(ServiceTicket $t, int $rating, ?string $comment): void
    {
        abort_unless($t->status === 'resolved', 422, 'Feedback is given once the work is resolved.');
        $t->update(['feedback_rating' => $rating, 'feedback_comment' => $comment, 'status' => 'closed', 'closed_at' => now()]);
    }

    /** Client says it is not fixed: back to in progress. */
    public function reopen(ServiceTicket $t, string $comment): void
    {
        abort_unless($t->status === 'resolved', 422);
        $t->update(['status' => 'in_progress', 'resolved_at' => null, 'feedback_comment' => 'Reopened: ' . $comment]);
        $t->technician?->user?->notify(new AppNotification('rejected', $t->ticket_no . ' reopened by client', $comment, route('tech.mine')));
    }
}
