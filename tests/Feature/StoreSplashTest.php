<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Services\OnlineOrderService;
use App\Services\StoreLook;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3838: صفحات الترحيب يصممها التاجر (ترحيب بالهوية، أو إعلان عن منتج…) وتظهر عند فتح المتجر ثم تُغلق */
class StoreSplashTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'janan', 'name' => 'عناية واهتمام', 'is_active' => true, 'pickup' => true, 'prep_minutes' => 20]);
    }

    private function save(array $splash, string $device = 'desktop')
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => $device, 'splash_form' => 1, 'splash' => $splash]);
    }

    public function test_off_by_default_with_one_brand_page(): void
    {
        $sp = $this->store->designed()['splash'];
        $this->assertFalse($sp['on']);
        $this->assertCount(1, $sp['slides']);
        $this->assertTrue($sp['slides'][0]['logo']);
        $this->get('/s/janan')->assertOk()->assertDontSee('data-store-splash', false);
    }

    public function test_owner_builds_a_welcome_page_and_a_product_ad(): void
    {
        Storage::fake('local');
        $product = OnlineOrderService::catalogQuery($this->store)->firstOrFail();
        $this->save(['on' => 1, 'bg_on' => 1, 'bg' => '#5A0E14', 'size' => 'lg', 'seconds' => 0, 'every' => 'day', 'skip' => 1, 'slides' => [
            ['logo' => 1, 'logo_file' => UploadedFile::fake()->image('ah.png', 600, 600), 'title' => 'أهلًا بك', 'title_en' => 'Welcome', 'text' => 'عناية تليق بك'],
            ['file' => UploadedFile::fake()->image('ad.jpg', 1920, 1080), 'mobile_file' => UploadedFile::fake()->image('ad-m.jpg', 1080, 1920), 'fit' => 'cover', 'overlay' => 1, 'logo' => 0,
                'title' => 'سيروم الشعر الجديد', 'cta' => 'اطلبه الآن', 'cta_en' => 'Order now', 'product' => $product->public_id],
        ]])->assertRedirect()->assertSessionHasNoErrors();

        $sp = $this->store->fresh()->designed()['splash'];
        $this->assertSame([true, '#5a0e14', 'lg', 0, 'day', 2], [$sp['on'], $sp['bg'], $sp['size'], $sp['seconds'], $sp['every'], count($sp['slides'])]);
        [$a, $b] = $sp['slides'];
        $this->assertStringStartsWith('store-banners/', $a['logo_image']);
        $this->assertNull($a['image']);
        $this->assertStringStartsWith('store-banners/', $b['image']);
        $this->assertStringStartsWith('store-banners/', $b['mobile_image']);
        $this->assertSame([false, $product->public_id], [$b['logo'], $b['product']]);
        // مشتركة بين الجهازين: الحفظ من سطح المكتب يظهر على الجوال
        $this->assertCount(2, $this->store->fresh()->designed('mobile')['splash']['slides']);

        $this->get('/s/janan')->assertOk()->assertSee('data-store-splash="'.$this->store->id.'"', false)
            ->assertSee('--sp-bg:#5a0e14;--sp-fg:#ffffff;--sp-px:220px', false)->assertSee('data-every="day" data-seconds="0"', false)
            ->assertSee('data-splash-slide="1"', false)->assertSee('أهلًا بك')->assertSee('عناية تليق بك')->assertSee('سيروم الشعر الجديد')
            ->assertSee($this->store->bannerUrl($a['logo_image']), false)->assertSee($this->store->bannerUrl($b['mobile_image']), false)
            ->assertSee(route('store.product', ['janan', $product->public_id]), false)->assertSee('اطلبه الآن')
            ->assertSee('class="sp-skip"', false)->assertSee('data-splash-dot="1"', false)->assertSee('data-last="ابدأ التسوق"', false)
            ->assertDontSee('data-force="1"', false);
        $this->get('/s/janan?splash=1')->assertSee('data-force="1"', false);
        foreach ([$a['logo_image'], $b['image'], $b['mobile_image']] as $img) {
            $this->get($this->store->bannerUrl($img))->assertOk();
        }
        $this->followingRedirects()->get('/s/janan?lang=en')->assertSee('Welcome')->assertSee('Order now')->assertSee('>Skip<', false)->assertSee('data-last="Start shopping"', false);

        // الحفظ دون صور يبقيها، وحذف الصفحة الثانية يحذف صورها
        $this->save(['on' => 1, 'skip' => 0, 'slides' => [['logo' => 1, 'title' => 'أهلًا'], ['title' => 'سيروم', 'remove' => 1]]])->assertSessionHasNoErrors();
        $sp2 = $this->store->fresh()->designed()['splash'];
        $this->assertCount(1, $sp2['slides']);
        $this->assertSame($a['logo_image'], $sp2['slides'][0]['logo_image']);
        Storage::disk('local')->assertMissing($b['image']);
        $this->get('/s/janan')->assertDontSee('class="sp-skip"', false)->assertDontSee('data-splash-dot=', false);
    }

    public function test_old_single_setting_becomes_the_first_page_and_bad_values_are_rejected(): void
    {
        $this->store->update(['design' => ['splash' => ['on' => true, 'image' => 'store-banners/x.webp', 'text' => 'قديم']]]);
        $sp = $this->store->fresh()->designed()['splash'];
        $this->assertSame(['store-banners/x.webp', 'قديم', true], [$sp['slides'][0]['logo_image'], $sp['slides'][0]['text'], $sp['slides'][0]['logo']]);

        $this->save(['on' => 1, 'slides' => [['product' => 'zzzzzzzzzzzzzzzzzzzz']]])->assertSessionHasNoErrors();
        $sp = $this->store->fresh()->designed();
        $this->assertNull($sp['splash']['slides'][0]['product']); // منتج ليس في المتجر
        $this->assertSame(['visit', 3, 'md'], [$sp['splash']['every'], $sp['splash']['seconds'], $sp['splash']['size']]);
        $this->get('/s/janan')->assertSee('--sp-bg:'.StoreLook::splashColor($sp, $this->owner->establishment), false);

        $this->save(['on' => 1, 'seconds' => 30, 'every' => 'always', 'bg_on' => 1, 'bg' => 'red', 'slides' => array_fill(0, 5, ['title' => 'x'])])
            ->assertSessionHasErrors(['splash.seconds', 'splash.every', 'splash.bg', 'splash.slides']);
        $this->save(['on' => 1, 'slides' => [['link' => 'javascript:alert(1)']]])->assertSessionHasErrors(['splash.slides.0.link']);
    }

    public function test_design_page_shows_the_pages_editor_in_both_languages(): void
    {
        $this->save(['on' => 1, 'slides' => [['logo' => 1, 'title' => 'أهلًا']]]);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-splash-card', false)->assertSee('صفحات الترحيب')->assertSee('name="splash[slides][0][title]"', false)
            ->assertSee('data-sp-spare', false)->assertSee('name="splash[slides][3][product]"', false)->assertSee('حتى يغلقها الزائر')->assertSee('?splash=1', false);
        $this->withSession(['locale' => 'en'])->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()
            ->assertSee('Welcome pages')->assertSee('Button opens a product')->assertSee('Only once');
    }
}
