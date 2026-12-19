<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\IbanVerificationController;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Payments\IbanVerification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** التحقق من آيبان حساب التسوية عند البنك عبر vIBAN كما في إقامتك (TAS-2960) */
class PayoutAccountVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'SA0380000000608010167519';

    private const URL = 'https://viban.test/api/validate';

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->owner->establishment->update(['legal_type' => 'company', 'cr_number' => '7001234567']);
        IbanVerification::save('live', ['base_url' => 'https://viban.test', 'endpoint' => '/api/validate', 'app_id' => 'app-1', 'app_key' => 'secret-key']);
        Http::fake([self::URL => fn () => $this->reply]);
    }

    /** طلبات مزوّد التحقق من الآيبان وحده، لا طلبات محاكي بوابة لفين بعد الاعتماد الآلي */
    private function ibanCalls(): array
    {
        return Http::recorded(fn (Request $r) => ! str_contains($r->url(), 'lfeen-payments.mock'))->all();
    }

    /** رد المزوّد الحالي: يتغير داخل الاختبار، وHttp::fake يُسجَّل مرة واحدة */
    private mixed $reply = null;

    private function fakeProvider(int $status, ?string $name = 'مؤسسة سبيل التجارية', string $error = ''): void
    {
        $this->reply = Http::response([[
            'iban' => self::IBAN, 'identityNumber' => '7001234567', 'beneficiaryName' => $name,
            'status' => $status, 'error' => $error, 'bank' => ['bankName' => 'Al Rajhi Bank', 'bankIdentifier' => '80'],
        ]]);
    }

    private function submit(array $data = [])
    {
        return $this->actingAs($this->owner)->put(route('payout-account.update'), $data + [
            'iban' => self::IBAN, 'holder' => $this->owner->establishment->name,
            'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ]);
    }

    public function test_verified_iban_is_sent_with_the_bank_result_and_the_provider_gets_the_ikamatak_body(): void
    {
        $this->fakeProvider(1);
        $this->submit()->assertSessionHasNoErrors();

        $acc = StorePayoutAccount::sole();
        // الاسم لدى البنك («سبيل») يخالف اسم المنشأة («لفين»)، فيبقى للمراجع رغم تأكيد الرقم (TAS-3500)
        $this->assertSame(['pending', 'verified', 'مؤسسة سبيل التجارية', 'Al Rajhi Bank', '7001234567'], [$acc->status, $acc->verify_status, $acc->verify_name, $acc->verify_bank, $acc->verify_identity]);
        $this->assertNotNull($acc->verified_at);
        Http::assertSent(fn (Request $r) => $r->url() === self::URL && $r->hasHeader('app-id', 'app-1') && $r->hasHeader('app-key', 'secret-key')
            && $r['showName'] === true && $r['reqIBANValidation'] === [['iban' => self::IBAN, 'identitynumber' => '7001234567']]);
        // المفتاح محفوظ مشفّرًا
        $this->assertStringStartsWith('enc:', PlatformSetting::get(IbanVerification::KEY)['app_key']);

        // التاجر والمراجع يريان النتيجة
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee('data-payout-verify="verified"', false)->assertSee('مؤسسة سبيل التجارية');
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'accounts']))->assertOk()
            ->assertSee('data-verify="verified"', false)->assertSee('تحقق البنك: الآيبان يخص رقم المنشأة')->assertSee('7001234567');
    }

    public function test_bank_confirmed_iban_with_the_establishment_name_is_approved_at_once(): void
    {
        $this->fakeProvider(1, 'شركة لفين للتجارة');
        $this->submit()->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, 'فاعتُمد'));
        $acc = StorePayoutAccount::sole();
        $this->assertSame(['approved', 'verified', null], [$acc->status, $acc->verify_status, $acc->reviewed_by]);
        $this->assertNotNull($acc->reviewed_at);

        // للمنصة رفضه بعدها بسبب
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'reject', 'reason' => 'الشهادة لحساب آخر'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $acc->fresh()->status);
    }

    public function test_iban_the_bank_rejects_is_not_sent(): void
    {
        $this->fakeProvider(0, null, 'IBAN does not belong to identity');
        $this->submit()->assertSessionHasErrors(['iban' => __('لم يؤكد البنك أن هذا الآيبان يخص المنشأة صاحبة الرقم :id. تأكد من الأرقام، ومن أنه حساب المنشأة نفسها لا حساب شخصي آخر.', ['id' => '7001234567']).' '.__('إن تكرر ذلك مع الآيبان نفسه يُحال إلى فريق المنصة للتحقق اليدوي.')]);
        $this->assertSame(0, StorePayoutAccount::count());
    }

    public function test_provider_down_sends_the_account_unverified_and_the_reviewer_rechecks(): void
    {
        $this->reply = Http::response('gateway timeout', 504);
        $this->submit()->assertSessionHasNoErrors();
        $acc = StorePayoutAccount::sole();
        $this->assertSame(['pending', 'unavailable', 'http 504'], [$acc->status, $acc->verify_status, $acc->verify_note]);

        $this->fakeProvider(1, 'Sabeel Trading Est');
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account.verify', $this->owner->establishment))->assertSessionHasNoErrors();
        $this->assertSame(['verified', 'Sabeel Trading Est', 'pending'], [$acc->fresh()->verify_status, $acc->fresh()->verify_name, $acc->fresh()->status]);
    }

    public function test_reviewer_recheck_that_the_bank_rejects_blocks_approval(): void
    {
        $this->reply = Http::response([], 200);
        $this->submit()->assertSessionHasNoErrors();
        $this->assertSame('unavailable', StorePayoutAccount::sole()->verify_status);

        $this->fakeProvider(0, null, 'mismatch');
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account.verify', $this->owner->establishment));
        $this->assertSame('mismatch', StorePayoutAccount::sole()->verify_status);
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'approve'])->assertSessionHasErrors('action');
        $this->assertSame('pending', StorePayoutAccount::sole()->status);
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'accounts']))->assertOk()
            ->assertSee('data-verify="mismatch"', false)->assertDontSee('data-approve-account', false);
    }

    public function test_freelancer_is_checked_with_the_owner_id_and_missing_identity_blocks(): void
    {
        $est = $this->owner->establishment;
        $est->update(['legal_type' => 'freelance', 'legal_id_number' => null]);
        $this->fakeProvider(1);
        $this->submit()->assertSessionHasErrors('iban');
        Http::assertNothingSent();

        $est->update(['legal_id_number' => '1000000008']);
        $this->submit()->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $r) => $r['reqIBANValidation'][0]['identitynumber'] === '1000000008');
    }

    public function test_same_verified_iban_is_not_rechecked_and_attempts_are_limited(): void
    {
        config(['iban.attempts_per_hour' => 2]);
        $this->fakeProvider(1);
        $this->submit()->assertSessionHasNoErrors();
        $this->submit(['holder' => 'مؤسسة سبيل', 'certificate' => null])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->ibanCalls());

        $this->fakeProvider(0);
        $this->submit(['iban' => 'SA4420000001234567891234'])->assertSessionHasErrors('iban');
        $this->submit(['iban' => 'SA4420000001234567891234'])->assertSessionHasErrors(['iban' => __('تجاوزت عدد محاولات التحقق من الآيبان. حاول بعد :min دقيقة.', ['min' => 60])]);
    }

    public function test_disabled_verification_keeps_the_manual_review_and_mock_mode_succeeds(): void
    {
        IbanVerification::save('off', []);
        $this->submit()->assertSessionHasNoErrors();
        $this->assertNull(StorePayoutAccount::sole()->verify_status);
        Http::assertNothingSent();

        IbanVerification::save('mock', []);
        $this->submit(['iban' => 'SA4420000001234567891234'])->assertSessionHasNoErrors();
        $this->assertSame(['verified', $this->owner->establishment->name], [StorePayoutAccount::sole()->verify_status, StorePayoutAccount::sole()->verify_name]);
        // الاعتماد الآلي يسجّل المنشأة لدى بوابة لفين (محاكيها، TAS-3546)، ولا يُسأل مزوّد الآيبان
        $this->assertSame([], $this->ibanCalls());
    }

    public function test_bank_name_matching_ignores_hamza_ta_marbuta_and_legal_words(): void
    {
        $acc = new StorePayoutAccount(['holder' => 'مؤسسة سبيل للتجارة', 'verify_name' => 'شركة سَبيل']);
        $acc->setRelation('establishment', $this->owner->establishment);
        $this->assertTrue($acc->bankNameMatches());
        $acc->verify_name = 'محمد أحمد';
        $this->assertFalse($acc->bankNameMatches());
        $acc->verify_name = null;
        $this->assertNull($acc->bankNameMatches());
    }

    public function test_platform_saves_settings_and_runs_a_test_check(): void
    {
        $this->fakeProvider(1);
        $admin = $this->actingAs($this->admin, 'platform');
        $admin->put(route('admin.iban-verification.update'), ['mode' => 'live', 'iv' => ['base_url' => 'http://insecure.test']])->assertSessionHasErrors('iv.base_url');
        $admin->put(route('admin.iban-verification.update'), ['mode' => 'live', 'iv' => ['app_id' => 'app-2', 'app_key' => '']])->assertSessionHasNoErrors();
        $this->assertSame('app-2', IbanVerification::value('app_id'));
        $this->assertSame('secret-key', IbanVerification::value('app_key'), 'الحقل الفارغ يبقي المفتاح المحفوظ');

        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => '7001234567'])->assertSessionHas('iv_check.status', 'verified');
        $admin->get(route('admin.iban-verification.edit'))->assertOk()->assertSee('data-iban-verify="live"', false)->assertSee('data-last-check="ok"', false)->assertDontSee('secret-key');
        $admin->get(route('admin.store-payments.index', ['tab' => 'settings']))->assertOk()->assertSee(route('admin.iban-verification.edit'));
        $admin->get('/admin/store-payments/iban-verification')->assertRedirect('/admin/iban-verification');

        // BUG-3833: رد status 1 ومعه خطأ يبقى غير متحقق (كباك إند لفين)، لكن نص المزوّد يظهر للمنصة بدل «status 1» وحده
        $this->fakeProvider(1, error: 'Identity not matched');
        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => '7001234567'])
            ->assertSessionHas('iv_check.status', 'unavailable')->assertSessionHas('iv_check.note', 'status 1 — Identity not matched');
        $admin->get(route('admin.iban-verification.edit'))->assertSee('status 1 — Identity not matched');
    }

    public function test_platform_test_check_accepts_a_freelance_document_and_limits_attempts_with_a_message(): void
    {
        $this->fakeProvider(1);
        $admin = $this->actingAs($this->admin, 'platform');
        $est = $this->owner->establishment;
        $est->update(['legal_type' => 'freelance', 'freelance_number' => 'FL-393289609', 'legal_id_number' => '1000000008']);

        // BUG-3833: رقم وثيقة العمل الحر يُتحقق بهوية صاحبها المحفوظة، ويظهر عبر أي رقم
        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => 'fl-393289609'])
            ->assertSessionHasNoErrors()->assertSessionHas('iv_check.status', 'verified');
        Http::assertSent(fn (Request $r) => $r['reqIBANValidation'][0]['identitynumber'] === '1000000008');
        $admin->get(route('admin.iban-verification.edit'))->assertSee('data-iv-via', false)->assertSee('FL-393289609')->assertSee('0008')->assertDontSee('1000000008');

        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => 'FL-111111111'])->assertSessionHasErrors('identity');
        $est->update(['legal_id_number' => null]);
        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => 'FL-393289609'])->assertSessionHasErrors('identity');
        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => 'abc'])->assertSessionHasErrors('identity');

        // الحد رسالة في الصفحة لا صفحة 429، والمحاولة المرفوضة محليًا لا تُحسب
        for ($i = 1; $i < IbanVerificationController::TEST_PER_MINUTE; $i++) {
            $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => '7001234567'])->assertRedirect();
        }
        $admin->post(route('admin.iban-verification.test'), ['iban' => self::IBAN, 'identity' => '7001234567'])
            ->assertRedirect(route('admin.iban-verification.edit'))->assertSessionHas('error')->assertSessionMissing('iv_check');
    }
}
