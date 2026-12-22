<div class="page-actions mb-6">
@can('partners.view')<a class="btn secondary" href="{{ route('partners.index') }}">Partners</a>@endcan
@can('partners.capital.view')<a class="btn secondary" href="{{ route('partners.capital.index') }}">Capital history</a>@endcan
@can('partners.profit.view')<a class="btn secondary" href="{{ route('partners.profit.index') }}">Profit sharing</a>@endcan
@can('partners.manage_settings')<a class="btn secondary" href="{{ route('settings.edit','partners') }}">Partner settings</a>@endcan
</div>
