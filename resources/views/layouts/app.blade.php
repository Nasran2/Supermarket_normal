@php($branding = \App\Support\Branding::values($settings ?? []))
<!DOCTYPE html>
<html lang="en" data-units="{{ config('features.unit')?'1':'0' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title','Dashboard') · {{ $settings['business_name'] ?? 'Twinsofte' }}</title>@vite(['resources/css/app.css','resources/js/app.js'])@include('partials.branding-theme')@stack('head')</head>
<body class="@yield('body-class') {{ \App\Support\Repairs::enabled() ? 'phone-repair-theme' : '' }}">
<x-demo-watermark/>
@php($currentRegister = \App\Support\Registers::enabled() ? app(\App\Services\RegisterService::class)->current(auth()->id()) : null)
<div class="nav-overlay" id="nav-overlay"></div>
<aside class="sidebar" id="sidebar">
 <a class="brand" href="{{ \App\Support\Navigation::home(auth()->user()) }}">@if(!empty($settings['logo']))<img src="{{ asset('storage/'.$settings['logo']) }}" alt="Business logo">@else<span class="brand-mark"><x-icon name="shopping-basket" :size="23"/></span>@endif<div class="brand-copy"><strong>{{ $branding['brand_name'] }}</strong><span>{{ $branding['brand_subtitle'] }}</span></div></a>
 <nav class="nav-links" aria-label="Main navigation">
 @include('layouts.sidebar-links')
 </nav><div class="sidebar-footer"><span class="status-dot"></span><span class="brand-copy">{{ $branding['brand_name'] }} · Store workspace</span></div>
</aside>
<div class="app-shell"><header class="topbar"><div class="flex items-center gap-3 min-w-0"><button class="icon-button" id="nav-toggle" aria-label="Toggle navigation" aria-expanded="{{ request()->routeIs('pos.index','sales.edit')?'false':'true' }}" aria-controls="sidebar"><x-icon :name="request()->routeIs('pos.index','sales.edit')?'menu':'panel-left'"/></button><div class="breadcrumb"><span>{{ request()->routeIs('pos.index','sales.edit')?($settings['business_name']??'Twinsofte'):'Workspace' }}</span><x-icon name="chevron-right" :size="14"/><strong>@yield('title','Dashboard')</strong></div></div><div class="topbar-actions">
 @if($demoMode ?? false)<span class="badge amber" title="Sample data resets every 10 days">DEMO</span>@endif
 @can('register.view')<a href="{{ route('register.index') }}" data-register-toggle class="register-badge {{ $currentRegister?'open':'' }}"><span class="status-dot"></span><span>Register {{ $currentRegister?'open':'closed' }}</span></a>@endcan
 @can('products.view')<details class="notifications"><summary class="icon-button" aria-label="Notifications"><x-icon name="bell"/></summary><div class="popover"><strong>Stock alerts</strong>@php($lowCount=\App\Models\Product::where('active',true)->where('track_stock',true)->lowStock()->count())<p>{{ $lowCount }} products are at or below their stock alert level.</p><a class="text-link" href="{{ route('manage.index',['resource'=>'products','low_stock'=>1]) }}">Review low stock <x-icon name="arrow-right" :size="14"/></a></div></details>@endcan
 <details class="user-menu"><summary><span class="avatar">{{ mb_substr(auth()->user()->name,0,1) }}</span><span class="user-info"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role?->name }}</small></span><x-icon name="chevron-down" :size="14"/></summary><div class="popover"><a href="{{ route('profile') }}">Change password</a><form method="POST" action="{{ route('logout') }}">@csrf<button class="text-danger">Sign out</button></form></div></details>
 </div></header>
<main class="main-content @yield('main-class')"><div class="print-brand">@if(!empty($settings['logo']))<img src="{{ asset('storage/'.$settings['logo']) }}" alt="Logo">@endif<strong>{{ $settings['business_name']??'' }}</strong><p>{{ $settings['address']??'' }} {{ $settings['phone']??'' }}</p></div>
 @if(session('success'))<div class="notice success" role="status"><x-icon name="circle-check"/><span>{{ session('success') }}</span><button class="icon-button" data-dismiss aria-label="Dismiss"><x-icon name="x" :size="16"/></button></div>@endif
 @if($errors->any())<div class="notice error" role="alert"><x-icon name="circle-alert"/><div><strong>Please check the following</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif
 <x-demo-notice/>
 @if($demoReadOnly ?? false)<div class="notice info"><x-icon name="lock"/><span><strong>Read-only in demo mode.</strong> Business details, settings and login accounts are protected. You can view these details, but cannot save changes.</span></div><fieldset disabled class="demo-readonly">@endif
 @yield('content')
 @if($demoReadOnly ?? false)</fieldset>@endif
</main><footer class="app-footer">Powered by Twinsofte <span>{{ $settings['currency']??'LKR' }} · {{ $settings['timezone']??'Asia/Colombo' }}</span></footer></div>@stack('scripts')
@if(!request()->routeIs('pos.*', 'sales.edit') && auth()->user()->hasPermission('pos.access'))
<a href="{{ route('pos.index') }}" class="floating-pos-btn" id="floating-pos-btn" title="Point of sale" aria-label="Open Point of sale">
    <span class="floating-pos-icon"><x-icon name="scan-line" :size="19"/></span>
    <span class="floating-pos-label">Open POS</span>
    @if($currentRegister)
        <span class="floating-pos-pulse" title="Register open"></span>
    @endif
</a>
@endif
@if(auth()->user()->hasPermission('register.view') || auth()->user()->hasPermission('register.open') || auth()->user()->hasPermission('register.close'))@include('register.partials.dialogs')@endif
@include('partials.bill-language-dialog')
</body></html>
