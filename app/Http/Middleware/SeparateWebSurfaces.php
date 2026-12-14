<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SeparateWebSurfaces
{
    public function handle(Request $request, Closure $next): Response
    {
        $isAdmin = config('app.surface') === 'admin';
        abort_if(! $isAdmin && $request->is('filament/*', 'livewire/*', 'livewire-*'), 404);
        abort_if($isAdmin && $request->is('_storefront-preview-links', '_storefront-preview-links/*'), 404);

        $response = $next($request);
        if ($isAdmin) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
