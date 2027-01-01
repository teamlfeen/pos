<?php

namespace App\Http\Controllers;

use App\Mcp\Access;
use App\Mcp\Scopes;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpToken;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * خادم OAuth 2.1 لربط المساعدات الذكية عبر MCP (TAS-2839): بيانات الخادم (RFC 8414 و9728)، وتسجيل العميل التلقائي (RFC 7591)،
 * وموافقة التاجر على الصلاحيات، ورموز بـ PKCE (S256) فقط، وتجديد يدوّر الرمز، وإلغاء.
 */
class McpOAuthController extends Controller
{
    /** بيانات المورد المحمي: أين يُطلب الإذن لـ /mcp */
    public function resource(?string $path = null): JsonResponse
    {
        return $this->json(['resource' => url($path === 'msp' ? '/msp' : '/mcp'), 'authorization_servers' => [url('/')], 'scopes_supported' => array_keys(Scopes::ALL),
            'bearer_methods_supported' => ['header'], 'resource_name' => \App\Support\Brand::name()]);
    }

    public function metadata(): JsonResponse
    {
        return $this->json([
            'issuer' => url('/'), 'authorization_endpoint' => route('mcp.oauth.authorize'), 'token_endpoint' => route('mcp.oauth.token'),
            'registration_endpoint' => route('mcp.oauth.register'), 'revocation_endpoint' => route('mcp.oauth.revoke'),
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'], 'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => array_keys(Scopes::ALL),
        ]);
    }

