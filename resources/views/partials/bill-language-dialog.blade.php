@if(\App\Support\BillLanguage::enabled())
<dialog class="bill-language-dialog" data-bill-language-dialog aria-labelledby="bill-language-title">
    <div class="bill-language-heading"><div><span>PRINT BILL</span><h2 id="bill-language-title">Choose bill language</h2></div><button type="button" data-bill-language-cancel aria-label="Cancel bill printing">×</button></div>
    <p>Print one version of this bill.</p>
    <div class="bill-language-options"><button type="button" data-bill-language="en"><span class="bill-language-code">EN</span><strong>English Bill</strong><small>Left-to-right layout</small></button><button type="button" data-bill-language="ar"><span class="bill-language-code" lang="ar" dir="rtl">ع</span><strong>Arabic Bill</strong><small lang="ar" dir="rtl">فاتورة باللغة العربية</small></button></div>
    <div class="bill-language-footer"><span>Closing this window won’t print.</span><button type="button" data-bill-language-cancel>Cancel</button></div>
</dialog>
@endif
