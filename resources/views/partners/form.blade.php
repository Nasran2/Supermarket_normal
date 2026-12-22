@extends('layouts.app')
@section('title',$partner->exists?'Edit partner':'Add partner')
@section('content')
<div class="page-heading"><div><span class="eyebrow">PARTNER ACCOUNTS</span><h1>{{ $partner->exists?'Edit partner':'Add partner' }}</h1><p>Keep partner contact details up to date.</p></div></div>
@include('partners.nav')
<form class="card form-card wide" method="POST" action="{{ $partner->exists?route('partners.update',$partner):route('partners.store') }}">@csrf @if($partner->exists)@method('PUT')@endif
<div class="form-grid">
@foreach(['name'=>['Name','text',150], 'phone'=>['Phone','tel',40], 'email'=>['Email','email',150]] as $key=>[$label,$type,$max])<div class="field"><label for="partner-{{ $key }}">{{ $label }}</label><input id="partner-{{ $key }}" name="{{ $key }}" type="{{ $type }}" value="{{ old($key,$partner->$key) }}" maxlength="{{ $max }}" @required($key==='name')>@error($key)<small class="text-danger">{{ $message }}</small>@enderror</div>@endforeach
@foreach(['address'=>'Address','notes'=>'Notes'] as $key=>$label)<div class="field full"><label for="partner-{{ $key }}">{{ $label }}</label><textarea id="partner-{{ $key }}" name="{{ $key }}" rows="3" maxlength="2000">{{ old($key,$partner->$key) }}</textarea></div>@endforeach
@if(\App\Support\Partners::profitSharing())@can('partners.profit.allocate')<div class="field"><label for="partner-percentage">Custom profit percentage (%)</label><input id="partner-percentage" name="profit_percentage" type="number" step="0.01" min="0" max="100" value="{{ old('profit_percentage',$partner->profit_percentage) }}" required><small>Active partners must total 100% before profit can be allocated. Existing allocations keep their original percentages.</small></div>@endcan @endif
@if($partner->exists)@can('partners.deactivate')<label class="check-card"><input type="hidden" name="active" value="0"><input name="active" type="checkbox" value="1" @checked(old('active',$partner->active))><span>Active partner</span></label>@endcan @endif
</div><div class="form-footer"><a class="btn secondary" href="{{ route('partners.index') }}">Cancel</a><button class="btn primary">Save partner</button></div></form>
@endsection
