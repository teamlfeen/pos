<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3838: الشاشة الافتتاحية للمتجر بلون الهوية وشعارها، تختفي وحدها أو بزر «تخطي» */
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

    public function test_off_by_default(): void
    {
        $this->assertFalse($this->store->designed()['splash']['on']);
        $this->get('/s/janan')->assertOk()->assertDontSee('data-store-splash', false);
    }

    public function test_owner_turns_it_on_with_color_image_text_and_timing(): void
    {
        Storage::fake('local');
        $this->save(['on' => 1, 'file' => UploadedFile::fake()->image('ah.png', 600, 600), 'bg_on' => 1, 'bg' => '#5A0E14',
            'text' => 'عناية تليق بك', 'text_en' => 'Care you deserve', 'size' => 'lg', 'seconds' => 3, 'every' => 'day', 'skip' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();

        $sp = $this->store->fresh()->designed()['splash'];
        $this->assertStringStartsWith('store-banners/', $sp['image']);
        $this->assertSame([true, '#5a0e14', 'lg', 3, 'day', true], [$sp['on'], $sp['bg'], $sp['size'], $sp['seconds'], $sp['every'], $sp['skip']]);
        // مشتركة بين الجهازين: الحفظ من سطح المكتب يظهر على الجوال
        $this->assertTrue($this->store->fresh()->designed('mobile')['splash']['on']);

        $this->get('/s/janan')->assertOk()->assertSee('data-store-splash="'.$this->store->id.'"', false)
            ->assertSee('--sp-bg:#5a0e14;--sp-fg:#ffffff;--sp-px:260px', false)->assertSee('data-every="day" data-seconds="3"', false)
            ->assertSee($this->store->bannerUrl($sp['image']), false)->assertSee('عناية تليق بك')->assertSee('class="sp-skip"', false)
            ->assertDontSee('data-force="1"', false);
        $this->get('/s/janan?splash=1')->assertSee('data-force="1"', false);
        $this->get($this->store->bannerUrl($sp['image']))->assertOk();
        $this->followingRedirects()->get('/s/janan?lang=en')->assertSee('Care you deserve')->assertSee('>Skip<', false);

        // الحفظ دون صورة يبقيها، وبلا «تخطي» يختفي الزر، وحذف الصورة يعيد شعار المتجر
        $this->save(['on' => 1, 'skip' => 0])->assertSessionHasNoErrors();
        $this->assertSame($sp['image'], $this->store->fresh()->designed()['splash']['image']);
        $this->get('/s/janan')->assertDontSee('class="sp-skip"', false);
        $this->save(['on' => 1, 'remove_image' => 1]);
        $this->assertNull($this->store->fresh()->designed()['splash']['image']);
        Storage::disk('local')->assertMissing($sp['image']);
    }

    public function test_default_color_is_the_store_brand_and_bad_values_are_rejected(): void
    {
        $this->save(['on' => 1])->assertSessionHasNoErrors();
        $sp = $this->store->fresh()->designed();
        $this->assertNull($sp['splash']['bg']);
        $this->assertSame(['visit', 2, 'md'], [$sp['splash']['every'], $sp['splash']['seconds'], $sp['splash']['size']]);
        $this->get('/s/janan')->assertSee('--sp-bg:'.\App\Services\StoreLook::splashColor($sp, $this->owner->establishment), false)->assertSee('data-every="visit" data-seconds="2"', false);

        $this->save(['on' => 1, 'seconds' => 30, 'every' => 'always', 'bg_on' => 1, 'bg' => 'red'])->assertSessionHasErrors(['splash.seconds', 'splash.every', 'splash.bg']);
    }

    public function test_design_page_shows_the_splash_panel_in_both_languages(): void
    {
        $this->save(['on' => 1]);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'desktop']))->assertOk()
            ->assertSee('data-splash-card', false)->assertSee('name="splash[seconds]"', false)->assertSee('الشاشة الافتتاحية')->assertSee('3 ثوانٍ');
        $this->withSession(['locale' => 'en'])->get(route('online-stores.design', [$this->store, 'device' => 'mobile']))->assertOk()
            ->assertSee('Splash screen')->assertSee('3 seconds')->assertSee('Once a day');
    }
}
