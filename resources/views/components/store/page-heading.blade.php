@props(['title', 'description' => null, 'icon' => null, 'image' => null])

<header class="sub-heading">
    <h1>@if ($icon || $image)<x-menu-label :$icon :$image>{{ $title }}</x-menu-label>@else{{ $title }}@endif</h1>
    @if ($description)<p>{{ $description }}</p>@endif
</header>
