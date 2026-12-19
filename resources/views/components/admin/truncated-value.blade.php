@props(['value'])

<span class="admin-truncated-value" x-data x-tooltip="{ content: @js($value), theme: $store.theme }" tabindex="0">{{ $value }}</span>
