<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\InvoiceItem;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Plan;
use App\Models\Product;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\TableRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * أحجام الصنف (TAS-3404): «له أحجام متغيرة» في نافذة الصنف يبني متغيرات بخيار واحد (لكل حجم سعره ورمزه واسمه بالإنجليزية)،
 * والإضافات على الصنف الأب تنطبق على كل الأحجام، والمنيو يعرض الحجم قسمًا إجباريًا والطلب بالحجم نفسه وسعره من الخادم.
 */
class ProductSizesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private CashRegister $register;

    private ModifierGroup $extras;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'برجر الأحجام', 'owner_name' => 'سالم', 'email' => 'sizes@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        $this->owner = User::where('email', 'sizes@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->branch = $this->register->branch;
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'الإضافات', 'required' => '1', 'max_select' => '2',
            'options' => [['name' => 'جبن', 'price' => '4'], ['name' => 'صوص', 'price' => '2'], ['name' => '', 'price' => '']],
        ])->assertSessionHasNoErrors();
        $this->extras = ModifierGroup::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'الإضافات'])->firstOrFail();
    }

    private function sizes(): array
    {
        return [
            ['name' => 'عادي', 'name_en' => 'Regular', 'price' => 20, 'sku' => ''],
            ['name' => 'وسط', 'name_en' => 'Medium', 'price' => 25, 'sku' => 'BRG-M'],
            ['name' => 'كبير', 'name_en' => 'Large', 'price' => 30, 'sku' => ''],
        ];
    }

    private function createBurger(array $over = []): Product
    {
        $this->actingAs($this->owner)->post(route('products.store'), array_replace([
            'name' => 'برجر دجاج', 'name_en' => 'Chicken burger', 'sku' => 'BRG', 'type' => 'made', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1,
            'sizes_form' => 1, 'has_sizes' => 1, 'sizes' => $this->sizes(), 'mods_form' => 1, 'modifier_groups' => [$this->extras->id],
        ], $over))->assertSessionHasNoErrors();

        return Product::withTemplates()->where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'BRG'])->firstOrFail();
    }

    /** @return \Illuminate\Support\Collection<string, Product> */
    private function children(Product $parent)
    {
        return Product::where('parent_id', $parent->id)->orderBy('variant_sort')->get()->keyBy(fn ($c) => $c->variantLabel());
    }

    private function opt(string $name): int
    {
        return ModifierOption::where('modifier_group_id', $this->extras->id)->where('name', $name)->value('id');
    }

    public function test_sizes_switch_builds_one_option_variants_with_price_sku_english_name_and_parent_modifiers(): void
    {
        $burger = $this->createBurger();
        $this->assertTrue($burger->has_variants);
        $this->assertSame('made', $burger->type, 'صنف المطعم يبقى «يُحضَّر عند البيع»');
        $this->assertSame([['name' => 'الحجم', 'values' => ['عادي', 'وسط', 'كبير']]], $burger->variant_options);

        $kids = $this->children($burger);
        $this->assertSame(['عادي', 'وسط', 'كبير'], $kids->keys()->all());
        $this->assertSame([20.0, 25.0, 30.0], $kids->map(fn ($c) => (float) $c->price)->values()->all());
        $this->assertSame(['Regular', 'Medium', 'Large'], $kids->pluck('variant_en')->all());
        $this->assertSame('BRG-M', $kids['وسط']->sku);
        $this->assertNotSame('', $kids['عادي']->sku);
        $this->assertSame(['made'], $kids->pluck('type')->unique()->values()->all());
        $this->assertSame('برجر دجاج — كبير', $kids['كبير']->name);
        // الإضافات على الأب تنطبق على كل الأحجام
        foreach ($kids as $c) {
            $this->assertSame([$this->extras->id], $c->modifierGroups()->pluck('modifier_groups.id')->all());
        }

        $values = $burger->fresh()->formValues();
        $this->assertSame(['عادي', 'وسط', 'كبير'], array_column($values['sizes'], 'name'));
        $this->assertSame('الحجم', $values['size_option']);
        $this->assertFalse($values['multi_variants']);
    }

    public function test_editing_sizes_renames_reprices_reorders_adds_and_deactivates_without_deleting(): void
    {
        $burger = $this->createBurger();
        $kids = $this->children($burger);
        $this->actingAs($this->owner)->put(route('products.update', $burger), [
            'name' => 'برجر دجاج', 'sku' => 'BRG', 'type' => 'made', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1, 'sizes_form' => 1, 'has_sizes' => 1,
            'sizes' => [
                ['id' => $kids['كبير']->id, 'name' => 'كبير جدًا', 'name_en' => 'XL', 'price' => 35, 'sku' => $kids['كبير']->sku],
                ['id' => $kids['عادي']->id, 'name' => 'عادي', 'name_en' => 'Regular', 'price' => 21, 'sku' => $kids['عادي']->sku],
                ['name' => 'عائلي', 'name_en' => 'Family', 'price' => 50, 'sku' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $burger->refresh();
        $this->assertSame(['كبير جدًا', 'عادي', 'عائلي'], $burger->variant_options[0]['values']);
        $this->assertSame('made', $burger->type);
        $all = Product::where('parent_id', $burger->id)->get()->keyBy('id');
        $this->assertSame(['الحجم' => 'كبير جدًا'], $all[$kids['كبير']->id]->variant_values, 'إعادة التسمية تعدّل الحجم نفسه');
        $this->assertSame([35.0, 0], [(float) $all[$kids['كبير']->id]->price, $all[$kids['كبير']->id]->variant_sort]);
        $this->assertFalse($all[$kids['وسط']->id]->is_active, 'الحجم المحذوف من الجدول يُوقف ولا يُحذف');
        $this->assertCount(4, $all);
        $this->assertSame(['كبير جدًا', 'عادي', 'عائلي'], array_column($burger->formValues()['sizes'], 'name'));
    }

    /** BUG-4477: صنف بحجمين يحذف التاجر أحدهما فيبقى بحجم واحد، والمحذوف يُوقف بفواتيره، ويظهر الباقي في المنيو صنفًا بلا اختيار */
    public function test_a_sized_item_can_drop_to_one_size_but_not_to_none(): void
    {
        $burger = $this->createBurger(['sizes' => array_slice($this->sizes(), 0, 2)]);
        $kids = $this->children($burger);
        $form = ['name' => 'برجر دجاج', 'sku' => 'BRG', 'type' => 'made', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1, 'sizes_form' => 1, 'has_sizes' => 1];

        $this->put(route('products.update', $burger), $form + ['sizes' => [
            ['id' => $kids['وسط']->id, 'name' => 'وسط', 'name_en' => 'Medium', 'price' => 25, 'sku' => $kids['وسط']->sku],
        ]])->assertSessionHasNoErrors();
        $burger->refresh();
        $this->assertTrue($burger->has_variants);
        $this->assertSame(['وسط'], $burger->variant_options[0]['values']);
        $this->assertFalse($kids['عادي']->fresh()->is_active, 'الحجم المحذوف يُوقف ولا يُحذف');
        $this->assertSame(['وسط'], array_column($burger->formValues()['sizes'], 'name'));

        // الحجم الباقي صنف واحد في المنيو بلا قائمة أحجام
        $items = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1);
        $item = $items->firstWhere('id', $kids['وسط']->id);
        $this->assertNotNull($item);
        $this->assertArrayNotHasKey('opts', $item);

        // حذف آخر حجم مرفوض برسالة واضحة، ولا يتغير شيء
        $this->put(route('products.update', $burger), $form + ['sizes' => []])->assertSessionHasErrors(['sizes' => __('أبقِ حجمًا واحدًا على الأقل. لإيقاف الصنف كله أوقفه من قائمة الأصناف.')]);
        $this->assertTrue($kids['وسط']->fresh()->is_active);

        // ويعود الحجم المحذوف بإضافته باسمه
        $this->put(route('products.update', $burger), $form + ['sizes' => [
            ['id' => $kids['وسط']->id, 'name' => 'وسط', 'price' => 25, 'sku' => $kids['وسط']->sku], ['name' => 'عادي', 'price' => 20, 'sku' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertTrue($kids['عادي']->fresh()->is_active);
        $this->assertCount(2, Product::where('parent_id', $burger->id)->get());
    }

    public function test_sizes_need_two_unique_named_priced_rows_and_free_skus(): void
    {
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'شاي', 'sku' => 'TEA', 'type' => 'made', 'unit' => 'كوب', 'price' => 5, 'is_active' => 1])->assertSessionHasNoErrors();
        $base = ['name' => 'برجر', 'sku' => 'BRG', 'type' => 'made', 'unit' => 'حبة', 'price' => 20, 'is_active' => 1, 'sizes_form' => 1, 'has_sizes' => 1];
        $this->post(route('products.store'), $base + ['sizes' => [['name' => 'عادي', 'price' => 20]]])->assertSessionHasErrors('sizes');
        $this->post(route('products.store'), $base + ['sizes' => [['name' => 'عادي', 'price' => 20], ['name' => 'عادي', 'price' => 25]]])->assertSessionHasErrors('sizes');
        $this->post(route('products.store'), $base + ['sizes' => [['name' => 'عادي', 'price' => 20], ['name' => 'كبير', 'price' => '']]])->assertSessionHasErrors('sizes');
        $this->post(route('products.store'), $base + ['sizes' => [['name' => 'عادي', 'price' => 20, 'sku' => 'TEA'], ['name' => 'كبير', 'price' => 25]]])->assertSessionHasErrors('sizes');
        $this->assertFalse(Product::withTemplates()->where('sku', 'BRG')->exists(), 'الرفض لا يترك صنفًا ناقصًا');
        // المفتاح المطفأ يحفظ صنفًا عاديًا
        $this->post(route('products.store'), array_replace($base, ['has_sizes' => 0, 'sizes' => [['name' => 'عادي', 'price' => 20]]]))->assertSessionHasNoErrors();
        $this->assertFalse(Product::where('sku', 'BRG')->firstOrFail()->has_variants);
    }

    public function test_menu_card_starts_from_the_lowest_size_with_a_required_size_section_in_both_languages(): void
    {
        $burger = $this->createBurger();
        $card = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1)->firstWhere('name', 'برجر دجاج');
        $this->assertNotNull($card);
        $this->assertSame([20.0, true], [(float) $card['price'], $card['from']]);
        $this->assertSame('الحجم', $card['otitle']);
        $this->assertSame(['عادي', 'وسط', 'كبير'], array_column($card['opts'], 'name'));
        $this->assertSame($this->extras->id, $card['opts'][2]['mods'][0]['id']);
        $this->assertNull($card['img']);

        // الحجم بلا صورة خاصة يأخذ صورة الصنف الأب في البطاقة والنافذة
        $burger->forceFill(['image_path' => 'product-images/'.$burger->establishment_id.'/'.$burger->id.'-abcdefghij.webp'])->save();
        $card = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1)->firstWhere('name', 'برجر دجاج');
        $this->assertStringEndsWith('/media/products/'.$burger->id.'-abcdefghij.webp', $card['img']);

        app()->setLocale('en');
        $card = collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1)->firstWhere('name', 'Chicken burger');
        $this->assertSame('Size', $card['otitle']);
        $this->assertSame(['Regular', 'Medium', 'Large'], array_column($card['opts'], 'name'));
        app()->setLocale('ar');

        $page = $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')->get(route('branch.menu', tap($this->branch)->renewMenuToken()->menu_token))->assertOk();
        $page->assertSee('data-sec-nav', false)->assertSee('يبدأ من');
    }

    public function test_table_order_with_a_size_is_priced_by_the_server_and_rejects_parent_inactive_foreign_sizes_and_missing_required_extras(): void
    {
        $burger = $this->createBurger();
        $kids = $this->children($burger);
        $table = DiningTable::where('branch_id', $this->branch->id)->firstOrFail();
        auth()->logout();
        $order = fn (array $item) => $this->postJson(route('table.order', $table->qr_token), ['items' => [$item + ['quantity' => 1]]]);

        // الحجم الكبير مع جبن: 30 + 4 من الخادم، وسعر يرسله الزبون لا يُعتد به
        $order(['product_id' => $kids['كبير']->id, 'modifiers' => [$this->opt('جبن')], 'price' => 1])->assertSuccessful();
        $req = TableRequest::latest('id')->first();
        $this->assertSame($kids['كبير']->id, $req->items[0]['product_id']);
        $this->assertSame('برجر دجاج — كبير', $req->items[0]['name']);
        $this->assertEquals(34, $req->total);
        TableRequest::query()->delete();

        // الإضافات إجبارية (حد أدنى 1)
        $order(['product_id' => $kids['عادي']->id, 'modifiers' => []])->assertUnprocessable()->assertJsonValidationErrors('items');
        // الصنف الأب بلا حجم ليس في القائمة
        $order(['product_id' => $burger->id, 'modifiers' => [$this->opt('صوص')]])->assertUnprocessable()->assertJsonValidationErrors('items');
        // حجم موقوف
        $kids['وسط']->update(['is_active' => false]);
        $order(['product_id' => $kids['وسط']->id, 'modifiers' => [$this->opt('صوص')]])->assertUnprocessable()->assertJsonValidationErrors('items');
        // حجم من صنف منشأة أخرى
        $this->signupStore([
            'store_name' => 'مطعم آخر', 'owner_name' => 'ليلى', 'email' => 'other@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        $other = User::where('email', 'other@food.test')->first();
        $this->actingAs($other)->post(route('products.store'), ['name' => 'بيتزا', 'sku' => 'PZ', 'type' => 'made', 'unit' => 'حبة', 'price' => 40, 'is_active' => 1,
            'sizes_form' => 1, 'has_sizes' => 1, 'sizes' => [['name' => 'صغير', 'price' => 30], ['name' => 'كبير', 'price' => 50]]])->assertSessionHasNoErrors();
        $foreign = Product::where('establishment_id', $other->establishment_id)->whereNotNull('parent_id')->firstOrFail();
        auth()->logout();
        $order(['product_id' => $foreign->id])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(0, TableRequest::count());
    }

    public function test_pos_sells_the_chosen_size_with_extras_and_its_sku_on_the_invoice(): void
    {
        $burger = $this->createBurger();
        $kids = $this->children($burger);
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $kids['وسط']->id, 'quantity' => 2, 'unit_price' => 25, 'modifiers' => [$this->opt('جبن'), $this->opt('صوص')]]],
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ])->assertSuccessful();
        $item = InvoiceItem::latest('id')->firstOrFail();
        $this->assertSame($kids['وسط']->id, $item->product_id);
        $this->assertSame('BRG-M', $item->product->sku);
        $this->assertEqualsWithDelta(31, (float) $item->unit_price, 0.01);
        $this->assertSame(['جبن', 'صوص'], array_column($item->modifiers, 'name'));

        // صفحة نقطة البيع تحمل اسم القسم والاسم الإنجليزي للحجم لنافذة الاختيار
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()->assertSee('"vtitle":"\\u0627\\u0644\\u062d\\u062c\\u0645"', false)->assertSee('"ven":"Medium"', false);
    }

    public function test_staff_app_groups_sizes_of_a_made_item_without_stock_so_it_is_not_shown_out_of_stock(): void
    {
        $burger = $this->createBurger();
        \Laravel\Sanctum\Sanctum::actingAs($this->owner, ['*']);
        $group = collect($this->getJson('/api/v1/products?grouped=1&per_page=100&register_id='.$this->register->id)->assertOk()->json('data'))
            ->firstWhere('parent_id', $burger->id)['group'];
        $this->assertSame([3, 20.0, 30.0], [$group['count'], (float) $group['price_min'], (float) $group['price_max']]);
        $this->assertNull($group['stock'], 'الأحجام لا تتتبع المخزون كالصنف المفرد');
        $this->assertTrue($this->getJson('/api/v1/products/'.$burger->public_id.'/variants?register_id='.$this->register->id)->assertOk()->json('parent.sizes'));
    }

    public function test_modifier_group_page_lists_the_parent_not_its_sizes_and_saving_keeps_the_parent_link(): void
    {
        $burger = $this->createBurger();
        $kids = $this->children($burger);
        $listed = $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk()->viewData('products')->pluck('id');
        $this->assertContains($burger->id, $listed->all(), 'الصنف الأب يظهر في «الأصناف»');
        $this->assertEmpty($listed->intersect($kids->pluck('id'))->all(), 'الأحجام لا تظهر أصنافًا منفصلة');
        $group = $this->get(route('restaurant.modifiers.index'))->viewData('groups')->firstWhere('id', $this->extras->id);
        $this->assertSame([$burger->id], $group->products->pluck('id')->all());
        $this->assertSame(1, $group->products_count);

        // حفظ المجموعة يُبقي الأب، ولا يقبل ربط حجم منفرد
        $this->put(route('restaurant.modifiers.update', $this->extras), [
            'name' => 'الإضافات', 'required' => '1', 'max_select' => '2',
            'options' => [['id' => $this->opt('جبن'), 'name' => 'جبن', 'price' => '4'], ['id' => $this->opt('صوص'), 'name' => 'صوص', 'price' => '2']],
            'products' => [$burger->id, $kids['كبير']->id],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$burger->id, ...$kids->pluck('id')], $this->extras->products()->pluck('products.id')->all());

        // إلغاء الأب من المجموعة يلغيها عن أحجامه
        $this->put(route('restaurant.modifiers.update', $this->extras), [
            'name' => 'الإضافات', 'required' => '1', 'max_select' => '2',
            'options' => [['id' => $this->opt('جبن'), 'name' => 'جبن', 'price' => '4'], ['id' => $this->opt('صوص'), 'name' => 'صوص', 'price' => '2']],
            'products' => [],
        ])->assertSessionHasNoErrors();
        $this->assertSame([], $kids['عادي']->modifierGroups()->pluck('modifier_groups.id')->all());
    }

    public function test_variant_counts_use_arabic_plural_forms(): void
    {
        $this->assertSame(['متغير واحد', 'متغيران', '3 متغيرات', '10 متغيرات', '11 متغيرًا', '100 متغير', '103 متغيرات'],
            array_map(fn ($n) => Product::variantsLabel($n), [1, 2, 3, 10, 11, 100, 103]));
        $this->createBurger();
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('3 متغيرات')->assertDontSee('3 متغير ');
    }
}
