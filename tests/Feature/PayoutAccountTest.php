<?php

namespace Tests\Feature;

use App\Models\FinancialAccount;
use App\Models\PlatformAdmin;
use App\Models\StorePayout;
use App\Models\StorePayoutAccount;
use App\Models\StoreWalletEntry;
use App\Models\User;
use App\Notifications\PayoutAccountDecision;
use App\Services\StorePayments;
use App\Support\Iban;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** حساب التسوية للمدفوعات الإلكترونية في «بيانات المنشأة» بمراجعة المنصة (TAS-2953) */
class PayoutAccountTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'SA0380000000608010167519';

    private User $owner;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->admin = PlatformAdmin::query()->firstOrFail();
    }

    private function submit(array $data = [])
    {
        return $this->actingAs($this->owner)->put(route('payout-account.update'), $data + [
            'iban' => 'sa03 8000 0000 6080 1016 7519', 'holder' => $this->owner->establishment->name,
            'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ]);
    }

    private function decide(string $action, ?string $reason = null)
    {
        return $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => $action, 'reason' => $reason]);
    }

    private function availableBalance(float $amount = 150): void
    {
        StoreWalletEntry::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'payment', 'amount' => $amount, 'available_at' => now()->subDay()]);
    }

    public function test_iban_check_digits_and_bank(): void
    {
        $this->assertTrue(Iban::valid(self::IBAN));
        $this->assertTrue(Iban::valid('sa03 8000 0000 6080 1016 7519'));
        $this->assertFalse(Iban::valid('SA0480000000608010167519'), 'خانة فحص خاطئة');
        $this->assertFalse(Iban::valid('SA038000000060801016751'), 'طول ناقص');
        $this->assertFalse(Iban::valid('AE070331234567890123456'));
        $this->assertSame('مصرف الراجحي', Iban::bank(self::IBAN));
        $this->assertSame('SA03 8000 0000 6080 1016 7519', Iban::format(self::IBAN));
    }

    public function test_owner_submits_an_account_that_waits_for_review_and_gets_no_payout_until_approved(): void
    {
        $this->availableBalance();
        $this->submit()->assertSessionHasNoErrors();

        $acc = StorePayoutAccount::sole();
        $this->assertSame([self::IBAN, 'مصرف الراجحي', 'pending'], [$acc->iban, $acc->bank_name, $acc->status]);
        $this->assertTrue($acc->holderMatches());
        Storage::disk('local')->assertExists($acc->certificate_path);
        // يُربط بحساب بنكي في دفاتر المنشأة بالآيبان نفسه
        $this->assertSame(self::IBAN, FinancialAccount::findOrFail($acc->financial_account_id)->iban);

        $this->assertNull(StorePayments::payoutAccount($this->owner->establishment_id));
        $this->assertSame(0, app(StorePayments::class)->preparePayouts());

        $this->decide('approve')->assertSessionHasNoErrors();
        $this->assertSame('approved', $acc->fresh()->status);
        $this->assertSame(1, app(StorePayments::class)->preparePayouts());
        $payout = StorePayout::sole();
        $this->assertSame([self::IBAN, 'مصرف الراجحي', $this->owner->establishment->name], [$payout->iban, $payout->bank_name, $payout->holder]);
    }

    public function test_validation_invalid_iban_and_missing_certificate(): void
    {
        $this->submit(['iban' => 'SA0480000000608010167519'])->assertSessionHasErrors('iban');
        $this->submit(['certificate' => null])->assertSessionHasErrors('certificate');
        $this->submit(['certificate' => UploadedFile::fake()->create('x.exe', 10)])->assertSessionHasErrors('certificate');
        $this->assertSame(0, StorePayoutAccount::count());
    }

    public function test_changing_the_account_returns_it_to_review_and_same_data_does_not(): void
    {
        $this->submit();
        $this->decide('approve');
        $acc = StorePayoutAccount::sole();

        // الحفظ بلا تغيير (بلا شهادة جديدة) يبقيه معتمدًا
        $this->submit(['certificate' => null])->assertSessionHasNoErrors();
        $this->assertSame('approved', $acc->fresh()->status);

        // آيبان آخر (البنك الأهلي): يعود إلى المراجعة، والشهادة السابقة تكفي إن لم تُرفق جديدة
        $other = 'SA4210000001234567890123';
        $this->assertTrue(Iban::valid($other));
        $this->submit(['iban' => $other, 'certificate' => null])->assertSessionHasNoErrors();
        $acc->refresh();
        $this->assertSame(['pending', 'البنك الأهلي السعودي'], [$acc->status, $acc->bank_name]);
        $this->assertNull(StorePayments::payoutAccount($this->owner->establishment_id));
        $this->assertSame(2, FinancialAccount::where('establishment_id', $this->owner->establishment_id)->whereIn('iban', [self::IBAN, $other])->count());
    }

    public function test_reject_needs_a_reason_and_notifies_the_owner(): void
    {
        Notification::fake();
        $this->submit();
        $this->decide('reject')->assertSessionHasErrors('reason');
        $this->decide('reject', 'الاسم في الشهادة لا يطابق السجل')->assertSessionHasNoErrors();
        $acc = StorePayoutAccount::sole();
        $this->assertSame(['rejected', 'الاسم في الشهادة لا يطابق السجل'], [$acc->status, $acc->reason]);
        Notification::assertSentTo($this->owner, PayoutAccountDecision::class);

        $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('id="payout-account"', false)->assertSee('الاسم في الشهادة لا يطابق السجل')->assertSee('SA03 8000 0000 6080 1016 7519');
        // التصحيح يعيده إلى المراجعة ويمسح السبب
        $this->submit(['holder' => 'شركة سبيل التجارية'])->assertSessionHasNoErrors();
        $this->assertSame(['pending', null], [$acc->fresh()->status, $acc->fresh()->reason]);
    }

    public function test_the_bell_shows_the_decision_in_the_reader_language_not_the_sender_language(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        app()->setLocale('ar');
        $this->decide('approve')->assertSessionHasNoErrors();
        $n = $this->owner->notifications()->firstOrFail();
        $this->assertSame('اعتُمد حساب التسوية SA03 8000 0000 6080 1016 7519', $n->data['title']);
        $this->assertSame('Settlement account SA03 8000 0000 6080 1016 7519 approved', $n->data['i18n']['en']['title']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner)->post('/locale', ['locale' => 'en']);
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Settlement account SA03 8000 0000 6080 1016 7519 approved')->assertDontSee('اعتُمد حساب التسوية');

        $this->app['auth']->forgetGuards();
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $this->withHeader('Accept-Language', 'en')->getJson('/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.title', 'Settlement account SA03 8000 0000 6080 1016 7519 approved');

        // إشعار قديم بلا i18n يُعرض كما حُفظ
        $n->update(['data' => array_diff_key($n->data, ['i18n' => 1])]);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.title', 'اعتُمد حساب التسوية SA03 8000 0000 6080 1016 7519');
    }

    public function test_pages_permissions_and_certificates(): void
    {
        $this->submit();
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()->assertSee('data-payout-account', false)->assertSee('بانتظار مراجعة المنصة');
        $this->actingAs($this->owner)->get(route('payout-account.certificate'))->assertOk()->assertHeader('content-disposition');
        $this->assertStringStartsWith('inline', $this->actingAs($this->owner)->get(route('payout-account.certificate'))->headers->get('content-disposition'));
        // الشهادة تُعرض معاينةً في الصفحة نفسها (Hassan #103-ب)
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertSee('data-preview data-preview-title="'.__('شهادة الآيبان').'"', false);

        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->actingAs($cashier)->put(route('payout-account.update'), ['iban' => self::IBAN, 'holder' => 'x'])->assertForbidden();

        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()
            ->assertSee('data-accounts', false)->assertSee('SA03 8000 0000 6080 1016 7519')->assertSee('يطابق اسم المنشأة');
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.account.certificate', $this->owner->establishment))->assertOk();
        $this->actingAs($this->admin, 'platform')->get(route('admin.dashboard'))->assertOk()->assertSee('حسابات تسوية تنتظر المراجعة');
    }
    /** شهادة مسجّلة وملفها غير موجود في التخزين: لا يظهر رابط يرد 404، وتظهر «الملف غير متوفر»، ويُطلب من التاجر رفعها من جديد */
    public function test_missing_certificate_file_shows_no_broken_link_and_asks_for_a_new_one(): void
    {
        $this->submit();
        $acc = StorePayoutAccount::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        Storage::disk('local')->delete($acc->certificate_path);

        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()
            ->assertSee('data-certificate-missing', false)->assertSee('الملف غير متوفر')
            ->assertDontSee(route('admin.store-payments.account.certificate', $this->owner->establishment), false);
        $this->actingAs($this->owner)->get(route('online-stores.payouts'))->assertOk()
            ->assertSee('data-certificate-missing', false)->assertDontSee(route('payout-account.certificate'), false);

        // الحفظ بلا شهادة جديدة يُرفض، ومعها يُقبل ويعود الرابط
        $this->submit(['holder' => 'مؤسسة أخرى', 'certificate' => null])->assertSessionHasErrors('certificate');
        $this->submit(['holder' => 'مؤسسة أخرى'])->assertSessionHasNoErrors();
        $this->assertTrue($acc->refresh()->hasCertificate());
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.account.certificate', $this->owner->establishment))->assertOk();
    }
}
