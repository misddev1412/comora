<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\QuoteRequest;
use App\Storefront\QuoteCart;
use App\Storefront\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    public function show(Request $request)
    {
        $cart = $request->session()->get('quote.cart', []);
        $lines = QuoteCart::lines($cart);
        $cartChanged = $lines->count() !== count($cart);
        if ($cartChanged) {
            $cart = array_intersect_key($cart, $lines->all());
            $request->session()->put('quote.cart', $cart);
        }

        $reference = $request->session()->get('quote.reference') ?? (string) Str::ulid();
        $request->session()->put('quote.reference', $reference);

        if ($request->expectsJson()) {
            return response()->json([
                'reference' => $reference,
                'count' => array_sum($cart),
                'total' => $lines->sum(fn (array $line) => ($line['price'] ?? 0) * $line['quantity']),
                'items' => $lines->map(fn (array $line) => [
                    'name' => $line['product']->name,
                    'variant' => $line['variant']?->name,
                    'sku' => $line['sku'],
                    'url' => route('products.show', ['slug' => $line['product']->slug, 'variant' => $line['variant']?->id]),
                    'update' => route('quote.update', ['product' => $line['product']->id, 'variant' => $line['variant']?->id]),
                    'price' => $line['price'],
                    'quantity' => $line['quantity'],
                    'stock_label' => $line['stock_label'],
                ])->values(),
            ]);
        }

        return app(Storefront::class)->view('quote', [
            'title' => 'Giỏ báo giá | MGA Forklift',
            'description' => 'Gửi mã phụ tùng, model xe và thông tin liên hệ để MGA hỗ trợ.',
            'noindex' => true,
            'lines' => $lines,
            'cartChanged' => $cartChanged,
            'reference' => $reference,
            'topics' => QuoteRequest::TOPICS,
        ]);
    }

    public function add(Request $request, string $slug)
    {
        $product = Product::published()->where('slug', $slug)->firstOrFail();
        $variantId = $request->validate([
            'variant_id' => [$product->variants_enabled ? 'required' : 'prohibited', 'nullable', 'integer', 'min:1'],
        ], [
            'variant_id.required' => 'Hãy chọn một biến thể.',
            'variant_id.prohibited' => 'Sản phẩm này hiện bán theo tùy chọn mặc định.',
        ])['variant_id'] ?? null;

        if ($variantId !== null && ! $product->variants()->whereKey($variantId)->exists()) {
            throw ValidationException::withMessages(['variant_id' => 'Biến thể đã chọn không còn khả dụng.']);
        }

        $key = QuoteCart::key($product->id, $variantId === null ? null : (int) $variantId);
        $cart = $request->session()->get('quote.cart', []);

        if (! isset($cart[$key]) && count($cart) >= 30) {
            throw ValidationException::withMessages(['cart' => 'Giỏ báo giá có tối đa 30 mặt hàng.']);
        }

        $cart[$key] = min(($cart[$key] ?? 0) + 1, 99);
        $request->session()->put('quote.cart', $cart);

        return $request->expectsJson() ? response()->noContent() : to_route('quote.show');
    }

    public function update(Request $request, int $product, ?int $variant = null)
    {
        $quantity = $request->boolean('remove')
            ? 0
            : (int) $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']])['quantity'];
        $cart = $request->session()->get('quote.cart', []);
        $key = QuoteCart::key($product, $variant);
        abort_unless(isset($cart[$key]), 404);

        if ($quantity === 0) {
            unset($cart[$key]);
        } else {
            $cart[$key] = $quantity;
        }

        $request->session()->put('quote.cart', $cart);

        return $request->expectsJson() ? response()->noContent() : to_route('quote.show');
    }

    public function submit(Request $request)
    {
        $data = $request->validate([
            'reference' => ['required', 'ulid'],
            'inquiry_only' => ['sometimes', 'boolean'],
            'customer_name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[\d .()-]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'topic' => ['required', Rule::in(array_keys(QuoteRequest::TOPICS))],
            'message' => ['nullable', 'string', 'max:3000'],
        ]);

        $inquiryOnly = (bool) ($data['inquiry_only'] ?? false);
        unset($data['inquiry_only']);

        $session = $request->session();
        $scope = $inquiryOnly ? 'contact' : 'quote';
        $referenceKey = $scope.'.reference';
        $lastReferenceKey = $scope.'.last_submitted_reference';
        if ($data['reference'] === $session->get($lastReferenceKey)) {
            return $this->submitted($request, $data['reference'], $inquiryOnly);
        }

        if ($data['reference'] !== $session->get($referenceKey)) {
            throw ValidationException::withMessages(['cart' => 'Phiên gửi đã hết hạn. Vui lòng kiểm tra và gửi lại.']);
        }

        $phoneDigits = preg_replace('/\D/', '', $data['phone']);
        if (strlen($phoneDigits) < 9 || strlen($phoneDigits) > 15) {
            throw ValidationException::withMessages(['phone' => 'Số điện thoại cần từ 9 đến 15 chữ số.']);
        }

        $cart = $inquiryOnly ? [] : $session->get('quote.cart', []);
        DB::transaction(function () use ($data, $cart) {
            $lines = QuoteCart::lines($cart, lock: true);
            if ($lines->count() !== count($cart)) {
                throw ValidationException::withMessages(['cart' => 'Một số mặt hàng đã ngừng hiển thị. Vui lòng cập nhật lại giỏ.']);
            }
            if ($lines->isEmpty() && blank($data['message'] ?? null)) {
                throw ValidationException::withMessages(['message' => 'Nhập nhu cầu tư vấn hoặc thêm phụ tùng vào giỏ.']);
            }

            $quote = QuoteRequest::firstOrCreate(['reference' => $data['reference']], $data);
            if ($quote->wasRecentlyCreated) {
                $quote->items()->createMany($lines->map(fn (array $line) => [
                    'product_id' => $line['product']->id,
                    'product_variant_id' => $line['variant']?->id,
                    'product_name' => $line['product']->name,
                    'variant_name' => $line['variant']?->name,
                    'sku' => $line['sku'],
                    'quantity' => $line['quantity'],
                    'price_vnd' => $line['price'],
                ])->values()->all());
            }
        }, attempts: 3);

        $session->put($lastReferenceKey, $data['reference']);
        if ($inquiryOnly) {
            $session->put($referenceKey, (string) Str::ulid());
        } else {
            $session->forget([$referenceKey, 'quote.cart']);
        }

        return $this->submitted($request, $data['reference'], $inquiryOnly);
    }

    private function submitted(Request $request, string $reference, bool $inquiryOnly)
    {
        if (! $request->expectsJson()) {
            return to_route('quote.show')->with('quote.submitted', $reference);
        }

        $result = ['reference' => $reference];
        if ($inquiryOnly) {
            $result['next_reference'] = $request->session()->get('contact.reference');
        }

        return response()->json($result);
    }
}
