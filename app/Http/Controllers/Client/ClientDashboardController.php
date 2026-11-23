<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ServiceInvoice;
use App\Support\Portal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;

/**
 * Client portal. Every query is scoped to the logged-in client (Portal::client()),
 * and only finalised, non-cancelled invoices are ever shown.
 */
class ClientDashboardController extends Controller
{
    public function dashboard()
    {
        $client   = Portal::client();
        $projects = Project::with(['projectStatus', 'type'])->where('client_id', $client->id)->latest('start_date')->get();
        $bills    = $this->bills($client->id);

        $documents = Document::with('project')->where('user_id', auth()->id())->latest()->get();
        $updates = DB::table('project_comments as c')
            ->join('projects as p', 'p.id', '=', 'c.project_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('p.client_id', $client->id)->where('c.user_id', '!=', auth()->id())
            ->latest('c.created_at')->limit(5)
            ->get(['c.comment', 'c.created_at', 'c.user_type', 'u.name as author', 'p.id as project_id', 'p.name as project']);

        $active = $projects->filter(fn ($p) => ($p->projectStatus->name ?? '') !== 'Completed');

        return view('client.dashboard', [
            'client'    => $client,
            'projects'  => $projects,
            'active'    => $active,
            'bills'     => $bills,
            'due'       => $bills->sum('due'),
            'paid'      => $bills->sum('paid') + $bills->sum('credited'), // credit notes settle part of an invoice too
            'documents' => $documents,
            'toSign'    => $documents->where('is_signed', false),
            'updates'   => $updates,
        ]);
    }

    public function projects()
    {
        $client = Portal::client();
        $projects = Project::with(['projectStatus', 'type', 'staffs.user'])
            ->where('client_id', $client->id)
            ->withCount('comments')
            ->latest('start_date')->get();

        return view('client.projects', compact('projects'));
    }

    public function invoices()
    {
        $client = Portal::client();
        $bills = $this->bills($client->id);

        return view('client.invoices', compact('bills'));
    }

    public function showReceipts($invoice_id)
    {
        $invoice  = $this->ownInvoice((int) $invoice_id);
        $receipts = Payment::where('invoice_id', $invoice->id)->orderBy('payment_date')->get();

        return view('client.invoice.receipts', compact('invoice', 'receipts'));
    }

    public function pdf($invoice)
    {
        $invoice = $this->ownInvoice((int) $invoice);
        $invoice->load(['client', 'items.item', 'payments']);

        return Pdf::loadView('admin.invoices.pdf', compact('invoice'))->setPaper('A4')
            ->download('Invoice-' . file_safe($invoice->invoice_no) . '.pdf');
    }

    public function servicePdf($serviceInvoice)
    {
        $serviceInvoice = ServiceInvoice::where('id', $serviceInvoice)
            ->where('client_id', Portal::client()->id)
            ->where('is_final', 1)->where('status', 'active')
            ->firstOrFail();
        $serviceInvoice->load('client', 'items');

        return Pdf::loadView('admin.service-invoices.pdf', compact('serviceInvoice'))
            ->download('Service-Invoice-' . file_safe($serviceInvoice->invoice_no) . '.pdf');
    }

    public function downloadReceipt($payment_id)
    {
        $clientId = Portal::client()->id;
        $payment = Payment::with(['invoice.client', 'serviceInvoice.client'])->findOrFail($payment_id);

        $owner = $payment->invoice->client_id ?? $payment->serviceInvoice->client_id ?? null;
        abort_unless($owner === $clientId, 404);

        if ($payment->service_invoice_id) {
            return Pdf::loadView('admin.service-payments.receipt-pdf', compact('payment'))
                ->download('Service-Receipt-' . file_safe($payment->receipt_no) . '.pdf');
        }

        return Pdf::loadView('admin.payments.receipt-pdf', compact('payment'))
            ->download('Payment-Receipt-' . file_safe($payment->receipt_no) . '.pdf');
    }

    /* ------------------------------------------------------------------ helpers */

    private function ownInvoice(int $id): Invoice
    {
        return Invoice::where('id', $id)
            ->where('client_id', Portal::client()->id)
            ->where('is_final', 1)->where('status', 'active')
            ->firstOrFail();
    }

    /** Product and service invoices for a client, with paid / credited / due. */
    private function bills(int $clientId)
    {
        $products = Invoice::with('payments')->where('client_id', $clientId)
            ->where('is_final', 1)->where('status', 'active')->get()
            ->map(function ($i) {
                $credited = (float) DB::table('credit_notes')->where('invoice_id', $i->id)->where('status', 'active')->sum('grand_total');
                $paid = (float) $i->payments->sum('amount');
                return (object) [
                    'type' => 'product', 'id' => $i->id, 'no' => $i->invoice_no, 'date' => $i->invoice_date,
                    'total' => (float) $i->grand_total, 'paid' => $paid, 'credited' => $credited,
                    'due' => round(max((float) $i->grand_total - $paid - $credited, 0), 2), 'payments' => $i->payments,
                ];
            });

        $services = ServiceInvoice::with('payments')->where('client_id', $clientId)
            ->where('is_final', 1)->where('status', 'active')->get()
            ->map(function ($s) {
                $paid = (float) $s->payments->sum('amount');
                return (object) [
                    'type' => 'service', 'id' => $s->id, 'no' => $s->invoice_no, 'date' => $s->invoice_date,
                    'total' => (float) $s->grand_total, 'paid' => $paid, 'credited' => 0.0,
                    'due' => round(max((float) $s->grand_total - $paid, 0), 2), 'payments' => $s->payments,
                ];
            });

        return $products->concat($services)->sortByDesc('date')->values();
    }
}
