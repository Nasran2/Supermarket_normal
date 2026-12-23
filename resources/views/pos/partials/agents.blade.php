@php($referralAgents = \App\Models\Agent::where('active', true)->orderBy('name')->get(['id', 'name', 'phone']))
<div class="cart-customer pos-agent-picker" data-pos-agents>
    <div class="customer-field-top"><span class="customer-field-label" id="pos-agents-label">Referral agents <span class="optional-label">optional</span></span><span class="pos-agent-multiple-hint">Select one or more</span></div>
    <select id="sale-agent" multiple hidden aria-hidden="true" tabindex="-1">@foreach($referralAgents as $referralAgent)<option value="{{ $referralAgent->id }}">{{ $referralAgent->name }}</option>@endforeach</select>
    <details class="pos-agent-dropdown">
        <summary aria-labelledby="pos-agents-label"><x-icon name="users" :size="17"/><span data-agent-summary>Choose agents</span><x-icon name="chevron-down" :size="15"/></summary>
        <div class="pos-agent-options">
            <label class="pos-agent-search"><x-icon name="search" :size="16"/><input type="search" data-agent-search aria-label="Search referral agents" placeholder="Search name or phone" maxlength="150" autocomplete="off"></label>
            <div class="pos-agent-list" role="group" aria-label="Available agents">
                @foreach($referralAgents as $referralAgent)<label class="pos-agent-option" data-search="{{ mb_strtolower($referralAgent->name.' '.$referralAgent->phone) }}"><input type="checkbox" data-agent-checkbox value="{{ $referralAgent->id }}"><span class="pos-agent-option-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($referralAgent->name, 0, 1)) }}</span><span><strong>{{ $referralAgent->name }}</strong>@if($referralAgent->phone)<small>{{ $referralAgent->phone }}</small>@endif</span></label>@endforeach
                <p class="pos-agent-no-matches" data-agent-no-matches @if($referralAgents->isNotEmpty())hidden @endif>{{ $referralAgents->isEmpty() ? 'No active agents available.' : 'No matching agents.' }}</p>
            </div>
            <p class="pos-agent-dropdown-note">Each selected agent uses their own commission agreement.</p>
        </div>
    </details>
    <div class="pos-agent-chips" data-agent-chips hidden></div>
    <p class="pos-agent-warning" data-agent-warning hidden role="alert">Remove unavailable agents before completing this sale.</p>
</div>
