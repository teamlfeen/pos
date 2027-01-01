<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\SoldOutItem;
use App\Models\TableRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** رمز QR الطاولة: القائمة العامة، وطلب الضيف (ينتظر التأكيد)، والاستدعاء، والتأكيد من نقطة البيع وتطبيق النادل */
class TableQrTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $waiter;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الرمز', 'owner_name' => 'سالم', 'email' => 'qr@food.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        auth()->logout();
        $this->owner = User::where('email', 'qr@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first(), Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'J1'])->first()];
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الحجم', 'required' => '1', 'max_select' => '1',
            'options' => [['name' => 'عادي', 'price' => '', 'is_default' => '1'], ['name' => 'كبير', 'price' => '5']],
            'products' => [$this->burger->id],
        ])->assertSessionHasNoErrors();
        $this->waiter = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'النادل', 'email' => 'waiter-qr@food.test', 'password' => 'Secret123', 'role' => 'employee',
            'role_id' => Role::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'كاشير'])->value('id')]);
        $this->waiter->branches()->attach($this->register->branch_id);
        $this->mode('confirm'); // الإرسال المباشر له اختباره، والباقي على التأكيد
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9'); // عميل الاختبار يرسل الإنجليزية افتراضيًا
    }

    private function mode(string $mode): void
    {
        $this->actingAs($this->owner)->post(route('restaurant.tables.qr-mode'), ['mode' => $mode])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function table(int $n = 1): DiningTable
    {
        return DiningTable::where(['branch_id' => $this->register->branch_id, 'name' => 'طاولة '.$n])->firstOrFail();
    }

    private function option(string $name): int
    {
        return ModifierGroup::where('name', 'الحجم')->firstOrFail()->options()->where('name', $name)->value('id');
    }

    private function guestOrder(DiningTable $t, array $items, array $extra = [])
    {
        return $this->postJson(route('table.order', $t->qr_token), ['items' => $items] + $extra);
    }

    public function test_every_table_has_a_token_and_the_public_menu_lists_categories_prices_and_modifiers(): void
    {
        $t = $this->table();
        $this->assertSame(32, strlen($t->qr_token));
        $this->assertSame(10, DiningTable::where('branch_id', $this->register->branch_id)->distinct()->count('qr_token'));
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSee('طاولة 1')->assertSee('برجر لحم')->assertSee('الحجم')->assertSee('استدعاء النادل')->assertSee('إرسال الطلب');
        $this->get('/t/'.str_repeat('x', 32))->assertNotFound();
        // سطر العملة مخفي افتراضيًا (طلب حسن #44)، ويُظهره التاجر من تصميم المنيو (MenuDesignTest)
        $this->get('/t/'.$t->qr_token)->assertOk()->assertDontSee('data-price-note', false)->assertDontSee('الأسعار بالريال السعودي');
        $t->update(['is_active' => false]);
        $this->get('/t/'.$t->qr_token)->assertNotFound();
    }

    public function test_guest_order_waits_for_confirmation_then_goes_to_the_kitchen_on_the_table_order(): void
    {
        $t = $this->table(2);
        $id = $this->guestOrder($t, [
            ['product_id' => $this->burger->id, 'quantity' => 2, 'modifiers' => [$this->option('كبير')], 'note' => 'بدون بصل'],
            ['product_id' => $this->juice->id, 'quantity' => 1],
        ], ['guests' => 3, 'notes' => 'مستعجلين'])->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $tickets = fn () => KitchenTicket::where('branch_id', $this->register->branch_id)->count();
        $this->assertSame('pending', $req->status);
        $this->assertEquals(80.0, (float) $req->total); // (30 + 5) × 2 + 10، والأسعار شاملة الضريبة
        $this->assertSame(0, $tickets());
        $this->assertSame(1, $this->owner->notifications()->count());

        // يظهر في «الطاولات» بنقطة البيع
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()
            ->assertJsonPath('requests.0.id', $id)->assertJsonPath('requests.0.table', 'طاولة 2')->assertJsonPath('requests.0.items.0.mods', 'كبير');

        $res = $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk();
        $order = RestaurantOrder::findOrFail($res->json('order.id'));
        $this->assertSame($t->id, $order->dining_table_id);
        $this->assertSame(3, $order->guests);
        $this->assertStringContainsString('مستعجلين', $order->notes);
        $this->assertEquals(80.0, (float) $order->total);
        $this->assertSame(1, $tickets());
        $this->assertSame('accepted', $req->fresh()->status);
        $this->assertSame($order->id, $req->fresh()->restaurant_order_id);
        $this->assertNotEmpty($res->json('ticket_urls'));

        // الطلب الثاني من الطاولة نفسها يُضاف إلى طلبها المفتوح، والمطبخ يصله الجديد فقط
        $id2 = $this->guestOrder($t, [['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->option('كبير')], 'note' => 'بدون بصل']])->assertCreated()->json('id');
        $this->actingAs($this->waiter)->postJson(route('restaurant.requests.accept', TableRequest::find($id2)), ['register' => $this->register->id])->assertOk()->assertJsonPath('order.id', $order->id);
        $order->refresh();
        $this->assertEquals(3.0, (float) collect($order->items)->firstWhere('product_id', $this->burger->id)['quantity']);
        $this->assertSame(2, $tickets());
        $this->assertEquals(1.0, (float) KitchenTicket::latest('id')->first()->items[0]['qty']);

        // الحالة للضيف: الطلبان مؤكدان، وأصناف طلب الطاولة وإجماليه
        $this->getJson(route('table.status', $t->qr_token).'?ids='.$id.','.$id2)->assertOk()
            ->assertJsonPath('requests.0.status', 'accepted')->assertJsonPath('order.number', $order->number)->assertJsonCount(2, 'order.items');
        // لا يُؤكد مرتين
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::find($id2)), ['register' => $this->register->id])->assertStatus(422);
    }

    public function test_direct_mode_is_the_default_and_sends_guest_orders_straight_to_the_kitchen(): void
    {
        $est = $this->owner->establishment;
        $est->settings = array_diff_key($est->settings ?? [], ['table_qr' => 1]);
        $est->save();
        $t = $this->table(4);
        $tickets = fn () => KitchenTicket::where('branch_id', $this->register->branch_id)->count();
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSee('يصل طلبك إلى المطبخ مباشرة');

        $id = $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 2, 'note' => 'بدون ثلج']], ['guests' => 2])->assertCreated()->json('id');
        $req = TableRequest::findOrFail($id);
        $this->assertSame('accepted', $req->status);
        $this->assertNull($req->handled_by);
        $order = RestaurantOrder::findOrFail($req->restaurant_order_id);
        $this->assertSame($t->id, $order->dining_table_id);
        $this->assertNull($order->user_id);
        $this->assertSame(2, $order->guests);
        $this->assertSame(1, $tickets());
        $this->assertSame('بدون ثلج', KitchenTicket::latest('id')->first()->items[0]['note']);
        $this->assertStringContainsString('المطبخ', $this->owner->notifications()->latest()->first()->data['title']);

        // الطلب الثاني يُضاف إلى طلب الطاولة نفسه، والمطبخ يصله الجديد فقط
        $this->guestOrder($t, [['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->option('عادي')]]])->assertCreated();
        $this->assertSame(1, RestaurantOrder::where(['dining_table_id' => $t->id, 'status' => 'open'])->count());
        $this->assertSame(2, $tickets());
        $this->assertCount(2, $order->fresh()->items);
        $this->actingAs($this->owner)->getJson(route('restaurant.orders', ['register' => $this->register->id]))->assertOk()->assertJsonCount(0, 'requests');
    }

    public function test_dine_in_paid_first_keeps_the_guest_order_until_payment(): void
    {
        $this->mode('auto');
        $this->actingAs($this->owner)->post(route('restaurant.tables.pay-rules'), ['dine_in' => 'before', 'takeaway' => 'before', 'delivery' => 'after'])->assertSessionHasNoErrors();
        auth()->logout();
        $t = $this->table(5);
        $id = $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 2]])->assertCreated()->json('id');
        $this->assertSame('accepted', TableRequest::find($id)->status);
        $this->assertSame(0, KitchenTicket::where('branch_id', $this->register->branch_id)->count());
        $this->getJson(route('table.status', $t->qr_token).'?ids='.$id)->assertJsonPath('order.held', true);
        $this->get('/t/'.$t->qr_token)->assertSee('يصل المطبخ بعد الدفع', false);
    }

    public function test_item_note_is_a_row_and_the_merchant_can_turn_it_off_per_item(): void
    {
        // TAS-3428: صف «إضافة ملاحظة» يفتح الحقل، ومفعّل افتراضيًا لكل صنف
        $t = $this->table(5);
        $this->assertTrue($this->burger->fresh()->menu_note);
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSee('data-note-row', false)->assertSee('id="mNoteBtn"', false)->assertSee('إضافة ملاحظة')->assertDontSee('ملاحظة على الصنف (اختياري)');
        $menu = collect(app(\App\Services\TableRequests::class)->menu($t->branch))->flatMap(fn ($c) => $c['items']);
        $this->assertTrue($menu->firstWhere('id', $this->juice->id)['note']);

        // يوقفها التاجر للعصير من قسم «قائمة الطعام» في نموذج الصنف: تختفي من المنيو، والخادم يتجاهل ملاحظته
        $this->actingAs($this->owner)->put(route('products.update', $this->juice), ['name' => 'عصير برتقال', 'sku' => 'J1', 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1,
            'menu_form' => 1, 'menu_note' => 0])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertFalse($this->juice->fresh()->menu_note);
        $menu = collect(app(\App\Services\TableRequests::class)->menu($t->branch))->flatMap(fn ($c) => $c['items']);
        $this->assertFalse($menu->firstWhere('id', $this->juice->id)['note']);
        $this->assertTrue($menu->firstWhere('id', $this->burger->id)['note']);
        $id = $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1, 'note' => 'بدون ثلج'], ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->option('عادي')], 'note' => 'بدون بصل']])->assertCreated()->json('id');
        $items = TableRequest::findOrFail($id)->items;
        $this->assertSame([null, 'بدون بصل'], [$items[0]['note'] ?? null, $items[1]['note'] ?? null]);
    }

    public function test_menu_shows_the_most_ordered_items_of_the_branch(): void
    {
        $t = $this->table();
        $this->get('/t/'.$t->qr_token)->assertOk()->assertDontSee('الأكثر طلبًا')->assertSee('ابحث في القائمة');
        app(\App\Services\RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->juice->id, 'quantity' => 3]], 'payments' => [['method' => 'cash', 'amount' => 100]],
            'restaurant' => ['service' => 'dine_in', 'items' => [['product_id' => $this->juice->id, 'quantity' => 3]]],
        ])->assertCreated();
        auth()->logout();
        \Illuminate\Support\Facades\Cache::forget('menu.popular.'.$this->register->branch_id);
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSeeInOrder(['الأكثر طلبًا', 'عصير برتقال', 'برجر لحم']);
    }

    public function test_guest_order_is_validated(): void
    {
        $t = $this->table();
        $this->guestOrder($t, [['product_id' => $this->burger->id, 'quantity' => 1]])->assertStatus(422); // الحجم إجباري
        $this->guestOrder($t, [['product_id' => 999999, 'quantity' => 1]])->assertStatus(422);
        $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 0]])->assertStatus(422);
        SoldOutItem::mark($this->register->branch, $this->juice->id, true);
        $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1]])->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, TableRequest::count());
    }

    public function test_pending_orders_per_table_are_limited(): void
    {
        $t = $this->table();
        foreach (range(1, 3) as $i) {
            $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1]])->assertCreated();
        }
        $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1]])->assertStatus(422);
    }

    public function test_call_waiter_and_bill_are_not_duplicated_and_are_marked_done(): void
    {
        $t = $this->table(3);
        $a = $this->postJson(route('table.call', $t->qr_token), ['kind' => 'waiter'])->assertCreated()->json('id');
        $this->assertSame($a, $this->postJson(route('table.call', $t->qr_token), ['kind' => 'waiter'])->json('id'));
        $this->postJson(route('table.call', $t->qr_token), ['kind' => 'bill'])->assertCreated();
        $this->postJson(route('table.call', $t->qr_token), ['kind' => 'other'])->assertStatus(422);
        $this->assertSame(2, TableRequest::where('dining_table_id', $t->id)->count());

        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::find($a)), ['register' => $this->register->id])->assertOk()->assertJsonPath('order', null);
        $this->assertSame('done', TableRequest::find($a)->status);
        $this->assertSame(0, RestaurantOrder::where('branch_id', $this->register->branch_id)->count());
    }

    public function test_reject_and_waiter_app_sees_and_handles_requests(): void
    {
        $t = $this->table();
        $id = $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 2]])->json('id');
        Sanctum::actingAs($this->waiter);
        $this->getJson('/api/v1/restaurant?register_id='.$this->register->id)->assertOk()->assertJsonPath('data.requests.0.id', $id);
        $this->postJson('/api/v1/restaurant/requests/'.TableRequest::find($id)->public_id.'/reject', ['register' => $this->register->id])->assertOk();
        $this->assertSame('rejected', TableRequest::find($id)->status);
        $this->getJson(route('table.status', $t->qr_token).'?ids='.$id)->assertJsonPath('requests.0.status', 'rejected')->assertJsonPath('order', null);

        $id2 = $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1]])->json('id');
        $this->postJson('/api/v1/restaurant/requests/'.TableRequest::find($id2)->public_id.'/accept', ['register' => $this->register->id])->assertOk()->assertJsonPath('order.table_id', $t->id);
    }

    public function test_menu_only_mode_blocks_ordering_and_other_branches_cannot_handle_requests(): void
    {
        $t = $this->table();
        $this->actingAs($this->owner)->post(route('restaurant.tables.qr-mode'), ['mode' => 'menu'])->assertRedirect();
        auth()->logout();
        $this->get('/t/'.$t->qr_token)->assertOk()->assertDontSee('إرسال الطلب')->assertSee('استدعاء النادل');
        $this->guestOrder($t, [['product_id' => $this->juice->id, 'quantity' => 1]])->assertForbidden();
        $this->postJson(route('table.call', $t->qr_token), ['kind' => 'waiter'])->assertCreated();

        // مستخدم من منشأة أخرى لا يصل إلى طلبات هذه الطاولة
        $req = TableRequest::firstOrFail();
        $this->signupStore([
            'store_name' => 'مطعم آخر', 'owner_name' => 'خالد', 'email' => 'other@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        auth()->logout();
        $other = User::where('email', 'other@food.test')->first();
        $otherRegister = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $other->establishment_id))->first();
        $this->actingAs($other)->postJson(route('restaurant.requests.accept', $req), ['register' => $otherRegister->id])->assertNotFound();
        $this->actingAs($other)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertNotFound();
        $this->assertSame('pending', $req->fresh()->status);
    }

    public function test_qr_cards_print_and_token_renewal(): void
    {
        $t = $this->table();
        $old = $t->qr_token;
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertOk()->assertSee('طباعة رموز QR')->assertSee($t->menuUrl(), false);
        $this->actingAs($this->owner)->get(route('restaurant.tables.qr', ['branch' => $this->register->branch_id]))->assertOk()->assertSee('طاولة 10')->assertSee('data:image/svg+xml', false)
            ->assertSee('class="mark"', false); // الشعار في وسط الرمز (طلب حسن #119)
        $qr = \App\Support\Barcode::qrSvg('https://example.test/t/abc', 320, true);
        $this->assertGreaterThan(strlen(\App\Support\Barcode::qrSvg('https://example.test/t/abc', 320)), strlen($qr)); // تصحيح عالٍ = وحدات أكثر
        $this->actingAs($this->owner)->get(route('restaurant.tables.qr', ['branch' => $this->register->branch_id, 'table' => $t->id]))->assertOk()->assertSee('طاولة 1')->assertDontSee('طاولة 2');
        $this->actingAs($this->owner)->post(route('restaurant.tables.qr.renew', $t))->assertRedirect();
        $this->assertNotSame($old, $t->fresh()->qr_token);
        auth()->logout();
        $this->get('/t/'.$old)->assertNotFound();
        $this->get('/t/'.$t->fresh()->qr_token)->assertOk();
    }

    public function test_menu_in_english_uses_english_names_and_falls_back_to_arabic(): void
    {
        $t = $this->table();
        $this->actingAs($this->owner)->post(route('categories.store'), ['name' => 'المشويات', 'name_en' => 'Grills', 'sort' => 1])->assertSessionHasNoErrors();
        $cat = \App\Models\Category::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'المشويات'])->firstOrFail();
        $this->put(route('products.update', $this->burger), ['name' => 'برجر لحم', 'name_en' => 'Beef Burger', 'description' => 'لحم بقري', 'description_en' => 'Angus beef', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1, 'category_id' => $cat->id, 'menu_form' => 1])->assertSessionHasNoErrors();
        $g = ModifierGroup::where('name', 'الحجم')->firstOrFail();
        $this->put(route('restaurant.modifiers.update', $g), ['name' => 'الحجم', 'name_en' => 'Size', 'required' => '1', 'max_select' => '1', 'products' => [$this->burger->id],
            'options' => [['id' => $this->option('عادي'), 'name' => 'عادي', 'name_en' => 'Regular', 'is_default' => '1'], ['id' => $this->option('كبير'), 'name' => 'كبير', 'price' => '5']]])->assertSessionHasNoErrors();
        auth()->logout();

        // لغة المتصفح الإنجليزية تفتح القائمة بالإنجليزية، والناقص يبقى بالعربية
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/t/'.$t->qr_token)->assertOk()
            ->assertSee('Grills')->assertSee('Beef Burger')->assertSee('Angus beef')->assertSee('Size')->assertSee('Regular')->assertSee('كبير')->assertSee('عصير برتقال')
            ->assertSee('Call waiter', false)->assertSee('dir="ltr"', false)->assertDontSee('لحم بقري');
        // الزر يحفظ الاختيار ويعود إلى رابط الطاولة نفسه
        $this->get('/t/'.$t->qr_token.'?lang=ar')->assertRedirect(route('table.menu', $t->qr_token));
        $this->withHeader('Accept-Language', 'en')->get('/t/'.$t->qr_token)->assertOk()->assertSee('المشويات')->assertSee('برجر لحم')->assertSee('الحجم')->assertDontSee('Beef Burger');
        $this->get('/t/'.$t->qr_token.'?lang=en')->assertRedirect();
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSee('Beef Burger');

        // المطبخ يبقى بالعربية مهما كانت لغة الزبون
        $this->guestOrder($t, [['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->option('عادي')]]])->assertCreated();
        $this->assertSame('برجر لحم', TableRequest::latest('id')->first()->items[0]['name']);
        // وحالة طلب الطاولة تُعرض للزبون بلغته، والطلب نفسه محفوظ بالعربية
        $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::latest('id')->first()), ['register' => $this->register->id])->assertOk();
        auth()->logout();
        $this->assertSame('برجر لحم', $t->fresh()->openOrder->items[0]['name']);
        $this->getJson(route('table.status', $t->qr_token))->assertOk()
            ->assertJsonPath('order.items.0.name', 'Beef Burger')->assertJsonPath('order.items.0.mods', 'Regular');
        if (str_starts_with($t->name, 'طاولة')) {
            $this->get('/t/'.$t->qr_token)->assertSee('Your order — Table', false)->assertDontSee('— '.$t->name, false);
        }
    }

    public function test_menu_badges_and_calories_come_from_the_item_dialog(): void
    {
        $t = $this->table();
        $base = ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1];
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('الشارات')->assertSee('توصية الشيف');
        $this->put(route('products.update', $this->burger), $base + ['menu_form' => 1, 'menu_tags' => ['hot']])->assertSessionHasErrors('menu_tags.0');
        $this->put(route('products.update', $this->burger), $base + ['menu_form' => 1, 'menu_tags' => ['spicy', 'new'], 'calories' => 650])->assertSessionHasNoErrors();
        $this->assertSame(['new', 'spicy'], $this->burger->fresh()->menu_tags);
        // حفظ لا يأتي من تبويب القائمة (الإضافة السريعة) لا يمسح الشارات
        $this->put(route('products.update', $this->burger), $base)->assertSessionHasNoErrors();
        $this->assertSame(['new', 'spicy'], $this->burger->fresh()->menu_tags);
        auth()->logout();
        $this->get('/t/'.$t->qr_token)->assertOk()->assertSeeInOrder(['برجر لحم', 'جديد', 'حار', '650 سعرة']);
        $this->withHeader('Accept-Language', 'en')->get('/t/'.$t->qr_token.'?lang=en');
        $this->get('/t/'.$t->qr_token)->assertSee('Spicy')->assertSee('650 kcal');

        $this->actingAs($this->owner)->put(route('products.update', $this->burger), $base + ['menu_form' => 1])->assertSessionHasNoErrors();
        $this->assertNull($this->burger->fresh()->menu_tags);
    }

    public function test_categories_can_be_edited_ordered_and_deleted_when_empty(): void
    {
        $this->actingAs($this->owner)->post(route('categories.store'), ['name' => 'الأطباق الموسمية', 'sort' => ''])->assertSessionHasNoErrors();
        $this->post(route('categories.store'), ['name' => 'الأطباق الموسمية'])->assertSessionHasErrors('name');
        $cat = \App\Models\Category::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'الأطباق الموسمية'])->firstOrFail();
        $this->put(route('categories.update', $cat), ['name' => 'الحلى', 'name_en' => 'Desserts', 'sort' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['الحلى', 'Desserts', 0], [$cat->fresh()->name, $cat->fresh()->name_en, (int) $cat->fresh()->sort]);
        $this->get(route('products'))->assertOk()->assertSee('Desserts');

        $this->juice->update(['category_id' => $cat->id]);
        $this->delete(route('categories.destroy', $cat))->assertSessionHas('error');
        $this->assertModelExists($cat);
        $this->juice->update(['category_id' => null]);
        $this->delete(route('categories.destroy', $cat))->assertSessionHas('status');
        $this->assertModelMissing($cat);

        $other = \App\Models\Category::create(['establishment_id' => \App\Models\Establishment::where('id', '!=', $this->owner->establishment_id)->value('id'), 'name' => 'غيرنا']);
        $this->put(route('categories.update', $other), ['name' => 'x'])->assertNotFound();
        $this->delete(route('categories.destroy', $other))->assertNotFound();
    }

    public function test_branch_menu_link_is_view_only_with_contact_and_its_own_qr(): void
    {
        $branch = $this->register->branch;
        $this->assertSame(32, strlen($branch->menu_token));
        $branch->update(['phone' => '0112223344', 'address' => ['street' => 'طريق الملك فهد', 'district' => 'العليا', 'city' => 'الرياض']]);
        $this->get('/m/'.$branch->menu_token)->assertOk()->assertSee('برجر لحم')->assertSee('الحجم')->assertSee($branch->name)
            ->assertSee('tel:0112223344', false)->assertSee('google.com/maps', false)
            ->assertDontSee('استدعاء النادل')->assertDontSee('إرسال الطلب')->assertDontSee('اطلب أونلاين');
        $this->get('/m/'.$branch->menu_token.'?lang=en')->assertRedirect(route('branch.menu', $branch->menu_token));
        $this->get('/m/'.$branch->menu_token)->assertOk()->assertSee('Call us');
        $this->get('/m/'.str_repeat('z', 32))->assertNotFound();

        // من صفحة الطاولات: الرابط، وبطاقته المطبوعة، والتجديد يوقف القديم
        $this->actingAs($this->owner)->get(route('restaurant.tables.index', ['branch' => $branch->id]))->assertOk()->assertSee($branch->menuUrl())->assertSee('رابط قائمة الفرع');
        $this->get(route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]))->assertOk()->assertSee('امسح الرمز لعرض القائمة')->assertSee($branch->name)->assertDontSee('طاولة 1');
        $old = $branch->menu_token;
        $this->post(route('restaurant.tables.menu-qr.renew', ['branch' => $branch->id]))->assertSessionHas('status');
        auth()->logout();
        $this->get('/m/'.$old)->assertNotFound();
        $this->get('/m/'.$branch->fresh()->menu_token)->assertOk();

        // الفرع الذي ليس نشاطه مطعمًا لا تظهر قائمته
        $branch->activity->update(['mode' => 'retail']);
        $this->get('/m/'.$branch->fresh()->menu_token)->assertNotFound();
    }

    public function test_shared_link_has_a_preview_and_item_photos_have_thumbnails(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $branch = $this->register->branch;
        $this->get('/m/'.$branch->menu_token)->assertOk()
            ->assertSee('<meta property="og:title" content="مطعم الرمز — قائمة الطعام">', false)
            ->assertSee('og:image" content="'.route('branch.menu.logo', ['token' => $branch->menu_token, 'v' => substr(md5(''), 0, 8)]), false);
        $logo = $this->get(route('branch.menu.logo', $branch->menu_token))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([600, 600], array_slice(getimagesizefromstring($logo->getContent()), 0, 2));
        $this->get(route('branch.menu.logo', str_repeat('z', 32)))->assertNotFound();
        $this->get(route('table.menu', $this->table()->qr_token))->assertOk()->assertSee('اطلب من طاولتك مباشرة');

        // الصورة الأصلية 800 بكسل للنافذة، والمصغرة 400 للبطاقات تُولَّد مرة وتُحذف معها
        $this->actingAs($this->owner)->post(route('products.image.upload', $this->burger), ['image' => \Illuminate\Http\UploadedFile::fake()->image('b.jpg', 1600, 1200)])->assertSessionHasNoErrors();
        auth()->logout();
        $burger = $this->burger->fresh();
        $this->get('/m/'.$branch->menu_token)->assertSee($burger->thumbUrl(), false);
        $this->get($burger->thumbUrl())->assertOk();
        $thumb = dirname($burger->image_path).'/thumbs/'.basename($burger->image_path);
        $this->assertSame([400, 300], array_slice(getimagesizefromstring(\Illuminate\Support\Facades\Storage::disk('local')->get($thumb)), 0, 2));
        $this->get(route('products.thumb', $burger->id.'-aaaaaaaaaa.webp'))->assertNotFound();
        \App\Support\ProductImage::delete($burger);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($thumb);
    }
}
