<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\ModifierGroup;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\StorePage;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StorePageBlocks;
use App\Services\StoreThemes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * الرف الدوّار (TAS-4276، فكرة ريل «Crema Spiral»، طلب حسن chat:59875): قسم يختاره أي متجر، منتجاته على رف منحنٍ يدور،
 * واسم النشط على مسار منحنٍ فوقه، وسعره وزر السلة تحته.
 */
class StoreShelfBlockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'shelf-shop', 'name' => 'متجر الرف', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    /** @return Collection<int, Product> منتجات بسيطة بسعر تُضاف مباشرة */
    private function products(int $n = 4): Collection
    {
        $ps = OnlineOrderService::catalogQuery($this->store)->whereNull('parent_id')->where('price', '>', 0)->whereDoesntHave('variants')->whereDoesntHave('modifierGroups')->orderBy('id')->limit($n)->get();
        // مبيعات بيانات العينة عشوائية فقد تُنفد صنفًا فيظهر «نفدت الكمية» بدل زر الإضافة: رصيد ثابت يجعل الاختبار حتميًا
        \Illuminate\Support\Facades\DB::table('stock_levels')->whereIn('product_id', $ps->pluck('id'))->update(['quantity' => 50]);

        return $ps;
    }

    private function page(array $blocks): StorePage
    {
        $page = $this->store->pages()->firstOrCreate(['slug' => 'shelf'], ['title' => 'الرف', 'is_active' => true]);
        $this->actingAs($this->owner)->put(route('online-stores.pages.update', [$this->store, $page]), ['title' => 'الرف', 'is_active' => 1, 'blocks' => json_encode($blocks)])->assertRedirect();

        return $page->refresh();
    }

    public function test_shelf_is_offered_and_saved_normalised(): void
    {
        $this->assertArrayHasKey('shelf', StorePageBlocks::TYPES);
        $this->assertContains('shelf', StoreThemes::BLOCK_TYPES);
        $ids = $this->products()->pluck('public_id')->all();
        $b = $this->page([['type' => 'shelf', 'title' => 'التشكيلة', 'source' => 'picked', 'products' => [...$ids, 'bad id!'], 'deco' => 'confetti', 'auto' => 7]])->blocks[0];
        $this->assertSame(['picked', $ids, 'none', 5, 'center'], [$b['source'], $b['products'], $b['deco'], $b['auto'], $b['style']['align']]);

        $b = $this->page([['type' => 'shelf', 'title' => 'التشكيلة', 'title_en' => 'The lineup', 'source' => 'best', 'deco' => 'beans', 'auto' => '0', 'button' => 'كل المحاصيل', 'link' => '/products']])->blocks[0];
        $this->assertSame(['best', 'beans', 0, 'The lineup', 'كل المحاصيل', '/products'], [$b['source'], $b['deco'], $b['auto'], $b['title_en'], $b['button'], $b['link']]);
    }

    public function test_shelf_renders_its_products_on_the_curve_with_the_add_button(): void
    {
        $ps = $this->products();
        $html = $this->get($this->page([['type' => 'shelf', 'title' => 'التشكيلة', 'source' => 'picked', 'products' => $ps->pluck('public_id')->all(), 'deco' => 'beans', 'auto' => 3, 'button' => 'كل المحاصيل', 'link' => '/products']])->url($this->store))
            ->assertOk()->assertSee('data-shelf=', false)->assertSee('data-auto="3"', false)->assertSee('window.storeShelf', false)->assertSee('<textPath', false)
            ->assertSee('M-10 40 Q50 120 110 40', false)->assertSee('class="sh-deco', false)->assertSee('كل المحاصيل')->getContent();
        foreach ($ps as $i => $p) {
            $this->assertStringContainsString('data-sh-item="'.$i.'" data-name="'.e($p->name).'"', $html);
            $this->assertStringContainsString('data-add="'.$p->id.'"', $html); // رقم المنتج نفسه الذي تضيف به السلة
        }
        // اسم الأول على المسار المنحني، وسعره وحده ظاهر، وسعر البقية مخفي حتى تصير نشطة
        $this->assertStringContainsString('data-sh-name>'.e($ps[0]->name).'</textPath>', $html);
        $this->assertSame($ps->count() - 1, preg_match_all('/data-sh-info="\d+"\s+hidden/', $html));
        $this->assertSame($ps->count(), substr_count($html, 'data-sh-dot="'));
        // المنحنى في السكربت هو منحنى الرف نفسه: y = 80٪ - 40٪ × (x / 60٪)²
        $this->assertStringContainsString('h * (.8 - .4 * Math.min(1.6, (x / half) ** 2))', $html);
        $this->assertStringContainsString("matchMedia('(prefers-reduced-motion: reduce)')", $html);
    }

    /** بعد الإضافة يصير زر الرف والبطاقات عدادًا (−/+) كبطاقات المشهد، و«اختر الخيارات» يفتح العرض السريع من أسفل الشاشة (طلبا حسن IMG_6880 وIMG_6881، TAS-4280) */
    public function test_shelf_add_turns_into_a_stepper_and_options_open_the_sheet(): void
    {
        $ps = $this->products(3);
        // منتج له خيارات إجبارية: «اختر الخيارات» بدل الإضافة المباشرة
        $opt = $ps->pop();
        $group = ModifierGroup::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'الحجم', 'min_select' => 1, 'max_select' => 1, 'is_active' => true, 'sort' => 1]);
        $group->options()->createMany([['name' => 'صغير', 'price' => 0, 'is_default' => true, 'sort' => 1], ['name' => 'كبير', 'price' => 4, 'sort' => 2]]);
        $opt->modifierGroups()->attach($group->id);

        $html = $this->get($this->page([['type' => 'shelf', 'title' => 'التشكيلة', 'source' => 'picked', 'products' => $ps->pluck('public_id')->all()]])->url($this->store))->assertOk()->getContent();
        foreach ($ps as $p) {
            $this->assertMatchesRegularExpression('~data-stepper="'.$p->id.'">\s*<button[^>]*data-add="'.$p->id.'"[^>]*data-step-add~', $html);
            $this->assertStringContainsString('data-step-dec="'.$p->id.'"', $html);
            $this->assertMatchesRegularExpression('~data-add="'.$p->id.'"[^>]*data-step-inc~', $html);
        }
        $this->assertStringContainsString('id="quickDlg"', $html);
        // الاسم المنحني كلمةً كلمة (سفاري يفكك العربية على textPath)، ولا تباعد حروف يفصلها
        $this->assertStringContainsString('<g class="sh-name" data-sh-words></g>', $html);
        $this->assertStringNotContainsString('letter-spacing: .01em', $html);

        // بطاقات المنتجات: عداد للبسيط، و«اختر الخيارات» يفتح العرض السريع للمنتج نفسه حتى لو أخفى التاجر زر «!»
        $this->store->update(['design' => ['listing' => ['quick' => false]]]);
        $list = $this->get('/s/shelf-shop/products')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~data-stepper="'.$ps[0]->id.'">\s*<button[^>]*data-step-add data-card-cart~', $list);
        $this->assertMatchesRegularExpression('~data-card-cart data-product-link data-quick="'.$opt->public_id.'">~', $list);
        $this->assertStringContainsString('id="quickDlg"', $list);
        // داخل الصفحة المضمّنة لا عرض سريع ولا لوحة
        $this->get(route('store.product', [$this->store->slug, $opt->public_id], false).'?embed=1')->assertOk()->assertDontSee('id="quickDlg"', false)->assertDontSee('id="productPanel"', false);
    }

    public function test_shelf_without_products_is_hidden_from_visitors_and_hinted_in_the_editor(): void
    {
        $page = $this->page([['type' => 'shelf', 'title' => 'التشكيلة', 'source' => 'picked', 'products' => []]]);
        $this->get($page->url($this->store))->assertOk()->assertDontSee('data-shelf=', false)->assertDontSee(__('اختر منتجات لتظهر على الرف.'));
        $this->get($page->url($this->store).'?preview=1')->assertOk();
    }

    public function test_shelf_is_in_the_editor_with_its_fields_and_english(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.pages.edit', [$this->store, $this->store->pages()->create(['slug' => 'x', 'title' => 'س', 'is_active' => true])]))
            ->assertOk()->assertSee("shelf: [['hint', 'hint', L.shelfHint]", false)->assertSee(__('رف دوّار'));
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['رف دوّار', 'الزخرفة العائمة', 'التدوير التلقائي', 'اختر منتجات لتظهر على الرف.', 'المنتج السابق', 'المنتج التالي', 'حبوب قهوة', 'بلا تدوير تلقائي', ':n ثوانٍ'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }
}
