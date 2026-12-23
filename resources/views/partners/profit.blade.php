@extends('layouts.app')
@section('title','Profit sharing')
@section('body-class','partners-workspace')
@section('content')
@php
$currency=$settings['currency_symbol']??'Rs.';
$activePartners=$partners->where('active',true);
$canSetShares=auth()->user()->hasPermission('partners.profit.allocate') && auth()->user()->hasPermission('partners.view') && auth()->user()->hasPermission('partners.edit');
$ready=\App\Support\Money::compare($percentageTotal,'100')<=0;
$base=['range'=>$range,'from'=>$from,'to'=>$to,'partner_id'=>request('partner_id')];
$automatic=\App\Support\Money::sum($accounts->pluck('automatic'));
@endphp
<div class="page-heading partner-page-heading"><div class="partner-heading-copy"><span class="partner-heading-icon"><x-icon name="percent" :size="25"/></span><div><span class="eyebrow">PARTNER ACCOUNTS</span><h1>Profit sharing</h1><p>Your net profit. Each partner’s percentage. Calculated automatically.</p></div></div>@can('partners.profit.pay')<a class="btn primary" href="{{ route('partners.payments.index',['kind'=>'PROFIT']) }}"><x-icon name="banknote" :size="17"/>Record payment</a>@endcan</div>
@include('partners.nav')
<nav class="profit-steps profit-auto-tabs" aria-label="Profit sharing views">
@foreach(['share'=>'Overview','percentages'=>'Percentages','adjustments'=>'Adjustments','history'=>'History'] as $key=>$label)<a class="profit-step {{ $tab===$key?'active':'' }}" href="{{ route('partners.profit.index',$base+['tab'=>$key]) }}" @if($tab===$key)aria-current="page"@endif>{{ $label }}</a>@endforeach
</nav>

@if($tab!=='percentages')
<section class="card profit-auto-filter">
    <form method="GET" class="profit-filter-form"><input type="hidden" name="tab" value="{{ $tab }}">
        <div class="field"><label for="profit-range">Period</label><select id="profit-range" name="range" data-profit-range>@foreach(['today'=>'Today','yesterday'=>'Yesterday','week'=>'This week','last7'=>'Last 7 days','month'=>'This month','last_month'=>'Last month','year'=>'This year','all'=>'All time','custom'=>'Custom dates'] as $key=>$label)<option value="{{ $key }}" @selected($range===$key)>{{ $label }}</option>@endforeach</select></div>
        <div class="field"><label for="profit-from">From</label><input id="profit-from" type="date" name="from" value="{{ $from }}" max="{{ today()->toDateString() }}" data-profit-date required></div>
        <div class="field"><label for="profit-to">To</label><input id="profit-to" type="date" name="to" value="{{ $to }}" max="{{ today()->toDateString() }}" data-profit-date required></div>
        <div class="field"><label for="profit-partner">Partner</label><select id="profit-partner" name="partner_id"><option value="">All partners</option>@foreach($partners as $p)<option value="{{ $p->id }}" @selected((string)request('partner_id')===(string)$p->id)>{{ $p->name }}{{ $p->active?'':' (inactive)' }}</option>@endforeach</select></div>
        <button class="btn primary">Apply filters</button>
    </form><p class="profit-inline-note">{{ $from }} — {{ $to }} · End dates are included. Balances are as of {{ $to }}.</p>
</section>
@endif

