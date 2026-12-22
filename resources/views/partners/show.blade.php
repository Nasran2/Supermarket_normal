@extends('layouts.app')
@section('title',$partner->name)
@section('content')
@php($capital=$partner->capitalTotals())
<div class="page-heading"><div><span class="eyebrow">PARTNER ACCOUNT</span><h1>{{ $partner->name }}</h1><p>{{ $partner->active?'Active':'Inactive' }} partner</p></div><div class="page-actions">@can('partners.edit')<a class="btn secondary" href="{{ route('partners.edit',$partner) }}">Edit partner</a>@endcan @if($partner->active)@can('partners.deactivate')<form method="POST" action="{{ route('partners.deactivate',$partner) }}">@csrf<button class="btn danger" data-confirm="Deactivate this partner? Existing records will be preserved.">Deactivate partner</button></form>@endcan @endif</div></div>
@include('partners.nav')
<div class="account-overview">@foreach(['investments'=>'Total capital investment','withdrawals'=>'Capital withdrawals','balance'=>'Remaining capital balance'] as $key=>$label)<div class="card account-stat"><div><span>{{ $label }}</span><strong>{{ $settings['currency_symbol']??'Rs.' }} {{ \App\Support\Money::formatRaw($capital[$key]) }}</strong></div></div>@endforeach</div>
<section class="card form-card wide"><h2>Contact details</h2><div class="form-grid"><div><strong>Phone</strong><p>{{ $partner->phone ?: '—' }}</p></div><div><strong>Email</strong><p>{{ $partner->email ?: '—' }}</p></div><div class="full"><strong>Address</strong><p class="whitespace-pre-wrap">{{ $partner->address ?: '—' }}</p></div><div class="full"><strong>Notes</strong><p class="whitespace-pre-wrap">{{ $partner->notes ?: '—' }}</p></div></div></section>
<div class="page-actions mb-6">@can('partners.capital.view')<a class="btn secondary" href="{{ route('partners.capital.index',['partner_id'=>$partner->id]) }}">View capital transactions</a>@endcan</div>
@can('partners.profit.view')@php($profitTotals=$partner->profitTotals())
<h2>Profit sharing</h2><p>Current custom percentage: {{ $partner->profit_percentage }}%</p>
<div class="account-overview">@foreach(['allocated'=>'Profit allocated','paid'=>'Profit paid','balance'=>'Unpaid profit'] as $key=>$label)<div class="card account-stat"><div><span>{{ $label }}</span><strong>{{ $settings['currency_symbol']??'Rs.' }} {{ \App\Support\Money::formatRaw($profitTotals[$key]) }}</strong></div></div>@endforeach</div>
<a class="btn secondary" href="{{ route('partners.profit.index',['partner_id'=>$partner->id]) }}">View profit records</a>
@endcan
@endsection
