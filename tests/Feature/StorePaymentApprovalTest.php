<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\StorePaymentReview;
use App\Models\User;
use App\Notifications\StorePaymentDecision;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** اعتماد المتجر من المنصة قبل الدفع الإلكتروني بحسابها (TAS-2774) */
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
        $bank = FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'bank', 'name' => 'الراجحي', 'iban' => 'SA0380000000608010167519', 'is_active' => true, 'all_branches' => true]);
        $this->actingAs($this->owner)->put(route('online-stores.wallet.account'), ['account_id' => $bank->id])->assertSessionHasNoErrors();
    }

    private function review(string $action, ?string $reason = null)
    {
        return $this->actingAs($this->admin, 'platform')->post(route('admin.store-payments.review', $this->store), ['action' => $action, 'reason' => $reason]);
    }

    public function test_platform_payments_stay_hidden_until_the_platform_approves_the_store(): void
    {
        $payments = app(StorePayments::class);
        $this->assertSame([], $payments->methods($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية')->assertDontSee('قسّمها على');
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()
            ->assertSee('data-approval-box="none"', false)->assertSee('يحتاج اعتماد المنصة')->assertSee('حدّد الحساب البنكي لاستلام التسويات أولًا');

        // بلا حساب تسوية لا يُقبل الطلب
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasErrors('approval');
        $this->assertNull($this->store->fresh()->payments_status);

        $this->setPayoutAccount();
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame('pending', $this->store->payments_status);
        $this->assertSame([], $payments->methods($this->store));
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasErrors('approval'); // لا طلب مكرر
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()->assertSee('طلب الاعتماد قيد المراجعة لدى المنصة')->assertSee('بانتظار اعتماد المنصة');

        // لوحة المنصة: الطلب ببياناته
        $this->actingAs($this->admin, 'platform')->get(route('admin.store-payments.index'))->assertOk()
            ->assertSee('data-approval="'.$this->store->public_id.'"', false)->assertSee('SA0380000000608010167519')->assertSee('data-approvals-count', false)->assertSee('الطرق بحساب المنصة');

        Notification::fake();
        $this->review('approved')->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame('approved', $this->store->payments_status);
        $this->assertContains('card', $payments->methods($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertSee('البطاقات البنكية');
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'approved');
        $this->assertSame(['requested', 'approved'], $this->store->paymentReviews()->orderBy('id')->pluck('action')->all());
    }

    public function test_rejection_needs_a_reason_and_lets_the_merchant_request_again(): void
    {
        $this->setPayoutAccount();
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        Notification::fake();
        $this->review('rejected')->assertSessionHasErrors('reason');
        $this->review('rejected', 'أضف السجل التجاري في بيانات المنشأة')->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame(['rejected', 'أضف السجل التجاري في بيانات المنشأة'], [$this->store->payments_status, $this->store->payments_reason]);
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'rejected' && str_contains($n->body(), 'أضف السجل التجاري'));
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()
            ->assertSee('لم تعتمد المنصة طلبك')->assertSee('أضف السجل التجاري في بيانات المنشأة')->assertSee('إعادة طلب الاعتماد');
        $this->review('suspended', 'x')->assertSessionHasErrors('action'); // لا إيقاف لمتجر غير معتمد

        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->assertSame('pending', $this->store->fresh()->payments_status);
        $this->assertNull($this->store->fresh()->payments_reason);
    }

    public function test_suspension_stops_platform_payments_at_once_and_keeps_cash_on_delivery(): void
    {
        $this->store->update(['payments_status' => 'approved']);
        $payments = app(StorePayments::class);
        $this->assertContains('card', $payments->methods($this->store));

        $this->review('suspended', 'شكاوى متكررة من العملاء')->assertSessionHasNoErrors();
        $this->store->refresh();
        $this->assertSame('suspended', $this->store->payments_status);
        $this->assertSame([], $payments->methods($this->store));
        $this->get(route('store.checkout', $this->store->slug))->assertOk()->assertDontSee('البطاقات البنكية');
        $this->actingAs($this->owner)->get(route('online-stores.addons', $this->store))->assertOk()->assertSee('أوقفت المنصة الدفع الإلكتروني في متجرك')->assertSee('شكاوى متكررة من العملاء');
        $this->assertSame(1, StorePaymentReview::where('action', 'suspended')->count());

        // إعادة الاعتماد من المنصة
        $this->review('approved')->assertSessionHasNoErrors();
        $this->assertContains('card', $payments->methods($this->store->fresh()));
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

    public function test_only_the_owner_requests_and_the_decision_notification_opens_the_payments_section(): void
    {
        $this->setPayoutAccount();
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->first();
        if ($cashier) {
            $this->actingAs($cashier)->post(route('online-stores.payments.approval', $this->store))->assertForbidden();
        }
        $this->actingAs($this->owner)->post(route('online-stores.payments.approval', $this->store))->assertSessionHasNoErrors();
        $this->review('approved')->assertSessionHasNoErrors();
        $n = $this->owner->notifications()->latest()->firstOrFail();
        $this->assertSame('store_payments', $n->data['ref_type']);
        $this->actingAs($this->owner)->get(route('my-notifications.open', $n->id))->assertRedirect(route('online-stores.addons', $this->store).'#payments');
    }
}
