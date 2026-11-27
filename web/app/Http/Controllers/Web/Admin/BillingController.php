<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A hospital administrator's read-only view of their own subscription and invoices. Another hospital's invoice is a 404. */
class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $hospital = $request->user()->hospital;
        abort_unless($hospital, 404);

        return view('admin.billing.index', [
            'hospital' => $hospital->load('plan'),
            'invoices' => SubscriptionInvoice::where('hospital_id', $hospital->id)->latest('id')->paginate($this->perPage($request, 15))->withQueryString(),
        ]);
    }

    public function show(Request $request, int $invoice): View
    {
        $inv = SubscriptionInvoice::where('hospital_id', $request->user()->hospital_id)->with('hospital')->findOrFail($invoice);

        return view('admin.billing.show', ['invoice' => $inv]);
    }
}
