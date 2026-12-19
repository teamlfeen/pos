<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\NafathRequest;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Support\Jwt;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** نفاذ عند طلب التوثيق (TAS-2961): لا يُرسل الطلب إلا بعد نجاح نفاذ، والاسم الرسمي منه */
class NafathTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '1000000008';

    private const BASE = 'https://nafath.test';

    private User $owner;

    private Establishment $est;

    /** مفتاح التوقيع الذي «تملكه» نفاذ في الاختبار */
    private \OpenSSLAsymmetricKey $key;

    private mixed $statusReply = null;

    private int $sent = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        config(['nafath.mode' => 'live', 'nafath.base_url' => self::BASE, 'nafath.app_id' => 'nf-id', 'nafath.app_key' => 'nf-key', 'nafath.platform_ip' => '203.0.113.9', 'nafath.require_proxy' => false, 'nafath.proxy' => null]);
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $d = openssl_pkey_get_details($this->key)['rsa'];
        $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $this->statusReply = Http::response(['status' => 'WAITING']);
        Http::fake([
            self::BASE.'/api/v1/mfa/request?*' => fn () => Http::response(['transId' => 'trans-'.(++$this->sent), 'random' => '42']),
            self::BASE.'/api/v1/mfa/request/status' => fn () => $this->statusReply,
            self::BASE.'/api/v1/mfa/jwk' => Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'n' => $b64($d['n']), 'e' => $b64($d['e'])]]]),
        ]);
    }

    private function token(array $claims, string $kid = 'k1', ?\OpenSSLAsymmetricKey $key = null): string
    {
        $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $data = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid])).'.'.$b64(json_encode($claims + ['exp' => time() + 300]));
        openssl_sign($data, $sig, $key ?? $this->key, OPENSSL_ALGO_SHA256);

        return $data.'.'.$b64($sig);
    }

    private function completed(array $extra = []): array
    {
        return $extra + ['status' => 'COMPLETED', 'transId' => 'trans-1', 'nin' => self::ID, 'firstName' => 'خالد', 'fatherName' => 'محمد', 'grandFatherName' => 'عبدالله',
            'familyName' => 'السبيعي', 'englishFirstName' => 'Khalid', 'englishSecondName' => 'Mohammed', 'englishThirdName' => 'Abdullah', 'englishLastName' => 'Alsubaie'];
    }

    private function start()
    {
        return $this->actingAs($this->owner)->postJson(route('legal-request.nafath'), ['id_number' => self::ID, 'consent' => true]);
    }

    private function send(array $data = [])
    {
        return $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), $data + [
            'legal_type' => 'company', 'cr_number' => '1010123456', 'id_number' => self::ID, 'id_name' => 'اسم مكتوب يدويًا', 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf'),
        ]);
    }

    public function test_request_is_not_sent_without_nafath_then_sent_with_the_official_name_after_success(): void
    {
        $this->send()->assertSessionHasErrors(['id_number' => __('تحقق من الهوية عبر نفاذ قبل إرسال الطلب.')]);
        $this->assertSame('none', $this->est->fresh()->legal_status);

        $this->start()->assertOk()->assertJson(['status' => 'pending', 'random' => '42']);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::BASE.'/api/v1/mfa/request?local=ar&requestId=') && $r['nationalId'] === self::ID
            && $r['service'] === 'RequestDigitalServicesEnrollment' && $r->hasHeader('APP-ID', 'nf-id') && $r->hasHeader('APP-KEY', 'nf-key')
            && str_ends_with($r->header('X-Forwarded-For')[0], ',203.0.113.9'));
        $req = NafathRequest::sole();
        $this->getJson(route('legal-request.nafath.status', $req))->assertOk()->assertJson(['status' => 'pending']);

        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => $this->token($this->completed())])->assertOk()->assertJson(['status' => 'Received']);
        $this->assertSame(['completed', 'خالد محمد عبدالله السبيعي', 'Khalid Mohammed Abdullah Alsubaie'], [$req->fresh()->status, $req->fresh()->name_ar, $req->fresh()->name_en]);
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', $req))->assertJson(['status' => 'completed', 'name' => 'خالد محمد عبدالله السبيعي']);

        $this->send()->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['pending', 'خالد محمد عبدالله السبيعي', self::ID], [$est->legal_status, $est->legal_id_name, $est->legal_nafath_id]);
        $this->assertNotNull($est->legal_nafath_at);

        // المراجع يرى الشارة ووقت التحقق، والتاجر يراها في ملخص طلبه
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-admin-nafath', false)->assertSee('Khalid Mohammed Abdullah Alsubaie');
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertSee('data-legal-nafath', false);

        // رقم هوية آخر يحتاج نفاذًا من جديد
        $this->send(['id_number' => '1000000016'])->assertSessionHasErrors('id_number');
    }

    public function test_forged_replayed_or_other_identity_tokens_are_refused(): void
    {
        $this->start()->assertOk();
        $req = NafathRequest::sole();
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => $this->token($this->completed(), 'k1', $other)])->assertOk();
        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => $this->token($this->completed(['transId' => 'trans-2']))])->assertOk();
        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => $this->token($this->completed(), 'unknown')])->assertOk();
        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => 'not.a.jwt'])->assertOk();
        $this->assertSame('pending', $req->fresh()->status);
        $this->assertNull($this->est->fresh()->legal_nafath_at);

        $this->postJson(route('nafath.callback'), ['transId' => 'trans-1', 'token' => $this->token($this->completed(['nin' => '1000000016']))])->assertOk();
        $this->assertSame('failed', $req->fresh()->status);
        $this->assertNull($this->est->fresh()->legal_nafath_at);
    }

    public function test_rejected_in_the_app_and_timeout_close_the_request(): void
    {
        $this->start()->assertOk();
        $req = NafathRequest::sole();
        $this->statusReply = Http::response(['status' => 'REJECTED']);
        $this->travel(5)->seconds();
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', $req))->assertJson(['status' => 'rejected', 'random' => null]);

        // طلب جديد ينتهي بالمهلة
        $this->start()->assertOk();
        $req2 = NafathRequest::latest('id')->first();
        $this->assertNotSame($req->id, $req2->id);
        $this->travel(181)->seconds();
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', $req2))->assertJson(['status' => 'expired']);
        $this->send()->assertSessionHasErrors('id_number');
    }

    public function test_pending_request_is_reused_attempts_are_limited_and_other_stores_cannot_read_it(): void
    {
        config(['nafath.per_hour' => 2]);
        $this->start()->assertOk();
        $this->start()->assertOk();
        $this->assertSame(1, NafathRequest::count());
        Http::assertSentCount(1);

        NafathRequest::query()->update(['status' => 'expired']);
        $this->start()->assertOk();
        NafathRequest::query()->update(['status' => 'expired']);
        $this->start()->assertStatus(422)->assertJsonValidationErrors('id_number');

        $stranger = User::where('role', 'owner')->where('establishment_id', '!=', $this->est->id)->firstOrFail();
        $this->actingAs($stranger)->getJson(route('legal-request.nafath.status', NafathRequest::first()))->assertNotFound();
    }

    public function test_disabled_nafath_keeps_the_manual_name_and_mock_mode_completes(): void
    {
        config(['nafath.mode' => 'off']);
        $this->start()->assertForbidden();
        $this->send()->assertSessionHasNoErrors();
        $this->assertSame('اسم مكتوب يدويًا', $this->est->fresh()->legal_id_name);

        config(['nafath.mode' => 'mock']);
        $this->start()->assertOk()->assertJson(['status' => 'pending']);
        $this->travel(4)->seconds();
        $this->actingAs($this->owner)->getJson(route('legal-request.nafath.status', NafathRequest::sole()))->assertJson(['status' => 'completed']);
        Http::assertNothingSent();
    }

    public function test_the_page_polls_the_real_status_route(): void
    {
        $html = $this->actingAs($this->owner)->get(route('structure'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-nafath[^>]*data-status="([^"]+)"/', $html);
        preg_match('/data-nafath[^>]*data-status="([^"]+)"/', $html, $m);
        $this->assertSame(route('legal-request.nafath.status', 7), html_entity_decode($m[1]).'/7');
    }

    public function test_jwt_verification_checks_signature_and_expiry(): void
    {
        $d = openssl_pkey_get_details($this->key);
        $b64 = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $keys = [['kty' => 'RSA', 'kid' => 'k1', 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e'])]];
        $this->assertSame(trim($d['key']), trim(Jwt::pem($keys[0]['n'], $keys[0]['e'])));
        $this->assertSame('COMPLETED', Jwt::verify($this->token(['status' => 'COMPLETED']), $keys)['status']);
        $this->assertNull(Jwt::verify($this->token(['status' => 'COMPLETED', 'exp' => time() - 600]), $keys));
        $this->assertNull(Jwt::verify($this->token(['status' => 'COMPLETED']).'x', $keys));
    }
}
