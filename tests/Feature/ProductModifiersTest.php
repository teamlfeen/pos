<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إضافات الصنف بأسعار (وضع المطعم): الإعداد، والسعر في الفاتورة، والتحقق، وتذكرة المطبخ */
class ProductModifiersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    private Product $juice;

    private ModifierGroup $size;

    private ModifierGroup $extras;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الإضافات', 'owner_name' => 'سالم', 'email' => 'mods@food.test', 'phone' => '0501112255',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'mods@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        foreach ([['B1', 'برجر لحم', 30], ['J1', 'عصير برتقال', 10]] as [$sku, $name, $price]) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'حبة', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->burger, $this->juice] = [$this->product('B1'), $this->product('J1')];

        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الحجم', 'required' => '1', 'max_select' => '1',
            'options' => [['name' => 'عادي', 'price' => '', 'is_default' => '1'], ['name' => 'كبير', 'price' => '5'], ['name' => '', 'price' => '']],
            'products' => [$this->burger->id],
        ])->assertRedirect(route('restaurant.modifiers.index'))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الإضافات', 'required' => '0', 'max_select' => '2',
            'options' => [['name' => 'جبن', 'price' => '4'], ['name' => 'صوص', 'price' => '2'], ['name' => 'بدون بصل', 'price' => '0']],
            'products' => [$this->burger->id],
        ])->assertSessionHasNoErrors();
        $this->size = ModifierGroup::where('name', 'الحجم')->firstOrFail();
        $this->extras = ModifierGroup::where('name', 'الإضافات')->firstOrFail();
    }

    private function product(string $sku): Product
    {
        return Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
    }

    private function opt(string $name): int
    {
        return ModifierOption::whereHas('group', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->where('name', $name)->value('id');
    }

    private function sell(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 500]]]);
    }

    public function test_groups_are_managed_from_settings(): void
    {
        $this->assertSame(['عادي', 'كبير'], $this->size->options->pluck('name')->all()); // الصف الفارغ يُهمل
        $this->assertSame(1, $this->size->min_select);
        $this->assertSame([$this->burger->id], $this->size->products()->pluck('products.id')->all());
        $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk()->assertSee('الحجم')->assertSee('إجباري · خيار واحد')->assertSee('برجر لحم');
        $this->actingAs($this->owner)->get(route('restaurant.tables.index'))->assertSee(route('restaurant.modifiers.index'), false);

        // التعديل: خيار يُحذف وآخر يُضاف، والربط يتغير
        $big = $this->opt('كبير');
        $this->actingAs($this->owner)->put(route('restaurant.modifiers.update', $this->size), [
            'name' => 'الحجم', 'required' => '1', 'max_select' => '1', 'is_active' => '1',
            'options' => [['id' => $big, 'name' => 'كبير', 'price' => '6'], ['name' => 'عائلي', 'price' => '12']],
            'products' => [$this->burger->id, $this->juice->id],
        ])->assertSessionHasNoErrors();
        $this->size->refresh();
        $this->assertSame(['كبير', 'عائلي'], $this->size->options->pluck('name')->all());
        $this->assertEquals(6, ModifierOption::find($big)->price);
        $this->assertSame(2, $this->size->products()->count());

        // بلا خيارات أو بخيار مكرر: خطأ
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'x', 'options' => [['name' => '']]])->assertSessionHasErrors('options');
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'x', 'options' => [['name' => 'أ'], ['name' => 'أ']]])->assertSessionHasErrors('options');

        // منشأة أخرى لا تعدّل المجموعة
        $other = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($other)->delete(route('restaurant.modifiers.destroy', $this->size))->assertNotFound();
        $this->actingAs($this->owner)->delete(route('restaurant.modifiers.destroy', $this->extras))->assertRedirect();
        $this->assertNull(ModifierGroup::find($this->extras->id));
    }

    public function test_pos_receives_the_groups_of_each_product(): void
    {
        $products = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('modDlg', false)->viewData('products');
        $burger = $products->firstWhere('id', $this->burger->id);
        $this->assertSame(['الحجم', 'الإضافات'], collect($burger['mods'])->pluck('name')->all());
        $this->assertTrue($burger['mods'][0]['options'][0]['def']);
        $this->assertSame([], $products->firstWhere('id', $this->juice->id)['mods']->all());
    }

    public function test_options_raise_the_price_and_show_on_the_invoice(): void
    {
        $r = $this->sell([
            ['product_id' => $this->burger->id, 'quantity' => 2, 'modifiers' => [$this->opt('كبير'), $this->opt('جبن'), $this->opt('بدون بصل')]],
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('عادي')]],
        ])->assertCreated();
        $invoice = Invoice::with('items')->findOrFail($r->json('id'));
        [$big, $plain] = [$invoice->items[0], $invoice->items[1]];
        $this->assertEqualsWithDelta(39 / 30, (float) $big->line_total / 2 / (float) $plain->line_total, 0.0001); // 30 + 5 + 4 + 0
        $this->assertSame(['كبير', 'جبن', 'بدون بصل'], array_column($big->modifiers, 'name'));
        $this->assertSame('الحجم', $big->modifiers[0]['group']);
        $this->assertSame('كبير، جبن، بدون بصل', $big->modifiersText());
        $this->actingAs($this->owner)->get(route('invoices.show', $invoice))->assertOk()->assertSee('+ كبير، جبن، بدون بصل');
        $this->actingAs($this->owner)->get(route('invoices.print', $invoice))->assertOk()->assertSee('كبير، جبن، بدون بصل');

        // المرتجع يحمل الإضافات نفسها
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), ['items' => [['invoice_item_id' => $big->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'خطأ', 'cash_register_id' => $this->register->id])->assertSessionHasNoErrors();
        $this->assertSame($big->modifiers, Invoice::where('kind', 'credit_note')->latest('id')->first()->items[0]->modifiers);
    }

    public function test_choices_are_checked_against_the_product_groups(): void
    {
        $this->sell([['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => []]])->assertStatus(422)->assertJsonFragment(['اختر «الحجم» لـ«برجر لحم».']);
        $this->sell([['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('عادي'), $this->opt('كبير')]]])->assertStatus(422);
        $this->sell([['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('عادي'), $this->opt('جبن'), $this->opt('صوص'), $this->opt('بدون بصل')]]])->assertStatus(422);
        $this->sell([['product_id' => $this->juice->id, 'quantity' => 1, 'modifiers' => [$this->opt('جبن')]]])->assertStatus(422);
        // فاتورة من خارج نقطة البيع (بلا خيارات): بسعر الصنف
        $this->assertNull(Invoice::find($this->sell([['product_id' => $this->burger->id, 'quantity' => 1]])->assertCreated()->json('id'))->items[0]->modifiers);
    }

    public function test_kitchen_ticket_lists_the_options_and_a_change_is_sent_as_void_and_new(): void
    {
        $table = \App\Models\DiningTable::where('branch_id', $this->register->branch_id)->orderBy('id')->first();
        $body = fn ($items, $over = []) => $over + ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $table->id, 'total' => 0, 'items' => $items];
        $big = [$this->opt('جبن'), $this->opt('كبير')];
        $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body([
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => $big],
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('عادي')]],
        ]))->assertCreated();
        $order = RestaurantOrder::latest('id')->first();
        $this->assertCount(2, $order->items);
        $this->assertEquals([['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 1, 'note' => null, 'mods' => 'كبير، جبن'], ['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 1, 'note' => null, 'mods' => 'عادي']], KitchenTicket::latest('id')->first()->items);

        // الترتيب لا يغير السطر، وتغيير الإضافة = إلغاء القديم وإرسال الجديد
        $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body([
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => array_reverse($big)],
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('كبير')]],
        ], ['revision' => $order->revision]))->assertOk();
        $this->assertEquals([['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 1, 'note' => null, 'mods' => 'كبير'], ['name' => 'برجر لحم', 'unit' => 'حبة', 'qty' => 1, 'note' => null, 'mods' => 'عادي', 'void' => true]], KitchenTicket::latest('id')->first()->items);
        $this->actingAs($this->owner)->get(route('restaurant.tickets.print', KitchenTicket::latest('id')->first()))->assertOk()->assertSee('+ كبير');

        // الطلب لا يُحفظ بخيار غير صحيح
        $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order->refresh()), $body([['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => []]], ['revision' => $order->revision]))->assertStatus(422);
    }

    private function level(Product $p): float
    {
        return (float) \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->value('quantity');
    }

    public function test_an_option_deducts_its_ingredient_from_stock_and_returns_it(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'شريحة جبن', 'sku' => 'R1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 0, 'cost' => 0.5, 'is_active' => 1, 'is_sellable' => 0])->assertSessionHasNoErrors();
        $cheese = $this->product('R1');
        app(\App\Services\StockService::class)->move($this->register->location_id, $cheese, 50, 'manual_fill', null, $this->owner, 0.5);

        // الخيار «جبن» يخصم شريحتين عن كل برجر
        $this->actingAs($this->owner)->put(route('restaurant.modifiers.update', $this->extras), [
            'name' => 'الإضافات', 'required' => '0', 'max_select' => '2', 'is_active' => '1',
            'options' => [['id' => $this->opt('جبن'), 'name' => 'جبن', 'price' => '4', 'product_id' => $cheese->id, 'quantity' => '2'], ['id' => $this->opt('صوص'), 'name' => 'صوص', 'price' => '2']],
            'products' => [$this->burger->id],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk()->assertSee('شريحة جبن');

        $r = $this->sell([
            ['product_id' => $this->burger->id, 'quantity' => 3, 'modifiers' => [$this->opt('عادي'), $this->opt('جبن')]],
            ['product_id' => $this->burger->id, 'quantity' => 1, 'modifiers' => [$this->opt('عادي'), $this->opt('صوص')]],
        ])->assertCreated();
        $this->assertEquals(44, $this->level($cheese)); // 3 × 2
        $invoice = Invoice::with('items')->findOrFail($r->json('id'));
        $line = $invoice->items[0];
        $this->assertSame($cheese->id, $line->modifiers[1]['product_id']);
        $this->assertEquals(1.0, (float) $line->unit_cost - (float) $invoice->items[1]->unit_cost); // تكلفة الشريحتين

        // المرتجع يعيد الخامة حسب نسخة البيع حتى لو تغيّر الإعداد بعدها
        ModifierOption::whereKey($this->opt('جبن'))->update(['quantity' => 5]);
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), ['items' => [['invoice_item_id' => $line->id, 'quantity' => 2]], 'refund' => ['method' => 'cash'], 'reason' => 'خطأ', 'cash_register_id' => $this->register->id])->assertSessionHasNoErrors();
        $this->assertEquals(48, $this->level($cheese));
    }

    public function test_an_option_ingredient_must_be_a_stock_item_with_a_quantity(): void
    {
        $body = fn (array $opt) => ['name' => 'x', 'options' => [['name' => 'جبن', 'price' => '1'] + $opt]];
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), $body(['product_id' => $this->juice->id, 'quantity' => '1']))->assertSessionHasErrors('options'); // خدمة لا مخزون لها
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'خبز', 'sku' => 'R2', 'type' => 'stock', 'unit' => 'حبة', 'price' => 0, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), $body(['product_id' => $this->product('R2')->id, 'quantity' => '']))->assertSessionHasErrors('options');
        $other = Product::where('establishment_id', '!=', $this->owner->establishment_id)->where('type', 'stock')->firstOrFail();
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), $body(['product_id' => $other->id, 'quantity' => '1']))->assertSessionHasErrors('options'); // من منشأة أخرى
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), $body(['product_id' => $this->product('R2')->id, 'quantity' => '0.5']))->assertSessionHasNoErrors();
        $this->assertEquals(0.5, (float) ModifierOption::where('product_id', $this->product('R2')->id)->value('quantity'));
    }

    public function test_an_option_replaces_a_recipe_ingredient_instead_of_adding_to_it(): void
    {
        // TAS-3963: لاتيه بوصفة (18 غ بن و180 مل حليب طازج)، و«حليب الشوفان» يحل محل الطازج بكميته في الوصفة
        $raw = function (string $sku, string $name, string $unit, float $cost) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'stock', 'unit' => $unit, 'price' => 0, 'cost' => $cost, 'is_active' => 1, 'is_sellable' => 0])->assertSessionHasNoErrors();
            $p = $this->product($sku);
            app(\App\Services\StockService::class)->move($this->register->location_id, $p, 2000, 'manual_fill', null, $this->owner, $cost);

            return $p;
        };
        [$beans, $milk, $oat] = [$raw('M1', 'حبوب إسبريسو', 'جرام', 0.12), $raw('M2', 'حليب طازج', 'مل', 0.006), $raw('M3', 'حليب الشوفان', 'مل', 0.014)];
        $latte = Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'L1', 'name' => 'لاتيه', 'type' => 'made', 'price' => 18, 'cost' => 0, 'is_active' => true, 'is_sellable' => true]);
        $latte->components()->attach([$beans->id => ['quantity' => 18], $milk->id => ['quantity' => 180]]);
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الحليب', 'required' => '1', 'max_select' => '1',
            'options' => [['name' => 'طازج', 'price' => '', 'is_default' => '1'], ['name' => 'شوفان', 'price' => '3', 'product_id' => $oat->id, 'quantity' => '', 'replaces_id' => $milk->id]],
            'products' => [$latte->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame($milk->id, ModifierOption::whereKey($this->opt('شوفان'))->value('replaces_id'));

        $r = $this->sell([
            ['product_id' => $latte->id, 'quantity' => 2, 'modifiers' => [$this->opt('شوفان')]],
            ['product_id' => $latte->id, 'quantity' => 1, 'modifiers' => [$this->opt('طازج')]],
        ])->assertCreated();
        $this->assertEquals([2000 - 54, 2000 - 180, 2000 - 360], [$this->level($beans), $this->level($milk), $this->level($oat)]);
        $items = Invoice::with('items')->findOrFail($r->json('id'))->items;
        $this->assertEquals(round(18 * 0.12 + 180 * 0.014, 4), round((float) $items[0]->unit_cost, 4)); // البن والشوفان، بلا الطازج
        $this->assertEquals(round(18 * 0.12 + 180 * 0.006, 4), round((float) $items[1]->unit_cost, 4));

        // البديل بلا خامة يخصمها، أو بخامة الوصفة نفسها: يُرفض
        $group = ModifierGroup::where('name', 'الحليب')->firstOrFail();
        $put = fn (array $o) => $this->actingAs($this->owner)->put(route('restaurant.modifiers.update', $group), ['name' => 'الحليب', 'required' => '1', 'max_select' => '1', 'is_active' => '1',
            'options' => [['name' => 'طازج', 'is_default' => '1'], ['name' => 'شوفان'] + $o], 'products' => [$latte->id]]);
        $put(['replaces_id' => $milk->id])->assertSessionHasErrors('options');
        $put(['product_id' => $milk->id, 'replaces_id' => $milk->id])->assertSessionHasErrors('options');
    }
}
