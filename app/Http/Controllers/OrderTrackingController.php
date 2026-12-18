<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Storefront\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class OrderTrackingController extends Controller
{
    public function show(Storefront $storefront): Response
    {
        return $this->page($storefront);
    }

    public function lookup(Request $request, Storefront $storefront): Response|RedirectResponse
    {
        $validator = Validator::make($request->only(['number', 'phone']), [
            'number' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:50', 'regex:/^\+?[0-9 .()-]+$/'],
        ]);

        if ($validator->fails()) {
            return to_route('orders.track')->withErrors($validator);
        }

        $data = $validator->validated();
        $order = Order::query()->where('number', trim($data['number']))
            ->first(['number', 'phone', 'status', 'payment_status', 'ordered_at', 'shipping_carrier', 'tracking_number']);
        $phone = $this->normalizePhone($data['phone']);
        $savedPhone = $this->normalizePhone($order?->phone ?? '');
        $verified = $order && strlen($phone) >= 9 && hash_equals($savedPhone, $phone);

        return $this->page($storefront, attempted: true, result: $verified ? [
            'number' => $order->number,
            'status' => Order::STATUSES[$order->status] ?? 'Đang cập nhật',
            'payment' => Order::PAYMENT_STATUSES[$order->payment_status] ?? 'Đang cập nhật',
            'orderedAt' => $order->ordered_at->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i'),
            'shippingCarrier' => $order->shipping_carrier,
            'trackingNumber' => $order->tracking_number,
        ] : null);
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $digits = str_starts_with($digits, '0084') ? substr($digits, 2) : $digits;

        return str_starts_with($digits, '84') && strlen($digits) === 11 ? '0'.substr($digits, 2) : $digits;
    }

    private function page(Storefront $storefront, bool $attempted = false, ?array $result = null): Response
    {
        return response($storefront->view('order-tracking', [
            'title' => 'Tra cứu đơn hàng | '.$storefront->option('name', 'MGA Forklift'),
            'description' => 'Kiểm tra trạng thái đơn bằng mã đơn và số điện thoại đã đặt hàng.',
            'noindex' => true,
            'attempted' => $attempted,
            'result' => $result,
        ]))->header('Cache-Control', 'private, no-store');
    }
}
