@props(['title', 'description' => null])

<header class="sub-heading">
    <h1>{{ $title }}</h1>
    @if ($description)<p>{{ $description }}</p>@endif
</header>
