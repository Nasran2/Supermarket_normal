@if(\App\Services\QrBillingService::enabled() && !empty($qrBill))
<div class="bill-qr" style="text-align:center;direction:ltr;margin-top:4mm;padding-top:3mm;border-top:1px dashed #999;page-break-inside:avoid;break-inside:avoid" data-bill-qr>
    <img src="{{ $qrBill['image'] }}" alt="{{ $bt('scan_bill') }}" width="132" height="132" style="display:block;width:32mm;height:32mm;margin:0 auto;image-rendering:pixelated">
    <p lang="{{ $billLanguage }}" dir="{{ $billLanguage==='ar'?'rtl':'ltr' }}" style="font-size:10px;margin:2mm 0 0">{{ $bt('scan_bill') }}</p>
</div>
@endif
