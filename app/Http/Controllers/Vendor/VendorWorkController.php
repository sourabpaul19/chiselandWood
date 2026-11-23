<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Admin\SubcontractController;
use App\Http\Controllers\Controller;
use App\Models\RaBill;
use App\Models\User;
use App\Models\WorkOrder;
use App\Notifications\AppNotification;
use App\Support\Portal;
use Illuminate\Http\Request;

/** Contractor portal: issued work orders, RA bill claims and their progress / payments. */
class VendorWorkController extends Controller
{
    public function index()
    {
        $vendor = Portal::vendor();
        $orders = WorkOrder::with(['project', 'raBills'])->where('vendor_id', $vendor->id)->whereIn('status', ['approved', 'completed'])->latest('id')->get();

        return view('vendor.work-orders', ['orders' => $orders]);
    }

    public function show(WorkOrder $workOrder)
    {
        abort_unless($workOrder->vendor_id === Portal::vendor()->id && in_array($workOrder->status, ['approved', 'completed'], true), 404);
        $workOrder->load(['items', 'project', 'raBills.items', 'raBills.payments']);

        return view('vendor.work-order', ['wo' => $workOrder, 'certified' => $workOrder->items->mapWithKeys(fn ($i) => [$i->id => $i->certifiedToDate()])]);
    }

    public function claim(Request $request, WorkOrder $workOrder)
    {
        abort_unless($workOrder->vendor_id === Portal::vendor()->id && $workOrder->status === 'approved', 404);
        if ($workOrder->raBills()->whereIn('status', ['submitted', 'site_verified', 'certified', 'pm_approved'])->exists()) {
            return back()->with('error', 'Your previous bill is still being processed. You can claim again once it is approved or rejected.');
        }
        $data = $request->validate(['period_from' => 'nullable|date', 'period_to' => 'required|date|before_or_equal:today', 'qty' => 'required|array', 'qty.*' => 'nullable|numeric|min:0']);
        $bill = SubcontractController::raiseRa($workOrder->load('items'), $data);
        foreach (array_filter([$workOrder->project?->project_manager_id]) as $uid) {
            User::find($uid)?->notify(new AppNotification('approval', 'RA bill ' . $bill->ra_no . ' claimed', ($workOrder->vendor?->displayName() ?? '') . ' · ' . inr($bill->gross_amount), route('admin.ra-bills.show', $bill)));
        }

        return back()->with('success', $bill->ra_no . ' submitted for ' . inr($bill->gross_amount) . ' (before GST and deductions). The site team will verify the quantities.');
    }
}
