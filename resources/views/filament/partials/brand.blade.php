@php($settings = app(\App\Admin\AdminAppearance::class)->settings)

<span class="admin-brand">
    <img class="admin-brand-mark" @if ($settings['logo']) src="{{ $settings['logo'] }}" @else hidden @endif alt="">
    <span class="admin-brand-mark" @if ($settings['logo']) hidden @endif aria-hidden="true"><x-filament::icon icon="heroicon-o-cube" /></span>
    <span class="admin-brand-wordmark">
        <strong>{{ $settings['brand'] }}</strong>
        <small>Quản trị cửa hàng</small>
    </span>
</span>
