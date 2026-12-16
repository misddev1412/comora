<?php

use App\Http\Middleware\SeparateWebSurfaces;
use App\Storefront\Storefront;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) use ($shouldRenderJson): ?Response {
            if (config('app.surface') === 'admin' || $shouldRenderJson($request)) {
                return null;
            }

            $storefront = app(Storefront::class);

            return response()->view('store.not-found', [
                'storefront' => $storefront,
                'storeName' => $storefront->option('name', 'MGA Forklift'),
                'storeLogo' => $storefront->option('logo_url'),
                'title' => 'Không tìm thấy trang | '.$storefront->option('name', 'MGA Forklift'),
                'description' => 'Tìm phụ tùng theo tên, mã hoặc model xe nâng.',
                'noindex' => true,
            ], 404, $exception->getHeaders());
        });
    })->create();
