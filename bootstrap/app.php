<?php

use App\Http\Middleware\SeparateWebSurfaces;
use App\Storefront\Storefront;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_PROTO);
        $middleware->append(SeparateWebSurfaces::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $shouldRenderJson = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();
        $exceptions->shouldRenderJsonWhen($shouldRenderJson);

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($shouldRenderJson): ?Response {
            if (config('app.surface') === 'admin' || $shouldRenderJson($request)) {
                return null;
            }

            $status = $exception->getStatusCode();
            $page = match ($status) {
                404 => [
                    'Không tìm thấy trang',
                    'Trang bạn mở có thể đã chuyển địa chỉ. Bạn có thể tìm phụ tùng theo tên, mã hoặc model xe.',
                    null,
                    null,
                ],
                405 => [
                    'Thao tác không được hỗ trợ',
                    'Đường dẫn này không hỗ trợ thao tác vừa thực hiện. Bạn có thể quay lại danh sách phụ tùng.',
                    route('products.index'),
                    'Xem phụ tùng',
                ],
                419 => [
                    'Phiên gửi đã hết hạn',
                    $request->routeIs('orders.lookup')
                        ? 'Mở lại trang tra cứu để tải biểu mẫu mới.'
                        : 'Mở lại giỏ báo giá để tải biểu mẫu mới, rồi kiểm tra thông tin trước khi gửi lại.',
                    $request->routeIs('orders.lookup') ? route('orders.track') : route('quote.show'),
                    $request->routeIs('orders.lookup') ? 'Mở lại trang tra cứu' : 'Mở lại giỏ báo giá',
                ],
                429 => [
                    'Bạn đã gửi quá nhiều yêu cầu',
                    $request->routeIs('orders.lookup')
                        ? 'Vui lòng đợi một lát trước khi tra cứu lại.'
                        : 'Vui lòng đợi một lát trước khi mở lại giỏ báo giá và gửi yêu cầu.',
                    $request->routeIs('orders.lookup') ? route('orders.track') : route('quote.show'),
                    $request->routeIs('orders.lookup') ? 'Về trang tra cứu' : 'Về giỏ báo giá',
                ],
                default => null,
            };

            if ($page === null) {
                return null;
            }

            [$heading, $description, $actionUrl, $actionLabel] = $page;
            $storefront = app(Storefront::class);
            $storeName = $storefront->option('name', 'MGA Forklift');

            return response()->view('store.error', [
                'storefront' => $storefront,
                'storeName' => $storeName,
                'storeLogo' => $storefront->option('logo_url'),
                'title' => $heading.' | '.$storeName,
                'description' => $description,
                'noindex' => true,
                'status' => $status,
                'heading' => $heading,
                'actionUrl' => $actionUrl,
                'actionLabel' => $actionLabel,
            ], $status, $exception->getHeaders());
        });

        $exceptions->respond(function (Response $response) use ($shouldRenderJson): Response {
            $status = $response->getStatusCode();
            if (! in_array($status, [500, 503], true)
                || config('app.surface') === 'admin'
                || $shouldRenderJson(request())
                || ($status === 500 && config('app.debug'))) {
                return $response;
            }

            [$heading, $description] = $status === 503
                ? ['Cửa hàng tạm thời gián đoạn', 'Cửa hàng đang bảo trì hoặc tạm thời quá tải. Bạn vui lòng quay lại sau ít phút.']
                : ['Đã xảy ra lỗi hệ thống', 'Cửa hàng gặp sự cố khi xử lý yêu cầu. Bạn có thể quay lại trang chủ và thử lại sau.'];

            $response->headers->remove('Content-Length');

            return $response->setContent(view('store.error', [
                'storeName' => 'MGA Forklift',
                'storeLogo' => null,
                'title' => $heading.' | MGA Forklift',
                'description' => $description,
                'image' => asset('themes/forklift/fleet.jpg'),
                'noindex' => true,
                'status' => $status,
                'heading' => $heading,
                'actionUrl' => null,
                'actionLabel' => null,
            ])->render());
        });
    })->create();
