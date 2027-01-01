<?php

namespace App\Http\Controllers;

use App\PublicApi\OAuthApps;
use App\PublicApi\Scopes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * OAuth للتطبيقات الخارجية (TAS-3371، المرحلة 5): شاشة الموافقة لمن سجّل دخوله وله صلاحية الإعدادات،
 * ونقطتا الرموز والإلغاء لخادم التطبيق (بلا CSRF، بسر التطبيق). مستقلة عن OAuth موصل المساعد الذكي (/oauth/*).
 */
class OAuthAppController extends Controller
{
    public function __construct(private readonly OAuthApps $oauth) {}

    public function authorize(Request $request): BaseResponse|View
    {
        [$app, $scopes, $error] = $this->oauth->check($request);
        if (! $app) {
            return response()->view('mcp.error', ['message' => $error], 400);
        }
        if ($error) {
            return $this->back($request, ['error' => $error]);
        }
        abort_unless($request->user()->can('settings'), 403, __('ربط التطبيقات لمن له صلاحية الإعدادات فقط.'));

        return view('developers.authorize', ['app' => $app, 'scopes' => $scopes, 'labels' => Scopes::ALL,
            'est' => $request->user()->establishment,
            'params' => $request->only(['client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method']) + ['scope' => implode(' ', $scopes)]]);
    }

    public function approve(Request $request): BaseResponse
    {
        [$app, $scopes, $error] = $this->oauth->check($request);
        if (! $app) {
            return response()->view('mcp.error', ['message' => $error], 400);
        }
        abort_unless($request->user()->can('settings'), 403);
        if ($error || $request->input('decision') !== 'approve') {
            return $this->back($request, ['error' => $error ?: 'access_denied']);
        }
        $code = $this->oauth->approve($app, $request->user(), $scopes, $request->input('redirect_uri'), $request->input('code_challenge'));

        return $this->back($request, ['code' => $code]);
    }

    public function token(Request $request): JsonResponse
    {
        $app = $this->oauth->client($request);
        if (! $app) {
            return $this->json(['error' => 'invalid_client', 'error_description' => 'client authentication failed'], 401)->header('WWW-Authenticate', 'Basic');
        }
        [$data, $error] = $this->oauth->exchange($app, $request);

        return $error ? $this->json(['error' => $error, 'error_description' => match ($error) {
            'invalid_grant' => 'invalid, expired or revoked code or refresh token',
            default => 'use authorization_code or refresh_token',
        }], 400) : $this->json($data);
    }

    public function revoke(Request $request): JsonResponse
    {
        $app = $this->oauth->client($request);
        if (! $app) {
            return $this->json(['error' => 'invalid_client'], 401);
        }
        $this->oauth->revokeToken($app, $request->input('token'));

        return $this->json([]);
    }

    /** الرجوع إلى التطبيق برابطه المسجل ومعه state */
    private function back(Request $request, array $query): Response|\Illuminate\Http\RedirectResponse
    {
        $uri = $request->input('redirect_uri');

        return redirect()->away($uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($query + array_filter(['state' => $request->input('state')])));
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
