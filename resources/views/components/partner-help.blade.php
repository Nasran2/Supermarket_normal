@props(['id', 'text', 'label' => 'More information'])
<span class="partner-help" data-partner-help>
    <button type="button" class="partner-help-trigger" aria-label="{{ $label }}" aria-describedby="{{ $id }}" aria-expanded="false"><x-icon name="info" :size="15"/></button>
    <span id="{{ $id }}" class="partner-help-panel" role="tooltip" hidden>{{ $text }}</span>
</span>
