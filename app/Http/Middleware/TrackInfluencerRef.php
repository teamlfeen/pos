<?php

namespace App\Http\Middleware;

use App\Models\OnlineStore;
use App\Services\Influencers;
use App\Services\Referrals;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** رابط المؤثر في المتجر (‎?ref=، TAS-2848): يعد الزيارة ويحفظ المؤثر في كوكي المتجر لإسناد الطلب، ورابط إحالة العميل (‎?r=) كذلك */
class TrackInfluencerRef
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ($request->filled('ref') || $request->filled('r')) && is_string($slug = $request->route('slug'))) {
            $store = OnlineStore::with('establishment')->where('slug', $slug)->first();
            $store && $request->filled('ref') && Influencers::track($request, $store);
            $store && $request->filled('r') && Referrals::track($request, $store); // رابط إحالة العميل (TAS-2974)
        }

        return $next($request);
    }
}
