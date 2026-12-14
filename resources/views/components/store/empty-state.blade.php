@props(['title', 'description', 'url' => null, 'action' => null])

<div class="sub-empty">
    <h2>{{ $title }}</h2>
    <p>{{ $description }}</p>
    @if ($url && $action)<a class="sub-button sub-button-secondary" href="{{ $url }}">{{ $action }} <span aria-hidden="true">↗</span></a>@endif
</div>
