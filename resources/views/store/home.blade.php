@extends('store.layout')

@include('store.home-sections.assets')

@section('content')
<div class="home-sections" @if ($homePreview) data-home-sections data-home-revision="{{ $homeLayout->revision }}" data-home-theme="{{ $storefront->theme }}" @endif>
    @foreach ($homeLayout->renderedSections($homePreview) as $section)
        @include('store.home-sections.'.$homeLayout->sectionType($section))
    @endforeach
</div>
@endsection
