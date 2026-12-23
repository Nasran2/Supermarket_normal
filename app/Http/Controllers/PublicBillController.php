<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\TaxInvoice;
use App\Services\QrBillingService;
use App\Support\BillLanguage;
use Illuminate\Http\Request;

class PublicBillController extends Controller
{
    public function show(Request $request, string $token, QrBillingService $qr)
    {
        abort_unless(QrBillingService::enabled(), 404);
        $language = BillLanguage::resolve($request);
        $sale = Sale::where('receipt_token', $token)->firstOrFail();
        $sale->load(['items', 'customer', 'payments', 'returns', 'collections']);
        $invoice = TaxInvoice::where('sale_id', $sale->id)->first()?->snapshot;

        return response()->view('bills.public', ['sale' => $sale, 'invoice' => $invoice, 'billLanguage' => $language, 'publicBillUrl' => $qr->url($token)])->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
