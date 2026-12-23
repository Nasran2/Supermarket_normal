@extends('layouts.app')
@section('title', 'Agents')
@section('body-class', 'partners-workspace agents-workspace')
@section('content')
<div class="page-heading agent-page-heading">
    <div class="agent-heading-copy"><span class="agent-heading-icon"><x-icon name="contact" :size="25"/></span><div><span class="eyebrow">CUSTOMER REFERRALS</span><h1>Agents</h1><p>Your referral contacts, agreements and payment records.</p></div></div>
    @can('agents.create')<a class="btn primary" href="{{ route('agents.create') }}"><x-icon name="plus" :size="16"/>Add agent</a>@endcan
</div>
@include('agents.nav')
<section class="card agent-directory" aria-labelledby="agent-directory-title">
    <div class="agent-card-heading"><span class="agent-section-icon"><x-icon name="users" :size="21"/></span><div><h2 id="agent-directory-title">Agent directory</h2><p>Find a contact or open their profile.</p></div><span class="agent-card-tag">{{ $rows->total() }} {{ \Illuminate\Support\Str::plural('agent', $rows->total()) }}</span></div>
    <form class="agent-directory-filters" method="GET" action="{{ route('agents.index') }}">
        <div class="field"><label for="agent-search">Search agents</label><div class="agent-icon-input"><x-icon name="search" :size="17"/><input id="agent-search" name="q" value="{{ request('q') }}" placeholder="Name, phone or email" maxlength="150"></div></div>
        <div class="field"><label for="agent-status-filter">Status</label><select id="agent-status-filter" name="active"><option value="">All statuses</option><option value="1" @selected(request('active') === '1')>Active</option><option value="0" @selected(request('active') === '0')>Inactive</option></select></div>
        <button class="btn secondary" type="submit"><x-icon name="sliders-horizontal" :size="15"/>Apply filters</button><a class="text-link" href="{{ route('agents.index') }}">Reset</a>
    </form>
    <div class="table-wrap"><table class="agent-directory-table"><thead><tr><th scope="col">Agent</th><th scope="col">Contact</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>
        @forelse($rows as $agent)
        <tr>
            <td class="agent-directory-person"><a class="agent-directory-name" href="{{ route('agents.show', $agent) }}"><span class="agent-small-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($agent->name, 0, 1)) }}</span><span><strong>{{ $agent->name }}</strong><small>AGT-{{ str_pad($agent->id, 4, '0', STR_PAD_LEFT) }}</small></span></a></td>
            <td class="agent-directory-contact"><span><x-icon name="phone" :size="13"/>{{ $agent->phone ?: 'No phone added' }}</span>@if($agent->email)<span><x-icon name="mail" :size="13"/>{{ $agent->email }}</span>@endif</td>
            <td class="agent-directory-status"><span class="badge {{ $agent->active ? 'green' : 'slate' }}">{{ $agent->active ? 'Active' : 'Inactive' }}</span></td>
            <td class="agent-directory-actions"><div><a class="btn secondary" href="{{ route('agents.show', $agent) }}">View profile<x-icon name="arrow-up-right" :size="15"/></a>@can('agents.edit')<a class="btn secondary agent-directory-edit" href="{{ route('agents.edit', $agent) }}" aria-label="Edit {{ $agent->name }}"><x-icon name="pencil" :size="15"/></a>@endcan</div></td>
        </tr>
        @empty
        <tr><td colspan="4"><div class="agent-empty-state"><span class="agent-empty-icon"><x-icon name="{{ request()->filled('q') || request()->filled('active') ? 'search-x' : 'contact' }}" :size="28"/></span><h3>{{ request()->filled('q') || request()->filled('active') ? 'No matching agents' : 'Meet your referral team' }}</h3><p>{{ request()->filled('q') || request()->filled('active') ? 'Try another search or reset your filters.' : 'Add your first agent to keep their contact details and agreement together.' }}</p>@if(request()->filled('q') || request()->filled('active'))<a class="btn secondary" href="{{ route('agents.index') }}">Clear filters</a>@else @can('agents.create')<a class="btn primary" href="{{ route('agents.create') }}"><x-icon name="plus" :size="16"/>Add agent</a>@endcan @endif</div></td></tr>
        @endforelse
    </tbody></table></div>
    {{ $rows->links() }}
</section>
@endsection
