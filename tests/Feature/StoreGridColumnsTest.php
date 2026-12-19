<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-2935: عدد البطاقات في الصف لكل جهاز (من بطاقة واحدة)، والبطاقة الواحدة بعرضها وتخطيطها، وإطار البطاقة */
class StoreGridColumnsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'grid', 'name' => 'متجر الشبكة', 'is_active' => true, 'pickup' => true]);
        Product::create(['establishment_id' => $this->owner->establishment_id, 'sku' => 'GRID-1', 'name' => 'منتج الشبكة', 'price' => 50, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true]);
    }

    private function design(array $ls, array $extra = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'tab' => 'listing', 'ls_form' => 1, 'ls' => $ls] + $extra);
    }

    /** فهرس صفحة التصميم شريط جانبي بأسماء قصيرة ووصف كل قسم (طلب حسن #27) */
    public function test_design_index_is_a_sidebar_with_short_names(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-design-index', false)->assertSee('lg:grid-cols-[15rem_minmax(0,1fr)]', false)
            ->assertSee('أقسام سطح المكتب')->assertSee('الرأس والشعار')->assertSee('الرأس: ألوانه والشعار والأيقونات والشريط العلوي');
    }

    public function test_normalization_defaults_and_fallbacks(): void
    {
        $d = OnlineStore::listingDesign([]);
        $this->assertSame([5, 2, 'md', 'stack', 'line'], [$d['cols'], $d['cols_mobile'], $d['one_width'], $d['one_layout'], $d['card']['frame']]);
        $d = OnlineStore::listingDesign(['cols' => 1, 'cols_mobile' => 3, 'one_width' => 'full', 'one_layout' => 'side', 'card' => ['frame' => 'none']]);
        $this->assertSame([1, 3, 'full', 'side', 'none'], [$d['cols'], $d['cols_mobile'], $d['one_width'], $d['one_layout'], $d['card']['frame']]);
        $d = OnlineStore::listingDesign(['cols' => 9, 'cols_mobile' => 4, 'one_width' => 'huge', 'one_layout' => 'x', 'card' => ['frame' => 'glow']]);
        $this->assertSame([5, 2, 'md', 'stack', 'line'], [$d['cols'], $d['cols_mobile'], $d['one_width'], $d['one_layout'], $d['card']['frame']]);
    }

    public function test_grid_classes_for_each_device_and_single_card(): void
    {
        $g = OnlineStore::listingDesign(['cols' => 1, 'cols_mobile' => 1, 'one_width' => 'lg', 'one_layout' => 'side']);
        $cls = explode(' ', OnlineStore::gridClass($g));
        foreach (['grid-cols-1', 'sm:grid-cols-1', 'store-one-m', 'store-one-d', 'store-one-side'] as $c) {
            $this->assertContains($c, $cls);
        }
        $this->assertSame('--one-w:960px', OnlineStore::gridStyle($g));
        $this->assertNull(OnlineStore::gridStyle(OnlineStore::listingDesign(['cols' => 1, 'one_width' => 'full'])));
        // صفوف الرئيسية الأفقية (الأكثر مبيعًا، وصل حديثًا) لا تأخذ البطاقة الواحدة على الكمبيوتر: أربع في الصف (مراجعة TAS-2935)
        $this->assertStringContainsString('lg:w-[calc((100%-2.25rem)/4)]', OnlineStore::rowItemClass($g));
        $this->assertStringNotContainsString('var(--one-w', OnlineStore::rowItemClass($g));

        // ثلاث بطاقات على الجوال وأربع على الواسعة: لا قيود البطاقة الواحدة
        $g = OnlineStore::listingDesign(['cols' => 4, 'cols_mobile' => 3, 'one_layout' => 'side']);
        $this->assertSame('grid-cols-3 store-m3 sm:grid-cols-3 lg:grid-cols-4', OnlineStore::gridClass($g));
        $this->assertNull(OnlineStore::gridStyle($g));
        $this->assertStringContainsString('w-[30%]', OnlineStore::rowItemClass($g));
    }

    public function test_merchant_saves_columns_single_card_and_frame_and_store_renders_them(): void
    {
        $this->design(['cols' => 1, 'cols_mobile' => 3, 'one_width' => 'sm', 'one_layout' => 'side', 'card' => ['frame' => 'none']])->assertSessionHasNoErrors();
        $ls = $this->store->fresh()->designed()['listing'];
        $this->assertSame([1, 3, 'sm', 'side', 'none'], [$ls['cols'], $ls['cols_mobile'], $ls['one_width'], $ls['one_layout'], $ls['card']['frame']]);

        $page = $this->get('/s/grid/products')->assertOk();
        $page->assertSee('grid-cols-3 store-m3 sm:grid-cols-1 store-one-d store-one-side', false)
            ->assertSee('style="--one-w:480px"', false)
            ->assertSee('data-frame="none"', false)->assertSee('store-card-bare', false);

        // الرئيسية: قسم «كل المنتجات» يتبع الإعداد نفسه
        $this->get('/s/grid')->assertOk()->assertSee('store-grid grid gap-3 grid-cols-3 store-m3 sm:grid-cols-1 store-one-d store-one-side', false);

        $this->design(['cols' => 3, 'cols_mobile' => 2, 'card' => ['frame' => 'shadow']])->assertSessionHasNoErrors();
        $this->get('/s/grid/products')->assertOk()->assertSee('data-frame="shadow"', false)->assertDontSee('--one-w', false)->assertDontSee('store-card-bare', false);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->design(['cols' => 7, 'cols_mobile' => 4, 'one_width' => 'xl', 'one_layout' => 'grid', 'card' => ['frame' => 'glow']])
            ->assertSessionHasErrors(['ls.cols', 'ls.cols_mobile', 'ls.one_width', 'ls.one_layout', 'ls.card.frame']);
    }

    public function test_design_page_shows_the_new_controls(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.design', $this->store).'?tab=listing')->assertOk()
            ->assertSee('name="ls[one_width]"', false)->assertSee('name="ls[one_layout]"', false)->assertSee('name="ls[card][frame]"', false)
            ->assertSee('name="ls[cols_mobile]" value="3"', false)->assertSee('name="ls[cols]" value="1"', false);
    }
}
