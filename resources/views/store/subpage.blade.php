@extends($storefront->theme === 'forklift' ? 'store.themes.forklift.inner' : 'store.layout')

@section($storefront->theme === 'forklift' ? 'store-page' : 'content')
    <div class="wrap subpage">
        @yield('subpage')
    </div>
@endsection
