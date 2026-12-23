@extends('layouts.app')
@section('title', $agent->name.' · Statement')
@section('body-class', 'partners-workspace agents-workspace')
@section('content')
<div class="page-heading agent-page-heading"><div class="agent-heading-copy"><span class="agent-heading-icon"><x-icon name="chart-no-axes-combined" :size="25"/></span><div><span class="eyebrow">AGENT STATEMENT</span><h1>{{ $agent->name }}</h1><p>Earnings by bill, payments and the balance to pay.</p></div></div>@can('agents.commission.pay')<a class="btn primary" href="{{ route('agents.payments.index', ['agent_id' => $agent->id]) }}"><x-icon name="banknote" :size="16"/>Record payment</a>@endcan</div>
@include('agents.nav')
@include('agents.statement-summary', $statement)
@include('agents.statement-history', $statement)
@endsection