@if($tab==='share')
@if(!$started)<section class="card profit-auto-notice"><x-icon name="percent" :size="22"/><div><strong>Set percentages to start automatic sharing.</strong><p>Choose the first calculation date. A 10% share leaves 90% with the business.</p><a class="text-link" href="{{ route('partners.profit.index',['tab'=>'percentages']) }}">Set partner percentages <x-icon name="arrow-right" :size="15"/></a></div></section>@endif
<div class="account-overview partner-stats profit-auto-stats">
<x-partner-stat id="auto-net-help" label="Business net profit" :amount="$period['summary']['net']" :currency="$currency" icon="trending-up" caption="After costs, returns and expenses" help="The same net profit calculation as Profit & loss, using all business transactions in the selected dates. Credit sales count when sold. A loss reduces partners’ earnings."/>
<x-partner-stat id="auto-shares-help" label="Automatic partner shares" :amount="$automatic" :currency="$currency" icon="percent" caption="Earned during these dates" help="Each partner earns their percentage of net profit using the percentage effective on that date. Calculations start on your chosen date. Periods already allocated manually are excluded to prevent duplicate earnings."/>
<x-partner-stat id="auto-retained-help" label="Kept by the business" :amount="$period['retained']" :currency="$currency" icon="wallet" caption="Remainder for automatic sharing dates" help="Net profit for automatic sharing dates minus all automatic partner shares. For example, on Rs. 696 profit, a 10% partner earns Rs. 69.60 and the business keeps Rs. 626.40. Manual periods and adjustments are shown separately."/>
</div>
<section class="card partner-table-card">
    <div class="partner-table-heading"><div><h2>Each partner’s earnings</h2><p>Calculated from net profit. Record a payment when you actually pay.</p></div><x-partner-help id="auto-balance-help" label="How partner balances work" text="Closing balance = opening balance + automatic earnings + previous manual allocations + signed adjustments − payments. Negative balances carry forward. Changing filters never creates or pays a transaction. Source corrections update calculations; dated adjustments remain separate."/></div>
    <div class="table-wrap"><table class="profit-earnings-table"><thead><tr><th>Partner</th><th>Opening balance</th><th>Automatic share</th><th>Previous manual shares</th><th>Adjustments</th><th>Paid in period</th><th>Closing balance</th></tr></thead><tbody>
    @forelse($selectedPartners as $p)@php($account=$accounts[$p->id])<tr><td><strong>{{ $p->name }}</strong><small class="table-secondary">{{ $todayRates->get($p->id)?->percentage ?? '0.00' }}% today{{ $p->active?'':' · inactive' }}</small></td><td>{{ \App\Support\Money::formatRaw($account['opening']) }}</td><td>{{ \App\Support\Money::formatRaw($account['automatic']) }}</td><td>{{ \App\Support\Money::formatRaw($account['manual']) }}</td><td>{{ \App\Support\Money::formatRaw($account['adjustments']) }}</td><td>{{ \App\Support\Money::formatRaw($account['paid']) }}</td><td><strong>{{ $currency }} {{ \App\Support\Money::formatRaw($account['balance']) }}</strong></td></tr>@empty<tr><td colspan="7" class="empty-state">No partners found.</td></tr>@endforelse
    </tbody></table></div>
    <div class="profit-auto-closing"><span>Closing balance for selected partners <small>Includes earlier unpaid earnings</small></span><strong>{{ $currency }} {{ \App\Support\Money::formatRaw($overview['balance']) }}</strong></div>
</section>
<div class="profit-auto-explanation"><x-icon name="info" :size="18"/><p>Profit is calculated as sales minus product costs, returns and expenses. For example, <strong>{{ $currency }} 696.00 × 10% = {{ $currency }} 69.60</strong>. Percentages may total less than 100%; the remainder stays with the business. Amounts use cumulative rounding so date ranges reconcile.</p></div>
@endif

