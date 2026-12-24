<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $shop = $request->attributes->get('shop');
        $events = $shop->events();
        $since = now()->subDays(29)->startOfDay();

        $stats = [
            'customers' => $shop->customers()->count(),
            'new_30' => $shop->customers()->where('created_at', '>=', $since)->count(),
            'stamps_today' => (clone $events)->where('type', 'stamp')->where('created_at', '>=', today())->count(),
            'stamps_30' => (clone $events)->where('type', 'stamp')->where('created_at', '>=', $since)->count(),
            'rewards_30' => (clone $events)->where('type', 'reward')->where('created_at', '>=', $since)->count(),
            'active_30' => $shop->customers()->where('last_stamp_at', '>=', $since)->count(),
            'referrals_30' => $shop->customers()->whereNotNull('referred_by')->where('referral_rewarded_at', '>=', $since)->count(),
            'ready' => $shop->customers()->where($shop->balanceColumn(), '>=', $shop->goal())->count(),
        ];

        // tampons par jour sur 14 jours
        $perDay = (clone $events)->where('type', 'stamp')->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['created_at'])->groupBy(fn ($e) => $e->created_at->toDateString())->map->count();
        $chart = collect(range(13, 0))->map(fn ($d) => [
            'date' => now()->subDays($d),
            'count' => $perDay[now()->subDays($d)->toDateString()] ?? 0,
        ]);

        $recent = $shop->events()->with('customer:id,name')->latest('created_at')->limit(8)->get();

        return view('dashboard.home', [
            'stats' => $stats,
            'chart' => $chart,
            'recent' => $recent,
            'fullStats' => $shop->allows('stats'),
        ]);
    }
}
