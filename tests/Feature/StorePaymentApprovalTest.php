<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\LfeenPayMerchant;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\StorePaymentReview;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Notifications\StorePaymentDecision;
use App\Payments\LfeenPayments\Settings;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** الدفع الإلكتروني بحساب المنصة: يعمل باكتمال البيانات، والمنصة تراجعه لاحقًا وتوقفه (TAS-2774، وTAS-3500) */
class StorePaymentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'approve-shop', 'name' => 'متجر الاعتماد', 'is_active' => true, 'pickup' => true, 'delivery' => true,
            'addons' => ['store_online_payment', 'store_bnpl']]);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        $this->admin = PlatformAdmin::query()->firstOrFail();
    }

    private function setPayoutAccount(): void
    {
        Storage::fake('local');
        $this->actingAs($this->owner)->put(route('payout-account.update'), ['iban' => 'SA0380000000608010167519', 'holder' => 'سبيل', 'certificate' => UploadedFile::fake()->create('iban.pdf', 40, 'application/pdf')])->assertSessionHasNoErrors();
    }

    private function review(string $action, ?string $reason = null)
    {
        return $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.review', $this->store), ['action' => $action, 'reason' => $reason]);
    }

    public function test_platform_payments_work_as_soon_as_the_data_is_complete_without_waiting(): void
    {
        $payments = app(StorePayments::class);
        $this->assertSame([], $payments->methods($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية')->assertDontSee('قسّمها على');
        // يظهر للتاجر ما ينقص فقط، بلا طلب اعتماد ولا رسالة انتظار
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-approval-box="missing"', false)->assertSee('أكمل ما ينقص ليعمل الدفع بحساب المنصة')->assertSee('حساب التسوية: الآيبان وشهادته')
            ->assertDontSee('data-approval-request', false)->assertDontSee('قيد المراجعة');
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasErrors('approval');
        $this->assertNull($this->store->fresh()->payments_status);

        Notification::fake();
        $this->setPayoutAccount();
        $this->assertContains('card', $payments->methods($this->store->fresh()));
        $this->store->refresh();
        $this->assertSame('active', $this->store->payments_status);
        $this->assertSame(['activated'], $this->store->paymentReviews()->pluck('action')->all());
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('البطاقات البنكية');
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-approval-box="live"', false)->assertSee('الدفع بحساب المنصة يعمل لعملائك');
        $this->assertSame(1, StorePaymentReview::count()); // التفعيل يُسجَّل مرة واحدة

        // المراجعة اللاحقة في لوحة المنصة: يعمل، واعتماده يثبّته
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()
            ->assertSee('data-approval="'.$this->store->public_id.'"', false)->assertSee('SA03 8000 0000 6080 1016 7519')->assertSee('data-approvals-count', false)
            ->assertSee('يعمل، بانتظار المراجعة اللاحقة')->assertSee('data-suspend', false);
        $this->review('approved')->assertSessionHasNoErrors();
        $this->assertSame('approved', $this->store->fresh()->payments_status);
        $this->assertContains('card', $payments->methods($this->store->fresh()));
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'approved');
    }

    public function test_a_missing_unified_number_or_rejected_payout_account_keeps_it_off(): void
    {
        $this->setPayoutAccount();
        $est = $this->owner->establishment;
        $est->update(['legal_type' => 'company', 'cr_number' => null]);
        $this->store->update(['payments_status' => null]);
        $payments = app(StorePayments::class);
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('الرقم الموحد للمنشأة (10 أرقام)');

        $est->update(['cr_number' => '7001234567']);
        StorePayoutAccount::query()->update(['status' => 'rejected', 'reason' => 'الشهادة غير واضحة']);
        $this->store->update(['payments_status' => null]);
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('حساب تسوية صحيح بدل المرفوض');

        StorePayoutAccount::query()->update(['status' => 'pending', 'reason' => null]);
        $this->assertContains('card', $payments->methods($this->store->fresh()));
    }

    public function test_suspension_stops_it_at_once_and_only_the_platform_restarts_it(): void
    {
        $this->setPayoutAccount();
        $payments = app(StorePayments::class);
        $this->assertContains('card', $payments->methods($this->store->fresh()));
        Notification::fake();

        $this->review('suspended')->assertSessionHasErrors('reason');
        $this->review('suspended', 'شكاوى متكررة من العملاء')->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame('suspended', $this->store->payments_status);
        $this->assertSame([], $payments->methods($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية');
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'suspended' && str_contains($n->body(), 'شكاوى متكررة'));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('أوقفت المنصة الدفع الإلكتروني بحسابها')->assertSee('شكاوى متكررة من العملاء')->assertSee('طلب إعادة التشغيل');

        // طلب التاجر لا يعيده وحده: ينتظر قرار المنصة
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame(['pending', null], [$this->store->payments_status, $this->store->payments_reason]);
        $this->assertSame([], $payments->methods($this->store));
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasErrors('approval'); // لا طلب مكرر

        $this->review('rejected')->assertSessionHasErrors('reason');
        $this->review('rejected', 'لم تُعالج الشكاوى')->assertSessionHasNoErrors();
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->review('approved')->assertSessionHasNoErrors();
        $this->assertContains('card', $payments->methods($this->store->fresh()));
        $this->assertSame(['activated', 'suspended', 'requested', 'rejected', 'requested', 'approved'], $this->store->paymentReviews()->orderBy('id')->pluck('action')->all());
    }

    public function test_old_pending_requests_become_automatic(): void
    {
        $this->setPayoutAccount();
        $this->store->update(['payments_status' => 'pending']);
        $this->assertSame([], app(StorePayments::class)->methods($this->store->fresh()));
        (require database_path('migrations/2027_04_10_000000_activate_pending_store_payments.php'))->up();
        $this->assertContains('card', app(StorePayments::class)->methods($this->store->fresh()));
        $this->assertSame('active', $this->store->fresh()->payments_status);
    }

    public function test_the_store_own_account_does_not_need_platform_approval(): void
    {
        $this->store->update(['payment_settings' => ['tabby' => ['on' => true, 'mode' => 'own', 'live' => false, 'secret_key' => 'sk_test_x', 'public_key' => 'pk_test_x', 'merchant_code' => 'SHOP']]]);
        $payments = app(StorePayments::class);
        $this->assertTrue($payments->allowed($this->store, 'tabby'));
        $this->assertFalse($payments->allowed($this->store, 'card'));
        $this->assertContains('tabby', $payments->methods($this->store));
        $this->assertNotContains('card', $payments->methods($this->store));
    }

    public function test_only_the_owner_requests_a_restart_and_the_decision_notification_opens_the_payments_section(): void
    {
        $this->setPayoutAccount();
        $this->store->update(['payments_status' => 'suspended', 'payments_reason' => 'x']);
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->first();
        if ($cashier) {
            $this->actingAs($cashier)->post(route('online-stores.payments.approval', $this->store))->assertForbidden();
        }
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->review('approved')->assertSessionHasNoErrors();
        $n = $this->owner->notifications()->latest()->firstOrFail();
        $this->assertSame('store_payments', $n->data['ref_type']);
        $this->actingAs($this->owner)->get(route('my-notifications.open', $n->id))->assertRedirect(route('online-stores.payments', $this->store));
    }

    public function test_with_lfeen_collection_platform_payments_wait_for_the_store_to_be_active_at_lfeen(): void
    {
        // BUG-4211: التحصيل عبر لفين مفعّل، وHyperPay بحساب المنصة جاهز، والمنشأة لم تُفعَّل لدى لفين بعد
        config(['lfeenpay.mode' => 'mock', 'lfeenpay.client_id' => null, 'lfeenpay.client_secret' => null, 'lfeenpay.scope' => null]);
        Settings::save(null, [], [], true);
        $payments = app(StorePayments::class);
        $this->setPayoutAccount();
        $this->assertSame('pending', StorePayoutAccount::query()->value('status'));
        $this->store->refresh();
        $this->assertSame([], $payments->methods($this->store));
        $this->assertNull($this->store->payments_status); // لا يُسجَّل «يعمل» ولا يُبلَّغ قسم المدفوعات قبل أن يعمل فعلًا
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية')->assertDontSee('قسّمها على');
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-approval-box="missing"', false)->assertSee('الدفع بحساب المنصة بانتظار التفعيل')
            ->assertSee('اعتماد المنصة لحساب التسوية (قيد المراجعة)')->assertSee('بانتظار التفعيل')
            ->assertDontSee('يعمل لعملائك')->assertDontSee('data-approval-next', false)
            ->assertSeeInOrder(['data-pay-row="card"', 'بانتظار التفعيل', 'data-pay-row="tabby"', 'بانتظار التفعيل', 'data-pay-row="tamara"', 'بانتظار التفعيل'], false);

        // بلا بريد للمالك: خطوة بيد التاجر وزر يفتحها
        $this->owner->forceFill(['email' => ''])->saveQuietly();
        $this->actingAs($this->owner->fresh())->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('بريد المالك')->assertSee('data-approval-next', false)->assertSee(route('me.account'), false)->assertSee('أكمل التفعيل');
        $this->owner->forceFill(['email' => 'admin@sabeel.test'])->saveQuietly();

        // اعتمدت المنصة الحساب: يبقى التسجيل لدى لفين (آليًا)، ثم تفعيلها
        StorePayoutAccount::query()->update(['status' => 'approved']);
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('التسجيل في LFEEN Pay (تلقائي خلال ساعة)');
        // رفضت لفين التسجيل (كما في «هاء»: cr_number لمنشأة عمل حر): يرى التاجر أن المنصة تتابعه، بلا تفاصيل فنية
        LfeenPayMerchant::create(['establishment_id' => $this->owner->establishment_id, 'mode' => 'mock', 'reference' => 'est_test',
            'last_error' => ['at' => now()->toIso8601String(), 'code' => 'parameter_invalid', 'param' => 'cr_number', 'message' => 'cr_number must be 10 digits.', 'request_id' => 'req_1']]);
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('رفضت لفين التسجيل، والمنصة تتابعه معها')->assertDontSee('cr_number must be 10 digits.');
        LfeenPayMerchant::query()->update(['merchant_id' => 'mer_pending4211', 'status' => 'pending_review', 'last_error' => null]);
        $this->assertSame([], $payments->methods($this->store->fresh()));
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()->assertSee('تفعيل LFEEN Pay لدى لفين: قيد التفعيل لدى لفين');

        // فعّلتها لفين: البطاقات عبر لفين وتابي وتمارا بحساب المنصة، والصفحة تقول إنها تعمل
        $id = 'mer_'.strtolower(str()->random(16));
        $caps = array_fill_keys(['card', 'mada', 'apple_pay'], 'active');
        Cache::forever('lfeenpay:mock:m:'.$id, ['id' => $id, 'client' => config('lfeenpay.mock.client_id'), 'reference' => 'est_test', 'status' => 'active',
            'capabilities' => $caps, 'limits' => ['per_transaction' => 5_000_000], 'documents' => [], 'domains' => [], 'stale' => [], 'iban' => 'SA0380000000608010167519', 'legal_name' => 'Test']);
        LfeenPayMerchant::query()->update(['merchant_id' => $id, 'status' => 'active', 'capabilities' => $caps]);
        $this->store->refresh();
        $this->assertSame(['card', 'tabby', 'tamara'], $payments->methods($this->store));
        $this->assertTrue($payments->viaLfeen($this->store, 'card'));
        $this->assertSame('active', $this->store->fresh()->payments_status);
        $this->actingAs($this->owner)->get(route('online-stores.payments', $this->store))->assertOk()
            ->assertSee('data-approval-box="live"', false)->assertSee('الدفع بحساب المنصة يعمل لعملائك')->assertDontSee('data-approval-step', false);

        // منشأة مفعّلة لدى لفين بلا قدرة البطاقات: لا تمر البطاقات بحساب المنصة مباشرة
        LfeenPayMerchant::query()->update(['capabilities' => ['card' => 'inactive', 'mada' => 'inactive', 'apple_pay' => 'inactive']]);
        $this->assertSame(['tabby', 'tamara'], $payments->methods($this->store->fresh()));
    }
}
