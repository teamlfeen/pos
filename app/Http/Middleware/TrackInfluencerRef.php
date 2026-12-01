<?php

namespace App\Http\Middleware;

use App\Models\OnlineStore;
use App\Services\Influencers;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** رابط المؤثر في المتجر (‎?ref=، TAS-2848): يعد الزيارة ويحفظ المؤثر في كوكي المتجر لإسناد الطلب */
class TrackInfluencerRef
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->filled('ref') && is_string($slug = $request->route('slug'))) {
            $store = OnlineStore::with('establishment')->where('slug', $slug)->first();
            $store && Influencers::track($request, $store);
        }

        return $next($request);
    }
}
