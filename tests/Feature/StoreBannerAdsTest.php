<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\StoreBanner;
use App\Models\StorePage;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * البنرات الإعلانية (TAS-2838): التاجر يضع البنر في الرئيسية أو أعلى قسم أو بين المنتجات أو صفحة المنتج أو السلة،
 * ويختار وجهته (منتج، قسم، عرض، صفحة، رابط) ومدته وصورتيه، ويرى مرات الظهور والنقر.
 */
class StoreBannerAdsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    private Category $cat;

    private Category $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'promo-shop', 'name' => 'متجر البنرات', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('is_active', true)->where('has_variants', false)->where('track_batches', false)
            ->whereNull('parent_id')->whereNotNull('category_id')->orderBy('id')->firstOrFail();
        $this->cat = $this->product->category;
        $this->other = Category::where('establishment_id', $this->owner->establishment_id)->whereKeyNot($this->cat->id)->whereNull('parent_id')
            ->whereHas('products')->firstOrFail();
    }

    private function create(array $over = []): StoreBanner
    {
        $this->actingAs($this->owner)->post(route('online-stores.banners.store', $this->store), $over + [
            'name' => 'عرض الصيف', 'placement' => 'category_top', 'category_id' => $this->cat->id, 'after_row' => 2,
            'target_type' => 'product', 'target_id' => $this->product->id, 'title' => 'خصم الصيف', 'button' => 'تسوّق الآن', 'is_active' => 1,
            'image_file' => UploadedFile::fake()->image('desk.jpg', 1600, 500),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return StoreBanner::latest('id')->firstOrFail();
    }

    private function catPage(Category $c): string
    {
        return $this->get(route('store.products', [$this->store->slug, 'c' => $c->public_id]))->assertOk()->getContent();
    }

    public function test_category_banner_shows_only_in_its_category_and_click_goes_to_the_product(): void
    {
        $b = $this->create();
        $this->assertSame('category_top', $b->placement);
        $this->assertNotNull($b->image);
        Storage::disk('local')->assertExists($b->image);

        $html = $this->catPage($this->cat);
        $this->assertStringContainsString('data-promo="'.$b->public_id.'"', $html);
        $this->assertStringContainsString('خصم الصيف', $html);
        $this->assertStringContainsString('تسوّق الآن', $html);
        $this->assertStringNotContainsString('data-promo="'.$b->public_id.'"', $this->catPage($this->other));

        $this->get($b->clickUrl($this->store))->assertRedirect(route('store.product', [$this->store->slug, $this->product->public_id]));
        $this->assertSame(1, $b->fresh()->clicks);
        $this->get(route('store.promo-image', [$this->store->slug, basename($b->image)]))->assertOk();
    }

    public function test_banner_for_all_categories_and_between_products_after_row(): void
    {
        $b = $this->create(['placement' => 'category_grid', 'category_id' => null, 'after_row' => 3]);
        foreach ([$this->cat, $this->other] as $c) {
            $html = $this->catPage($c);
            $this->assertStringContainsString('data-promo="'.$b->public_id.'"', $html);
            $this->assertStringContainsString('data-after-row="3"', $html);
        }
        // لا تظهر في نتائج البحث العام
        $this->assertStringNotContainsString('data-promo="', $this->get(route('store.products', [$this->store->slug, 'q' => 'zzz-none']))->getContent());
    }

    public function test_home_product_and_cart_placements_with_mobile_image(): void
    {
        $home = $this->create(['placement' => 'home', 'category_id' => $this->cat->id, 'target_type' => 'category', 'target_id' => $this->cat->id,
            'mobile_file' => UploadedFile::fake()->image('m.jpg', 800, 800)]);
        $this->assertNull($home->category_id, 'الرئيسية بلا قسم');
        $this->assertNotNull($home->image_mobile);
        $html = $this->get($this->store->url())->assertOk()->getContent();
        $this->assertStringContainsString('data-section="promos"', $html);
        $this->assertStringContainsString('media="(max-width: 639.98px)"', $html);
        $this->assertStringContainsString(basename($home->image_mobile), $html);
        $this->get($home->clickUrl($this->store))->assertRedirect(route('store.products', [$this->store->slug, 'c' => $this->cat->public_id]));

        $prod = $this->create(['placement' => 'product', 'category_id' => $this->cat->id, 'name' => 'منتج']);
        $this->assertStringContainsString('data-promo="'.$prod->public_id.'"', $this->get(route('store.product', [$this->store->slug, $this->product->public_id]))->assertOk()->getContent());
        $otherProduct = Product::where('category_id', $this->other->id)->where('is_active', true)->where('has_variants', false)->where('track_batches', false)->whereNull('parent_id')->first();
        if ($otherProduct) {
            $this->assertStringNotContainsString('data-promo="'.$prod->public_id.'"', $this->get(route('store.product', [$this->store->slug, $otherProduct->public_id]))->getContent());
        }

        $cart = $this->create(['placement' => 'cart', 'target_type' => 'url', 'target_url' => 'https://example.com/sale', 'name' => 'سلة']);
        $this->assertStringContainsString('data-promo="'.$cart->public_id.'"', $this->get(route('store.cart', $this->store->slug))->assertOk()->getContent());
        $this->get($cart->clickUrl($this->store))->assertRedirect('https://example.com/sale');
    }

    public function test_period_and_pause_hide_the_banner(): void
    {
        $b = $this->create();
        $future = now('Asia/Riyadh')->addDay()->format('Y-m-d\TH:i');
        $this->actingAs($this->owner)->put(route('online-stores.banners.update', [$this->store, $b]), [
            'name' => $b->name, 'placement' => 'category_top', 'category_id' => $this->cat->id, 'target_type' => 'none', 'starts_at' => $future, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $b->fresh()->state());
        $this->assertStringNotContainsString('data-promo="'.$b->public_id.'"', $this->catPage($this->cat));

        $b->refresh()->update(['starts_at' => null, 'ends_at' => now('Asia/Riyadh')->subMinute()->format('Y-m-d H:i')]);
        $this->assertSame('ended', $b->fresh()->state());
        $this->assertStringNotContainsString('data-promo="'.$b->public_id.'"', $this->catPage($this->cat));

        $b->update(['ends_at' => null]);
        $this->assertStringContainsString('data-promo="'.$b->public_id.'"', $this->catPage($this->cat));
        $this->assertNull($b->fresh()->clickUrl($this->store));

        $this->actingAs($this->owner)->post(route('online-stores.banners.toggle', [$this->store, $b]))->assertRedirect();
        $this->assertSame('off', $b->fresh()->state());
        $this->assertStringNotContainsString('data-promo="'.$b->public_id.'"', $this->catPage($this->cat));
        $this->actingAs($this->owner)->get(route('online-stores.banners', $this->store))->assertOk()->assertSee('موقوف')->assertSee($b->name);
    }

    public function test_impressions_are_counted_and_shown_with_ctr(): void
    {
        $b = $this->create();
        $this->postJson(route('store.promo-seen', $this->store->slug), ['ids' => [$b->public_id, $b->public_id]])->assertOk()->assertJson(['n' => 1]);
        $this->postJson(route('store.promo-seen', $this->store->slug), ['ids' => [$b->public_id]])->assertOk();
        $this->get($b->clickUrl($this->store));
        $b->refresh();
        $this->assertSame([2, 1, 50.0], [$b->impressions, $b->clicks, $b->ctr()]);
        $this->actingAs($this->owner)->get(route('online-stores.banners', $this->store))->assertOk()->assertSee('50%');

        $this->actingAs($this->owner)->post(route('online-stores.banners.reset', [$this->store, $b]));
        $this->assertSame([0, 0], [$b->fresh()->impressions, $b->fresh()->clicks]);
    }

    public function test_promotion_and_page_targets(): void
    {
        $promo = Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'عرض البنر', 'type' => 'percent', 'value' => 10, 'scope' => 'products',
            'product_ids' => [$this->product->id], 'is_active' => true]);
        $b = $this->create(['target_type' => 'promotion', 'target_id' => $promo->id]);
        $url = route('store.products', [$this->store->slug, 'promo' => $promo->id]);
        $this->get($b->clickUrl($this->store))->assertRedirect($url);
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('عرض البنر', $html);
        $this->assertSame(1, substr_count($html, 'data-tile='), 'منتجات العرض فقط');

        $page = StorePage::create(['online_store_id' => $this->store->id, 'slug' => 'about', 'title' => 'من نحن', 'body' => 'نص', 'is_active' => true]);
        $p = $this->create(['target_type' => 'page', 'target_id' => $page->id, 'name' => 'صفحة']);
        $this->get($p->clickUrl($this->store))->assertRedirect($page->url($this->store));
    }

    public function test_validation_and_ownership(): void
    {
        $this->actingAs($this->owner);
        $base = ['name' => 'x', 'placement' => 'home', 'target_type' => 'none', 'is_active' => 1];
        $this->post(route('online-stores.banners.store', $this->store), $base)->assertSessionHasErrors('image_file');
        $img = fn () => UploadedFile::fake()->image('a.jpg', 400, 200);
        $this->post(route('online-stores.banners.store', $this->store), ['target_type' => 'url', 'target_url' => 'javascript:alert(1)', 'image_file' => $img()] + $base)->assertSessionHasErrors('target_url');
        $this->post(route('online-stores.banners.store', $this->store), ['target_type' => 'product', 'target_id' => 999999, 'image_file' => $img()] + $base)->assertSessionHasErrors('target_id');
        $this->post(route('online-stores.banners.store', $this->store), ['starts_at' => '2027-01-02T10:00', 'ends_at' => '2027-01-01T10:00', 'image_file' => $img()] + $base)->assertSessionHasErrors('ends_at');
        $this->assertSame(0, StoreBanner::count());

        $b = $this->create();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('online-stores.banners', $this->store))->assertStatus($stranger->can('settings') ? 404 : 403);

        // بنر متجر آخر من المنشأة نفسها لا يُعدَّل من رابط هذا المتجر
        $second = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'slug' => 'promo-two', 'name' => 'ثانٍ', 'is_active' => true, 'pickup' => true]);
        $this->actingAs($this->owner)->delete(route('online-stores.banners.destroy', [$second, $b]))->assertNotFound();

        $files = [$b->image];
        $this->actingAs($this->owner)->delete(route('online-stores.banners.destroy', [$this->store, $b]))->assertRedirect();
        $this->assertModelMissing($b);
        Storage::disk('local')->assertMissing($files[0]);
    }
}
