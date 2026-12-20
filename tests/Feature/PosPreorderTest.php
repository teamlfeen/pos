<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\MessageLog;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الطلب المسبق من الكاشير لصنف غير متوفر (TAS-3661): لعميل أو لتغذية المستودع، ثم الوصول والإبلاغ والتسليم */
class PosPreorderTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->register = CashRegister::forUser($this->cashier)->whereNotNull('location_id')->orderBy('id')->first();
        $this->p = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->whereDoesntHave('units')->orderBy('id')->first();
    }

    private function preorder(array $d, int $status = 201)
    {
        return $this->actingAs($this->cashier)->postJson(route('pos.preorders.store'), $d + [
            'register' => $this->register->id, 'product_id' => $this->p->id, 'quantity' => 2,
        ])->assertStatus($status);
    }

    public function test_cashier_records_a_customer_preorder_from_the_pos_and_it_shows_in_the_pos(): void
    {
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('طلب مسبق لصنف غير متوفر')->assertSee('id="preDlg"', false);

        $res = $this->preorder(['reason' => 'customer', 'customer_name' => 'سعد', 'customer_phone' => '0551234567', 'notes' => 'اللون الأسود']);
        $req = PurchaseRequest::with('items')->latest('id')->first();
        $this->assertSame(['customer', 'pending', 'pos', 'سعد', $this->register->id, $this->register->location_id], [$req->reason, $req->status, $req->source, $req->customer_name, $req->cash_register_id, $req->location_id]);
        $this->assertNotEmpty($req->customer_phone);
        $this->assertEquals(2, $req->items[0]->quantity);
        $res->assertJsonPath('number', $req->number);
        $this->assertStringContainsString('سعد', $res->json('message'));

        // يظهر في طلبات الشراء ببيانات العميل وفي تبويب «طلبات العملاء»
        $this->actingAs($this->owner)->get(route('purchase-requests.index', ['tab' => 'customer']))->assertOk()->assertSee($req->number)->assertSee('طلب عميل')->assertSee('من نقطة البيع');
        $this->get(route('purchase-requests.show', $req))->assertOk()->assertSee('سعد')->assertSee('اللون الأسود');
    }

    public function test_customer_preorder_needs_a_name_and_phone_unless_the_invoice_customer_is_chosen(): void
    {
        $this->preorder(['reason' => 'customer', 'customer_phone' => '0551234567'], 422)->assertJsonValidationErrors('customer_name');
        $this->preorder(['reason' => 'customer', 'customer_name' => 'سعد', 'customer_phone' => '12'], 422)->assertJsonValidationErrors('customer_phone');

        $party = Party::where('establishment_id', $this->cashier->establishment_id)->where('is_customer', true)->first();
        $party->update(['phone' => '0559876543']);
        $this->preorder(['reason' => 'customer', 'party_id' => $party->id]);
        $req = PurchaseRequest::latest('id')->first();
        $this->assertSame([$party->id, $party->name], [$req->party_id, $req->customer_name]);
        $this->assertNotEmpty($req->customer_phone);

        // تغذية المستودع بلا عميل، وصنف من منشأة أخرى أو صندوق ليس للكاشير مرفوضان
        $this->preorder(['reason' => 'restock', 'customer_name' => 'يُتجاهل']);
        $this->assertSame(['restock', null, null], [PurchaseRequest::latest('id')->first()->reason, PurchaseRequest::latest('id')->first()->party_id, PurchaseRequest::latest('id')->first()->customer_name]);
        $this->preorder(['reason' => 'restock', 'register' => 999999], 404);
        $this->preorder(['reason' => 'restock', 'quantity' => 0], 422)->assertJsonValidationErrors('quantity');
    }

    public function test_receiving_the_purchase_order_marks_it_arrived_notifies_the_customer_then_delivered(): void
    {
        $this->preorder(['reason' => 'customer', 'customer_name' => 'سعد', 'customer_phone' => '0551234567']);
        $req = PurchaseRequest::with('items')->latest('id')->first();

        $this->actingAs($this->owner)->post(route('purchase-requests.approve', $req))->assertRedirect();
        $supplier = Party::where('is_supplier', true)->first();
        $this->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id, 'location_id' => $req->location_id, 'purchase_request_ids' => [$req->id],
            'items' => [['product_id' => $this->p->id, 'quantity' => 2, 'unit_cost' => 10]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $po = PurchaseOrder::with('items')->latest('id')->first();
        $this->assertSame('ordered', $req->fresh()->status);

        // استلام جزئي لا يكفي، والاكتمال يجعله «وصل» ويبلّغ العميل مرة واحدة
        $line = $po->items->first();
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$line->id => 1]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ordered', $req->fresh()->status);
        $this->post(route('purchase-orders.receive', $po), ['lines' => [$line->id => 1]])->assertRedirect()->assertSessionHasNoErrors();
        $req->refresh();
        $this->assertSame('received', $req->status);
        $this->assertNotNull($req->arrived_at);
        $this->assertNotNull($req->customer_notified_at);
        $this->assertSame(1, MessageLog::where('kind', 'preorder_ready')->count());
        $this->assertTrue($this->cashier->notifications()->where('data->kind', 'purchase_request.received')->exists());

        // الكاشير (بائع في الفرع) يسلّمه للعميل، ولا يُسلَّم مرتين
        $this->actingAs($this->cashier)->post(route('purchase-requests.delivered', $req))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('delivered', $req->fresh()->status);
        $this->post(route('purchase-requests.delivered', $req))->assertSessionHasErrors('request');
    }

    public function test_manual_arrival_for_stock_that_came_another_way_and_restock_has_no_delivery(): void
    {
        $this->preorder(['reason' => 'restock']);
        $req = PurchaseRequest::latest('id')->first();
        $this->actingAs($this->owner)->post(route('purchase-requests.approve', $req))->assertRedirect();

        // الكاشير لا يسجّل الوصول، والمسؤول يسجّله
        $this->actingAs($this->cashier)->post(route('purchase-requests.arrived', $req))->assertForbidden();
        $this->actingAs($this->owner)->post(route('purchase-requests.arrived', $req))->assertRedirect()->assertSessionHasNoErrors();
        $req->refresh();
        $this->assertSame('received', $req->status);
        $this->assertNull($req->customer_notified_at);
        $this->assertSame(0, MessageLog::where('kind', 'preorder_ready')->count());
        $this->post(route('purchase-requests.delivered', $req))->assertSessionHasErrors('request');
    }

    public function test_staff_without_the_purchase_request_permission_cannot_record_and_sees_no_button(): void
    {
        $role = \App\Models\Role::create(['establishment_id' => $this->cashier->establishment_id, 'name' => 'بائع فقط', 'permissions' => ['sell']]);
        $this->cashier->update(['role_id' => $role->id]);
        $this->cashier->refresh();
        $this->preorder(['reason' => 'restock'], 403);
        $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertDontSee('id="preDlg"', false);
    }

    /** موقع آخر في المنشأة فيه كمية من الصنف */
    private function otherStock(float $qty = 10): \App\Models\Location
    {
        $loc = \App\Models\Location::where('is_active', true)->where('id', '!=', $this->register->location_id)
            ->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->cashier->establishment_id))->orderBy('id')->first();
        // لا كمية في غيره (بيانات التجربة فيها أرصدة)
        \Illuminate\Support\Facades\DB::table('stock_levels')->where('product_id', $this->p->id)->where('location_id', '!=', $this->register->location_id)->update(['quantity' => 0]);
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $loc->id, 'product_id' => $this->p->id], ['quantity' => $qty]);

        return $loc;
    }

    private function policy(string $route): void
    {
        $est = $this->owner->establishment;
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['policies' => ['preorder' => ['route' => $route]]])]);
        $this->cashier->unsetRelation('establishment');
    }

    public function test_walk_in_customer_gets_a_customer_record_a_slip_and_a_deposit_taken_by_accounting(): void
    {
        $res = $this->preorder(['reason' => 'customer', 'customer_name' => 'ريم', 'customer_phone' => '0557778888']);
        $req = PurchaseRequest::latest('id')->first();
        $this->assertNotNull($req->party_id);
        $this->assertSame(['ريم', true], [$req->party->name, (bool) $req->party->is_customer]);
        $res->assertJsonPath('customer', true)->assertJsonPath('slip', route('purchase-requests.slip', $req));

        // طلب آخر بالجوال نفسه يستعمل السجل نفسه
        $this->preorder(['reason' => 'customer', 'customer_name' => 'ريم', 'customer_phone' => '0557778888']);
        $this->assertSame($req->party_id, PurchaseRequest::latest('id')->first()->party_id);

        // الإيصال برقم الطلب، بلا مبالغ
        $this->get(route('purchase-requests.slip', $req))->assertOk()->assertSee($req->number)->assertSee('ريم')->assertSee('إيصال طلب مسبق');

        // العربون يقبضه من يملك الصلاحية على سجل العميل، ويظهر في الطلب
        $register = CashRegister::forUser($this->owner)->whereHas('openSession')->first() ?? $this->register;
        $this->actingAs($this->owner)->post(route('deposits.store'), [
            'party_id' => $req->party_id, 'purchase_request_id' => $req->id, 'amount' => 50, 'purpose' => 'طلب مسبق', 'method' => 'cash', 'cash_register_id' => $register->id,
        ])->assertRedirect(route('purchase-requests.show', $req));
        $this->assertEquals(50, $req->deposits()->sum('amount'));
        $this->assertEquals(50, \App\Models\CustomerDeposit::where(['party_id' => $req->party_id, 'status' => 'open'])->sum('amount'));
        $this->get(route('purchase-requests.show', $req))->assertOk()->assertSee('قبض عربون')->assertSee('50.00');
    }

    public function test_preorder_deposit_does_not_need_the_deposits_addon(): void
    {
        // متجر بلا إضافة «العربون» (معاينة السوبرماركت): زر القبض في الطلب، والسند يفتح
        $this->owner->establishment->update(['addons' => ['online_store']]);
        $this->preorder(['reason' => 'customer', 'customer_name' => 'ريم', 'customer_phone' => '0557778888']);
        $req = PurchaseRequest::latest('id')->first();
        $this->actingAs($this->owner->refresh())->get(route('purchase-requests.show', $req))->assertOk()->assertSee('id="dlg-pr-deposit"', false);

        $register = CashRegister::forUser($this->owner)->whereHas('openSession')->first() ?? $this->register;
        $this->post(route('deposits.store'), [
            'party_id' => $req->party_id, 'purchase_request_id' => $req->id, 'amount' => 30, 'purpose' => 'طلب مسبق', 'method' => 'cash', 'cash_register_id' => $register->id,
        ])->assertRedirect(route('purchase-requests.show', $req));
        $dep = $req->deposits()->first();
        $this->get(route('deposits.voucher', $dep))->assertOk()->assertSee($dep->number);
        // صفحة العرابين نفسها تبقى للإضافة
        $this->get(route('deposits.index'))->assertRedirect();
    }

    /** طلب عميل وصل، وعليه عربون 20، وللعميل عربون آخر أقدم 40 */
    private function arrivedWithDeposit(): array
    {
        $this->preorder(['reason' => 'customer', 'customer_name' => 'ريم', 'customer_phone' => '0557778888']);
        $req = PurchaseRequest::latest('id')->first();
        $register = CashRegister::forUser($this->owner)->whereHas('openSession')->whereNotNull('location_id')->first();
        $this->actingAs($this->owner)->post(route('deposits.store'), ['party_id' => $req->party_id, 'amount' => 40, 'purpose' => 'عربون آخر', 'method' => 'cash', 'cash_register_id' => $register->id])->assertRedirect();
        $this->post(route('deposits.store'), ['party_id' => $req->party_id, 'purchase_request_id' => $req->id, 'amount' => 20, 'purpose' => 'طلب مسبق', 'method' => 'cash', 'cash_register_id' => $register->id])->assertRedirect();
        $this->post(route('purchase-requests.approve', $req))->assertSessionHasNoErrors();
        $this->post(route('purchase-requests.arrived', $req))->assertSessionHasNoErrors();
        $this->assertSame('received', $req->fresh()->status);
        $this->p->update(['price' => 115, 'no_discount' => false]);
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $this->p->id], ['quantity' => 10]);

        return [$req, $register];
    }

    public function test_collecting_an_arrived_preorder_at_the_pos_uses_its_deposit_and_marks_it_delivered(): void
    {
        [$req, $register] = $this->arrivedWithDeposit();
        // نقطة البيع تعرف الطلب الجاهز وعربونه
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee($req->number);

        $sale = fn (?int $party, array $extra = []) => $this->postJson(route('pos.store'), $extra + ['cash_register_id' => $register->id, 'party_id' => $party,
            'items' => [['product_id' => $this->p->id, 'quantity' => 2]], 'payments' => [['method' => 'deposit', 'amount' => 20], ['method' => 'cash', 'amount' => 210]]]);
        // عميل آخر لا يستلم طلبه
        $other = \App\Models\Party::where('establishment_id', $req->establishment_id)->where('id', '!=', $req->party_id)->where('is_customer', true)->value('id');
        $sale($other, ['preorder_id' => $req->id])->assertStatus(422);

        $sale($req->party_id, ['preorder_id' => $req->id])->assertCreated();
        $inv = \App\Models\Invoice::latest('id')->first();
        $req->refresh();
        $this->assertSame(['delivered', $inv->id], [$req->status, $req->invoice_id]);
        $this->assertNotNull($req->delivered_at);
        // عربون الطلب نفسه هو الذي استُهلك، لا العربون الأقدم
        $this->assertSame('used', $req->deposits()->first()->status);
        $this->assertEqualsWithDelta(40, \App\Models\CustomerDeposit::where(['party_id' => $req->party_id, 'status' => 'open'])->get()->sum(fn ($d) => $d->remaining()), 0.01);
        $this->get(route('purchase-requests.show', $req))->assertOk()->assertSee('فاتورة الاستلام')->assertSee($inv->number);
        // سُلّم: لا يُستلم مرة ثانية
        $sale($req->party_id, ['preorder_id' => $req->id])->assertStatus(422);
    }

    public function test_selling_the_preorder_items_to_its_customer_without_choosing_it_still_delivers_it(): void
    {
        [$req, $register] = $this->arrivedWithDeposit();
        $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $register->id, 'party_id' => $req->party_id,
            'items' => [['product_id' => $this->p->id, 'quantity' => 2]], 'payments' => [['method' => 'deposit', 'amount' => 20], ['method' => 'cash', 'amount' => 210]]])->assertCreated();
        $req->refresh();
        $this->assertSame('delivered', $req->status);
        $this->assertSame('used', $req->deposits()->first()->status);
    }

    public function test_branch_first_policy_requests_it_from_the_branch_with_stock_and_receiving_the_transfer_marks_it_arrived(): void
    {
        $this->policy('branch_first');
        $from = $this->otherStock(10);
        $res = $this->preorder(['reason' => 'customer', 'customer_name' => 'سعد', 'customer_phone' => '0551234567']);
        $req = PurchaseRequest::with('transferRequest')->latest('id')->first();
        $this->assertSame('transfer', $req->status);
        $this->assertSame([$from->id, $req->location_id, 'pending'], [$req->transferRequest->from_location_id, $req->transferRequest->to_location_id, $req->transferRequest->status]);
        $this->assertStringContainsString($from->name, $res->json('message'));

        $transfer = app(\App\Services\TransferRequestService::class)->dispatch($req->transferRequest, $this->owner);
        $this->assertSame('transfer', $req->fresh()->status);
        app(\App\Services\StockTransferService::class)->receive($transfer, [], null, $this->owner);
        $req->refresh();
        $this->assertSame('received', $req->status);
        $this->assertNotNull($req->customer_notified_at);
        $this->assertSame(1, MessageLog::where('kind', 'preorder_ready')->count());
    }

    public function test_without_stock_elsewhere_it_goes_to_purchasing_and_a_rejected_transfer_returns_it_there(): void
    {
        $this->policy('branch_first');
        $this->otherStock(0);
        $this->preorder(['reason' => 'restock']);
        $this->assertSame(['pending', null], [PurchaseRequest::latest('id')->first()->status, PurchaseRequest::latest('id')->first()->transfer_request_id]);

        // المسؤول يختار فرعًا فيه الكمية من صفحة الطلب
        $this->policy('purchasing');
        $from = $this->otherStock(10);
        $this->preorder(['reason' => 'restock']);
        $req = PurchaseRequest::latest('id')->first();
        $this->assertSame('pending', $req->status);
        $this->actingAs($this->owner)->get(route('purchase-requests.show', $req))->assertOk()->assertSee('متوفر في فرع آخر')->assertSee($from->name);
        $this->post(route('purchase-requests.to-branch', $req), ['from_location_id' => $from->id])->assertRedirect()->assertSessionHasNoErrors();
        $req->refresh();
        $this->assertSame('transfer', $req->status);

        // الفرع يرفض ← يعود الطلب لمسؤول المشتريات بالسبب
        app(\App\Services\TransferRequestService::class)->reject($req->transferRequest, $this->owner, 'محجوز لعميل');
        $req->refresh();
        $this->assertSame(['pending', null], [$req->status, $req->transfer_request_id]);
        $this->assertStringContainsString('محجوز لعميل', $req->review_note);

        // موقع لا تكفي كميته مرفوض
        \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $from->id, 'product_id' => $this->p->id])->update(['quantity' => 1]);
        $this->post(route('purchase-requests.to-branch', $req), ['from_location_id' => $from->id])->assertSessionHasErrors('from_location_id');
    }

    public function test_owner_sets_the_preorder_source_in_sales_policies(): void
    {
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('الطلب المسبق')->assertSee('يقرر مسؤول المشتريات: من المورد أو من فرع');
        $this->put(route('sales-policies.update', 'preorder'), ['route' => 'branch_first'])->assertRedirect();
        $this->assertSame('branch_first', \App\Support\SalesPolicy::for($this->owner->establishment->fresh())['preorder']['route']);
        $this->put(route('sales-policies.update', 'preorder'), ['route' => 'x'])->assertSessionHasErrors('route');
    }
}
