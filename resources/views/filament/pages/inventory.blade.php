<x-filament-panels::page>
    <dl class="operations-metrics" aria-label="Tổng quan tồn kho">
        @foreach ($totals as $label => $value)
            <div class="operations-metric">
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    {{ $this->table }}
</x-filament-panels::page>
