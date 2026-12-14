<x-filament-panels::page>
    <div class="operations">
        <dl class="operations-metrics" aria-label="Số liệu mẫu">
            <div class="operations-metric operations-metric-priority"><dt>Chờ xử lý</dt><dd>8</dd></div>
            <div class="operations-metric"><dt>Đơn hàng</dt><dd>36</dd></div>
            <div class="operations-metric"><dt>Sản phẩm</dt><dd>124</dd></div>
            <div class="operations-metric"><dt>Bản nháp</dt><dd>5</dd></div>
        </dl>

        <x-filament::section heading="Đơn hàng gần đây">
            <div class="operations-table-wrap">
                <table class="operations-table">
                    <thead>
                        <tr><th scope="col">Mã đơn</th><th scope="col">Trạng thái</th><th scope="col">Giá trị</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>DH-1042</td>
                            <td><x-filament::badge>Chờ xử lý</x-filament::badge></td>
                            <td>820.000 ₫</td>
                        </tr>
                        <tr>
                            <td>DH-1041</td>
                            <td><x-filament::badge color="success">Đã xác nhận</x-filament::badge></td>
                            <td>1.250.000 ₫</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <x-slot name="footer">
                <x-filament::button type="button" inert>Xem đơn hàng</x-filament::button>
            </x-slot>
        </x-filament::section>
    </div>
</x-filament-panels::page>
