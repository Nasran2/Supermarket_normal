@extends('layouts.app')
@section('title','Scale settings')
@section('content')
<div class="page-heading"><div><span class="eyebrow">SETTINGS</span><h1>Weighing scale</h1><p>Live connection, automatic weight pricing and products sold by weight.</p></div><a class="btn secondary" href="{{ route('scale.guide') }}"><x-icon name="download"/>Client setup guide (PDF)</a></div>
<div class="notice info">Connect the CITYPOS CP-LWS201-BLA's RS232 output to the cashier computer using the correct serial cable and, if needed, a USB-to-RS232 adapter. Confirm the live net-weight protocol and cable pinout with the supplier. Use desktop Chrome or Edge through HTTPS or localhost, then test a known weight before customer sales.</div>
<form class="card form-card wide" method="POST" action="{{ route('scale.settings.update') }}">@csrf @method('PUT')
<h2>Live connection & checkout</h2><p class="muted">The POS receives net weight automatically and calculates the price from the selected product's primary kg or g unit. Match the serial settings below to the scale's actual output.</p>
<div class="form-grid">
@foreach($fields as $key => [$label,$type,$default,$rule])
@php($value=old($key,$values[$key]??$default))
@if($type==='checkbox')<label class="check-card"><input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" name="{{ $key }}" value="1" @checked($value)><span>{{ $label }}</span></label>
@else<label class="field {{ $type==='textarea'?'full':'' }}"><span>{{ $label }}</span>
@if($type==='select')
@php($options=match($key){'scale_shortcut'=>array_combine(['F6','F7','F8','F9'],['F6','F7','F8','F9']),'scale_baud'=>array_combine(['1200','2400','4800','9600','19200','38400','57600','115200'],['1200','2400','4800','9600','19200','38400','57600','115200']),'scale_data_bits'=>['7'=>'7','8'=>'8'],'scale_parity'=>['none'=>'None','even'=>'Even','odd'=>'Odd'],'scale_stop_bits'=>['1'=>'1','2'=>'2'],'scale_serial_format'=>['STATUS'=>'ST,NT,0.750kg (stable net weight)','PLAIN'=>'0.750 kg (cashier confirms stability)']})
<select name="{{ $key }}">@foreach($options as $id=>$text)<option value="{{ $id }}" @selected((string)$value===(string)$id)>{{ $text }}</option>@endforeach</select>
@elseif($type==='textarea')<textarea name="{{ $key }}" rows="3" maxlength="2000">{{ $value }}</textarea>
@else<input name="{{ $key }}" type="{{ $type }}" value="{{ $value }}" @if($key==='scale_max_kg') step="0.001" min="0.001" max="30" @endif required>
@endif</label>@endif
@endforeach
</div><p class="muted">Default serial values are placeholders until your supplier confirms them. Supported serial messages must include kg or g, contain one net weight, and end with a carriage return or new line. A browser connection requires desktop Chrome or Edge with HTTPS or localhost. Use Connection help in the POS to see the last received serial message when checking a connection.</p>
<button class="btn primary" type="submit">Save scale settings</button></form>
<section class="card form-card wide"><h2>Scale products</h2><p>First create products with primary unit <strong>kg</strong> or <strong>g</strong>. For kg, enable decimal quantities and use 3 quantity decimal places in System settings. Enable the products cashiers can select below. Product selection and prices are managed in this system; only net weight is read from the scale.</p>
<form method="GET" action="{{ route('scale.settings') }}" class="toolbar"><label class="field"><span>Find a product for live weighing</span><input name="q" type="search" value="{{ request('q') }}" placeholder="Product name or exact SKU"></label><button class="btn secondary">Search</button></form>
@foreach($candidates as $p)<form method="POST" action="{{ route('scale.products.store') }}" class="toolbar">@csrf<input type="hidden" name="product_id" value="{{ $p->id }}"><strong>{{ $p->name }} · {{ $p->sku }} · per {{ $p->unit->short_name }}</strong><button class="btn secondary">Enable live weighing</button></form>@endforeach
@if(request('q') && $candidates->isEmpty())<p>No eligible kg or g products found. Check the product's primary unit and active status.</p>@endif
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Primary weight unit</th><th></th></tr></thead><tbody>@forelse($mappings as $m)<tr><td>{{ $m->product?->name ?? 'Unavailable product' }}</td><td>{{ $m->mass_unit }}</td><td><form method="POST" action="{{ route('scale.products.destroy',$m) }}">@csrf @method('DELETE')<button class="text-link text-danger" type="submit">Remove from weighing</button></form></td></tr>@empty<tr><td colspan="3">Enable your weighed products above to make them available in the POS scale popup.</td></tr>@endforelse</tbody></table></div>{{ $mappings->withQueryString()->links() }}</section>
@endsection
