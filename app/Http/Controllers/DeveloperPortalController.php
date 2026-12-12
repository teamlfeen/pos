<?php

namespace App\Http\Controllers;

use App\PublicApi\OpenApi;
use App\PublicApi\Scopes;
use App\PublicApi\Webhooks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * بوابة المطورين العامة (TAS-3371، المرحلة 6): الدليل من docs/PUBLIC_API.md بفهرسه، والمرجع من المسارات نفسها (OpenApi)،
 * ووحدة «جرّب الطلب» من المتصفح، وأمثلة الربط، وملف OpenAPI 3.1 للأدوات (Postman، وInsomnia، ومولّدات العملاء).
 */
class DeveloperPortalController extends Controller
{
    public function index(Request $request): View
    {
        $en = $request->input('lang') === 'en';
        app()->setLocale($en ? 'en' : 'ar');
        // الدليل الإنجليزي ملف مستقل بالعناوين نفسها؛ وإن غاب يُعرض العربي
        $path = base_path($en && is_file(base_path('docs/PUBLIC_API.en.md')) ? 'docs/PUBLIC_API.en.md' : 'docs/PUBLIC_API.md');
        [$html, $toc] = Cache::remember('dev-portal:'.md5_file($path), now()->addDay(), function () use ($path) {
            $html = Str::markdown((string) file_get_contents($path), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
            $toc = [];
            $n = 0;
            // معرّف لكل عنوان h2 وh3، والفهرس منها
            $html = preg_replace_callback('#<h([23])>(.*?)</h\1>#u', function ($m) use (&$toc, &$n) {
                $id = 'd'.(++$n);
                $toc[] = ['level' => (int) $m[1], 'id' => $id, 'text' => html_entity_decode(strip_tags($m[2]))];

                return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
            }, $html);

            return [$html, $toc];
        });

        return view('developers.portal', ['html' => $html, 'toc' => $toc, 'guideEn' => str_ends_with($path, '.en.md'), 'ops' => collect(OpenApi::operations())->groupBy('tag'),
            'tags' => OpenApi::TAGS, 'scopes' => Scopes::ALL, 'events' => Webhooks::EVENTS, 'base' => url('/api/public/v1')]);
    }

    public function openapi(): JsonResponse
    {
        app()->setLocale('ar');

        return response()->json(OpenApi::spec(), 200, ['Access-Control-Allow-Origin' => '*'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
