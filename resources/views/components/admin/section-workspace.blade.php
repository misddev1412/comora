<div {{ $attributes->class('admin-section-workspace') }}>
    <div class="admin-section-workspace-grid">
        {{ $sidebar }}
        <div class="admin-section-workspace-content">
            {{ $slot }}
        </div>
    </div>
</div>
