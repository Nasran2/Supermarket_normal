<nav class="agent-tabs" aria-label="Agent management">
    @can('agents.view')<a href="{{ route('agents.index') }}" class="{{ request()->routeIs('agents.index','agents.show','agents.edit')?'active':'' }}" @if(request()->routeIs('agents.index','agents.show','agents.edit'))aria-current="page"@endif><x-icon name="contact" :size="17"/>Agents</a>@endcan
    @can('agents.create')@can('agents.view')<a href="{{ route('agents.create') }}" class="{{ request()->routeIs('agents.create')?'active':'' }}" @if(request()->routeIs('agents.create'))aria-current="page"@endif><x-icon name="user-plus" :size="17"/>Add agent</a>@endcan @endcan
    @can('agents.commission.view')<a href="{{ route('agents.payments.index') }}" class="{{ request()->routeIs('agents.payments.*')?'active':'' }}" @if(request()->routeIs('agents.payments.*'))aria-current="page"@endif><x-icon name="banknote" :size="17"/>Payments</a>@endcan
</nav>
