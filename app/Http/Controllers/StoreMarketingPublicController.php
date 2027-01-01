<?php

namespace App\Http\Controllers;

use App\Marketing\CatalogFeed;
use App\Models\OnlineStore;
use App\Support\StoreDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** المسارات العامة لأدوات التسويق (TAS-4162): كتالوج المنتجات، والروابط المختصرة، وrobots.txt */
class StoreMarketingPublicController extends Controller
{
    public function feed(string $slug, string $platform): Response
    {
        abort_unless(isset(CatalogFeed::PLATFORMS[$platform]), 404);
        $store = OnlineStore::with('establishment', 'branch')->where(['slug' => $slug, 'payment_only' => false])->firstOrFail();

        return response(CatalogFeed::xml($store, $platform), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900', 'X-Robots-Tag' => 'noindex']);
    }

    /** الرابط المختصر: يُعد النقرة ويحوّل إلى صفحة المتجر بوسوم UTM */
    public function go(string $slug, string $code): RedirectResponse
    {
        $store = OnlineStore::where('slug', $slug)->firstOrFail();
        $link = $store->shortLinks()->where('code', strtolower($code))->firstOrFail();
        $link->increment('clicks');

        return redirect()->away($link->destination($store), 302);
    }

    /** robots.txt: قواعد المتجر على نطاقه الخاص، وعلى نطاقات المنصة القواعد العامة */
    public function robots(Request $request): Response
    {
        $est = StoreDomain::currentPurpose() === 'store' ? StoreDomain::current() : null;
        $store = $est ? OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->where('payment_only', false)->orderBy('id')->first() : null;
        $text = $store ? CatalogFeed::robots($store) : "User-agent: *\nDisallow:\n";

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
