@php($bt = fn($key) => \App\Support\BillLanguage::label($key, $billLanguage))
@php($money = fn($value) => \App\Support\Money::formatRaw($value))
@php($currency = $invoice['currency'] ?? $settings['currency_symbol'] ?? 'Rs.')
@php($shop = $invoice['supplier'] ?? ['name'=>$settings['business_name']??'', 'address'=>trim(($settings['address']??'').' '.($settings['city']??'')), 'phone'=>$settings['phone']??'', 'tax_number'=>$settings['tax_number']??''])
@php($buyer = $invoice['purchaser'] ?? ['name'=>$sale->customer?->name, 'address'=>$sale->customer?->address, 'phone'=>$sale->customer?->phone, 'tax_number'=>$sale->customer?->tax_number])
@php($billDiscount = \App\Support\Money::sub($sale->discount, $sale->line_discount_total))
<!DOCTYPE html>
<html lang="{{ $billLanguage }}" dir="{{ $billLanguage==='ar'?'rtl':'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>{{ $bt('digital_bill') }} · {{ $sale->invoice }}</title>@vite('resources/css/public-bill.css')@include('partials.bill-language-styles')</head>
<body class="public-bill-page">
<div class="public-bill-shell">
    <nav class="public-bill-languages" aria-label="Bill language" dir="ltr">
        <a href="{{ $publicBillUrl.'?language=en' }}" lang="en" class="{{ $billLanguage==='en'?'active':'' }}" @if($billLanguage==='en')aria-current="page"@endif>English</a>
        @if(\App\Support\BillLanguage::enabled())<a href="{{ $publicBillUrl.'?language=ar' }}" lang="ar" dir="rtl" class="{{ $billLanguage==='ar'?'active':'' }}" @if($billLanguage==='ar')aria-current="page"@endif>العربية</a>@endif
    </nav>
    <main class="public-bill-card" data-public-bill>
        <header class="public-bill-heading">
            <div>@if(($settings['show_logo_receipt']??true) && filled($settings['logo']??null))<img class="public-bill-logo" src="{{ asset('storage/'.$settings['logo']) }}" alt="{{ $bt('supplier_name') }}">@endif<p class="public-bill-eyebrow">{{ $bt('digital_bill') }}</p><h1 dir="auto">{{ $shop['name'] }}</h1><p class="public-bill-address">{{ $shop['address'] }}</p>@if($shop['phone'])<p>{{ $bt('phone') }}: <bdi>{{ $shop['phone'] }}</bdi></p>@endif @if($shop['tax_number'])<p>{{ $bt('tax_number') }}: <bdi>{{ $shop['tax_number'] }}</bdi></p>@endif</div>
            <span class="public-bill-status {{ $sale->status!=='ACTIVE'?'is-void':(\App\Support\Money::compare($sale->due_balance,0)>0?'is-due':'') }}">{{ $bt($sale->status!=='ACTIVE'?'voided':(\App\Support\Money::compare($sale->cheque_hold,0)>0 && config('features.cheque')?'cheque_hold':(\App\Support\Money::compare($sale->due_balance,0)>0?'due_status':'paid_status'))) }}</span>
        </header>
        <section class="public-bill-meta" aria-label="{{ $bt('bill_details') }}">
            <div><span>{{ $bt('invoice') }}</span><strong><bdi>{{ $sale->invoice }}</bdi></strong></div>
            <div><span>{{ $bt('date') }}</span><strong><bdi>{{ $sale->sold_at->format(($settings['date_format']??'d/m/Y').' '.($settings['time_format']??'h:i A')) }}</bdi></strong></div>
            <div class="public-bill-customer"><span>{{ $bt('customer') }}</span><strong dir="auto">{{ $buyer['name'] ?: $bt('walk_in') }}</strong>@if(filled($buyer['address']??null))<p>{{ $buyer['address'] }}</p>@endif @if(filled($buyer['phone']??null))<p>{{ $bt('phone') }}: <bdi>{{ $buyer['phone'] }}</bdi></p>@endif @if(filled($buyer['tax_number']??null))<p>{{ $bt('tax_number') }}: <bdi>{{ $buyer['tax_number'] }}</bdi></p>@endif</div>
            @if($invoice)<div><span>{{ $bt('delivery_date') }}</span><strong><bdi>{{ \Carbon\Carbon::parse($invoice['delivery']['delivery_date'])->format($settings['date_format']??'d/m/Y') }}</bdi></strong><p>{{ $bt('place_supply') }}: {{ $invoice['delivery']['place_of_supply'] }}</p>@if(filled($invoice['delivery']['additional_information']??null))<p>{{ $invoice['delivery']['additional_information'] }}</p>@endif</div>@endif
        </section>
        <section class="public-bill-items" aria-label="{{ $bt('item') }}"><table><thead><tr><th scope="col">{{ $bt('item') }}</th><th scope="col">{{ $bt('qty') }}</th><th scope="col">{{ $bt('unit_price') }}</th><th scope="col">{{ $bt('line_discount') }}</th><th scope="col">{{ $bt('amount') }}</th></tr></thead><tbody>
            @foreach($sale->items as $item)<tr><td class="public-bill-item-name"><strong dir="auto">{{ \App\Support\BillLanguage::itemName($item,$billLanguage) }}</strong>@if($settings['show_sku']??false)<small><bdi>{{ $item->sku }}</bdi></small>@endif</td><td data-label="{{ $bt('qty') }}"><bdi>{{ rtrim(rtrim($item->quantity,'0'),'.') }} {{ $item->unit }}</bdi></td><td data-label="{{ $bt('unit_price') }}"><bdi>{{ $money($item->price) }}</bdi></td><td data-label="{{ $bt('line_discount') }}"><bdi>{{ $money($item->line_discount??0) }}</bdi></td><td data-label="{{ $bt('amount') }}"><strong><bdi>{{ $money($item->total) }}</bdi></strong></td></tr>@endforeach
        </tbody></table></section>
        <div class="public-bill-bottom">
            <section class="public-bill-payments"><h2>{{ $bt('payment_details') }}</h2>@foreach($sale->payments->filter(fn($p)=>config('features.cheque')||!$p->cheque_id) as $payment)<div class="public-payment-row"><span>{{ \App\Support\BillLanguage::paymentName($payment,$billLanguage) }}</span><strong><bdi>{{ $money($payment->amount_paid) }}</bdi></strong></div>@endforeach @foreach($sale->collections->filter(fn($p)=>config('features.cheque')||!$p->cheque_id) as $collection)<div class="public-payment-row"><span>{{ \App\Support\BillLanguage::paymentName($collection,$billLanguage) }}<small><bdi>{{ $collection->collected_at->format($settings['date_format']??'d/m/Y') }}</bdi></small></span><strong><bdi>{{ $money($collection->amount_paid) }}</bdi></strong></div>@endforeach @if($sale->payments->isEmpty() && $sale->collections->isEmpty())<p>{{ $bt('on_account') }}</p>@endif</section>
            <section class="public-bill-totals" aria-label="{{ $bt('grand_total') }}">
                <div><span>{{ $bt('subtotal') }}</span><strong><bdi>{{ $money(\App\Support\Money::sub($sale->subtotal,$sale->line_discount_total)) }}</bdi></strong></div>
                @if(\App\Support\Money::compare($billDiscount,0)>0)<div><span>{{ $bt('discount') }}</span><strong><bdi>−{{ $money($billDiscount) }}</bdi></strong></div>@endif
                @if($sale->tax)<div><span>{{ $bt($sale->tax['mode']==='INCLUSIVE'?'vat_included':'vat') }} (<bdi>{{ $sale->tax['rate'] }}%</bdi>)</span><strong><bdi>{{ $money($sale->tax['vat']) }}</bdi></strong></div>@endif
                <div><span>{{ $bt('sale_total') }}</span><strong><bdi>{{ $money($sale->sale_amount) }}</bdi></strong></div>
                @if(\App\Support\Money::compare($sale->customer_fees,0)>0)<div><span>{{ $bt('payment_fee') }}</span><strong><bdi>{{ $money($sale->customer_fees) }}</bdi></strong></div>@endif
                <div class="public-bill-grand"><span>{{ $bt('grand_total') }}</span><strong><bdi>{{ $currency }} {{ $money($sale->customer_payable) }}</bdi></strong></div>
                @if(\App\Support\Money::compare($sale->return_credit_total,0)>0)<div><span>{{ $bt('return_credit') }}</span><strong><bdi>{{ $money($sale->return_credit_total) }}</bdi></strong></div>@endif
                <div><span>{{ $bt(config('features.cheque')?'settled':'paid') }}</span><strong><bdi>{{ $money(config('features.cheque')?$sale->settled_total:$sale->paid_total) }}</bdi></strong></div>
                @if($sale->payments->contains('method_type','CASH'))<div><span>{{ $bt('change') }}</span><strong><bdi>{{ $money($sale->change_total) }}</bdi></strong></div>@endif
                @if(\App\Support\Money::compare($sale->returned_total,0)>0)<div><span>{{ $bt('items_returned') }}</span><strong><bdi>−{{ $money($sale->returned_total) }}</bdi></strong></div><div><span>{{ $bt('refunds_paid') }}</span><strong><bdi>{{ $money($sale->refunded_total) }}</bdi></strong></div>@endif
                @if(config('features.cheque') && \App\Support\Money::compare($sale->cheque_hold,0)>0)<div><span>{{ $bt('cheque_hold') }}</span><strong><bdi>{{ $money($sale->cheque_hold) }}</bdi></strong></div>@endif
                <div class="public-bill-due"><span>{{ $bt('balance_due') }}</span><strong><bdi>{{ $currency }} {{ $money($sale->due_balance) }}</bdi></strong></div>
            </section>
        </div>
        <footer class="public-bill-footer">@if(($settings['show_receipt_message']??true) && filled($settings['receipt_message']??null))<p>{{ $settings['receipt_message'] }}</p>@endif @if(($settings['show_receipt_footer']??true) && filled($settings['receipt_footer']??null))<p>{{ $settings['receipt_footer'] }}</p>@endif<p>{{ $bt('powered_by') }} {{ config('app.developer.name') }}</p></footer>
    </main>
</div>
</body></html>
