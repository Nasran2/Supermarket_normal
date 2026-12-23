@props(['id', 'label', 'amount', 'help', 'icon' => 'wallet', 'tone' => '', 'currency' => '', 'caption' => ''])
<div class="card account-stat">
    <div class="partner-stat-icon {{ $tone }}"><x-icon :name="$icon" :size="20"/></div>
    <div><div class="partner-stat-title"><span>{{ $label }}</span><x-partner-help :id="$id" :text="$help" :label="'About '.$label"/></div><strong>{{ $currency }} {{ \App\Support\Money::formatRaw($amount) }}</strong>@if($caption)<small class="partner-stat-caption">{{ $caption }}</small>@endif</div>
</div>
