<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\StorePaymentDecision;
use App\Services\StoreApproval;
use App\Services\StorePayments;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3772: اعتماد توثيق المنشأة يفعّل مدى وفيزا وماستركارد وApple Pay بحساب المنصة تلقائيًا، ولا شيء قبله، وإيقاف التاجر يبقى */
class StoreCardAutoEnableTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private PlatformAdmin $admin;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Storage::fake('local');
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null]]);
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_lfeen_pay'])->delete();
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->owner->establishment->forceFill(['legal_status' => 'none', 'cr_number' => null])->save();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'auto-cards', 'name' => 'متجر البطاقات', 'is_active' => true, 'pickup' => true, 'addons' => ['store_coupons']]);
    }

    private function requestVerification(): void
    {
        $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), [
            'legal_type' => 'company', 'cr_number' => '1010123456', 'id_number' => '1000000008', 'id_name' => $this->owner->name, 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf'),
        ])->assertSessionHasNoErrors();
    }

    private function decide(string $action): void
    {
        $est = $this->owner->establishment->fresh();
        $this->actingAs($this->admin, 'platform')->from(route('admin.stores.show', $est))->post(route('admin.stores.legal', $est),
            ['action' => $action, 'legal_type' => 'company', 'cr_number' => '1010123456'] + ($action === 'approve' ? ['badges' => ['cr']] : ['note' => 'السجل منتهي']))->assertSessionHasNoErrors();
    }

    private function setPayoutAccount(): void
    {
        $this->actingAs($this->owner->fresh())->put(route('payout-account.update'), ['iban' => 'SA0380000000608010167519', 'holder' => 'سبيل', 'certificate' => UploadedFile::fake()->create('iban.pdf', 40, 'application/pdf')])->assertSessionHasNoErrors();
    }

    private function enabled(): bool
    {
        return in_array(StoreApproval::CARD_ADDON, $this->store->fresh()->addons ?? [], true);
    }

    public function test_approval_enables_cards_and_notifies_the_owner_when_they_go_live(): void
    {
        $this->requestVerification();
        $this->assertFalse($this->enabled());
        $this->decide('approve');

        $store = $this->store->fresh();
        $this->assertTrue($this->enabled());
        $this->assertContains('store_lfeen_pay', $store->addons); // روابط LFEEN Pay تتبع البطاقات
        $this->assertNotEmpty(StorePayments::setting($store, 'card')['auto_at']);
        $this->assertSame('platform', StorePayments::setting($store, 'card')['mode']);
        // ينقصه حساب التسوية: «فُعّل» مع ما بقي، ولا يظهر للعميل بعد
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'enabled');
        Notification::assertNotSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'live');
        $this->assertNotContains('card', app(StorePayments::class)->methods($store));
        $this->actingAs($this->owner->fresh())->get(route('online-stores.payments', $store))->assertOk()
            ->assertSee('data-card-brand="mada" data-state="wait"', false)->assertSee('data-card-brand="applepay" data-state="wait"', false)->assertSee('حساب التسوية: الآيبان وشهادته');

        // اكتمل حساب التسوية: يعمل للعميل، ويُشعَر التاجر
        $this->setPayoutAccount();
        $this->assertContains('card', app(StorePayments::class)->methods($store->fresh()));
        Notification::assertSentTo($this->owner, StorePaymentDecision::class, fn ($n) => $n->action === 'live');
        $this->actingAs($this->owner->fresh())->get(route('online-stores.addons', $store))->assertOk()
            ->assertSee('data-addon-brands', false)->assertSee('data-card-brand="mada" data-state="on"', false)->assertSee('data-card-brand="card" data-state="on"', false);
        $this->get(route('store.checkout', $store->slug))->assertOk()->assertSee('البطاقات البنكية');

        // متجر جديد بعد الاعتماد يبدأ بالبطاقات مفعّلة
        $second = OnlineStore::create(['establishment_id' => $store->establishment_id, 'branch_id' => $store->branch_id, 'location_id' => $store->location_id, 'slug' => 'auto-cards-2', 'name' => 'متجر ثانٍ', 'is_active' => true, 'pickup' => true]);
        $this->assertContains(StoreApproval::CARD_ADDON, $second->fresh()->addons);
    }

    public function test_nothing_is_enabled_before_approval_or_after_a_rejection(): void
    {
        $this->setPayoutAccount();
        $this->actingAs($this->owner->fresh())->get(route('online-stores.addons', $this->store))->assertOk()->assertSee('data-auto-hint', false);
        $this->requestVerification();
        $this->decide('reject');
        $this->assertFalse($this->enabled());
        $this->assertSame([], StoreApproval::autoEnable($this->owner->establishment->fresh()));
        $this->assertNotContains('card', app(StorePayments::class)->methods($this->store->fresh()));
        Notification::assertNotSentTo($this->owner, StorePaymentDecision::class);
    }

    public function test_the_merchant_switch_off_is_kept_after_approval(): void
    {
        $this->setPayoutAccount();
        $this->requestVerification();
        $this->decide('approve');
        $this->assertTrue($this->enabled());

        // إيقاف وسيلة واحدة: تختفي من الدفع، ويبقى إيقافها بعد حفظ الإعداد
        $owner = $this->owner->fresh();
        $this->actingAs($owner)->put(route('online-stores.payments.brand', [$this->store, 'applepay']), ['on' => 0])->assertSessionHas('status');
        $this->actingAs($owner)->put(route('online-stores.payments.update', [$this->store, 'card']), ['on' => 1, 'mode' => 'platform'])->assertSessionHasNoErrors();
        $store = $this->store->fresh();
        $this->assertSame(['applepay'], StorePayments::brandsOff($store));
        $this->assertNotContains('applepay', app(StorePayments::class)->cardBrands($store));
        $this->assertContains('mada', app(StorePayments::class)->cardBrands($store));
        $this->actingAs($owner)->get(route('online-stores.payments', $store))->assertSee('data-card-brand="applepay" data-state="off"', false);
        // لا تُوقف الوسائل الثلاث كلها من هنا
        $this->actingAs($owner)->put(route('online-stores.payments.brand', [$store, 'mada']), ['on' => 0]);
        $this->actingAs($owner)->put(route('online-stores.payments.brand', [$store, 'card']), ['on' => 0])->assertSessionHas('error');
        $this->assertSame(['mada', 'applepay'], StorePayments::brandsOff($store->fresh()));

        // إيقاف البطاقات كلها ثم اعتماد جديد للتوثيق: لا تعود
        $this->actingAs($owner)->put(route('online-stores.addons.update', [$store, StoreApproval::CARD_ADDON]), ['on' => 0])->assertSessionHas('status');
        $this->assertFalse($this->enabled());
        $this->requestVerification();
        $this->decide('approve');
        $this->assertFalse($this->enabled());
        $this->assertTrue(StorePayments::setting($this->store->fresh(), 'card')['merchant_off']);
    }

    public function test_a_store_switched_off_before_approval_is_not_enabled(): void
    {
        $this->store->update(['payment_settings' => ['card' => ['on' => false, 'mode' => 'platform']]]);
        $this->requestVerification();
        $this->decide('approve');
        $this->assertFalse($this->enabled());
    }
}
