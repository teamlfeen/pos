<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
use App\Models\DisplaySlide;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** شاشات العرض الإعلانية (TAS-3379): الإعدادات، والرابط العام ورمزه، وبياناته الحية */
class DisplayScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Category $category;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_unique([...Addons::enabled($est), 'signage']))]);
        $this->branch = Branch::where('establishment_id', $est->id)->orderBy('id')->firstOrFail();
        $this->category = Category::create(['establishment_id' => $est->id, 'name' => 'مشروبات الشاشة', 'name_en' => 'Screen drinks']);
        $this->product = Product::where('establishment_id', $est->id)->where('type', 'stock')->where('is_active', true)->firstOrFail();
        $this->product->update(['price' => 100, 'category_id' => $this->category->id, 'is_sellable' => true, 'no_discount' => false, 'name_en' => 'Cold brew']);
        $this->stock(10);
    }

    private function stock(float $qty): void
    {
        $locations = DB::table('locations')->where('branch_id', $this->branch->id)->where('is_sellable', true)->pluck('id');
        DB::table('stock_levels')->where('product_id', $this->product->id)->whereIn('location_id', $locations)->delete();
        DB::table('stock_levels')->insert(['product_id' => $this->product->id, 'location_id' => $locations->first(), 'quantity' => $qty]);
    }

    private function gross(float $net): float
    {
        return $this->owner->establishment->prices_include_vat ? $net : round($net * 1.15, 2);
    }

    private function screen(array $over = []): DisplayScreen
    {
        $this->actingAs($this->owner)->post(route('display-screens.store'), $over + [
            'name' => 'شاشة الواجهة', 'branch_id' => $this->branch->id, 'orientation' => 'landscape', 'lang' => 'both', 'theme' => 'dark', 'hide_out_of_stock' => 1, 'show_header' => 1,
        ])->assertSessionHasNoErrors();

        return DisplayScreen::latest('id')->firstOrFail();
    }

    private function addSlide(DisplayScreen $screen, array $data): void
    {
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), $data + ['seconds' => 8, 'is_active' => 1])->assertSessionHasNoErrors();
    }

    public function test_owner_adds_a_screen_with_a_working_public_link_and_a_welcome_slide(): void
    {
        $screen = $this->screen();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $screen->token);
        $this->assertSame(['text'], $screen->slides()->pluck('type')->all());
        $this->actingAs($this->owner)->get(route('display-screens.index'))->assertOk()->assertSee('شاشة الواجهة')->assertSee($screen->url());
        $this->actingAs($this->owner)->get(route('display-screens.show', $screen))->assertOk()->assertSee($screen->url())->assertSee('data-ds-slide', false);

        auth()->logout();
        $this->get($screen->url())->assertOk()->assertSee('شاشة الواجهة')->assertSee('serviceWorker.register', false);
        $feed = $this->getJson(route('display.data', $screen->token))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame('both', $feed['screen']['lang']);
        $this->assertSame('text', $feed['slides'][0]['type']);
        $this->assertNotNull($screen->fresh()->last_seen_at);
        $this->get(route('display.worker', $screen->token))->assertOk()->assertHeader('Service-Worker-Allowed', '/tv/');
    }

    public function test_preview_does_not_mark_the_screen_online(): void
    {
        $screen = $this->screen();
        $this->getJson(route('display.data', [$screen->token, 'preview' => 1]))->assertOk();
        $this->assertNull($screen->fresh()->last_seen_at);
    }

    public function test_renewing_stopping_or_deleting_the_screen_stops_its_link(): void
    {
        $screen = $this->screen();
        $old = $screen->token;
        $this->actingAs($this->owner)->post(route('display-screens.renew', $screen))->assertRedirect();
        $screen->refresh();
        $this->assertNotSame($old, $screen->token);
        $this->get(route('display.screen', $old))->assertStatus(410);
        $this->getJson(route('display.data', $old))->assertStatus(410)->assertJson(['status' => 'stopped']);
        $this->get($screen->url())->assertOk();

        $this->actingAs($this->owner)->put(route('display-screens.update', $screen), ['name' => 'شاشة الواجهة', 'branch_id' => $this->branch->id, 'orientation' => 'portrait', 'lang' => 'ar', 'theme' => 'light', 'is_active' => 0])
            ->assertSessionHasNoErrors();
        $this->assertSame('portrait', $screen->fresh()->orientation);
        $this->get($screen->url())->assertStatus(410);

        $this->get('/tv/short-token')->assertNotFound();
        $this->actingAs($this->owner)->delete(route('display-screens.destroy', $screen))->assertRedirect(route('display-screens.index'));
        $this->assertSame(0, DisplaySlide::where('display_screen_id', $screen->id)->count());
        $this->get(route('display.screen', $screen->token))->assertStatus(410);
    }

    public function test_permissions_other_stores_and_the_addon(): void
    {
        $screen = $this->screen();
        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->actingAs($cashier)->get(route('display-screens.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('display-screens.renew', $screen))->assertForbidden();

        $stranger = User::where('role', 'owner')->where('establishment_id', '!=', $this->owner->establishment_id)->firstOrFail();
        $stranger->establishment->update(['addons' => array_values(array_unique([...Addons::enabled($stranger->establishment), 'signage']))]);
        $this->actingAs($stranger)->get(route('display-screens.show', $screen))->assertNotFound();
        $this->actingAs($stranger)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'x', 'seconds' => 5])->assertNotFound();
        $slide = $screen->slides()->firstOrFail();
        $this->actingAs($stranger)->delete(route('display-screens.slides.destroy', [$screen, $slide]))->assertNotFound();
        // فئة من منشأة أخرى لا تُختار
        $foreign = Category::create(['establishment_id' => $stranger->establishment_id, 'name' => 'غريب']);
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'category', 'category_id' => $foreign->id, 'layout' => 'list', 'per_page' => 10, 'seconds' => 8])
            ->assertSessionHasErrors('category_id');

        $est = $this->owner->establishment;
        $est->update(['addons' => array_values(array_diff(Addons::enabled($est), ['signage']))]);
        $this->get($screen->url())->assertStatus(410);
        $this->actingAs($this->owner)->get(route('display-screens.index'))->assertStatus(302);
    }

    public function test_category_slide_shows_live_prices_offers_and_stock(): void
    {
        $screen = $this->screen();
        $this->addSlide($screen, ['type' => 'category', 'category_id' => $this->category->id, 'layout' => 'list', 'per_page' => 10]);
        $item = fn () => collect($this->getJson(route('display.data', $screen->token))->json('slides'))->firstWhere('type', 'category')['items'][0] ?? null;

        $this->assertEquals($this->gross(100), $item()['price']);
        $this->assertNull($item()['was']);
        $this->assertSame('Cold brew', $item()['name_en']);

        // تغيير السعر يظهر في الطلب التالي
        $this->product->update(['price' => 80]);
        $this->assertEquals($this->gross(80), $item()['price']);

        // عرض جارٍ: السعر قبل الخصم وبعده
        Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'خصم الشاشة', 'type' => 'percent', 'value' => 25, 'is_active' => true, 'scope' => 'categories', 'category_ids' => [$this->category->id]]);
        $this->assertEquals($this->gross(80), $item()['was']);
        $this->assertEquals($this->gross(60), $item()['price']);

        // النافد يختفي، أو يظهر بعلامته إن لم يطلب التاجر إخفاءه (والتصنيف الفارغ لا يُرسل)
        $this->stock(0);
        $this->assertNull(collect($this->getJson(route('display.data', $screen->token))->json('slides'))->firstWhere('type', 'category'));
        $screen->update(['hide_out_of_stock' => false]);
        $this->assertTrue($item()['out']);
    }

    public function test_promotion_slide_shows_before_and_after_prices_only_while_it_runs(): void
    {
        $screen = $this->screen();
        $promo = Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'عرض القهوة', 'type' => 'fixed_price', 'value' => 50, 'is_active' => true, 'scope' => 'products', 'product_ids' => [$this->product->id]]);
        $this->addSlide($screen, ['type' => 'promotion', 'promotion_id' => $promo->id]);
        $slide = fn () => collect($this->getJson(route('display.data', $screen->token))->json('slides'))->firstWhere('type', 'promotion');

        $s = $slide();
        $this->assertSame('عرض القهوة', $s['name']);
        $this->assertNotEmpty($s['summary']['ar']);
        $this->assertNotEmpty($s['summary']['en']);
        $this->assertEquals($this->gross(100), $s['items'][0]['was']);
        $this->assertEquals($this->gross(50), $s['items'][0]['price']);

        $promo->update(['ends_at' => now()->subDay()]);
        $this->assertNull($slide());

        // الكوبون (عرض بكود) لا يُختار للشاشة
        $coupon = Promotion::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'كوبون', 'code' => 'SCREEN10', 'type' => 'percent', 'value' => 10, 'is_active' => true, 'scope' => 'all']);
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'promotion', 'promotion_id' => $coupon->id, 'seconds' => 8])->assertSessionHasErrors('promotion_id');
    }

    public function test_media_text_order_toggle_and_validation(): void
    {
        Storage::fake('local');
        $screen = $this->screen();
        $this->addSlide($screen, ['type' => 'media', 'fit' => 'cover', 'file' => UploadedFile::fake()->image('banner.jpg', 1920, 1080)]);
        $media = $screen->slides()->where('type', 'media')->firstOrFail();
        $this->assertSame('image', $media->conf('kind'));
        Storage::disk('local')->assertExists($media->conf('path'));
        $this->addSlide($screen, ['type' => 'text', 'title' => 'قهوة اليوم', 'title_en' => 'Coffee of the day', 'bg' => '#FFD700', 'brand_bg' => 0]);

        $feed = $this->getJson(route('display.data', $screen->token))->json('slides');
        $this->assertSame(['text', 'media', 'text'], array_column($feed, 'type'));
        $this->assertStringContainsString('/media/menu/', $feed[1]['url']);
        $this->get($feed[1]['url'])->assertOk();
        $this->assertSame('#ffd700', $feed[2]['bg']);

        // الترتيب، والإخفاء، والتحقق من المدة
        $this->actingAs($this->owner)->post(route('display-screens.slides.move', [$screen, $media]), ['dir' => 'up'])->assertRedirect();
        $this->assertSame('media', $screen->slides()->first()->type);
        $this->actingAs($this->owner)->post(route('display-screens.slides.toggle', [$screen, $media]));
        $this->assertSame(['text', 'text'], array_column($this->getJson(route('display.data', $screen->token))->json('slides'), 'type'));
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'title' => 'x', 'seconds' => 1])->assertSessionHasErrors('seconds');
        $this->actingAs($this->owner)->post(route('display-screens.slides.store', $screen), ['type' => 'text', 'seconds' => 5])->assertSessionHasErrors('title');

        // حذف الشريحة يحذف ملفها
        $path = $media->conf('path');
        $this->actingAs($this->owner)->delete(route('display-screens.slides.destroy', [$screen, $media]))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(2, DisplaySlide::where('display_screen_id', $screen->id)->count());
    }
}
