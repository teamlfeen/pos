<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CustomerAccount;
use App\Models\OnlineStore;
use App\Models\User;
use App\Security\Cbor;
use App\Security\WebAuthn;
use App\Security\WebAuthnException;
use App\Services\CustomerAccounts;
use App\Support\Brand;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * مفاتيح المرور (TAS-3783): مفاتيح حقيقية (P-256 وRSA) من openssl، وauthenticatorData وclientDataJSON وattestationObject
 * والتواقيع مبنية كما يبنيها المتصفح والجهاز.
 */
class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

    private string $origin;

    private string $rpId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['auth.two_factor.default' => true]); // المالك عليه التحقق بخطوتين: المفتاح الذي تحقق صاحبه يتخطاه
        $u = parse_url(url('/'));
        $this->rpId = strtolower($u['host']);
        $this->origin = strtolower($u['scheme'].'://'.$u['host'].(isset($u['port']) ? ':'.$u['port'] : ''));
        $this->withHeader('User-Agent', self::UA);
    }

    private function owner(): User
    {
        return User::where('email', 'admin@lfeen.test')->firstOrFail();
    }

    // ── CBOR والمفاتيح كما يبنيها الجهاز ─────────────────────────────────

    private static function cHead(int $major, int $n): string
    {
        return match (true) {
            $n < 24 => chr(($major << 5) | $n),
            $n < 256 => chr(($major << 5) | 24).chr($n),
            $n < 65536 => chr(($major << 5) | 25).pack('n', $n),
            default => chr(($major << 5) | 26).pack('N', $n),
        };
    }

    private static function cInt(int $v): string
    {
        return $v >= 0 ? self::cHead(0, $v) : self::cHead(1, -1 - $v);
    }

    private static function cBytes(string $b): string
    {
        return self::cHead(2, strlen($b)).$b;
    }

    private static function cText(string $t): string
    {
        return self::cHead(3, strlen($t)).$t;
    }

    /** @param list<array{0:string,1:string}> $pairs مفاتيح وقيم مرمّزة */
    private static function cMap(array $pairs): string
    {
        return self::cHead(5, count($pairs)).implode('', array_map(fn ($p) => $p[0].$p[1], $pairs));
    }

    private static function cArr(array $items): string
    {
        return self::cHead(4, count($items)).implode('', $items);
    }

    /** مفتاح جديد: ES256 (P-256) أو RS256 (2048) */
    private function key(int $alg = WebAuthn::ES256): array
    {
        if ($alg === WebAuthn::ES256) {
            $priv = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 384]); // bits: تتطلبه بعض نسخ OpenSSL في PHP حتى لمفاتيح EC، والمنحنى يبقى P-256
            $d = openssl_pkey_get_details($priv)['ec'];
            $cose = self::cMap([[self::cInt(1), self::cInt(2)], [self::cInt(3), self::cInt(-7)], [self::cInt(-1), self::cInt(1)],
                [self::cInt(-2), self::cBytes(str_pad($d['x'], 32, "\0", STR_PAD_LEFT))], [self::cInt(-3), self::cBytes(str_pad($d['y'], 32, "\0", STR_PAD_LEFT))]]);
        } else {
            $priv = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            $d = openssl_pkey_get_details($priv)['rsa'];
            $cose = self::cMap([[self::cInt(1), self::cInt(3)], [self::cInt(3), self::cInt(-257)], [self::cInt(-1), self::cBytes($d['n'])], [self::cInt(-2), self::cBytes($d['e'])]]);
        }

        return ['priv' => $priv, 'cose' => $cose, 'alg' => $alg, 'id' => random_bytes(32), 'count' => 0];
    }

    private function authData(int $flags, int $count, ?array $key = null, ?string $rpId = null): string
    {
        $ad = hash('sha256', $rpId ?? $this->rpId, true).chr($flags).pack('N', $count);
        if ($key) {
            $ad .= str_repeat("\0", 16).pack('n', strlen($key['id'])).$key['id'].$key['cose'];
        }

        return $ad;
    }

    private function clientData(string $type, string $challenge, ?string $origin = null): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? $this->origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);
    }

    private function sign(array $key, string $data): string
    {
        openssl_sign($data, $sig, $key['priv'], OPENSSL_ALGO_SHA256); // ES256 بصيغة DER كما يرسلها المتصفح

        return $sig;
    }

    /** رد navigator.credentials.create */
    private function attestation(array $key, string $challenge, string $fmt = 'none', array $o = []): array
    {
        $cdj = $this->clientData('webauthn.create', $challenge, $o['origin'] ?? null);
        $ad = $this->authData($o['flags'] ?? 0x45, 0, $key, $o['rp'] ?? null); // UP + UV + AT
        $stmt = $fmt === 'packed'
            ? self::cMap([[self::cText('alg'), self::cInt($key['alg'])], [self::cText('sig'), self::cBytes($this->sign($key, $ad.hash('sha256', $cdj, true)))]])
            : self::cMap([]);
        $att = self::cMap([[self::cText('fmt'), self::cText($fmt)], [self::cText('attStmt'), $stmt], [self::cText('authData'), self::cBytes($ad)]]);

        return ['id' => WebAuthn::b64u($key['id']), 'rawId' => WebAuthn::b64u($key['id']), 'type' => 'public-key',
            'response' => ['clientDataJSON' => WebAuthn::b64u($cdj), 'attestationObject' => WebAuthn::b64u($att), 'transports' => ['internal', 'hybrid']]];
    }

    /** رد navigator.credentials.get */
    private function assertion(array &$key, string $challenge, array $o = []): array
    {
        $key['count'] = $o['count'] ?? $key['count'] + 1;
        $cdj = $this->clientData('webauthn.get', $challenge, $o['origin'] ?? null);
        $ad = $this->authData($o['flags'] ?? 0x05, $key['count'], null, $o['rp'] ?? null); // UP + UV
        $sig = $this->sign($o['signer'] ?? $key, $ad.hash('sha256', $cdj, true));

        return ['id' => WebAuthn::b64u($key['id']), 'rawId' => WebAuthn::b64u($key['id']), 'type' => 'public-key',
            'response' => ['clientDataJSON' => WebAuthn::b64u($cdj), 'authenticatorData' => WebAuthn::b64u($ad), 'signature' => WebAuthn::b64u($sig), 'userHandle' => null]];
    }

    // ── مساعدات التاجر ───────────────────────────────────────────────────

    private function registerMerchant(array $key, string $fmt = 'none', string $name = 'جوالي'): TestResponse
    {
        $challenge = $this->postJson(route('me.passkeys.options'))->assertOk()->json('challenge');

        return $this->postJson(route('me.passkeys.store'), ['name' => $name, 'credential' => $this->attestation($key, $challenge, $fmt)]);
    }

    private function loginChallenge(): string
    {
        return $this->postJson(route('login.passkey.options'))->assertOk()->json('challenge');
    }

    private function guestAgain(): void
    {
        $this->post(route('logout'));
        $this->assertGuest();
    }

    // ── الاختبارات ───────────────────────────────────────────────────────

    public function test_options_endpoints_return_proper_json(): void
    {
        $this->actingAs($this->owner());
        $o = $this->postJson(route('me.passkeys.options'))->assertOk()->json();
        $this->assertSame($this->rpId, $o['rp']['id']);
        $this->assertSame(32, strlen(WebAuthn::b64uDecode($o['challenge'])));
        $this->assertSame([-7, -257], array_column($o['pubKeyCredParams'], 'alg'));
        $this->assertSame('none', $o['attestation']);
        $this->assertSame('preferred', $o['authenticatorSelection']['residentKey']);
        $this->assertSame('preferred', $o['authenticatorSelection']['userVerification']);
        $this->assertSame(16, strlen(WebAuthn::b64uDecode($o['user']['id'])));
        $this->assertSame([], $o['excludeCredentials']);
        $this->assertSame(Brand::name(), $o['rp']['name']);

        $this->guestAgain();
        $g = $this->postJson(route('login.passkey.options'))->assertOk()->json();
        $this->assertSame($this->rpId, $g['rpId']);
        $this->assertSame([], $g['allowCredentials']);
        $this->assertSame('preferred', $g['userVerification']);
        $this->assertNotSame($o['challenge'], $g['challenge']);

        $this->get(route('login'))->assertOk()->assertSee('data-passkey-login', false)->assertSee(__('الدخول بمفتاح المرور'));
    }

    public function test_merchant_registers_a_passkey_and_signs_in_without_password_or_second_factor(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $key = $this->key();
        $this->registerMerchant($key)->assertCreated()->assertJsonPath('redirect', route('me.account'));
        $row = DB::table('user_passkeys')->where('user_id', $owner->id)->first();
        $this->assertSame('جوالي', $row->name);
        $this->assertSame($this->rpId, $row->rp_id);
        $this->assertSame(-7, (int) $row->alg);
        $this->assertSame(['internal', 'hybrid'], json_decode($row->transports, true));
        $this->assertStringStartsWith('-----BEGIN PUBLIC KEY-----', $row->public_key);
        $this->assertDatabaseHas('account_changes', ['user_id' => $owner->id, 'change_type' => 'passkey', 'new_value' => 'جوالي']);
        $this->get(route('me.account'))->assertOk()->assertSee('data-account-passkeys', false)->assertSee('جوالي')->assertSee(__('لم يُستخدم بعد'));

        // الاسم الافتراضي من المتصفح، والمفتاح نفسه لا يُسجَّل مرتين
        $this->registerMerchant($key)->assertStatus(422);
        $second = $this->key();
        $this->registerMerchant($second, name: '')->assertCreated();
        $this->assertSame('iPhone · Safari', DB::table('user_passkeys')->where('user_id', $owner->id)->orderByDesc('id')->value('name'));
        $this->assertCount(2, $this->postJson(route('me.passkeys.options'))->json('excludeCredentials'));

        $this->guestAgain();
        $this->postJson(route('login.passkey'), ['credential' => $this->assertion($key, $this->loginChallenge())])
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertAuthenticatedAs($owner);
        $this->assertDatabaseHas('login_events', ['user_id' => $owner->id, 'event' => 'login', 'method' => 'passkey']);
        $row = DB::table('user_passkeys')->where('id', $row->id)->first();
        $this->assertSame(1, (int) $row->sign_count);
        $this->assertNotNull($row->last_used_at);
    }

    public function test_packed_self_attestation_and_the_rs256_path(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $rsa = $this->key(WebAuthn::RS256);
        $this->registerMerchant($rsa, 'packed', 'حاسوب المكتب')->assertCreated();
        $this->assertSame(-257, (int) DB::table('user_passkeys')->where('user_id', $owner->id)->value('alg'));

        $this->guestAgain();
        $this->postJson(route('login.passkey'), ['credential' => $this->assertion($rsa, $this->loginChallenge())])->assertOk();
        $this->assertAuthenticatedAs($owner);

        // packed بتوقيع من مفتاح آخر يُرفض
        $this->guestAgain();
        $this->actingAs($owner);
        $ec = $this->key();
        $challenge = $this->postJson(route('me.passkeys.options'))->json('challenge');
        $cred = $this->attestation($ec, $challenge, 'packed');
        $forged = $this->key();
        $cdj = WebAuthn::b64uDecode($cred['response']['clientDataJSON']);
        $ad = $this->authData(0x45, 0, $ec);
        $att = self::cMap([[self::cText('fmt'), self::cText('packed')], [self::cText('attStmt'), self::cMap([[self::cText('alg'), self::cInt(-7)], [self::cText('sig'), self::cBytes($this->sign($forged, $ad.hash('sha256', $cdj, true)))]])], [self::cText('authData'), self::cBytes($ad)]]);
        $cred['response']['attestationObject'] = WebAuthn::b64u($att);
        $this->postJson(route('me.passkeys.store'), ['credential' => $cred])->assertStatus(422);
    }

    public function test_without_user_verification_the_second_factor_is_still_asked(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $key = $this->key();
        $this->registerMerchant($key)->assertCreated();
        $this->guestAgain();
        $this->postJson(route('login.passkey'), ['credential' => $this->assertion($key, $this->loginChallenge(), ['flags' => 0x01])])
            ->assertOk()->assertJsonPath('redirect', route('login.verify'));
        $this->assertGuest();
    }

    public function test_rejected_assertions(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $key = $this->key();
        $this->registerMerchant($key)->assertCreated();
        $this->guestAgain();
        $login = fn (array $cred) => $this->postJson(route('login.passkey'), ['credential' => $cred]);

        // تحدٍّ مستعمل: الرد نفسه مرة ثانية
        $cred = $this->assertion($key, $this->loginChallenge());
        $login($cred)->assertOk();
        $this->guestAgain();
        $login($cred)->assertStatus(422)->assertJsonPath('reason', 'expired');
        $this->assertGuest();

        // تحدٍّ منتهٍ (بعد 5 دقائق)
        $challenge = $this->loginChallenge();
        $this->travel(6)->minutes();
        $login($this->assertion($key, $challenge))->assertStatus(422)->assertJsonPath('reason', 'expired');
        $this->travelBack();

        // أصل آخر، ونطاق آخر في rpIdHash، وتوقيع خاطئ، وتحدٍّ لم يصدر
        $login($this->assertion($key, $this->loginChallenge(), ['origin' => 'https://evil.example']))->assertStatus(422)->assertJsonPath('reason', 'invalid');
        $login($this->assertion($key, $this->loginChallenge(), ['rp' => 'evil.example']))->assertStatus(422)->assertJsonPath('reason', 'invalid');
        $login($this->assertion($key, $this->loginChallenge(), ['signer' => $this->key()]))->assertStatus(422)->assertJsonPath('reason', 'invalid');
        $this->loginChallenge();
        $login($this->assertion($key, WebAuthn::b64u(random_bytes(32))))->assertStatus(422)->assertJsonPath('reason', 'invalid');
        // بلا علامة حضور المستخدم (UP)
        $login($this->assertion($key, $this->loginChallenge(), ['flags' => 0x04]))->assertStatus(422);

        // مفتاح غير مسجّل
        $stranger = $this->key();
        $login($this->assertion($stranger, $this->loginChallenge()))->assertStatus(422)->assertJsonPath('reason', 'unknown');
        $this->assertGuest();

        // عدّاد لم يتقدّم: يُرفض ويُوقف المفتاح، فلا يُقبل بعدها حتى بعدّاد صحيح
        $login($this->assertion($key, $this->loginChallenge(), ['count' => 1]))->assertStatus(422)->assertJsonPath('reason', 'counter');
        $this->assertNotNull(DB::table('user_passkeys')->where('user_id', $owner->id)->value('flagged_at'));
        $login($this->assertion($key, $this->loginChallenge(), ['count' => 50]))->assertStatus(422)->assertJsonPath('reason', 'flagged');
        $this->assertGuest();
        $this->assertDatabaseHas('login_events', ['user_id' => $owner->id, 'event' => 'passkey_failed']);
    }

    public function test_rejected_registrations(): void
    {
        $this->actingAs($this->owner());
        $key = $this->key();
        $store = fn (array $cred) => $this->postJson(route('me.passkeys.store'), ['credential' => $cred]);
        $challenge = $this->postJson(route('me.passkeys.options'))->json('challenge');
        $store($this->attestation($key, $challenge, o: ['origin' => 'https://evil.example']))->assertStatus(422);
        $store($this->attestation($key, $challenge))->assertStatus(422)->assertJsonPath('reason', 'expired'); // التحدي استُهلك
        $challenge = $this->postJson(route('me.passkeys.options'))->json('challenge');
        $store($this->attestation($key, $challenge, o: ['rp' => 'evil.example']))->assertStatus(422);
        $challenge = $this->postJson(route('me.passkeys.options'))->json('challenge');
        $store($this->attestation($key, $challenge, o: ['flags' => 0x44]))->assertStatus(422); // بلا UP
        $this->assertSame(0, DB::table('user_passkeys')->count());
    }

    public function test_suspended_user_cannot_sign_in_by_passkey(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $key = $this->key();
        $this->registerMerchant($key)->assertCreated();
        $this->guestAgain();
        $owner->forceFill(['is_active' => false])->save();
        $this->postJson(route('login.passkey'), ['credential' => $this->assertion($key, $this->loginChallenge())])
            ->assertStatus(422)->assertJsonPath('message', __('الحساب موقوف.'));
        $this->assertGuest();
    }

    public function test_rename_and_delete_with_password_confirmation(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);
        $key = $this->key();
        $id = $this->registerMerchant($key)->json('id');

        $this->put(route('me.passkeys.update', $id), ['name' => 'جوال العمل'])->assertRedirect(route('me.account'));
        $this->assertSame('جوال العمل', DB::table('user_passkeys')->where('public_id', $id)->value('name'));

        $this->post(route('me.passkeys.destroy', $id))->assertSessionHasErrors('current_password');
        $this->post(route('me.passkeys.destroy', $id), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue(DB::table('user_passkeys')->where('public_id', $id)->exists());

        // مفتاح مستخدم آخر لا يُمس
        $other = User::where('establishment_id', $owner->establishment_id)->whereKeyNot($owner->id)->firstOrFail();
        $otherId = DB::table('user_passkeys')->insertGetId(['user_id' => $other->id, 'public_id' => 'abcdefghij0123456789', 'name' => 'x', 'rp_id' => $this->rpId,
            'credential_id' => 'AAAA', 'credential_hash' => str_repeat('a', 64), 'public_key' => 'x', 'alg' => -7, 'created_at' => now(), 'updated_at' => now()]);
        $this->post(route('me.passkeys.destroy', 'abcdefghij0123456789'), ['current_password' => 'Admin@123'])->assertNotFound();
        $this->assertTrue(DB::table('user_passkeys')->where('id', $otherId)->exists());

        $this->post(route('me.passkeys.destroy', $id), ['current_password' => 'Admin@123'])->assertRedirect(route('me.account'))->assertSessionHas('status');
        $this->assertFalse(DB::table('user_passkeys')->where('public_id', $id)->exists());
        $this->assertDatabaseHas('account_changes', ['user_id' => $owner->id, 'change_type' => 'passkey_removed', 'old_value' => 'جوال العمل']);

        $this->guestAgain();
        $this->postJson(route('login.passkey'), ['credential' => $this->assertion($key, $this->loginChallenge())])->assertStatus(422)->assertJsonPath('reason', 'unknown');
    }

    // ── عملاء المتجر ─────────────────────────────────────────────────────

    private function makeStore(string $slug): OnlineStore
    {
        $owner = $this->owner();
        $register = CashRegister::whereHas('openSession')->firstOrFail();

        return OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => $slug, 'name' => 'متجر '.$slug, 'is_active' => true, 'pickup' => true]);
    }

    private function storeUrl(OnlineStore $store, string $name, array $params = []): string
    {
        return route('store.'.$name, [$store->slug, ...$params], false);
    }

    public function test_customer_passkey_signs_in_only_to_its_own_store(): void
    {
        $shop = $this->makeStore('shop-pk');
        $other = $this->makeStore('shop-other');
        $phone = '0551112233';
        $code = $this->postJson($this->storeUrl($shop, 'login.code'), ['phone' => $phone])->assertOk()->json('debug_code');
        $this->postJson($this->storeUrl($shop, 'login.verify'), ['phone' => $phone, 'code' => $code])->assertOk();
        $this->postJson($this->storeUrl($shop, 'login.name'), ['name' => 'سارة العتيبي', 'email' => 'sara@example.com'])->assertOk();
        $account = CustomerAccount::where('phone', $phone)->firstOrFail();

        $o = $this->postJson($this->storeUrl($shop, 'passkeys.options'))->assertOk()->json();
        $this->assertSame($this->rpId, $o['rp']['id']);
        $this->assertSame($shop->title(), $o['rp']['name']);
        $key = $this->key();
        $this->postJson($this->storeUrl($shop, 'passkeys.store'), ['name' => '', 'credential' => $this->attestation($key, $o['challenge'])])->assertCreated();
        $row = DB::table('customer_passkeys')->where('customer_account_id', $account->id)->first();
        $this->assertSame($shop->id, (int) $row->online_store_id);
        $this->assertSame($shop->establishment_id, (int) $row->establishment_id);
        $page = $this->get($this->storeUrl($shop, 'orders'))->assertOk()->assertSee('data-customer-passkeys', false)->assertSee('iPhone · Safari')->getContent();
        // زر «متابعة» لا يحمل data-add، فسكربت السلة في المتجر يلتقط كل [data-add] زرَّ «أضف للسلة»
        preg_match('~<dialog id="passkeyDlg".*?</dialog>~s', $page, $dlg);
        $this->assertNotEmpty($dlg);
        $this->assertStringNotContainsString('data-add=', $dlg[0]);

        $this->post($this->storeUrl($shop, 'logout'));
        $this->assertNull(session(CustomerAccounts::SESSION));

        // متجر آخر (ولو في المنشأة نفسها): المفتاح غير مسجّل فيه
        $c = $this->postJson($this->storeUrl($other, 'login.passkey.options'))->assertOk()->json('challenge');
        $this->postJson($this->storeUrl($other, 'login.passkey'), ['credential' => $this->assertion($key, $c)])->assertStatus(422)->assertJsonPath('reason', 'unknown');
        // تحدي متجر لا يصلح في متجر آخر
        $c = $this->postJson($this->storeUrl($shop, 'login.passkey.options'))->json('challenge');
        $this->postJson($this->storeUrl($other, 'login.passkey'), ['credential' => $this->assertion($key, $c)])->assertStatus(422)->assertJsonPath('reason', 'expired');
        $this->assertNull(session(CustomerAccounts::SESSION));

        $c = $this->postJson($this->storeUrl($shop, 'login.passkey.options'))->json('challenge');
        $this->postJson($this->storeUrl($shop, 'login.passkey'), ['credential' => $this->assertion($key, $c)])->assertOk()->assertJsonPath('name', 'سارة العتيبي');
        $this->assertSame($account->id, session(CustomerAccounts::SESSION));
        $this->get($this->storeUrl($shop, 'orders'))->assertOk();

        // التسمية والحذف من «بياناتي»
        $this->put($this->storeUrl($shop, 'passkeys.update', [$row->public_id]), ['name' => 'جوالي'])->assertRedirect();
        $this->assertSame('جوالي', DB::table('customer_passkeys')->where('id', $row->id)->value('name'));
        $this->post($this->storeUrl($shop, 'passkeys.destroy', [$row->public_id]))->assertRedirect()->assertSessionHas('status');
        $this->assertFalse(DB::table('customer_passkeys')->where('id', $row->id)->exists());
    }

    public function test_customer_passkey_management_needs_a_signed_in_customer(): void
    {
        $shop = $this->makeStore('shop-guest');
        $this->postJson($this->storeUrl($shop, 'passkeys.options'))->assertForbidden();
        $this->postJson($this->storeUrl($shop, 'passkeys.store'), ['credential' => ['id' => 'x']])->assertForbidden();
    }

    public function test_cbor_decoder_handles_the_needed_types(): void
    {
        $data = self::cMap([[self::cText('a'), self::cInt(-300)], [self::cInt(5), self::cArr([self::cBytes("\x01\x02"), chr(0xF5), chr(0xF6)])], [self::cText('big'), self::cInt(70000)]]);
        $this->assertSame(['a' => -300, 5 => ["\x01\x02", true, null], 'big' => 70000], Cbor::decode($data));
        $this->expectException(WebAuthnException::class);
        Cbor::decode($data."\x00");
    }
}
