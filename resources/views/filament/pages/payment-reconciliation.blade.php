<x-filament-panels::page>
    <dl class="operations-metrics operations-visit-metrics" aria-label="Tổng theo kết quả lọc">
        @foreach ($totals as $label => $value)
            <div class="operations-metric">
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <p class="text-sm">Kỳ tính theo ngày ghi nhận tại Việt Nam. Số dư trước đối soát được ghi riêng trong lịch sử đơn hàng.</p>

    {{ $this->table }}
</x-filament-panels::page>
