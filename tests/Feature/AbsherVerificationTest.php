<?php

namespace Tests\Feature;

use App\Models\AbsherOtp;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Payments\IbanVerification;
use App\Services\Absher;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** التحقق من هوية التاجر برمز أبشر (TAS-3220) كما في إقامتك: SOAP، والرمز يصل إلى الجوال المسجّل في أبشر، والقفل والمهلة، وشرطه قبل التوثيق وحساب التسوية */
class AbsherVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '1000000008';

    private const URL = 'https://absher.test/AbsherOTPService';

    private User $owner;

    private Establishment $est;

    private string $reply;

    /** الرمز المرسل في آخر طلب SOAP (أبشر يوصله إلى الجوال، والاختبار يقرؤه من الجسم) */
    private ?string $sentCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        Cache::flush();
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        config(['nafath.mode' => 'off', 'absher.mode' => 'live', 'absher.base_url' => 'https://absher.test/', 'absher.endpoint' => 'AbsherOTPService',
            'absher.client_id' => 'lfeen-client', 'absher.client_authorization' => 'secret-auth', 'absher.template_id' => 'LFEEN-OTP-01', 'absher.cert_path' => null, 'absher.proxy' => null]);
        $this->reply = $this->soap(0, 'TX-1');
        Http::fake([self::URL => function (Request $r) {
            preg_match('#<otpCode>(\d+)</otpCode>#', $r->body(), $m);
            $this->sentCode = $m[1] ?? null;

            return Http::response($this->reply, 200, ['Content-Type' => 'text/xml']);
        }]);
    }

    private function soap(int $status, ?string $tx = null, string $extra = ''): string
    {
        return '<?xml version="1.0"?><S:Envelope xmlns:S="http://schemas.xmlsoap.org/soap/envelope/"><S:Body><ns2:sendOTPWithDynamicTemplateResponse xmlns:ns2="http://www.moi.gov.sa/absher/otp/AbsherOTP/">'
            .'<return><status>'.$status.'</status>'.($tx ? '<transactionId>'.$tx.'</transactionId>' : '').$extra.'</return></ns2:sendOTPWithDynamicTemplateResponse></S:Body></S:Envelope>';
    }

    private function sendCode(?string $id = null)
    {
        return $this->actingAs($this->owner)->postJson(route('legal-request.absher'), ['id_number' => $id ?? self::ID]);
    }

    private function enter(AbsherOtp $otp, string $code)
    {
        return $this->actingAs($this->owner)->postJson(route('legal-request.absher.verify', $otp), ['code' => $code]);
    }

    private function legal(array $data = [])
    {
        return $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), $data + [
            'legal_type' => 'company', 'cr_number' => '7001234567', 'id_number' => self::ID, 'id_name' => 'خالد محمد السبيعي', 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf'),
        ]);
    }

    public function test_code_goes_through_absher_soap_and_the_right_code_verifies_the_owner_before_the_legal_request(): void
    {
        $this->legal()->assertSessionHasErrors(['id_number' => __('تحقق من الهوية برمز أبشر قبل إرسال الطلب.')]);

        $this->sendCode()->assertOk()->assertJson(['debug_code' => null]);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL && $r->hasHeader('SOAPAction', 'http://www.moi.gov.sa/absher/otp/AbsherOTP/sendOTPWithDynamicTemplate')
            && str_contains($r->body(), '<clientId>lfeen-client</clientId>') && str_contains($r->body(), '<clientAuthorization>secret-auth</clientAuthorization>')
            && str_contains($r->body(), '<customerId>'.self::ID.'</customerId>') && str_contains($r->body(), '<operatorId>'.self::ID.'</operatorId>')
            && str_contains($r->body(), '<otpType>PROVIDED_4TO6_DIGITS</otpType>') && str_contains($r->body(), '<otpTemplateId>LFEEN-OTP-01</otpTemplateId>'));
        $otp = AbsherOtp::sole();
        $this->assertSame(['sent', 'TX-1', self::ID, $this->est->id, $this->owner->id], [$otp->status, $otp->provider_tx, $otp->national_id, $otp->establishment_id, $otp->user_id]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->sentCode);
        // الرمز لا يُحفظ، بل بصمته
        $this->assertStringNotContainsString($this->sentCode, (string) $otp->code_hash);

        $wrong = $this->sentCode === '000000' ? '111111' : '000000';
        $this->enter($otp, $wrong)->assertUnprocessable()->assertJsonValidationErrors(['code' => __('الرمز غير صحيح. المحاولات الباقية: :count.', ['count' => 4])]);
        $this->enter($otp, $this->sentCode)->assertOk()->assertJson(['status' => 'verified', 'national_id' => self::ID]);
        $est = $this->est->fresh();
        $this->assertSame([self::ID, $this->owner->id], [$est->legal_absher_id, $est->legal_absher_by]);
        $this->assertTrue(Absher::verifiedFor($est, self::ID));
        $this->assertSame([2, 'verified', null], [$otp->fresh()->attempts, $otp->fresh()->status, $otp->fresh()->code_hash]);

        $this->legal()->assertSessionHasNoErrors();
        $this->assertSame(['pending', 'خالد محمد السبيعي'], [$est->fresh()->legal_status, $est->fresh()->legal_id_name]);
        // رقم هوية آخر في الطلب لا يكفيه تحقق الرقم الأول
        $this->legal(['id_number' => '2000000006'])->assertSessionHasErrors('id_number');

        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-admin-absher', false);
    }

    public function test_wrong_codes_lock_the_identity_and_a_new_code_does_not_unlock_it(): void
    {
        config(['absher.max_attempts' => 3]);
        $this->sendCode()->assertOk();
        $otp = AbsherOtp::sole();
        $wrong = array_values(array_diff(['000000', '111111', '222222', '333333'], [(string) $this->sentCode]));
        $this->enter($otp, $wrong[0])->assertUnprocessable();
        $this->enter($otp, $wrong[1])->assertUnprocessable();
        $this->enter($otp, $wrong[2])->assertUnprocessable()->assertJsonValidationErrors(['code' => __('أُقفل التحقق لهذه الهوية بعد محاولات خاطئة. حاول بعد :min دقيقة.', ['min' => 15])]);
        $this->assertSame(['failed', 3], [$otp->fresh()->status, $otp->fresh()->attempts]);
        // الرمز الصحيح بعد القفل مرفوض، وطلب رمز جديد مرفوض حتى ينتهي القفل
        $this->enter($otp, (string) $this->sentCode)->assertUnprocessable();
        $this->sendCode()->assertUnprocessable()->assertJsonValidationErrors('id_number');
        $this->assertSame(1, AbsherOtp::count());
        $this->assertNull($this->est->fresh()->legal_absher_at);

        $this->travel(16)->minutes();
        $this->sendCode()->assertOk();
        $this->assertSame(2, AbsherOtp::count());
    }

    public function test_the_same_wrong_code_sent_twice_counts_as_one_attempt(): void
    {
        // الإرسال التلقائي عند الرقم السادس ثم زر «تحقق» يرسلان الرمز نفسه: محاولة واحدة لا اثنتان
        $this->sendCode()->assertOk();
        $otp = AbsherOtp::sole();
        [$wrong, $other] = array_values(array_diff(['000000', '111111', '222222'], [(string) $this->sentCode]));
        $left = fn (int $n) => ['code' => __('الرمز غير صحيح. المحاولات الباقية: :count.', ['count' => $n])];
        $this->enter($otp, $wrong)->assertUnprocessable()->assertJsonValidationErrors($left(4));
        $this->enter($otp, $wrong)->assertUnprocessable()->assertJsonValidationErrors($left(4));
        $this->assertSame(1, $otp->fresh()->attempts);
        // رمز خاطئ مختلف يُحسب، والصحيح بعده ما زال مقبولًا
        $this->enter($otp, $other)->assertUnprocessable()->assertJsonValidationErrors($left(3));
        $this->enter($otp, (string) $this->sentCode)->assertOk();
        $this->assertSame([3, 'verified'], [$otp->fresh()->attempts, $otp->fresh()->status]);
    }

    public function test_resend_waits_and_grows_the_old_code_dies_and_expired_codes_are_refused(): void
    {
        // الوقت ثابت: عبور ثانية بين الإرسال والرد يجعل المهلة 29 (فشل متقطع في CI)
        $this->freezeTime();
        $this->sendCode()->assertOk()->assertJson(['resend' => 30]);
        $first = AbsherOtp::sole();
        $firstCode = $this->sentCode;
        $this->sendCode()->assertUnprocessable()->assertJsonValidationErrors('id_number');

        $this->travel(31)->seconds();
        $this->sendCode()->assertOk()->assertJson(['resend' => 60]);
        $this->assertSame('expired', $first->fresh()->status);
        $this->enter($first, $firstCode)->assertUnprocessable()->assertJsonValidationErrors(['code' => __('انتهت صلاحية الرمز. اطلب رمزًا جديدًا.')]);

        $second = AbsherOtp::latest('id')->first();
        $this->travel(6)->minutes();
        $this->enter($second, (string) $this->sentCode)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame('expired', $second->fresh()->status);
    }

    public function test_absher_refusal_and_outage_are_logged_without_secrets_and_shown_in_plain_words(): void
    {
        $this->reply = $this->soap(7, 'TX-9', '<errorCode>E101</errorCode><errorMessage>Customer not found</errorMessage>');
        $this->sendCode()->assertUnprocessable()->assertJsonValidationErrors(['id_number' => __('لم يقبل أبشر رقم الهوية هذا. تأكد من الرقم ومن أن لصاحبه حسابًا في أبشر بجوال مسجّل.')]);
        $otp = AbsherOtp::sole();
        $this->assertSame(['error', 'TX-9', null], [$otp->status, $otp->provider_tx, $otp->code_hash]);
        $this->assertStringContainsString('E101', $otp->error);

        // الفشل لا يفرض مهلة إعادة الإرسال
        $this->reply = 'not xml';
        $this->sendCode()->assertUnprocessable()->assertJsonValidationErrors(['id_number' => __('تعذّر إرسال الرمز عبر أبشر الآن. حاول بعد دقائق.')]);
        $this->assertSame('invalid response', AbsherOtp::latest('id')->first()->error);

        $this->assertSame(['ok' => true, 'tx' => 'A1', 'error' => null, 'code' => null], Absher::parse('<Envelope><Body><r><status>0</status><transactionId>A1</transactionId></r></Body></Envelope>'));
        $this->assertFalse(Absher::parse('<Envelope><Body><Fault><faultstring>bad cert</faultstring></Fault></Body></Envelope>')['ok']);
    }

    public function test_other_stores_cannot_use_a_code_staff_cannot_send_and_hourly_limit_applies(): void
    {
        $this->sendCode()->assertOk();
        $otp = AbsherOtp::sole();
        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->postJson(route('legal-request.absher.verify', $otp), ['code' => (string) $this->sentCode])->assertNotFound();
        $this->assertSame('sent', $otp->fresh()->status);
        // الموظف غير المالك لا يرسل رمزًا
        $staff = User::factory()->create(['establishment_id' => $this->est->id, 'role' => 'cashier']);
        $this->actingAs($staff)->postJson(route('legal-request.absher'), ['id_number' => self::ID])->assertForbidden();

        config(['absher.per_hour' => 2]);
        $this->travel(31)->seconds();
        $this->sendCode('2000000006')->assertOk();
        $this->sendCode('1000000016')->assertUnprocessable()->assertJsonValidationErrors('id_number');

        config(['absher.mode' => 'off']);
        $this->sendCode('1000000024')->assertForbidden();
    }

    public function test_mock_mode_shows_the_code_and_nafath_takes_precedence_when_on(): void
    {
        config(['absher.mode' => 'mock']);
        $r = $this->sendCode()->assertOk()->json();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $r['debug_code']);
        Http::assertNothingSent();
        $this->enter(AbsherOtp::sole(), $r['debug_code'])->assertOk();

        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertSee('data-absher', false)->assertSee(route('legal-request.absher'), false);
        config(['nafath.mode' => 'mock']);
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertDontSee('data-send="'.route('legal-request.absher').'"', false)->assertSee('data-nafath', false);
    }

    public function test_payout_account_needs_a_verified_owner_identity_while_absher_or_nafath_is_on(): void
    {
        IbanVerification::save('off', []);
        $this->est->update(['legal_type' => 'company', 'cr_number' => '7001234567', 'legal_id_number' => self::ID]);
        $submit = fn () => $this->actingAs($this->owner->fresh())->put(route('payout-account.update'), [
            'iban' => 'SA0380000000608010167519', 'holder' => $this->est->name, 'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ]);
        $submit()->assertSessionHasErrors(['iban' => __('تحقق أولًا من هوية المالك أو المفوض في «توثيق المنشأة» (نفاذ أو رمز أبشر)، ثم أضف حساب التسوية.')]);

        $this->sendCode()->assertOk();
        $this->enter(AbsherOtp::sole(), (string) $this->sentCode)->assertOk();
        $submit()->assertSessionHasNoErrors();
        $account = StorePayoutAccount::where('establishment_id', $this->est->id)->sole();
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'accounts']))->assertOk()->assertSee('data-verify-identity="absher"', false);
        $this->assertSame('pending', $account->status);

        // بلا نفاذ ولا أبشر يبقى السلوك القديم
        config(['absher.mode' => 'off']);
        $this->est->update(['legal_absher_at' => null]);
        $this->actingAs($this->owner->fresh())->put(route('payout-account.update'), ['iban' => 'SA4420000001234567891234', 'holder' => $this->est->name, 'certificate' => UploadedFile::fake()->create('iban2.pdf', 30, 'application/pdf')])
            ->assertSessionDoesntHaveErrors('iban');
    }

    public function test_platform_page_saves_encrypted_keys_uploads_the_certificate_tests_and_shows_the_log(): void
    {
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.absher.edit'))->assertOk()->assertSee('data-absher-enabled="1"', false);
        $this->put(route('admin.absher.update'), ['mode' => 'live', 'ab' => ['client_id' => 'panel-client', 'client_authorization' => 'panel-secret', 'cert_password' => 'pfx-pass'],
            'cert' => UploadedFile::fake()->createWithContent('absher.p12', 'binary-cert')])->assertRedirect(route('admin.absher.edit'));
        $saved = PlatformSetting::get('absher');
        $this->assertStringStartsWith('enc:', $saved['client_authorization']);
        $this->assertStringStartsWith('enc:', $saved['cert_password']);
        $this->assertSame(['panel-client', 'panel-secret'], [Absher::value('client_id'), Absher::value('client_authorization')]);
        $this->assertStringEndsWith('integrations/absher-client.p12', Absher::value('cert_path'));
        Storage::disk('local')->assertExists('integrations/absher-client.p12');

        $page = $this->get(route('admin.absher.edit'))->assertOk()->assertDontSee('panel-secret')->assertDontSee('pfx-pass');
        $page->assertSee(__('محفوظة على الخادم'));

        $this->post(route('admin.absher.test'), ['id_number' => self::ID])->assertRedirect()->assertSessionHas('status');
        Http::assertSent(fn (Request $r) => str_contains($r->body(), '<clientId>panel-client</clientId>'));
        $this->assertTrue(Absher::saved()['check']['ok']);
        $this->get(route('admin.absher.edit'))->assertSee('data-absher-row', false)->assertSee(__('إرسال تجريبي من اللوحة'));

        $this->put(route('admin.absher.update'), ['mode' => 'mock'])->assertRedirect();
        $this->assertSame('mock', Absher::mode());
    }

    /** شهادة ‎.pfx تمر عبر curl الفعلي بنوعها (TAS-3355): Http::fake لا يمر بـ Guzzle، فيُرسل الطلب حقيقيًا إلى منفذ مغلق */
    public function test_pfx_certificate_reaches_curl_with_its_type(): void
    {
        $cert = tempnam(sys_get_temp_dir(), 'ab').'.pfx';
        file_put_contents($cert, 'binary-cert');
        config(['absher.cert_path' => $cert, 'absher.cert_password' => 'pfx-pass']);
        Http::allowStrayRequests(['http://127.0.0.1:9/*']);
        $client = (new \ReflectionMethod(Absher::class, 'client'))->invoke(app(Absher::class));
        $this->assertSame(['cert' => [$cert, 'pfx-pass'], 'cert_type' => 'P12'], array_intersect_key($client->getOptions(), ['cert' => 1, 'cert_type' => 1, 'curl' => 1]));
        try {
            $client->timeout(2)->connectTimeout(2)->post('http://127.0.0.1:9/AbsherOTPService');
            $this->fail('expected a connection error');
        } catch (ConnectionException $e) {
            $this->assertStringNotContainsString('not supported', $e->getMessage());
        } finally {
            @unlink($cert);
        }
    }
}
