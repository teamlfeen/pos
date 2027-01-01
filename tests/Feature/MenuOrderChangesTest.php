<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\MenuOrderChange;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\PayRequest;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrderChanges;
use App\Services\MenuOrdering;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** تعديل الطلبات المجدولة من المنيو (TAS-3403): عرض التاجر يقبله العميل أو يرفضه، وطلب العميل يقرره التاجر */
class MenuOrderChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private Product $fries;

    private string $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->signupStore([
            'store_name' => 'مطعم التعديل', 'owner_name' => 'سالم', 'email' => 'change@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'change@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->register->openSession || app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post(route('products.store'), ['name' => 'بطاطس', 'sku' => 'F1', 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        $this->fries = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'F1'])->first();
        DB::table('addon_prices')->whereIn('addon_key', ['store_online_payment', 'store_bnpl'])->delete();
        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'change-menu', 'name' => 'حساب الدفع', 'is_active' => false, 'payment_only' => true, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        $this->enable([]);
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    /** الاستلام فوري أو مجدول بالبطاقة أو عند الاستلام، وتعديل العميل حتى 60 دقيقة قبل الموعد إن طُلب */
    private function enable(array $changes): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => [
            'pickup' => ['on' => 1, 'minutes' => 20, 'timing' => 'both', 'pay_sent' => 1, 'pay' => ['cards', 'venue']],
            'schedule' => ['slot' => 30, 'days' => 1, 'lead' => 30, 'hours' => 0], 'changes' => $changes,
        ]])->assertSessionHasNoErrors();
        $this->at = collect(MenuOrdering::slots($this->register->branch->fresh(), 'pickup'))->pluck('slots')->flatten(1)->pluck('at')->get(6); // بعد ثلاث ساعات تقريبًا
    }

    /** طلب استلام مجدول (برجرين = 60) يقبله الكاشير، مدفوعًا بالبطاقة أو عند الاستلام */
    private function scheduled(bool $paid): TableRequest
    {
        auth()->logout();
        $this->postJson(route('branch.menu.order', $this->register->branch->menu_token), [
            'method' => 'pickup', 'name' => 'نورة', 'phone' => '0551231111', 'when' => 'scheduled', 'at' => $this->at, 'pay' => $paid ? 'cards' : 'venue',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]],
        ])->assertCreated();
        $req = TableRequest::latest('id')->first();
        if ($paid) {
            $this->payByCard(PayRequest::where('table_request_id', $req->id)->sole());
        }
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        auth()->logout();

        return $req->fresh();
    }

    private function payByCard(PayRequest $pay): OnlinePayment
    {
        $this->post(route('store.lfeen.start', $pay->token), ['method' => 'card', 'brand' => 'mada'])->assertRedirect();
        $p = OnlinePayment::where('pay_request_id', $pay->id)->latest('id')->firstOrFail();
        $this->postJson('/payments/simulator/'.$p->fresh()->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->get(route('store.lfeen.result', [$pay->token, $p->public_id]))->assertRedirect();

        return $p->fresh();
    }

    private function propose(TableRequest $req, array $items, array $extra = [])
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.requests.change', $req), $extra + ['register' => $this->register->id, 'items' => $items, 'reason' => 'نفد صنف']);
    }

    /** قرار العميل من إيصاله */
    private function decide(TableRequest $req, MenuOrderChange $c, string $action)
    {
        auth()->logout();

        return $this->postJson(route('branch.menu.change.decide', [$this->register->branch->menu_token, $req->public_id, $c->id, $action]));
    }

    private function serve(RestaurantOrder $order): RestaurantOrder
    {
        $this->travelTo(Carbon::createFromFormat('Y-m-d H:i', $order->fresh()->prepaidRequest?->contact['at'] ?? $this->at, config('app.display_timezone'))->subMinutes(19));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->actingAs($this->owner)->postJson(route('restaurant.orders.deliver', $order), ['register' => $this->register->id])->assertOk();

        return $order->fresh();
    }

    public function test_the_customer_accepts_a_smaller_order_and_the_difference_is_refunded(): void
    {
        $req = $this->scheduled(true);
        $p = OnlinePayment::where('status', 'paid')->sole();
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertOk()->assertJsonPath('change.diff', -30);
        $c = MenuOrderChange::sole();
        $this->assertSame(['pending', 'merchant'], [$c->status, $c->proposed_by]);
        // الإيصال يعرض العرض بزرّي القبول والرفض
        $this->get(route('branch.menu.receipt', [$this->register->branch->menu_token, $req->public_id]))->assertOk()
            ->assertSee('تعديل بانتظار موافقتك')->assertSee('نفد صنف')->assertSee('قبول التعديل')->assertSee('رفض وإلغاء الطلب');
        // التاجر لا يقبل عرضه بنفسه
        $this->actingAs($this->owner)->postJson(route('restaurant.changes.decide', [$c->id, 'accept']), ['register' => $this->register->id])->assertUnprocessable();
        $this->decide($req, $c, 'accept')->assertOk()->assertJsonPath('pay_url', null);
        $this->assertSame('accepted', $c->fresh()->status);
        $req->refresh();
        $this->assertSame([1.0, '30.00'], [(float) $req->items[0]['quantity'], $req->total]);
        $this->assertEqualsWithDelta(30, (float) $p->fresh()->refunded_amount, 0.001);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $this->assertSame([1.0, '30.00', true], [(float) $order->items[0]['quantity'], $order->total, $order->held]);
        // الفاتورة عند التسليم بالصافي بعد الاسترداد
        $order = $this->serve($order);
        $this->assertSame(['paid', '30.00'], [$order->status, $order->invoice->total]);
        $this->get(route('branch.menu.receipt', [$this->register->branch->menu_token, $req->public_id]))->assertOk()->assertSee('عُدّل الطلب');
        $this->artisan('accounting:check')->assertSuccessful();
    }

    public function test_a_larger_order_on_a_paid_order_is_applied_after_the_customer_pays_the_difference(): void
    {
        $req = $this->scheduled(true);
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 2], ['product_id' => $this->fries->id, 'quantity' => 1]])->assertOk();
        $c = MenuOrderChange::sole();
        $url = $this->decide($req, $c, 'accept')->assertOk()->json('pay_url');
        $this->assertNotNull($url);
        $c->refresh();
        $this->assertSame('awaiting_payment', $c->status);
        $this->assertSame('60.00', $req->fresh()->total); // لم يُطبّق قبل الدفع
        // الإيصال يقول إن القبول تم وبقي دفع الفرق، لا «بعد القبول»
        $this->get(route('branch.menu.receipt', [$this->register->branch->menu_token, $req->public_id]))->assertOk()
            ->assertSee('قبلت التعديل. ادفع الفرق 10.00 لتأكيده.')->assertDontSee('تدفع الفرق 10.00 بعد القبول.');
        $pay = PayRequest::findOrFail($c->pay_request_id);
        $this->assertSame(['menu_change', '10.00'], [$pay->purpose, $pay->amount]);
        $this->payByCard($pay);
        $this->assertSame('accepted', $c->fresh()->status);
        $this->assertSame(['70.00', 'accepted'], [$req->fresh()->total, $req->fresh()->status]);
        $order = $this->serve(RestaurantOrder::findOrFail($req->restaurant_order_id));
        $this->assertSame(['paid', '70.00'], [$order->status, $order->invoice->total]);
        $this->assertSame(2, $order->invoice->payments()->count()); // الدفعة الأصلية ودفعة الفرق
        $this->artisan('accounting:check')->assertSuccessful();
    }

    public function test_rejecting_the_merchant_change_cancels_the_order_and_refunds_it(): void
    {
        $req = $this->scheduled(true);
        $p = OnlinePayment::where('status', 'paid')->sole();
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 2]], ['at' => collect(MenuOrdering::slots($this->register->branch->fresh(), 'pickup'))->pluck('slots')->flatten(1)->pluck('at')->get(8)])->assertOk();
        $c = MenuOrderChange::sole();
        $this->decide($req, $c, 'reject')->assertOk();
        $this->assertSame('rejected', $c->fresh()->status);
        $this->assertSame('cancelled', RestaurantOrder::findOrFail($req->restaurant_order_id)->status);
        $this->assertEqualsWithDelta(60, (float) $p->fresh()->refunded_amount, 0.001);
        $this->assertSame(0, Invoice::where('establishment_id', $this->owner->establishment_id)->count());
        // الإلغاء برفض العميل لا يُنسب إلى المطعم، والرفض في سجل التعديلات
        auth()->logout();
        $this->get(route('branch.menu.receipt', [$this->register->branch->menu_token, $req->public_id]))->assertOk()
            ->assertSee('أُلغي الطلب برفضك التعديل')->assertDontSee('اعتذر المطعم عن الطلب')
            ->assertSee('سجل التعديلات')->assertSee('رفضتَ هذا الاقتراح، فأُلغي الطلب.');
        $this->artisan('accounting:check')->assertSuccessful();
    }

    public function test_the_customer_requests_a_change_and_the_merchant_decides(): void
    {
        $req = $this->scheduled(false);
        $later = collect(MenuOrdering::slots($this->register->branch->fresh(), 'pickup'))->pluck('slots')->flatten(1)->pluck('at')->get(8);
        $change = fn () => $this->postJson(route('branch.menu.change', [$this->register->branch->menu_token, $req->public_id]), [
            'items' => [['product_id' => $this->burger->id, 'quantity' => 3]], 'at' => $later, 'notes' => 'بدون بصل']);
        // الفرع لم يسمح بتعديل العميل
        auth()->logout();
        $change()->assertUnprocessable();
        $this->enable(['customer' => 1, 'until' => 60]);
        auth()->logout();
        $change()->assertOk();
        $c = MenuOrderChange::sole();
        $this->assertSame(['customer', 'pending', '30.00'], [$c->proposed_by, $c->status, $c->diff]);
        $change()->assertUnprocessable(); // عرض واحد مفتوح
        // العميل لا يقبل طلبه بنفسه
        $this->decide($req, $c, 'accept')->assertUnprocessable();
        // التاجر يرفض فيبقى الأصل
        $this->actingAs($this->owner)->postJson(route('restaurant.changes.decide', [$c->id, 'reject']), ['register' => $this->register->id])->assertOk();
        $this->assertSame(['rejected', '60.00', $this->at], [$c->fresh()->status, $req->fresh()->total, $req->fresh()->contact['at']]);
        // ثم يقبل طلبًا آخر: الأصناف والموعد والملاحظة، وموعد المطبخ الجديد
        auth()->logout();
        $change()->assertOk();
        $c2 = MenuOrderChange::latest('id')->first();
        $this->actingAs($this->owner)->postJson(route('restaurant.changes.decide', [$c2->id, 'accept']), ['register' => $this->register->id])->assertOk();
        $req->refresh();
        $this->assertSame(['90.00', $later, 'بدون بصل'], [$req->total, $req->contact['at'], $req->notes]);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $this->assertSame(['90.00', true], [$order->total, $order->held]);
        $this->assertSame(Carbon::createFromFormat('Y-m-d H:i', $later, config('app.display_timezone'))->subMinutes(20)->timestamp, $order->release_at->timestamp);
    }

    public function test_an_unanswered_change_expires_and_late_changes_are_refused(): void
    {
        $req = $this->scheduled(true);
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertOk();
        $c = MenuOrderChange::sole();
        $this->travel(2)->hours();
        $this->travel(1)->minutes();
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->assertSame('expired', $c->fresh()->status);
        $this->assertSame('60.00', $req->fresh()->total);
        $this->decide($req, $c, 'accept')->assertUnprocessable();
        // بعد وصول المطبخ لا تعديل
        $this->travelTo(Carbon::createFromFormat('Y-m-d H:i', $this->at, config('app.display_timezone'))->subMinutes(19));
        $this->artisan('restaurant:release-scheduled')->assertSuccessful();
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertUnprocessable()->assertJsonPath('errors.change.0', 'وصل الطلب إلى المطبخ، فلا يُعدَّل.');
    }

    public function test_the_pos_offers_a_proposal_instead_of_editing_the_scheduled_order_directly(): void
    {
        $req = $this->scheduled(false);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $row = collect($this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()->json('orders'))->firstWhere('id', $order->id);
        $this->assertSame(route('restaurant.requests.change', $req), $row['menu_change']['propose_url']);
        $this->assertNull($row['menu_change']['open']);
        $form = $this->getJson(route('restaurant.requests.change.form', [$req, 'register' => $this->register->id]))->assertOk();
        $this->assertSame([null, $this->at, 60.0], [$form->json('blocker'), $form->json('current.at'), (float) $form->json('current.total')]);
        $this->assertContains($this->fries->id, array_column($form->json('products'), 'id'));
        // تعديل الأصناف من السلة مباشرة مرفوض، ويُوجَّه إلى «اقتراح تعديل»
        $this->putJson(route('restaurant.orders.update', $order), ['cash_register_id' => $this->register->id, 'service' => 'pickup', 'revision' => $order->revision, 'total' => 90,
            'delivery' => ['name' => 'نورة', 'phone' => '0551231111'], 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        // سبب الاقتراح إجباري، ثم يظهر العرض في القائمة بانتظار العميل
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]], ['reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertOk();
        $row = collect($this->getJson(route('restaurant.orders', ['register' => $this->register->id]))->json('orders'))->firstWhere('id', $order->id);
        $this->assertSame(['merchant', 'pending'], [$row['menu_change']['open']['by'], $row['menu_change']['open']['status']]);
        // والعميل يرى الشارة في «طلباتي»
        auth()->logout();
        $this->getJson(route('branch.menu.status', $this->register->branch->menu_token).'?ids='.$req->id)->assertOk()->assertJsonPath('requests.0.change', 'تعديل بانتظار موافقتك');
    }

    public function test_the_menu_settings_save_the_customer_change_option(): void
    {
        $this->enable(['customer' => 1, 'until' => 90]);
        $this->assertSame(['customer' => true, 'until' => 90], MenuOrderChanges::settings($this->register->branch->fresh()));
        $this->get(route('menu-settings.index', ['branch' => $this->register->branch_id]))->assertOk()->assertSee('يطلب العميل تعديل طلبه المجدول من إيصاله');
        $this->enable(['customer' => 0]);
        $this->assertFalse(MenuOrderChanges::settings($this->register->branch->fresh())['customer']);
    }

    public function test_changes_are_scoped_to_the_branch_and_the_receipt_key(): void
    {
        $req = $this->scheduled(false);
        $this->propose($req, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertOk();
        $c = MenuOrderChange::sole();
        // مفتاح إيصال آخر لا يصل إلى العرض
        $other = $this->scheduled(false);
        $this->decide($other, $c, 'accept')->assertNotFound();
        // صندوق منشأة أخرى
        $this->signupStore([
            'store_name' => 'مطعم آخر', 'owner_name' => 'خالد', 'email' => 'other@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        $stranger = User::where('email', 'other@food.test')->first();
        $reg = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $stranger->establishment_id))->first();
        $this->actingAs($stranger)->postJson(route('restaurant.changes.decide', [$c->id, 'cancel']), ['register' => $reg->id])->assertNotFound();
        $this->actingAs($stranger)->postJson(route('restaurant.requests.change', $req), ['register' => $reg->id, 'items' => [['product_id' => $this->burger->id, 'quantity' => 3]], 'reason' => 'x'])->assertNotFound();
        $this->assertSame('pending', $c->fresh()->status);
    }

    public function test_the_merchant_accepts_a_larger_customer_change_on_a_paid_order_and_waits_for_the_difference(): void
    {
        $req = $this->scheduled(true);
        $this->enable(['customer' => 1, 'until' => 60]);
        auth()->logout();
        $this->postJson(route('branch.menu.change', [$this->register->branch->menu_token, $req->public_id]), [
            'items' => [['product_id' => $this->burger->id, 'quantity' => 3]]])->assertOk();
        $c = MenuOrderChange::sole();
        $this->actingAs($this->owner)->postJson(route('restaurant.changes.decide', [$c->id, 'accept']), ['register' => $this->register->id])->assertOk();
        $this->assertSame('awaiting_payment', $c->fresh()->status);
        // لوحة نقطة البيع تأخذ حالة العرض فتعرض «بانتظار دفع العميل» بلا قبول ورفض
        $this->assertSame('awaiting_payment', MenuOrderChanges::form($req->fresh())['open']['status']);
        $this->postJson(route('restaurant.changes.decide', [$c->id, 'accept']), ['register' => $this->register->id])->assertUnprocessable();
        auth()->logout();
        $this->get(route('branch.menu.receipt', [$this->register->branch->menu_token, $req->public_id]))->assertOk()
            ->assertSee('وافق المطعم على تعديلك. ادفع الفرق 30.00 لتأكيده.')->assertSee('ادفع الفرق لتأكيد التعديل');
    }
}
