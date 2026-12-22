@extends('layouts.app')
@section('title','Partners')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PARTNER ACCOUNTS</span><h1>Partners</h1><p>Contact details, capital investments and withdrawals.</p></div>@can('partners.create')<a class="btn primary" href="{{ route('partners.create') }}"><x-icon name="plus"/>Add partner</a>@endcan</div>
@include('partners.nav')
<section class="card">
<form class="filter-bar" method="GET"><label class="search-field"><x-icon name="search"/><input name="q" type="search" value="{{ request('q') }}" placeholder="Search name, phone or email" aria-label="Search partners"></label><select name="active" aria-label="Partner status"><option value="">All statuses</option><option value="1" @selected(request('active')==='1')>Active</option><option value="0" @selected(request('active')==='0')>Inactive</option></select><button class="btn secondary">Apply</button><a class="text-link" href="{{ route('partners.index') }}">Reset</a></form>
<div class="table-wrap"><table><thead><tr><th>Partner</th><th>Contact</th><th>Total investment</th><th>Capital withdrawn</th><th>Capital balance</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($rows as $partner)@php($totals=$partner->capitalTotals())<tr><td><a class="text-link" href="{{ route('partners.show',$partner) }}">{{ $partner->name }}</a></td><td>{{ $partner->phone ?: '—' }}<small class="table-secondary">{{ $partner->email }}</small></td><td>{{ \App\Support\Money::formatRaw($totals['investments']) }}</td><td>{{ \App\Support\Money::formatRaw($totals['withdrawals']) }}</td><td><strong>{{ \App\Support\Money::formatRaw($totals['balance']) }}</strong></td><td><span class="badge {{ $partner->active?'green':'slate' }}">{{ $partner->active?'Active':'Inactive' }}</span></td><td><a class="btn secondary small" href="{{ route('partners.show',$partner) }}">View</a>@can('partners.edit') <a class="text-link" href="{{ route('partners.edit',$partner) }}">Edit</a>@endcan</td></tr>
@empty<tr><td colspan="7" class="empty-state">No partners found.</td></tr>@endforelse
</tbody></table></div>{{ $rows->links() }}</section>
@endsection
