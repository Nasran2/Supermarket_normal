@extends('layouts.app')
@section('title', $agent->name)
@section('body-class', 'partners-workspace agents-workspace')
@section('content')
@php($currency = $settings['currency_symbol'] ?? 'Rs.')
<div class="page-heading agent-page-heading agent-profile-heading">
    <div class="agent-heading-copy">
        <span class="agent-person-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($agent->name, 0, 1)) }}</span>
        <div>
            <a class="agent-profile-back" href="{{ route('agents.index') }}"><x-icon name="arrow-left" :size="13"/>All agents</a>
            <h1>{{ $agent->name }}</h1>
            <div class="agent-profile-meta"><span>AGT-{{ str_pad($agent->id, 4, '0', STR_PAD_LEFT) }}</span><span class="badge {{ $agent->active ? 'green' : 'slate' }}">{{ $agent->active ? 'Active agent' : 'Inactive agent' }}</span></div>
        </div>
    </div>
    <div class="agent-page-actions">
        @can('agents.edit')<a class="btn secondary" href="{{ route('agents.edit', $agent) }}"><x-icon name="pencil" :size="16"/>Edit agent</a>@endcan
        @can('agents.commission.view')<a class="btn primary" href="{{ route('agents.payments.index', ['agent_id' => $agent->id]) }}"><x-icon name="banknote" :size="16"/>{{ auth()->user()->hasPermission('agents.commission.pay') ? 'Record payment' : 'Payments' }}</a>@endcan
    </div>
</div>
@include('agents.nav')
@if($statement)@include('agents.statement-summary', $statement)@endif
<div class="agent-profile-layout">
    <div class="agent-profile-main">
        <section class="card agent-profile-card" aria-labelledby="agent-contact-title">
            <div class="agent-card-heading"><span class="agent-section-icon"><x-icon name="contact" :size="21"/></span><div><h2 id="agent-contact-title">Contact details</h2><p>Everything you need to stay in touch.</p></div></div>
            <dl class="agent-contact-grid">
                @foreach(['phone' => ['Phone number', 'phone'], 'email' => ['Email address', 'mail'], 'address' => ['Address', 'map-pin']] as $key => [$label, $icon])
                <div class="agent-contact-item {{ $key === 'address' ? 'agent-contact-wide' : '' }}">
                    <span class="agent-contact-icon" aria-hidden="true"><x-icon :name="$icon" :size="17"/></span>
                    <div><dt>{{ $label }}</dt><dd class="{{ $agent->$key ? '' : 'agent-value-empty' }}">{{ $agent->$key ?: 'Not added' }}</dd></div>
                </div>
                @endforeach
            </dl>
            <div class="agent-profile-card-footer"><x-icon name="calendar-days" :size="15"/><span>Added {{ $agent->created_at->format($settings['date_format'] ?? 'd/m/Y') }}</span></div>
        </section>
        <section class="card agent-profile-card" aria-labelledby="agent-notes-title">
            <div class="agent-card-heading"><span class="agent-section-icon"><x-icon name="file-text" :size="20"/></span><div><h2 id="agent-notes-title">Internal notes</h2><p>Useful details for your team.</p></div><span class="agent-card-tag">Internal</span></div>
            <div class="agent-profile-notes {{ $agent->notes ? '' : 'agent-profile-notes-empty' }}">
                @if($agent->notes)<p>{{ $agent->notes }}</p>@else<x-icon name="file-text" :size="21"/><div><strong>No notes yet</strong><p>Agreement references and other details can be added when editing this agent.</p></div>@endif
            </div>
        </section>
    </div>
    <aside class="agent-profile-aside">
        @if(auth()->user()->hasPermission('agents.edit') || auth()->user()->hasPermission('agents.commission.view'))
        <section class="card agent-profile-card agent-agreement-card" aria-labelledby="agent-agreement-title">
            <div class="agent-card-heading"><span class="agent-section-icon"><x-icon :name="$agent->commission_type === 'PERCENT' ? 'percent' : 'banknote'" :size="20"/></span><div><h2 id="agent-agreement-title">Commission agreement</h2><p>{{ $agent->commission_type === 'PERCENT' ? 'Percentage · '.($agent->commission_basis === 'PROFIT' ? 'Profit' : 'Bill amount') : 'Fixed amount · Per bill' }}</p></div></div>
            <div class="agent-agreement-body"><span class="agent-aside-kicker">AGREED {{ $agent->commission_type === 'PERCENT' ? 'PERCENTAGE' : 'AMOUNT' }}</span><strong class="agent-agreement-value">{{ $agent->commission_type === 'PERCENT' ? $agent->commission_value.'%' : $currency.' '.\App\Support\Money::formatRaw($agent->commission_value) }}</strong><p>Future bills use this agreement. Earlier bills keep their saved commission setting.</p></div>
            @can('agents.edit')<a class="agent-card-link" href="{{ route('agents.edit', $agent) }}">Edit agreement<x-icon name="arrow-up-right" :size="16"/></a>@endcan
        </section>
        @endif
        <section class="card agent-profile-card agent-account-card" aria-labelledby="agent-account-title">
            <div class="agent-account-heading"><span class="agent-status-indicator {{ $agent->active ? 'is-active' : '' }}"></span><h2 id="agent-account-title">{{ $agent->active ? 'Ready for referrals' : 'Agent is inactive' }}</h2></div>
            <p>{{ $agent->active ? 'This agent is available for selection when a customer is referred at checkout.' : 'This agent is unavailable for new referral sales. Their profile and earlier records are kept.' }}</p>
            @can('agents.commission.view')<a class="agent-account-history" href="{{ route('agents.payments.index', ['agent_id' => $agent->id]) }}"><span><x-icon name="history" :size="17"/>View payment history</span><x-icon name="arrow-right" :size="15"/></a>@endcan
            @can('agents.deactivate')
                @if($agent->active)<div class="agent-account-action"><p>Deactivating keeps this profile and its history.</p><form method="POST" action="{{ route('agents.deactivate', $agent) }}">@csrf<button type="submit" class="btn danger" data-confirm="Deactivate this agent? All earlier records will be preserved."><x-icon name="ban" :size="15"/>Deactivate agent</button></form></div>
                @else @can('agents.edit')<a class="agent-card-link" href="{{ route('agents.edit', $agent) }}">Manage agent status<x-icon name="arrow-up-right" :size="16"/></a>@endcan @endif
            @endcan
        </section>
    </aside>
</div>
@if($statement)@include('agents.statement-history', $statement)@endif
@endsection