    /** تسجيل عميل عام: روابط الرجوع https (أو localhost للتجربة) */
    public function register(Request $request): JsonResponse
    {
        $uris = array_values(array_filter((array) $request->input('redirect_uris'), 'is_string'));
        if (! $uris || count($uris) > 10 || collect($uris)->contains(fn ($u) => ! self::validRedirect($u))) {
            return $this->json(['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris must be https (or http://localhost)'], 400);
        }
        $client = McpClient::create(['client_id' => 'mcp_'.Str::random(32), 'name' => Str::limit(trim((string) $request->input('client_name')) ?: 'AI assistant', 120, ''), 'redirect_uris' => $uris]);

        return $this->json(['client_id' => $client->client_id, 'client_name' => $client->name, 'redirect_uris' => $uris, 'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'], 'client_id_issued_at' => $client->created_at->timestamp], 201);
    }

    /** شاشة الموافقة: المستخدم المسجل بصلاحية الإعدادات يختار الصلاحيات */
    public function authorize(Request $request): Response|View
    {
        [$client, $error] = $this->checkRequest($request);
        if ($error) {
            return $error;
        }
        abort_unless($request->user()->can('settings'), 403, __('ربط المساعد الذكي لمن له صلاحية الإعدادات فقط.'));

        return view('mcp.authorize', ['client' => $client, 'params' => $request->only(['client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource']),
            'requested' => Scopes::parse($request->input('scope')), 'est' => $request->user()->establishment]);
    }

    public function approve(Request $request): Response
    {
        [$client, $error] = $this->checkRequest($request);
        if ($error) {
            return $error;
        }
        abort_unless($request->user()->can('settings'), 403);
        $back = fn (array $q) => redirect()->away($request->input('redirect_uri').(str_contains($request->input('redirect_uri'), '?') ? '&' : '?').http_build_query($q + array_filter(['state' => $request->input('state')])));
        if ($request->input('decision') !== 'approve') {
            return $back(['error' => 'access_denied']);
        }
        $user = $request->user();
        // ربط واحد لكل عميل ومستخدم: الموافقة الجديدة تحدّث صلاحياته
        $grant = McpGrant::firstOrNew(['establishment_id' => $user->establishment_id, 'user_id' => $user->id, 'mcp_client_id' => $client->id, 'revoked_at' => null]);
        if ($request->has('template')) {
            // TAS-2967: قالب جاهز بالأقسام، والبيانات الحساسة مقفلة دائمًا عند الربط
            $template = $request->input('template');
            if (! isset(Access::TEMPLATES[$template])) {
                return back()->withErrors(['template' => __('اختر قالب صلاحيات.')])->withInput();
            }
            $modes = Access::template($template);
            if ($request->boolean('needs_approval')) {
                $modes = array_map(fn ($m) => $m === 'write' ? 'approve' : $m, $modes);
            }
            $grant->mcp_client_id = $client->id;
            $grant->setAccess($modes, [], $template);
        } else {
            $scopes = Scopes::clean((array) $request->input('scopes'));
            if (! $scopes) {
                return back()->withErrors(['scopes' => __('اختر صلاحية واحدة على الأقل.')])->withInput();
            }
            $grant->forceFill(['scopes' => $scopes, 'needs_approval' => $request->boolean('needs_approval'), 'access' => null, 'unlocks' => null, 'template' => null])->save();
        }
        $code = Str::random(48);
        Cache::put('mcp_code:'.hash('sha256', $code), ['grant' => $grant->id, 'client' => $client->client_id, 'redirect_uri' => $request->input('redirect_uri'),
            'challenge' => $request->input('code_challenge')], now()->addMinutes(10));

        return $back(['code' => $code]);
    }

    public function token(Request $request): JsonResponse
    {
        $fail = fn (string $error, string $desc) => $this->json(['error' => $error, 'error_description' => $desc], 400);
        $grantType = $request->input('grant_type');
        if ($grantType === 'authorization_code') {
            $data = Cache::pull('mcp_code:'.hash('sha256', (string) $request->input('code'))); // استعمال واحد
            if (! $data || $data['client'] !== $request->input('client_id') || $data['redirect_uri'] !== $request->input('redirect_uri')) {
                return $fail('invalid_grant', 'invalid or expired code');
            }
            $verifier = (string) $request->input('code_verifier');
            if (! hash_equals($data['challenge'], rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))) {
                return $fail('invalid_grant', 'PKCE verification failed');
            }
            $grant = McpGrant::whereKey($data['grant'])->whereNull('revoked_at')->first();
            if (! $grant) {
                return $fail('invalid_grant', 'grant revoked');
            }

            return $this->tokens($grant);
        }
        if ($grantType === 'refresh_token') {
            $old = McpToken::findValid($request->input('refresh_token'), 'refresh');
            if (! $old || ($request->filled('client_id') && $old->grant->client?->client_id !== $request->input('client_id'))) {
                return $fail('invalid_grant', 'invalid refresh token');
            }
            $old->forceFill(['revoked_at' => now()])->save(); // تدوير رمز التجديد

            return $this->tokens($old->grant);
        }

        return $fail('unsupported_grant_type', 'use authorization_code or refresh_token');
    }

    public function revoke(Request $request): JsonResponse
    {
        $hash = hash('sha256', (string) $request->input('token'));
        McpToken::where('token_hash', $hash)->update(['revoked_at' => now()]);

        return $this->json([]);
    }

    private function tokens(McpGrant $grant): JsonResponse
    {
        return $this->json(['access_token' => McpToken::issue($grant, 'access'), 'token_type' => 'Bearer', 'expires_in' => McpToken::ACCESS_TTL,
            'refresh_token' => McpToken::issue($grant, 'refresh'), 'scope' => implode(' ', $grant->scopes)])->header('Cache-Control', 'no-store');
    }

    /** العميل ورابط الرجوع المسجل (مطابقة تامة) وPKCE: الخطأ قبل التحقق من الرابط يُعرض صفحة، لا تحويلًا */
    private function checkRequest(Request $request): array
    {
        $client = McpClient::where('client_id', (string) $request->input('client_id'))->first();
        if (! $client || ! in_array($request->input('redirect_uri'), $client->redirect_uris, true)) {
            return [null, response()->view('mcp.error', ['message' => __('طلب الربط غير صالح: العميل أو رابط الرجوع غير مسجل. ابدأ الربط من جديد من المساعد.')], 400)];
        }
        if (($request->input('response_type') ?? 'code') !== 'code' || $request->input('code_challenge_method') !== 'S256' || strlen((string) $request->input('code_challenge')) < 43) {
            return [null, redirect()->away($request->input('redirect_uri').'?'.http_build_query(array_filter(['error' => 'invalid_request', 'error_description' => 'PKCE S256 is required', 'state' => $request->input('state')])))];
        }

        return [$client, null];
    }

    private static function validRedirect(string $uri): bool
    {
        $p = parse_url($uri);

        return isset($p['scheme'], $p['host']) && ! isset($p['fragment'])
            && ($p['scheme'] === 'https' || ($p['scheme'] === 'http' && in_array($p['host'], ['localhost', '127.0.0.1'], true)));
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data ?: (object) [], $status)->header('Access-Control-Allow-Origin', '*');
    }
}
