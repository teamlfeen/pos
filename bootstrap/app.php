<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // نطاقات المنصة (store.lfeen.com/{slug} وتحويل النطاق القديم) قبل التوجيه، ثم نطاق المتجر الخاص يُحدَّد قبل أي ربط للنماذج، والجلسة تُفحص بعد بدئها
        $middleware->prepend(\App\Http\Middleware\PlatformHosts::class);
        $middleware->append(\App\Http\Middleware\SandboxMarker::class);
        $middleware->append(\App\Http\Middleware\CleanEmailInput::class);
        $middleware->append(\App\Http\Middleware\LegacyBrowserScripts::class);
        $middleware->web(prepend: [\App\Http\Middleware\ResolveStoreDomain::class]);
        $middleware->web(append: [\App\Http\Middleware\RenewRememberCookie::class, \App\Http\Middleware\EnsureUserActive::class, \App\Http\Middleware\EnsureDomainUser::class, \App\Http\Middleware\EnsurePreviewActive::class, \App\Http\Middleware\SetLocale::class, \App\Http\Middleware\EnsureSubscriptionActive::class, \App\Http\Middleware\EnsureAddonEnabled::class, \App\Http\Middleware\EnsureStockSites::class, \App\Http\Middleware\EnsureRoutePermission::class]);
        // اللغة قبل ربط النماذج، فصفحة 404 لنموذج غير موجود تظهر بلغة المستخدم
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: \App\Http\Middleware\SetLocale::class);
        $middleware->api(prepend: [\App\Http\Middleware\ApiLocale::class]);
        $middleware->encryptCookies(except: ['locale']);
        // خلف Caddy داخل شبكة Docker الخاصة (deploy/): الثقة بترويسات X-Forwarded-*
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: ['nafath/callback', 'nafath/lfeen/webhook', 'payments/hyperpay/webhook', 'payments/hyperpay/webhook/*', 'payments/lfeen/webhook', 'payments/tabby/notify', 'payments/tamara/notify', 'payments/tabby/notify/*', 'payments/tamara/notify/*', 'payments/simulator/*/payment', 'screen/*/pay/*', 'mcp', 'msp', 'oauth/register', 'oauth/token', 'oauth/revoke', 'oauth/apps/token', 'oauth/apps/revoke']);
        $middleware->alias(['subscribed' => \App\Http\Middleware\EnsureSubscriptionActive::class, 'admin.access' => \App\Http\Middleware\EnsureAdminAccess::class,
            'public.api' => \App\Http\Middleware\PublicApiGate::class, 'public.scope' => \App\Http\Middleware\PublicApiScope::class, 'public.idempotent' => \App\Http\Middleware\PublicApiIdempotency::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.dashboard') : route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // الواجهة البرمجية العامة (TAS-3371): كل خطأ بالشكل الموحد {"error": {...}} — قبل معالجات API v1
        $exceptions->render(fn (\Throwable $e, Request $request) => $request->is('api/public', 'api/public/*') ? \App\PublicApi\Errors::render($e, $request) : null);
        // رابط غير موجود يُعرض قبل الجلسة: لغة صفحة الخطأ من كوكي اللغة.
        // وفي API v1: رسالة مفهومة بلغة الطلب بدل نص Laravel الإنجليزي أو اسم النموذج الداخلي
        // حد الطلبات في الواجهة (BUG-3999): رسالة بلغة المستخدم ووقت الانتظار، بدل «Too Many Attempts.» الإنجليزية
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || ! $request->expectsJson()) {
                return null; // الصفحات العادية تعرض صفحة 429 العربية (errors/429)، وAPI v1 له معالجه
            }
            $wait = (int) ($e->getHeaders()['Retry-After'] ?? 60);
            $message = __('محاولات كثيرة في وقت قصير. أعد المحاولة بعد :s ثانية.', ['s' => max(1, $wait)]);

            return response()->json(['message' => $message], 429, $e->getHeaders());
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                if (! $request->hasSession()) {
                    $locale = $request->cookies->get('locale');
                    app()->setLocale(in_array($locale, \App\Support\Locales::BASE, true) ? $locale : 'ar');
                }

                return null;
            }
            $status = $e->getStatusCode();
            $generic = ['', 'Not Found', 'Forbidden', 'This action is unauthorized.', 'Too Many Attempts.', 'Unauthenticated.'];
            $message = $e->getMessage();
            if (in_array($message, $generic, true) || str_starts_with($message, 'No query results') || str_starts_with($message, 'The route ')) {
                $message = match ($status) {
                    403 => __('ليست لديك صلاحية لهذا الإجراء.'),
                    404 => __('العنصر غير موجود.'),
                    429 => __('طلبات كثيرة. انتظر دقيقة ثم أعد المحاولة.'),
                    default => null,
                };
            }

            return $message === null ? null : response()->json(['message' => __($message)], $status, $e->getHeaders());
        });
        $exceptions->render(fn (\Illuminate\Auth\AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => __('سجّل الدخول للمتابعة.')], 401)
            : null);    })->create();
