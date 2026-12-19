<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Support\RichText;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * صفحة المنتج في المتجر (TAS-2786): الوصف المختصر بتنسيقه، وإخفاء المواصفات الفارغة، والخيارات والخدمات الإضافية
 * (اختيار واحد أو متعدد بحدوده، ومجانية أو مدفوعة) في السلة والطلب والفاتورة، وملاحظة العميل، و«أرسل كهدية».
 */
class StoreProductExtrasTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    private ModifierGroup $wrap;

    private ModifierGroup $extras;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'gift-shop', 'name' => 'متجر الهدايا', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->whereDoesntHave('modifierGroups')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->register->location_id)->pluck('product_id'))->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null, 'no_discount' => true, 'specs' => null, 'brand_id' => null, 'warranty_months' => null, 'calories' => null,
            'description' => "عطر **فاخر** يدوم طويلًا.\n\n# المكونات\n- عود\n- ورد\n<script>alert(1)</script>"]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);

        // التغليف: اختيار واحد إجباري (العادي مجاني)، والإضافات: متعدد حتى 2
        $est = $this->owner->establishment_id;
        $this->wrap = ModifierGroup::create(['establishment_id' => $est, 'name' => 'التغليف', 'min_select' => 1, 'max_select' => 1, 'is_active' => true, 'sort' => 1]);
        $this->wrap->options()->createMany([['name' => 'تغليف عادي', 'price' => 0, 'is_default' => true, 'sort' => 1], ['name' => 'تغليف فاخر', 'price' => 15, 'sort' => 2]]);
        $this->extras = ModifierGroup::create(['establishment_id' => $est, 'name' => 'إضافات', 'min_select' => 0, 'max_select' => 2, 'is_active' => true, 'sort' => 2]);
        $this->extras->options()->createMany([['name' => 'بطاقة إهداء', 'price' => 5, 'sort' => 1], ['name' => 'ورد طبيعي', 'price' => 25, 'sort' => 2], ['name' => 'شريطة', 'price' => 0, 'sort' => 3]]);
        $this->product->modifierGroups()->sync([$this->wrap->id, $this->extras->id]);
    }

    private function opt(string $name): int
    {
        return ModifierOption::where('name', $name)->value('id');
    }

    private function order(array $items, array $more = [])
    {
        return $this->postJson(route('store.order', $this->store->slug), [
            'name' => 'ريم', 'phone' => '0551234567', 'fulfilment' => 'pickup', 'consent' => 1, 'items' => $items,
        ] + $more);
    }

    public function test_description_is_short_with_read_more_and_safe_formatting(): void
    {
        $html = RichText::render("عطر **فاخر**\n\n# المكونات\n- عود\n- ورد\n<b>x</b>")->toHtml();
        $this->assertStringContainsString('<strong>فاخر</strong>', $html);
        $this->assertStringContainsString('<h3>المكونات</h3><ul><li>عود</li><li>ورد</li></ul>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertSame('عطر فاخر', RichText::plain('عطر **فاخر**'));

        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertSee('data-desc', false)->assertSee('id="descMore"', false)->assertSee('اقرأ المزيد')
            ->assertSee('<strong>فاخر</strong>', false)->assertSee('<li>عود</li>', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            // لا مواصفات كتبها التاجر ولا ماركة/ضمان/سعرات: القسم لا يظهر
            ->assertDontSee('data-specs', false);

        $this->product->update(['specs' => [['label' => 'الحجم', 'value' => '100 مل']]]);
        $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertSee('data-specs', false)->assertSee('100 مل');
    }

    public function test_product_page_shows_allergens_and_nutrition_facts_only_when_written(): void
    {
        $url = route('store.product', [$this->store->slug, $this->product->public_id]);
        $this->get($url)->assertOk()->assertDontSee('data-facts', false);

        // الحقائق الغذائية (TAS-3642): المسببات بأيقوناتها، والجدول بالوحدة، والصفر قيمة مكتوبة
        $this->product->update(['allergens' => ['milk'], 'nutrition' => ['sodium' => 640, 'fat' => 12.5, 'trans' => 0]]);
        $this->get($url)->assertOk()->assertSee('data-facts', false)->assertSee('الحقائق الغذائية')->assertSee('الحليب')
            ->assertSeeInOrder(['الدهون', '12.5', 'الدهون المتحولة', '0', 'الصوديوم', 'ملغ', '640'])->assertDontSee('الكافيين');
    }

    public function test_product_page_lists_option_groups_with_free_and_paid_options_and_the_card_links_to_it(): void
    {
        $this->product->update(['store_note' => true, 'store_gift' => true]);
        $res = $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertSee('data-mods', false)->assertSee('data-note', false)->assertSee('id="lineNote"', false)
            ->assertSee('data-gift-open', false)->assertSee('id="giftDlg"', false)
            ->assertDontSee('id="appleBtn"', false); // البطاقات غير مفعّلة
        $groups = json_decode(json_decode('"'.\Illuminate\Support\Str::betweenFirst($res->getContent(), 'GROUPS = JSON.parse(\'', '\')').'"'), true);
        $g = collect($groups ?? [])->first();
        $this->assertNotNull($g, 'GROUPS payload');
        $this->assertSame('التغليف', $g[0]['name']);
        $this->assertSame(1, $g[0]['min']);
        $this->assertSame(1, $g[0]['max']);
        $this->assertEquals(0.0, $g[0]['options'][0]['price']);
        $this->assertTrue($g[0]['options'][0]['default']);
        $this->assertSame(2, $g[1]['max']);

        // خيار إجباري: البطاقة تفتح صفحة المنتج بدل الإضافة المباشرة
        $this->get(route('store.products', $this->store->slug))->assertOk()
            ->assertDontSee('data-add="'.$this->product->id.'"', false);
    }

    public function test_order_lines_carry_options_price_and_note_and_enforce_the_group_limits(): void
    {
        // الإجباري ناقص
        $this->order([['product_id' => $this->product->id, 'quantity' => 1, 'modifiers' => []]])->assertStatus(422)->assertJsonValidationErrors('items');
        // أكثر من خيار في مجموعة الاختيار الواحد
        $this->order([['product_id' => $this->product->id, 'quantity' => 1, 'modifiers' => [$this->opt('تغليف عادي'), $this->opt('تغليف فاخر')]]])->assertStatus(422);
        // أكثر من حد المتعدد
        $this->order([['product_id' => $this->product->id, 'quantity' => 1, 'modifiers' => [$this->opt('تغليف عادي'), $this->opt('بطاقة إهداء'), $this->opt('ورد طبيعي'), $this->opt('شريطة')]]])->assertStatus(422);

        // المنتج نفسه بخيارين مختلفين = سطران، والزيادة على السعر، والمجاني بلا زيادة
        $this->order([
            ['product_id' => $this->product->id, 'quantity' => 2, 'modifiers' => [$this->opt('تغليف فاخر'), $this->opt('بطاقة إهداء')], 'note' => 'اكتبوا: إلى أمي'],
            ['product_id' => $this->product->id, 'quantity' => 1, 'modifiers' => [$this->opt('تغليف عادي'), $this->opt('شريطة')]],
        ])->assertCreated();
        $o = OnlineOrder::with('items')->latest('id')->first();
        $this->assertCount(2, $o->items);
        [$fancy, $plain] = [$o->items->firstWhere('note', 'اكتبوا: إلى أمي'), $o->items->firstWhere('note', null)];
        $this->assertEquals(120.0, (float) $fancy->price);     // 100 + 15 + 5
        $this->assertEquals(240.0, (float) $fancy->line_total);
        $this->assertEquals(100.0, (float) $plain->price);
        $this->assertSame(['التغليف', 'إضافات'], array_column($fancy->modifiers, 'group'));
        $this->assertSame('تغليف فاخر، بطاقة إهداء', $fancy->modifiersText());
        $this->assertEquals(340.0, (float) $o->total);

        // التاجر يرى الخيارات وملاحظة العميل، والعميل في صفحة طلبه
        $this->actingAs($this->owner)->get(route('online-orders.show', $o))->assertOk()
            ->assertSee('data-item-mods', false)->assertSee('تغليف فاخر، بطاقة إهداء')->assertSee('data-item-note', false)->assertSee('اكتبوا: إلى أمي');
        $this->get(route('store.track', $o->public_token))->assertOk()->assertSee('تغليف فاخر، بطاقة إهداء')->assertSee('اكتبوا: إلى أمي');

        // الفاتورة تحمل نسخة الخيارات وقت الطلب ولو حُذف الخيار بعده
        ModifierOption::whereKey($this->opt('بطاقة إهداء'))->delete();
        $invoice = app(OnlineOrderService::class)->invoice($o->fresh(), $this->register, [['method' => 'cash', 'amount' => 340]], $this->owner);
        $line = $invoice->items->first(fn ($i) => (float) $i->list_price === 120.0) ?? $invoice->items()->get()->first(fn ($i) => $i->modifiers && count($i->modifiers) === 2);
        $this->assertNotNull($line);
        $this->assertSame('تغليف فاخر، بطاقة إهداء', $line->modifiersText());
        $this->assertEquals(340.0, (float) $invoice->total);
    }

    public function test_quote_prices_options_per_cart_line(): void
    {
        $res = $this->postJson(route('store.quote', $this->store->slug), ['items' => [
            ['product_id' => $this->product->id, 'quantity' => 1, 'key' => $this->product->id.'~a', 'modifiers' => [$this->opt('تغليف فاخر'), $this->opt('ورد طبيعي')]],
            ['product_id' => $this->product->id, 'quantity' => 1, 'key' => (string) $this->product->id],
        ]])->assertOk();
        $this->assertSame($this->product->id.'~a', $res->json('lines.0.key'));
        $this->assertEquals(140.0, $res->json('lines.0.total'));
        $this->assertSame('تغليف فاخر، ورد طبيعي', $res->json('lines.0.mods'));
        $this->assertEquals(100.0, $res->json('lines.1.total'));
        $this->assertEquals(240.0, $res->json('subtotal'));
    }

    public function test_gift_details_are_saved_with_the_order_and_shown_to_merchant_and_customer(): void
    {
        $item = [['product_id' => $this->product->id, 'quantity' => 1, 'modifiers' => [$this->opt('تغليف عادي')]]];
        $this->order($item, ['gift' => ['name' => 'سلمى', 'phone' => '12345']])->assertStatus(422)->assertJsonValidationErrors('gift.phone');
        $this->order($item, ['gift' => ['name' => 'سلمى', 'phone' => '0559998877', 'message' => 'كل عام وأنت بخير', 'hide_price' => true]])->assertCreated();
        $o = OnlineOrder::latest('id')->first();
        $this->assertSame(['name' => 'سلمى', 'phone' => '0559998877', 'message' => 'كل عام وأنت بخير', 'hide_price' => true], $o->gift);

        $this->actingAs($this->owner)->get(route('online-orders.show', $o))->assertOk()->assertSee('data-order-gift', false)->assertSee('سلمى')->assertSee('كل عام وأنت بخير')->assertSee('لا تُرفق الفاتورة');
        $this->get(route('store.track', $o->public_token))->assertOk()->assertSee('data-track-gift', false)->assertSee('سلمى');

        // بلا اسم مستلم = ليس هدية
        $this->order($item, ['gift' => ['name' => '']])->assertCreated();
        $this->assertNull(OnlineOrder::latest('id')->first()->gift);
    }

    public function test_merchant_sets_options_note_and_gift_from_the_product_dialog(): void
    {
        $this->actingAs($this->owner);
        $this->owner->establishment->update(['addons' => null]);
        $this->product->modifierGroups()->sync([]);
        $this->get(route('products'))->assertOk()->assertSee('name="modifier_groups[]"', false)->assertSee('name="store_gift"', false)->assertSee('التغليف');

        $values = $this->product->fresh()->formValues();
        $this->put(route('products.update', $this->product), array_merge(collect($values)->only(['name', 'sku', 'unit', 'type', 'price'])->all(), [
            'store_form' => 1, 'store_note' => 1, 'store_gift' => 1, 'modifier_groups' => [$this->extras->id],
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $p = $this->product->fresh();
        $this->assertTrue($p->store_note);
        $this->assertTrue($p->store_gift);
        $this->assertSame([$this->extras->id], $p->modifierGroups()->pluck('modifier_groups.id')->all());
        $this->assertSame([$this->extras->id], $p->formValues()['modifier_groups']);

        // الصنف بمتغيرات: مجموعاته تنتقل إلى كل متغيراته
        $tpl = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('has_variants', true)->firstOrFail();
        $tv = $tpl->formValues();
        $this->put(route('products.update', $tpl), array_merge(collect($tv)->only(['name', 'sku', 'unit', 'type', 'price'])->all(), ['store_form' => 1, 'modifier_groups' => [$this->wrap->id]]))->assertRedirect()->assertSessionHasNoErrors();
        foreach (Product::where('parent_id', $tpl->id)->get() as $child) {
            $this->assertSame([$this->wrap->id], DB::table('product_modifier_group')->where('product_id', $child->id)->pluck('modifier_group_id')->map(fn ($id) => (int) $id)->all());
        }
    }
}