@if($tab==='percentages')
<section class="card profit-simple-card">
    <div class="profit-simple-heading"><div><h2>Who gets what?</h2><p>Give each partner a percentage of net profit. The remainder stays with the business.</p></div><x-partner-help id="simple-percentages-help" label="How profit percentages work" text="A 10% partner receives 10% of net profit, not 10% of sales or investment. Total partner percentages can be between 0% and 100%. Start with a calculation date; later edits apply from tomorrow and preserve earlier rates. Losses reduce earnings."/></div>
    @if($activePartners->isEmpty())<div class="profit-empty-note"><x-icon name="users" :size="23"/><div><strong>Add an active partner first.</strong>@can('partners.create')@can('partners.view')<a class="btn primary" href="{{ route('partners.create') }}">Add partner</a>@endcan @endcan</div></div>
    @else
    @if($canSetShares)<form method="POST" action="{{ route('partners.profit.percentages') }}" data-profit-percentages>@csrf @endif
        @if(!$started && $canSetShares)<div class="field profit-start-date"><label for="profit-start-date">Calculate automatically from</label><input id="profit-start-date" type="date" name="start_date" value="{{ old('start_date',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required><small>Choose the first date you want to include. Previously saved manual periods will be kept separately.</small></div>@endif
        <div class="profit-share-rows">@foreach($activePartners as $p)<div class="profit-share-row"><label for="profit-share-{{ $p->id }}"><span class="partner-avatar">{{ mb_strtoupper(mb_substr($p->name,0,1)) }}</span><span><strong>{{ $p->name }}</strong><small>{{ $todayRates->get($p->id)?->percentage ?? '0.00' }}% today @if($started && $p->profit_percentage!==($todayRates->get($p->id)?->percentage ?? '0.00')) · {{ $p->profit_percentage }}% from tomorrow @endif</small></span></label>@if($canSetShares)<div class="profit-percent-field"><input id="profit-share-{{ $p->id }}" type="number" name="shares[{{ $p->id }}]" min="0" max="100" step="0.01" value="{{ old('shares.'.$p->id,$p->profit_percentage) }}" data-profit-percentage required aria-label="{{ $p->name }} profit percentage"><span>%</span></div>@else<strong>{{ $p->profit_percentage }}%</strong>@endif</div>@endforeach</div>
        <div class="profit-percent-total {{ $ready?'ready':'needs-attention' }}" data-profit-percentage-status><span>Total partner percentages</span><strong data-profit-percentage-total>{{ $percentageTotal }}%</strong></div>
        <p class="profit-inline-note" data-profit-percentage-message aria-live="polite">{{ $ready?\App\Support\Money::sub('100',$percentageTotal).'% stays with the business.':'Reduce partner percentages to 100% or less.' }}</p>
        <div class="profit-simple-footer"><span>{{ $started?'Changes take effect tomorrow, '.today()->addDay()->toDateString().'. Earlier earnings keep their original rates.':'The selected start date will apply to these percentages.' }}</span>@if($canSetShares)<button class="btn primary" type="submit" data-save-profit-percentages>{{ $started?'Save percentages':'Start automatic sharing' }} <x-icon name="check" :size="16"/></button>@endif</div>
    @if($canSetShares)</form>@endif
    @endif
</section>
@endif

