@if(($billLanguage ?? 'en')==='ar')
<style>
@font-face{font-family:BillArabic;src:url('{{ asset('fonts/billing/DejaVuSans.ttf') }}') format('truetype');font-style:normal;font-weight:400;font-display:block}
@font-face{font-family:BillArabic;src:url('{{ asset('fonts/billing/DejaVuSans-Bold.ttf') }}') format('truetype');font-style:normal;font-weight:700;font-display:block}
html[lang=ar] body{font-family:BillArabic,DejaVu Sans,sans-serif;direction:rtl}
html[lang=ar] .receipt{direction:rtl}
html[lang=ar] .receipt th{text-align:right}
html[lang=ar] .receipt th:last-child,html[lang=ar] .receipt td:last-child{text-align:left}
html[lang=ar] .receipt .row strong,html[lang=ar] .receipt td:last-child,html[lang=ar] .num,html[lang=ar] bdi{direction:ltr;unicode-bidi:isolate;display:inline-block}
html[lang=ar] .receipt td:last-child{display:table-cell}
html[lang=ar] .num{text-align:left;display:table-cell}
html[lang=ar] .receipt .bill-number{direction:ltr;unicode-bidi:isolate;text-align:right}
html[lang=ar] .controls,html[lang=ar] .print-controls{direction:ltr}
</style>
@endif
