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
        $middleware->web(prepend: [\App\Http\Middleware\ResolveStoreDomain::class]);
        $middleware->web(append: [\App\Http\Middleware\EnsureDomainUser::class, \App\Http\Middleware\SetLocale::class, \App\Http\Middleware\EnsureSubscriptionActive::class, \App\Http\Middleware\EnsureAddonEnabled::class, \App\Http\Middleware\EnsureRoutePermission::class]);
        // خلف Caddy داخل شبكة Docker الخاصة (deploy/): الثقة بترويسات X-Forwarded-*
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: ['nafath/callback', 'payments/hyperpay/webhook', 'payments/hyperpay/webhook/*', 'payments/lfeen/webhook', 'payments/tabby/notify', 'payments/tamara/notify', 'payments/tabby/notify/*', 'payments/tamara/notify/*', 'payments/simulator/*/payment','mcp', 'msp', 'oauth/register', 'oauth/token', 'oauth/revoke']);
        $middleware->alias(['subscribed' => \App\Http\Middleware\EnsureSubscriptionActive::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.dashboard') : route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