@if($tab==='adjustments')
@can('partners.profit.allocate')
<section class="card profit-simple-card"><div class="profit-simple-heading"><div><h2>Adjust a partner’s earnings</h2><p>Add or subtract a correction. Keep the original calculation and payment history.</p></div><x-partner-help id="profit-adjust-help" label="How signed adjustments work" text="Enter a positive amount to add earnings or a negative amount to subtract. A date and reason are required. This changes the unpaid profit balance; it does not record a payment, change capital or change business net profit. A negative balance carries forward."/></div>
<form method="POST" action="{{ route('partners.profit.adjust') }}">@csrf<input type="hidden" name="request_token" value="{{ old('request_token',(string)\Illuminate\Support\Str::uuid()) }}"><div class="form-grid"><div class="field"><label for="adjust-partner">Partner</label><select id="adjust-partner" name="partner_id" required><option value="">Choose partner</option>@foreach($activePartners as $p)<option value="{{ $p->id }}" @selected((string)old('partner_id',request('partner_id'))===(string)$p->id)>{{ $p->name }}</option>@endforeach</select></div><div class="field"><label for="adjust-amount">Adjustment ({{ $currency }})</label><input id="adjust-amount" type="number" name="amount" step="0.01" min="-999999999999.99" max="999999999999.99" value="{{ old('amount') }}" placeholder="e.g. 50.00 or -20.00" required></div><div class="field"><label for="adjust-date">Date</label><input id="adjust-date" type="date" name="transaction_date" value="{{ old('transaction_date',today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div><div class="field"><label for="adjust-reason">Reason</label><input id="adjust-reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="2000" placeholder="Explain this correction" required></div></div><div class="profit-simple-footer"><span>Positive adds earnings. Negative subtracts earnings.</span><button class="btn primary">Save adjustment</button></div></form></section>
@endcan
<section class="card partner-table-card"><div class="partner-table-heading"><h2>Recorded adjustments</h2></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Partner</th><th>Correction</th><th>Reason</th><th>Recorded by</th></tr></thead><tbody>@forelse($adjustments as $row)<tr><td>{{ $row->transaction_date->toDateString() }}<small class="table-secondary">ADJ-{{ $row->id }}</small></td><td>{{ $row->partner->name }}</td><td><strong>{{ $currency }} {{ \App\Support\Money::compare($row->amount,'0')>0?'+':'' }}{{ \App\Support\Money::formatRaw($row->amount) }}</strong></td><td>{{ $row->reason }}</td><td>{{ $row->user->name }}</td></tr>@empty<tr><td colspan="5" class="empty-state">No adjustments for these dates.</td></tr>@endforelse</tbody></table></div>{{ $adjustments->links() }}</section>
@endif

@if($tab==='history')
<section class="card partner-table-card"><div class="partner-table-heading"><div><h2>Payments & previous manual shares</h2><p>Automatic earnings are calculated in Overview; browsing this page creates no transactions.</p></div></div><div class="table-wrap"><table><thead><tr><th>Date</th><th>Partner</th><th>Record</th><th>Amount</th><th>Period</th><th>Notes</th><th>Recorded by</th></tr></thead><tbody>@forelse($rows as $row)<tr><td>{{ $row->transaction_date->toDateString() }}<small class="table-secondary">PRF-{{ $row->id }}</small></td><td>{{ $row->partner->name }}</td><td><span class="badge {{ $row->type==='ALLOCATION'?'green':'slate' }}">{{ $row->type==='ALLOCATION'?'Previous manual share':'Profit payment' }}</span></td><td><strong>{{ $currency }} {{ \App\Support\Money::formatRaw($row->amount) }}</strong></td><td>@if($row->batch){{ $row->batch->period_start->toDateString() }} — {{ $row->batch->period_end->toDateString() }}<small class="table-secondary">{{ $row->percentage }}% share · Batch #{{ $row->batch->id }}</small>@else — @endif</td><td>{{ $row->notes ?: '—' }}</td><td>{{ $row->user->name }}</td></tr>@empty<tr><td colspan="7" class="empty-state">No saved records for these dates.</td></tr>@endforelse</tbody></table></div>{{ $rows->links() }}</section>
@endif

@if($tab==='percentages' || $tab==='history')
<details class="card profit-batch-history" @if(request()->has('rates_page'))open @endif><summary><x-icon name="history" :size="17"/>Percentage history <span>{{ $rates->total() }} records</span><x-icon name="chevron-down" :size="16"/></summary><div class="table-wrap"><table><thead><tr><th>Effective from</th><th>Partner</th><th>Net profit percentage</th><th>Set by</th></tr></thead><tbody>@forelse($rates as $rate)<tr><td>{{ $rate->effective_from->toDateString() }}</td><td>{{ $rate->partner->name }}</td><td>{{ $rate->percentage }}%</td><td>{{ $rate->user?->name ?? '—' }}</td></tr>@empty<tr><td colspan="4" class="empty-state">Automatic sharing has not started.</td></tr>@endforelse</tbody></table></div>{{ $rates->links() }}</details>
@endif
@endsection
