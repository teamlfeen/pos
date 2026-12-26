<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\Party;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RegisterSession;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Services\BranchChannels;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** صفحة طلبات المنيو (TAS-3924): طلبات المطعم بأنواعها، والإجراء التالي، و«طلب جديد» على طاولة أو بالهاتف */
class MenuOrdersPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ActivityAccess::saveDefaults(false, [], false);
        $this->signupStore([
            'store_name' => 'مطعم الاختبار', 'owner_name' => 'سالم', 'email' => 'chef@food.test', 'phone' => '0501112244',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'chef@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first(), Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'J1'])->first()];
        $this->channels(['shop', 'menu']);
    }

    private function channels(array $channels, ?string $site = null): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode($channels)] + ($site ? ['site_type' => $site] : []));
        BranchChannels::forget();
    }

    private function items(): array
    {
        return [['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'بدون بصل'], ['product_id' => $this->juice->id, 'quantity' => 1]];
    }

    public function test_staff_order_on_a_table_reaches_the_kitchen_with_the_server_total(): void
    {
        $table = DiningTable::where('branch_id', $this->register->branch_id)->orderBy('id')->firstOrFail();
        $this->actingAs($this->owner)->get(route('menu-orders.index'))->assertOk()->assertSee('data-menu-new', false)
            ->assertViewHas('form', fn ($f) => collect($f['branches'][0]['tables'])->contains('id', $table->id));

        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'dine_in', 'table_id' => $table->id, 'guests' => 3, 'items' => $this->items()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->assertSame('open', $order->status);
        $this->assertSame($table->id, $order->dining_table_id);
        $this->assertSame(3, $order->guests);
        $this->assertEquals(70, $order->total); // 2 × 30 + 10 بتسعير الخادم لا المتصفح
        $this->assertSame($this->owner->id, $order->user_id);
        $this->assertSame('بدون بصل', collect($order->items)->firstWhere('product_id', $this->burger->id)['note']);
        $this->assertTrue(KitchenTicket::where('restaurant_order_id', $order->id)->exists());
        $this->get(route('menu-orders.index'))->assertSee('data-menu-order="'.$order->public_id.'"', false);

        // الطاولة مشغولة الآن
        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'dine_in', 'table_id' => $table->id, 'items' => $this->items()])->assertSessionHasErrors('table_id');
    }

    public function test_phone_order_for_pickup_or_delivery_keeps_the_customer_and_needs_a_phone_and_address(): void
    {
        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'items' => $this->items()])->assertSessionHasErrors('party_id');
        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'delivery', 'phone' => '0551112233', 'items' => $this->items()])->assertSessionHasErrors('address');

        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'delivery', 'name' => 'منى', 'phone' => '0551112233', 'address' => 'حي الياسمين',
            'delivery_fee' => 12, 'time' => 'بعد 30 دقيقة', 'items' => $this->items()])->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->assertSame('delivery', $order->service);
        $this->assertSame('منى', $order->delivery['name']);
        $this->assertSame('حي الياسمين', $order->delivery['address']);
        $this->assertEquals(82, $order->total);
        $this->assertSame('منى', Party::find($order->party_id)->name);
    }

    /** طلب حسن (25/12): الرفض من صفحة الطلبات يسأل عن السبب كنقطة البيع، ويرى الضيف السبب في إيصاله */
    public function test_rejecting_from_the_page_needs_a_reason(): void
    {
        $req = TableRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'kind' => 'order', 'service' => 'pickup',
            'items' => [['product_id' => $this->burger->id, 'name' => $this->burger->name, 'quantity' => 1, 'price' => 30]], 'total' => 30, 'contact' => ['name' => 'فهد', 'phone' => '0559998877']]);
        $this->actingAs($this->owner)->get(route('menu-orders.index', ['tab' => 'pending']))->assertOk()
            ->assertSee('data-menu-reject', false)->assertSee('سبب الرفض')->assertDontSee('رفض هذا الطلب؟')
            // الزر يرسل POST (كان openForm يرسل PUT فيرد المسار 405)، والأسباب خيارات و«سبب آخر» يُكتب
            ->assertSee(", 'POST')\" data-menu-reject", false)->assertSee('name="reason" value="الطلبات كثيرة الآن"', false)->assertSee('value="__other"', false)->assertSee('name="reason_other"', false);

        $this->post(route('menu-orders.requests', [$req, 'reject']))->assertSessionHasErrors('reason');
        $this->assertSame('pending', $req->fresh()->status);
        $this->post(route('menu-orders.requests', [$req, 'reject']), ['reason' => 'الطلبات كثيرة الآن'])->assertSessionHas('status');
        $this->assertSame(['rejected', 'الطلبات كثيرة الآن'], [$req->fresh()->status, $req->fresh()->contact['reject_reason'] ?? null]);

        $other = $req->replicate();
        $other->status = 'pending';
        $other->save();
        $this->post(route('menu-orders.requests', [$other, 'reject']), ['reason' => '__other'])->assertSessionHasErrors('reason_other');
        $this->post(route('menu-orders.requests', [$other, 'reject']), ['reason' => '__other', 'reason_other' => ' الفرع مغلق للصيانة '])->assertSessionHas('status');
        $this->assertSame('الفرع مغلق للصيانة', $other->fresh()->contact['reject_reason'] ?? null);
    }

    public function test_menu_request_is_accepted_from_the_page(): void
    {
        $req = TableRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'kind' => 'order', 'service' => 'pickup',
            'items' => [['product_id' => $this->burger->id, 'name' => $this->burger->name, 'quantity' => 1, 'price' => 30]], 'total' => 30, 'contact' => ['name' => 'فهد', 'phone' => '0559998877']]);
        $this->actingAs($this->owner)->get(route('menu-orders.index', ['tab' => 'pending']))->assertOk()->assertSee('فهد');

        $this->post(route('menu-orders.requests', [$req, 'accept']))->assertSessionHas('status');
        $this->assertSame('accepted', $req->fresh()->status);
        $this->assertSame('pickup', RestaurantOrder::find($req->fresh()->restaurant_order_id)->service);
    }

    public function test_order_in_a_menu_only_branch_is_collected_on_the_channel_register_without_a_shift(): void
    {
        $this->channels(['menu'], 'cloud');
        RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);
        DB::table('branches')->where('id', $this->register->branch_id)->update(['menu_ordering' => json_encode(['pickup' => ['on' => true]])]);

        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => 'منى', 'phone' => '0551112233', 'items' => $this->items()])
            ->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->get(route('menu-orders.index'))->assertSee('data-menu-collect', false);

        $this->post(route('menu-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHas('status');
        $order->refresh();
        $this->assertSame('paid', $order->status);
        $invoice = Invoice::findOrFail($order->invoice_id);
        $this->assertEquals(70, $invoice->total);
        $this->assertTrue((bool) CashRegister::withoutGlobalScope(CashRegister::CHANNEL)->find($invoice->cash_register_id)->is_channel);
    }

    public function test_menu_and_store_order_pages_follow_the_sales_channels_in_the_menu(): void
    {
        $this->actingAs($this->owner)->get(route('menu-orders.index'))->assertSee(route('menu-orders.index'), false)->assertDontSee(route('online-orders.index'), false);
        $this->channels(['shop', 'store']);
        $this->get(route('dashboard'))->assertDontSee(route('menu-orders.index'), false)->assertSee(route('online-orders.index'), false);
    }

    public function test_the_dashboard_leads_to_menu_orders_and_delivery_app_orders_need_a_connected_app(): void
    {
        TableRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'kind' => 'order', 'service' => 'pickup',
            'items' => [['product_id' => $this->burger->id, 'name' => $this->burger->name, 'quantity' => 1, 'price' => 30]], 'total' => 30, 'contact' => ['name' => 'فهد', 'phone' => '0559998877']]);
        $page = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('طلبات منيو بانتظار القبول')->assertSee(route('menu-orders.index', ['tab' => 'pending']), false)->assertSee(route('menu-orders.index'), false);
        // طلبات تطبيقات التوصيل لا تظهر في القائمة قبل ربط تطبيق (طلب حسن 25/12)
        $page->assertDontSee(route('restaurant.delivery.index'), false);
        \App\Models\DeliveryChannel::forceCreate(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'platform' => 'hungerstation', 'connector' => 'direct', 'webhook_token' => str_repeat('t', 40), 'is_active' => true]);
        $this->get(route('dashboard'))->assertOk()->assertSee(route('restaurant.delivery.index'), false);
    }

    /** TAS-3932: العميل حقل واحد كنقطة البيع (بحث وإضافة من الحقل)، بلا حقلي الاسم والجوال، وزر الكاميرا داخل حقل البحث */
    public function test_the_new_order_dialog_has_one_customer_field_like_the_pos(): void
    {
        $html = $this->actingAs($this->owner)->get(route('menu-orders.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<label class="label" for="mn-party">'.preg_quote(__('العميل'), '#').'</label>\s*<select id="mn-party" name="party_id" class="input" data-picker="customer">#u', $html);
        $this->assertStringNotContainsString('id="mn-name"', $html);
        $this->assertStringNotContainsString('id="mn-phone"', $html);
        $this->assertDoesNotMatchRegularExpression('#id="mn-search"[^>]*data-cam-scan#', $html);

        $noPhone = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'بلا جوال', 'is_customer' => true]);
        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'party_id' => $noPhone->id, 'items' => $this->items()])
            ->assertSessionHasErrors(['party_id' => __('أضف جوال العميل من «تعديل البيانات» في حقل العميل.')]);

        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'name' => 'ريم', 'phone' => '0551234567', 'is_customer' => true]);
        $this->assertStringContainsString('data-phone="0551234567"', $this->get(route('menu-orders.index'))->getContent());
        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'party_id' => $party->id, 'items' => $this->items()])->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->assertSame($party->id, $order->party_id);
        $this->assertSame('0551234567', $order->contact()['phone'] ?? null);
    }

    /** طلب حسن (25/12، TAS-3943): رقم طلب رقمي من 8 أرقام، ونافذة الطلب عند الضغط على صفه، والرقم الداخلي بعد القبول */
    public function test_the_order_number_is_numeric_and_the_row_opens_the_order_dialog_with_the_internal_number_after_acceptance(): void
    {
        $req = TableRequest::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'kind' => 'order', 'service' => 'pickup',
            'items' => [['product_id' => $this->burger->id, 'name' => $this->burger->name, 'quantity' => 2, 'total' => 60, 'mods' => 'جبن إضافي', 'note' => 'بدون بصل']],
            'total' => 60, 'contact' => ['name' => 'فهد', 'phone' => '0559998877'], 'notes' => 'اتصل عند الوصول']);
        $ref = \App\Support\MenuReceipt::ref($req);
        $this->assertMatchesRegularExpression('/^[1-9]\d{7}$/', $ref);
        $next = new TableRequest;
        $next->id = $req->id + 1;
        $this->assertNotSame((string) ((int) $ref + 1), \App\Support\MenuReceipt::ref($next)); // المتتالي لا يُخمَّن
        $this->assertSame($req->id, \App\Support\MenuReceipt::findRef('#'.$ref)?->id);
        $this->assertSame($req->id, \App\Support\MenuReceipt::findRef(strtoupper(substr($req->public_id, -8)))?->id); // الرمز القديم بالحروف

        // الصف يحمل رقم الطلب ويفتح نافذته: الأصناف وإضافاتها وملاحظاتها، والعميل وجواله، والدفع، وأزرار القبول والرفض نفسها
        $page = $this->actingAs($this->owner)->get(route('menu-orders.index', ['tab' => 'pending']))->assertOk()
            ->assertSee('data-mo-open="r'.$req->public_id.'"', false)->assertSee('data-mo-detail="r'.$req->public_id.'"', false)->assertSee('id="mo-detail"', false);
        $tpl = $this->template($page->getContent(), 'r'.$req->public_id);
        foreach ([$ref, 'برجر لحم', 'جبن إضافي', 'ملاحظة: بدون بصل', 'فهد', '0559998877', 'اتصل عند الوصول', 'يُدفع عند الاستلام', 'يُعطى عند القبول', route('menu-orders.requests', [$req, 'accept'])] as $text) {
            $this->assertStringContainsString(e($text), $tpl, $text);
        }
        // البحث برقم الطلب من أي تبويب يجده بين طلبات القبول
        $this->get(route('menu-orders.index', ['q' => $ref]))->assertOk()->assertViewHas('tab', 'pending')->assertViewHas('requests', fn ($r) => $r->pluck('id')->all() === [$req->id]);
        $this->get(route('menu-orders.index', ['tab' => 'pending', 'q' => '0559998877']))->assertViewHas('requests', fn ($r) => $r->contains('id', $req->id));
        $this->get(route('menu-orders.index', ['tab' => 'pending', 'q' => '0500000000']))->assertViewHas('requests', fn ($r) => $r->isEmpty());

        // القبول يعطيه الرقم الداخلي: في الصف «#رقم» وتحته «طلب <الرقم>»، وفي النافذة الرقمان
        $this->post(route('menu-orders.requests', [$req, 'accept']))->assertSessionHas('status');
        $order = RestaurantOrder::findOrFail($req->fresh()->restaurant_order_id);
        $page = $this->get(route('menu-orders.index', ['tab' => 'open']))->assertOk()->assertSee('طلب '.$ref);
        $tpl = $this->template($page->getContent(), 'o'.$order->public_id);
        $this->assertStringContainsString('#'.$order->number, $tpl);
        $this->assertStringContainsString($ref, $tpl);
        $this->assertStringContainsString(route('menu-orders.action', [$order, 'cancel']), $tpl);
        $this->assertStringContainsString(route('menu-orders.timeline', $order), $tpl);
        $this->get(route('menu-orders.index', ['tab' => 'open', 'q' => $ref]))->assertViewHas('orders', fn ($o) => $o->pluck('id')->all() === [$order->id]);
        // الروابط باقية بالمعرّف العام لا بالرقم
        $this->assertStringNotContainsString('/'.$ref, route('menu-orders.timeline', $order));
    }

    private function template(string $html, string $key): string
    {
        $this->assertSame(1, preg_match('#<template data-mo-detail="'.preg_quote($key, '#').'">(.*?)</template>#s', $html, $m), $key);

        return str_replace('\\/', '/', $m[1]); // روابط @js في onclick
    }
}
