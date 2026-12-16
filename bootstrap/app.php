<?php

use App\Http\Middleware\SeparateWebSurfaces;
use App\Storefront\Storefront;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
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
                    'Mở lại giỏ báo giá để tải biểu mẫu mới, rồi kiểm tra thông tin trước khi gửi lại.',
                    route('quote.show'),
                    'Mở lại giỏ báo giá',
                ],
                429 => [
                    'Bạn đã gửi quá nhiều yêu cầu',
                    'Vui lòng đợi một lát trước khi mở lại giỏ báo giá và gửi yêu cầu.',
                    route('quote.show'),
                    'Về giỏ báo giá',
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
    })->create();
