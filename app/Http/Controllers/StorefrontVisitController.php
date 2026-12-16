<?php

namespace App\Http\Controllers;

use App\Storefront\VisitStatistics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StorefrontVisitController extends Controller
{
    public function show(VisitStatistics $statistics): JsonResponse
    {
        return response()->json($statistics->counts())->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, VisitStatistics $statistics): JsonResponse|Response
    {
        $agent = $request->userAgent() ?? '';
        if (! str_starts_with($agent, 'Mozilla/')
            || preg_match('/bot|crawl|spider|slurp|headless|preview|lighthouse|prerender|facebookexternalhit/i', $agent)) {
            return response()->noContent();
        }

        $data = $request->validate(['visitor' => ['required', 'uuid:4']]);
        $statistics->record($data['visitor']);

        return $this->show($statistics);
    }
}
