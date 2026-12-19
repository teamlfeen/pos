<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\NafathCall;
use App\Models\NafathRequest;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\Nafath;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** نفاذ عبر موديول Lfeen Identity (TAS-3228): OAuth2، وطلب بموافقة ومفتاح تكرار، والمتابعة، والإلغاء، والإشعار الموقّع، والاسم يدوي */
class NafathLfeenIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '1000000001';

    private const BASE = 'https://identity.lfeen.test/api/lfeen-identity/v1';

    private User $owner;

    private Establishment $est;

    private array $object = [];

    private int $tokens = 0;

    /** رد POST nafath/requests، ويُستبدل في الاختبار */
    private ?\Closure $create = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        config(['nafath.mode' => 'live', 'nafath.base_url' => null, 'nafath.app_id' => null, 'nafath.app_key' => null, 'nafath.proxy' => null, 'nafath.require_proxy' => true,
            'nafath.identity_url' => self::BASE, 'nafath.identity_client_id' => 'idc_test_abc', 'nafath.identity_client_secret' => 'ids_test_xyz', 'nafath.identity_webhook_secret' => 'whsec_test']);
        $this->object = ['id' => 'nfr_1', 'object' => 'identity.nafath_request', 'status' => 'pending', 'random' => '37', 'national_id_last4' => '0001', 'person' => null];
        Http::fake([
            self::BASE.'/oauth/token' => function () {
                $this->tokens++;

                return Http::response(['access_token' => 'tok-'.$this->tokens, 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'identity.nafath webhooks.write']);
            },
            self::BASE.'/nafath/requests' => fn () => $this->create ? ($this->create)() : Http::response($this->object, 201),
            self::BASE.'/nafath/requests/*/cancel' => fn () => Http::response(['status' => 'canceled'] + $this->object),
            self::BASE.'/nafath/requests/*' => fn () => Http::response($this->object),
            self::BASE.'/client' => Http::response(['name' => 'LFEEN POS', 'livemode' => false]),
            self::BASE.'/webhook_endpoint' => Http::response(['url' => 'x', 'secret' => 'whsec_new']),
            self::BASE.'/webhook_endpoint/test' => Http::response(['sent' => true]),
        ]);
    }

    private function start(bool $consent = true)
    {
        return $this->actingAs($this->owner)->postJson(route('legal-request.nafath'), ['id_number' => self::ID, 'consent' => $consent]);
    }

    private function signed(array $event, string $secret = 'whsec_test', ?int $t = null)
    {
        $body = json_encode($event);
        $t ??= time();

        return $this->call('POST', route('nafath.lfeen.webhook'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LFEEN_SIGNATURE' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret)], $body);
    }

    public function test_lfeen_identity_replaces_nafath_keys_and_proxy(): void
    {
        $this->assertSame('lfeen', Nafath::via());
        $this->assertTrue(Nafath::enabled());
        $this->assertFalse(Nafath::providesName());
        config(['nafath.identity_client_secret' => null]);
        $this->assertSame('direct', Nafath::via());
        $this->assertFalse(Nafath::enabled());
    }

    public function test_request_needs_consent_and_is_sent_with_token_idempotency_key_and_consent_at(): void
    {
        $this->start(false)->assertUnprocessable()->assertJsonValidationErrors('consent');
        Http::assertNothingSent();

        $this->freezeSecond();
        $this->start()->assertOk()->assertJson(['status' => 'pending', 'random' => '37']);
        $req = NafathRequest::sole();
        $this->assertSame(['nfr_1', now()->toIso8601String()], [$req->trans_id, $req->consent_at->toIso8601String()]);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/oauth/token' && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'idc_test_abc' && $r['client_secret'] === 'ids_test_xyz');
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/nafath/requests' && $r->method() === 'POST' && $r->hasHeader('Authorization', 'Bearer tok-1')
            && $r->header('Idempotency-Key')[0] === $req->request_id && $r['national_id'] === self::ID && $r['reference'] === 'est-'.$this->est->id
            && $r['locale'] === 'ar' && $r['consent_at'] === now()->utc()->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame(['token', 'request'], NafathCall::orderBy('id')->pluck('action')->all());
        $this->assertSame(['lfeen'], NafathCall::distinct()->pluck('via')->all());
    }

    public function test_polling_verified_completes_without_a_name_and_the_manual_name_is_kept(): void
    {
        $this->start()->assertOk();
        $req = NafathRequest::sole();
        $this->object['status'] = 'verified';
        unset($this->object['random']);
        $this->travel(6)->seconds();
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', $req))->assertJson(['status' => 'completed', 'name' => null, 'message' => __('تحقق نفاذ من الهوية.')]);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::BASE.'/nafath/requests/nfr_1');
        $this->assertSame(1, $this->tokens, 'التوكن يُعاد استخدامه');

        $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), [
            'legal_type' => 'company', 'cr_number' => '1010123456', 'id_number' => self::ID, 'id_name' => 'خالد محمد السبيعي', 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['pending', 'خالد محمد السبيعي', self::ID, null], [$est->legal_status, $est->legal_id_name, $est->legal_nafath_id, $est->legal_nafath_name]);
    }

    public function test_failure_codes_and_cancel_on_new_request(): void
    {
        $this->start()->assertOk();
        $this->object['status'] = 'failed';
        $this->object['failure_code'] = 'no_nafath_account';
        $this->travel(6)->seconds();
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', NafathRequest::sole()))
            ->assertJson(['status' => 'failed', 'message' => __('لا يوجد حساب في نفاذ لهذا الرقم. سجّل في تطبيق نفاذ ثم أعد المحاولة.')]);

        // طلب منتظر ثم طلب جديد برقم آخر: يُلغى السابق لدى لفين ليتحرر المرجع
        $this->object = ['id' => 'nfr_2', 'status' => 'pending', 'random' => '12'];
        $this->start()->assertOk();
        NafathRequest::where('trans_id', 'nfr_2')->update(['created_at' => now()->subSeconds(170)]);
        $this->object = ['id' => 'nfr_3', 'status' => 'pending', 'random' => '55'];
        $this->start()->assertOk()->assertJson(['random' => '55']);
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/nafath/requests/nfr_2/cancel');
        $this->assertSame('expired', NafathRequest::where('trans_id', 'nfr_2')->value('status'));
    }

    public function test_rate_limit_from_lfeen_is_shown_with_minutes(): void
    {
        $this->create = fn () => Http::response(['error' => ['type' => 'rate_limit_error', 'code' => 'identity_rate_limited', 'message' => 'x']], 429, ['Retry-After' => '600']);
        $this->start()->assertUnprocessable()->assertJsonValidationErrors(['id_number' => __('تجاوزت عدد طلبات نفاذ. حاول بعد :min دقيقة.', ['min' => 10])]);
        $this->assertSame(0, NafathRequest::count());
    }

    public function test_expired_token_is_renewed_once(): void
    {
        $calls = 0;
        $this->create = function () use (&$calls) {
            return ++$calls === 1 ? Http::response(['error' => ['code' => 'invalid_token']], 401) : Http::response($this->object, 201);
        };
        $this->start()->assertOk()->assertJson(['random' => '37']);
        $this->assertSame([2, 2], [$this->tokens, $calls]);
    }

    public function test_signed_webhook_completes_and_bad_signatures_are_refused(): void
    {
        $this->start()->assertOk();
        $event = ['id' => 'evt_1', 'type' => 'identity.nafath.completed', 'data' => ['object' => ['id' => 'nfr_1', 'status' => 'verified', 'person' => null]]];

        $this->signed($event, 'whsec_wrong')->assertStatus(400);
        $this->signed($event, 'whsec_test', time() - 400)->assertStatus(400);
        $this->postJson(route('nafath.lfeen.webhook'), $event)->assertStatus(400);
        $this->assertSame('pending', NafathRequest::sole()->status);

        $this->signed($event)->assertOk();
        $this->assertSame('completed', NafathRequest::sole()->status);
        $this->assertTrue(Nafath::verifiedFor($this->est->fresh(), self::ID));
        // حدث لطلب غير معروف يُقبل ولا يغيّر شيئًا
        $this->signed(['type' => 'identity.nafath.completed', 'data' => ['object' => ['id' => 'nfr_x', 'status' => 'verified']]])->assertOk();
    }

    public function test_merchant_page_shows_manual_name_and_consent(): void
    {
        $html = $this->actingAs($this->owner)->get(route('structure'))->assertOk()->getContent();
        $this->assertStringContainsString('data-nafath-consent', $html);
        $this->assertStringNotContainsString('data-nafath-name>', $html);
        $this->assertMatchesRegularExpression('/<input id="lg-id-name" name="id_name" class="input" required/', $html);
    }

    public function test_admin_registers_webhook_and_pings_the_module(): void
    {
        config(['nafath.identity_webhook_secret' => null]);
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.nafath.edit'))->assertOk()->assertSee('data-nafath-webhook', false)->assertSee('Lfeen Identity');
        $this->actingAs($admin, 'platform')->post(route('admin.nafath.webhook'))->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::BASE.'/webhook_endpoint' && $r['url'] === route('nafath.lfeen.webhook'));
        Http::assertSent(fn (Request $r) => $r->url() === self::BASE.'/webhook_endpoint/test');
        $this->assertSame('whsec_new', Nafath::value('identity_webhook_secret'));

        $this->actingAs($admin, 'platform')->post(route('admin.nafath.ping'))->assertSessionHas('status', __('وصل الاتصال إلى موديول Lfeen Identity (:note).', ['note' => 'LFEEN POS · test']));
    }
}
