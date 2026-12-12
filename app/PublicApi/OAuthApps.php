<?php

namespace App\PublicApi;

use App\Models\ApiApp;
use App\Models\ApiAppToken;
use App\Models\ApiKey;
use App\Models\ApiWebhook;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * OAuth 2.0 للتطبيقات الخارجية (TAS-3371، المرحلة 5)، بتدفق authorization_code (مع PKCE اختياريًا) ورموز تجديد تُدوَّر:
 * ‎GET /oauth/apps/authorize ← موافقة المالك على النطاقات ← ?code ← ‎POST /oauth/apps/token بسر التطبيق ← رمز وصول lf_oat_ ساعة.
 * الربط مفتاح للمنشأة (ApiKey بـ api_app_id)، فالنطاق والحد وسجل الطلبات واحد للمفتاح والتطبيق، وإلغاؤه يوقف كل رموزه.
 */
class OAuthApps
{
    /** التطبيقات لكل منشأة مطوّرة، وروابط الرجوع لكل تطبيق */
    public const MAX_APPS = 10;

    public const MAX_REDIRECTS = 5;

    /** حد الطلبات لربط التطبيق في الدقيقة */
    public const RATE_LIMIT = 300;

    public const CODE_TTL_MINUTES = 10;

    // ───────────── تسجيل التطبيق (المطوّر) ─────────────

    public function appData(array $in): array
    {
        $d = Validator::make($in, [
            'name' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:300'], 'website' => ['nullable', 'url', 'max:255'],
            'redirect_uris' => ['required', 'string', 'max:2000'],
            'scopes' => ['nullable', 'array'], 'scopes.*' => [Rule::in(array_keys(Scopes::ALL))],
        ])->validate();
        if (empty($d['scopes'])) {
            throw ValidationException::withMessages(['scopes' => __('اختر نطاقًا واحدًا على الأقل.')]);
        }
        $uris = collect(preg_split('/\s+/', trim($d['redirect_uris'])))->filter()->unique()->values();
        if ($uris->isEmpty() || $uris->count() > self::MAX_REDIRECTS) {
            throw ValidationException::withMessages(['redirect_uris' => __('أضف من رابط إلى :n روابط رجوع، رابطًا في كل سطر.', ['n' => self::MAX_REDIRECTS])]);
        }
        foreach ($uris as $uri) {
            if (! self::validRedirect($uri)) {
                throw ValidationException::withMessages(['redirect_uris' => __('رابط الرجوع غير مقبول: :uri. يُقبل رابط https كامل بلا جزء #، أو http://localhost للتجربة.', ['uri' => Str::limit($uri, 80)])]);
            }
        }

        return ['name' => $d['name'], 'description' => $d['description'] ?? null, 'website' => $d['website'] ?? null,
            'redirect_uris' => $uris->all(), 'scopes' => Scopes::clean($d['scopes'])];
    }

    /** يرجع [التطبيق، السر] — السر لا يُحفظ إلا ببصمته */
    public function register(User $user, array $in): array
    {
        if (ApiApp::query()->where('establishment_id', $user->establishment_id)->count() >= self::MAX_APPS) {
            throw ValidationException::withMessages(['name' => __('وصلت إلى حد التطبيقات (:n).', ['n' => self::MAX_APPS])]);
        }
        $app = new ApiApp($this->appData($in) + ['establishment_id' => $user->establishment_id, 'client_id' => ApiApp::newClientId(), 'created_by' => $user->id]);

        return [$app, $app->issueSecret()];
    }

    /** تعديل التطبيق: تضييق نطاقاته يضيّق كل ربط قائم معه */
    public function update(ApiApp $app, array $in): ApiApp
    {
        DB::transaction(function () use ($app, $in) {
            $app->update($this->appData($in));
            foreach ($app->connections()->whereNull('revoked_at')->get() as $key) {
                $key->update(['name' => $app->name, 'scopes' => array_values(array_intersect($key->scopes ?? [], $app->scopes))]);
            }
        });

        return $app;
    }

    /** حذف التطبيق يلغي كل ربط له في كل المنشآت */
    public function delete(ApiApp $app): void
    {
        DB::transaction(function () use ($app) {
            foreach ($app->connections()->whereNull('revoked_at')->get() as $key) {
                $this->disconnect($key);
            }
            $app->delete();
        });
    }

    // ───────────── الموافقة (التاجر) ─────────────

    /**
     * يتحقق من طلب الموافقة: التطبيق ورابط الرجوع (مطابقة تامة)، وresponse_type=code، وPKCE ‏S256 إن أُرسل، والنطاقات ضمن نطاقات التطبيق.
     * الخطأ قبل التحقق من رابط الرجوع لا يُحوَّل إليه (يُعرض للمستخدم)، فيرجع [التطبيق أو null، النطاقات، رسالة الخطأ].
     */
    public function check(Request $request): array
    {
        $app = ApiApp::query()->where('client_id', (string) $request->input('client_id'))->first();
        if (! $app || ! $app->allowsRedirect($request->input('redirect_uri'))) {
            return [null, [], __('طلب الربط غير صالح: التطبيق أو رابط الرجوع غير مسجّل. تواصل مع مطوّر التطبيق.')];
        }
        if ($request->input('response_type', 'code') !== 'code') {
            return [$app, [], 'unsupported_response_type'];
        }
        if ($request->filled('code_challenge') && $request->input('code_challenge_method', 'S256') !== 'S256') {
            return [$app, [], 'invalid_request'];
        }
        $asked = array_filter(preg_split('/[\s,]+/', (string) $request->input('scope')));
        $scopes = $asked ? Scopes::clean($asked) : $app->scopes;
        if (array_diff($scopes, $app->scopes) || ($asked && array_diff($asked, array_keys(Scopes::ALL)))) {
            return [$app, [], 'invalid_scope'];
        }

        return [$app, $scopes, null];
    }

