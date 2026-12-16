<?php

namespace App\Storefront;

use Illuminate\Support\Facades\DB;

class VisitStatistics
{
    public function record(string $visitor): void
    {
        $now = now('Asia/Ho_Chi_Minh');
        $day = $now->toDateString();
        $visitor = strtolower($visitor);

        DB::transaction(function () use ($day, $visitor, $now): void {
            DB::table('storefront_visits')->insertOrIgnore([
                'day' => $day,
                'visitor_hash' => hash('sha256', $day.':'.$visitor),
            ]);

            DB::table('storefront_active_visitors')->where('last_seen_at', '<', $now->copy()->subMinutes(5)->utc())->delete();
            DB::table('storefront_active_visitors')->upsert([
                'visitor_hash' => hash('sha256', $visitor),
                'last_seen_at' => $now->copy()->utc(),
            ], ['visitor_hash'], ['last_seen_at' => DB::raw('greatest(storefront_active_visitors.last_seen_at, excluded.last_seen_at)')]);
        }, 3);
    }

    /** @return array{total: int, weekly: int, online: int} */
    public function counts(): array
    {
        $now = now('Asia/Ho_Chi_Minh');
        $counts = DB::table('storefront_visits')->selectRaw(
            'count(*) as total, count(*) filter (where day between ? and ?) as weekly',
            [$now->copy()->subDays(6)->toDateString(), $now->toDateString()],
        )->first();

        return [
            'total' => (int) $counts->total,
            'weekly' => (int) $counts->weekly,
            'online' => DB::table('storefront_active_visitors')->where('last_seen_at', '>=', $now->subMinutes(5)->utc())->count(),
        ];
    }
}
