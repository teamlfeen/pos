<?php

namespace Tests\Feature;

use App\Models\IbanManualReview;
use App\Models\IbanVerificationAttempt;
use App\Models\PlatformAdmin;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Notifications\PayoutAccountDecision;
use App\Notifications\PlatformEvent;
use App\Payments\IbanVerification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** التحقق اليدوي من الآيبان بعد فشل التحقق الآلي مرتين (TAS-3629) */
class IbanManualVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const IBAN = 'SA0380000000608010167519';

    private User $owner;

    private PlatformAdmin $admin;

    private mixed $reply = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        Notification::fake();
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::query()->firstOrFail();
        $this->owner->establishment->update(['legal_type' => 'company', 'cr_number' => '7001234567']);
        IbanVerification::save('live', ['base_url' => 'https://viban.test', 'endpoint' => '/api/validate', 'app_id' => 'app-1', 'app_key' => 'secret-key']);
        Http::fake(['https://viban.test/*' => fn () => $this->reply]);
    }

    private function bank(int $status, ?string $name = null, string $error = ''): void
    {
        $this->reply = Http::response([['iban' => self::IBAN, 'beneficiaryName' => $name, 'status' => $status, 'error' => $error, 'bank' => ['bankName' => 'Al Rajhi Bank', 'bankIdentifier' => '80']]]);
    }

    private function submit(array $data = [])
    {
        return $this->actingAs($this->owner)->put(route('payout-account.update'), $data + [
            'iban' => self::IBAN, 'holder' => $this->owner->establishment->name,
            'certificate' => UploadedFile::fake()->create('iban.pdf', 30, 'application/pdf'),
        ]);
    }

    /** فشلان: رفض البنك ثم تعذّر الخدمة → قيد التحقق اليدوي وطلب في لوحة المنصة */
    private function twoFailures(): IbanManualReview
    {
        $this->bank(0, null, 'IBAN does not belong to identity');
        $this->submit()->assertSessionHasErrors('iban');
        $this->assertStringContainsString('للتحقق اليدوي', session('errors')->first('iban'));
        $this->assertSame(0, StorePayoutAccount::count());
        $this->assertSame(0, IbanManualReview::count());

        $this->reply = Http::response('gateway timeout', 504);
        $this->submit()->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, 'للتحقق اليدوي'));

        return IbanManualReview::sole();
    }

    public function test_two_failed_attempts_open_a_manual_review_and_stop_automatic_checks(): void
    {
        $review = $this->twoFailures();
        $acc = StorePayoutAccount::sole();
        $this->assertSame(['pending', 'manual_review'], [$acc->status, $acc->verify_status]);
        $this->assertSame(['pending', self::IBAN, '7001234567'], [$review->status, $review->iban, $review->identity]);
        $this->assertSame(['mismatch', 'unavailable'], $review->attempts->pluck('status')->all());
        $this->assertSame('http 504', $review->attempts[1]->note);
        Notification::assertSentTo(PlatformAdmin::query()->where('is_active', true)->get()->filter->hasFullAccess()->first(),
            PlatformEvent::class, fn ($n) => $n->subject === 'طلب تحقق يدوي من الآيبان' && collect($n->lines)->contains(fn ($l) => str_contains($l, 'المحاولة 2')));

        // لا محاولة آلية جديدة، ولا خطوة على التاجر
        $calls = count(Http::recorded());
        $this->submit(['certificate' => null])->assertSessionHasNoErrors();
        $this->assertCount($calls, Http::recorded());
        $this->assertSame(1, IbanManualReview::count());
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()
            ->assertSee('data-payout-verify="manual_review"', false)->assertSee('data-payout-manual', false)->assertSee('قيد التحقق اليدوي من فريق المنصة');

        // لوحة المنصة: الطلب بمحاولاته، والاعتماد العادي للحساب ممنوع حتى القرار اليدوي
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()
            ->assertSee('data-review="'.$review->public_id.'"', false)->assertSee('data-attempt="mismatch"', false)->assertSee('data-attempt="unavailable"', false)
            ->assertSee('IBAN does not belong to identity')->assertSee('data-approve-review', false)->assertSee('data-manual-count', false);
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'accounts']))->assertOk()
            ->assertSee('data-open-manual', false)->assertDontSee('data-approve-account', false);
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account', $this->owner->establishment), ['action' => 'approve'])->assertSessionHasErrors('action');
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.account.verify', $this->owner->establishment))->assertSessionHasErrors('verify');
    }

    public function test_one_failure_then_success_does_not_open_a_review(): void
    {
        $this->reply = Http::response('gateway timeout', 504);
        $this->submit()->assertSessionHasNoErrors();
        $this->assertSame('unavailable', StorePayoutAccount::sole()->verify_status);
        $this->bank(1, 'شركة لفين للتجارة');
        $this->submit(['certificate' => null])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'verified'], [StorePayoutAccount::sole()->status, StorePayoutAccount::sole()->verify_status]);
        $this->assertSame(0, IbanManualReview::count());
        $this->assertSame(2, IbanVerificationAttempt::count());
    }

    public function test_platform_approves_the_review_and_the_iban_is_manually_verified(): void
    {
        $review = $this->twoFailures();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.iban-review', $review), ['action' => 'approve'])->assertSessionHasNoErrors();

        $review->refresh();
        $acc = StorePayoutAccount::sole();
        $this->assertSame(['approved', $this->admin->id], [$review->status, $review->decided_by]);
        $this->assertNotNull($review->decided_at);
        $this->assertSame(['approved', 'manual', $this->admin->id], [$acc->status, $acc->verify_status, $acc->reviewed_by]);
        $this->assertTrue($acc->ibanTrusted());
        Notification::assertSentTo($this->owner, PayoutAccountDecision::class, fn ($n) => str_contains($n->body(), 'يدويًا'));

        // قرار واحد فقط، والسجل يظهر في اللوحة
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.iban-review', $review), ['action' => 'reject', 'reason' => 'x'])->assertSessionHasErrors('action');
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index', ['tab' => 'manual']))->assertOk()
            ->assertSee('data-decision', false)->assertSee($this->admin->name)->assertDontSee('data-approve-review', false);
        // الموثّق يدويًا لا يُعاد التحقق الآلي منه عند تعديل الاسم
        $calls = count(Http::recorded());
        $this->submit(['holder' => 'مؤسسة لفين', 'certificate' => null])->assertSessionHasNoErrors();
        $this->assertCount($calls, Http::recorded());
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee('وثّق فريق المنصة الآيبان يدويًا');
    }

    public function test_platform_rejects_with_a_reason_and_the_merchant_gets_a_new_attempt(): void
    {
        $review = $this->twoFailures();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.iban-review', $review), ['action' => 'reject'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.iban-review', $review), ['action' => 'reject', 'reason' => 'الشهادة لحساب شخصي'])->assertSessionHasNoErrors();

        $acc = StorePayoutAccount::sole();
        $this->assertSame(['rejected', 'الشهادة لحساب شخصي', null], [$acc->status, $acc->reason, $acc->verify_status]);
        $this->assertSame(['rejected', 'الشهادة لحساب شخصي'], [$review->fresh()->status, $review->fresh()->reason]);
        Notification::assertSentTo($this->owner, PayoutAccountDecision::class, fn ($n) => str_contains($n->body(), 'الشهادة لحساب شخصي'));
        $this->actingAs($this->owner)->get(route('structure'))->assertOk()->assertSee('data-payout-reason', false)->assertSee('الشهادة لحساب شخصي');

        // محاولة جديدة: تُعد من الصفر، والبنك يؤكد الآن فيعود الحساب ويُعتمد آليًا
        $this->bank(1, 'شركة لفين للتجارة');
        $this->submit(['certificate' => null])->assertSessionHasNoErrors();
        $this->assertSame(['approved', 'verified'], [$acc->fresh()->status, $acc->fresh()->verify_status]);
        $this->assertSame(1, IbanManualReview::count());
    }

    public function test_rejected_review_counts_failures_again_and_a_new_iban_cancels_the_open_review(): void
    {
        $review = $this->twoFailures();
        $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.iban-review', $review), ['action' => 'reject', 'reason' => 'أرفق شهادة أوضح']);

        // فشل واحد بعد الرفض لا يفتح طلبًا، والثاني يفتح طلبًا جديدًا بمحاولتيه فقط
        $this->bank(0);
        $this->submit()->assertSessionHasErrors('iban');
        $this->assertSame(1, IbanManualReview::count());
        $this->submit()->assertSessionHasNoErrors();
        $second = IbanManualReview::query()->latest('id')->first();
        $this->assertNotSame($review->id, $second->id);
        $this->assertCount(2, $second->attempts);
        $this->assertSame(['pending', 'manual_review'], [StorePayoutAccount::sole()->status, StorePayoutAccount::sole()->verify_status]);

        // آيبان آخر يُلغي الطلب المفتوح ويُتحقق منه آليًا
        $this->bank(1, 'شركة لفين للتجارة');
        $this->submit(['iban' => 'SA4420000001234567891234'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertSame(['approved', 'verified'], [StorePayoutAccount::sole()->status, StorePayoutAccount::sole()->verify_status]);
    }
}