    /** موافقة المالك: ربط واحد لكل تطبيق ومنشأة (الموافقة الجديدة تحدّث نطاقاته)، ورمز تفويض لمرة واحدة 10 دقائق */
    public function approve(ApiApp $app, User $user, array $scopes, string $redirectUri, ?string $challenge): string
    {
        $key = ApiKey::query()->where(['establishment_id' => $user->establishment_id, 'api_app_id' => $app->id])->whereNull('revoked_at')->first();
        if ($key) {
            $key->update(['name' => $app->name, 'scopes' => $scopes]);
        } else {
            $key = new ApiKey(['establishment_id' => $user->establishment_id, 'api_app_id' => $app->id, 'name' => $app->name, 'mode' => 'live',
                'scopes' => $scopes, 'rate_limit' => self::RATE_LIMIT, 'created_by' => $user->id]);
            $key->issue(); // قيمة عشوائية لا تُعطى لأحد: التطبيق يصل برموز OAuth فقط
        }
        $code = Str::random(48);
        Cache::put('api_app_code:'.hash('sha256', $code), ['key' => $key->id, 'app' => $app->id, 'redirect_uri' => $redirectUri, 'challenge' => $challenge],
            now()->addMinutes(self::CODE_TTL_MINUTES));

        return $code;
    }

    // ───────────── الرموز (خادم التطبيق) ─────────────

    /** التطبيق من client_id وclient_secret في البدن أو بـ HTTP Basic */
    public function client(Request $request): ?ApiApp
    {
        $id = $request->input('client_id', $request->getUser());
        $secret = $request->input('client_secret', $request->getPassword());
        $app = is_string($id) ? ApiApp::query()->where('client_id', $id)->first() : null;

        return $app?->checkSecret($secret) ? $app : null;
    }

    /** @return array{0: ?array, 1: ?string} [الرد، أو رمز الخطأ] */
    public function exchange(ApiApp $app, Request $request): array
    {
        $grant = $request->input('grant_type');
        if ($grant === 'authorization_code') {
            $data = Cache::pull('api_app_code:'.hash('sha256', (string) $request->input('code'))); // استعمال واحد
            if (! $data || $data['app'] !== $app->id || $data['redirect_uri'] !== $request->input('redirect_uri')) {
                return [null, 'invalid_grant'];
            }
            if ($data['challenge'] && ! hash_equals($data['challenge'], rtrim(strtr(base64_encode(hash('sha256', (string) $request->input('code_verifier'), true)), '+/', '-_'), '='))) {
                return [null, 'invalid_grant'];
            }
            $key = ApiKey::query()->whereKey($data['key'])->whereNull('revoked_at')->first();

            return $key ? [$this->tokens($key), null] : [null, 'invalid_grant'];
        }
        if ($grant === 'refresh_token') {
            $old = ApiAppToken::findValid($request->input('refresh_token'), 'refresh');
            if (! $old || $old->key->api_app_id !== $app->id) {
                return [null, 'invalid_grant'];
            }
            $old->forceFill(['revoked_at' => now()])->save(); // تدوير رمز التجديد

            return [$this->tokens($old->key), null];
        }

        return [null, 'unsupported_grant_type'];
    }

    public function revokeToken(ApiApp $app, ?string $token): void
    {
        if (! is_string($token) || $token === '') {
            return;
        }
        ApiAppToken::query()->where('token_hash', hash('sha256', $token))
            ->whereIn('api_key_id', ApiKey::query()->where('api_app_id', $app->id)->select('id'))->update(['revoked_at' => now()]);
    }

    private function tokens(ApiKey $key): array
    {
        $key->loadMissing('establishment');

        return ['access_token' => ApiAppToken::issue($key, 'access'), 'token_type' => 'Bearer', 'expires_in' => ApiAppToken::ACCESS_TTL,
            'refresh_token' => ApiAppToken::issue($key, 'refresh'), 'scope' => implode(' ', $key->scopes ?? []),
            'account' => ['id' => $key->establishment->public_id, 'name' => $key->establishment->displayName()]];
    }

    // ───────────── الإلغاء (التاجر) ─────────────

    /** إلغاء الربط: يتوقف المفتاح وكل رموزه، وتُحذف نقاط Webhooks التي أنشأها التطبيق */
    public function disconnect(ApiKey $key): void
    {
        DB::transaction(function () use ($key) {
            $key->forceFill(['revoked_at' => now()])->save();
            ApiAppToken::query()->where('api_key_id', $key->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            ApiWebhook::query()->where('api_key_id', $key->id)->delete();
        });
        Webhooks::forget();
    }

    public static function validRedirect(string $uri): bool
    {
        $p = parse_url($uri);
        if (! $p || isset($p['fragment']) || empty($p['host']) || ! in_array($p['scheme'] ?? '', ['https', 'http'], true)) {
            return false;
        }
        // الرجوع يحدث في متصفح المستخدم لا من الخادم: أي https، وhttp للجهاز المحلي فقط (تجربة المطوّر)
        return $p['scheme'] === 'https' || in_array($p['host'], ['localhost', '127.0.0.1', '[::1]'], true);
    }
}
