<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Models\EstablishmentDomain;
use App\Models\OnlineStore;
use App\Services\BranchMenu;
use App\Support\Addons;
use App\Support\DomainOwnership;
use App\Support\StoreDomain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * الطلب بنطاق متجر (pos.mystore.com): يحدد المنشأة وغرض النطاق، ويرد 404 لنطاق غير مفعّل ولصفحات المنصة (/admin والأسعار).
 * النطاق الأساسي: تسجيل متجر جديد يُحوَّل إلى الدخول، والشروط والخصوصية متاحة لأن صفحة الدخول تربطها (TAS-2727).
 * نطاق المتجر الإلكتروني أو المنيو (TAS-2730): صفحاته فقط والصفحات القانونية، وجذره يفتح المتجر أو قائمة الفرع،
 * ويُغلق إن أُوقفت إضافته. ومن هنا لا يُحمَّل أي سجل من منشأة أخرى (مستمع eloquent.retrieved في AppServiceProvider).
 */
class ResolveStoreDomain
{
    /** مسارات تعمل على كل نطاق: الصفحات القانونية، واللغة، وشعار المنشأة، وتوثيق Apple Pay */
    private const SHARED = ['terms', 'privacy', 'cookies', 'en/terms', 'en/privacy', 'en/cookies', 'locale', 'brand/*', 'media/products/*', 'up', '.well-known/apple-developer-merchantid-domain-association'];

    /** مسارات نطاق كل غرض (مسارات PURPOSE_ROUTES في StoreDomain) */
    private const PATHS = ['store' => ['s/*', 'o/*', 'pay/*', 'lp/*'], 'menu' => ['m/*', 't/*']];

    public function handle(Request $request, Closure $next): Response
    {
        StoreDomain::setCurrent(null);
        $host = $request->getHost();
        if (StoreDomain::isMainHost($host)) {
            // المتجر والمنيو على نطاق المنصة يُحوَّلان إلى نطاقهما الخاص إن اختار التاجر التحويل (TAS-2769)
            if ($request->is('s/*', 'm/*') && ($to = StoreDomain::redirectFor($request))) {
                return redirect()->away($to, 301);
            }

            return $next($request);
        }
        $domain = StoreDomain::domainFor($host);
        $est = $domain?->establishment;
        abort_unless($est && ! $request->is('admin', 'admin/*', 'pricing'), 404);

        if ($domain->purpose !== 'main') {
            $addon = EstablishmentDomain::PURPOSES[$domain->purpose][2] ?? null;
            abort_unless(isset(self::PATHS[$domain->purpose]) && (! $addon || Addons::on($est, $addon)), 404);
            StoreDomain::setCurrent($est, $domain->purpose);
            if ($request->is('/')) {
                $landing = $this->landing($domain);
                abort_unless($landing, 404);

                // وسوم إثبات الملكية تُقرأ من الصفحة الرئيسية نفسها، فتُعرض معها ثم يُنقل الزائر (TAS-3281)
                return DomainOwnership::metaTags($est)->isNotEmpty()
                    ? response()->view('store.domain-root', ['est' => $est, 'to' => url($landing)])
                    : redirect($landing);
            }
            // ملف إثبات الملكية في جذر النطاق (TAS-3281)
            $verifyFile = preg_match('~^'.DomainOwnership::FILE_PATTERN.'$~', $request->path());
            abort_unless($verifyFile || $request->is(...self::PATHS[$domain->purpose], ...self::SHARED), 404);

            return $next($request);
        }

        // نطاق المنشأة للدخول فقط: لا تسجيل متجر ولا صفحات تسويق المنصة (طلب حسن 01/12)
        if ($request->is('signup', 'signup/*', 'en/signup', 'en/signup/*', 'welcome', 'en')) {
            abort_unless($request->isMethod('GET') || $request->isMethod('HEAD'), 404);

            return redirect($request->is('en', 'en/*') ? '/en/login' : '/login');
        }
        StoreDomain::setCurrent($est);

        return $next($request);
    }

    /** الصفحة الرئيسية لنطاق المتجر (أول متجر مفعّل) أو المنيو (قائمة أول فرع مطعم مفعّل) */
    private function landing(EstablishmentDomain $domain): ?string
    {
        if ($domain->purpose === 'store') {
            $slug = OnlineStore::query()->where('establishment_id', $domain->establishment_id)->where('is_active', true)->orderBy('id')->value('slug');

            return $slug ? route('store.show', $slug, false) : null;
        }
        // القائمة لفروع المطاعم، ولفروع التجزئة بإضافة المنيو الإلكتروني (BranchMenu::enabled)
        $token = Branch::with('establishment', 'activity')->where('establishment_id', $domain->establishment_id)->where('is_active', true)->whereNotNull('menu_token')
            ->orderBy('id')->get()->first(fn ($b) => BranchMenu::enabled($b))?->menuKey();

        return $token ? route('branch.menu', $token, false) : null;
    }
}
