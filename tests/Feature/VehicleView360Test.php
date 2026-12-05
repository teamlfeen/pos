<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\Vehicles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3021 المرحلة 2: معاينة السيارة 360° — دوران خارجي من لقطات متتالية وبانوراما داخلية، لكل لون أو لكل الألوان */
class VehicleView360Test extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private OnlineStore $store;

    private Product $car;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->update(['addons' => ['online_store', 'vehicles']]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'cars', 'name' => 'معرض الريادة', 'is_active' => true, 'pickup' => true]);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $this->est->id, 'price' => 100000, 'tax_rate_id' => null, 'type' => 'stock', 'is_active' => true], $extra));
        $this->car = $mk(['sku' => 'DST', 'name' => 'رينو داستر', 'has_variants' => true, 'vehicle' => ['condition' => 'new', 'values' => ['year' => 2026]],
            'variant_options' => [['name' => 'اللون', 'values' => ['أبيض', 'رمادي']]]]);
        foreach (['أبيض', 'رمادي'] as $i => $c) {
            $mk(['sku' => 'DST-'.$i, 'name' => "داستر {$c}", 'parent_id' => $this->car->id, 'variant_values' => ['اللون' => $c]]);
        }
    }

    private function upload(string $kind, ?string $colour, UploadedFile $file)
    {
        return $this->actingAs($this->owner)->postJson(route('vehicles.view360', $this->car), ['kind' => $kind, 'colour' => $colour, 'image' => $file]);
    }

    private function frames(int $n, ?string $colour = null): void
    {
        foreach (range(1, $n) as $i) {
            $this->upload('spin', $colour, UploadedFile::fake()->image("f{$i}.jpg", 1600, 900))->assertOk();
        }
    }

    public function test_the_owner_uploads_spin_frames_in_order_and_the_store_shows_both_views(): void
    {
        $this->frames(Vehicles::VIEW360['frames_min']);
        $res = $this->upload('pano', 'رمادي', UploadedFile::fake()->image('cabin.jpg', 4000, 2000))->assertOk();
        $this->assertSame(Vehicles::VIEW360['frames_min'], $res->json('spin..count'));
        $this->assertArrayHasKey('رمادي', $res->json('pano'));

        $v = Vehicles::view360($this->car->refresh());
        $this->assertCount(Vehicles::VIEW360['frames_min'], $v['spin']['']);
        // اللقطة تُصغَّر إلى 1280 بكسل (أعلى من صور الصنف) وتُخدم من مسار صور الصنف
        [$w] = getimagesizefromstring(Storage::disk('local')->get($v['spin'][''][0]));
        $this->assertSame(Vehicles::VIEW360['frame_px'], $w);
        $this->get(route('products.image', basename($v['pano']['رمادي'])))->assertOk();

        $urls = Vehicles::view360Urls($this->car);
        $this->assertSame('اللون', $urls['colour']);
        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()
            ->assertSee('vehicle-360', false)->assertSee(__('360° خارجي'))->assertSee(__('360° داخلي'));

        // عكس الاتجاه يقلب الترتيب، والحذف يزيل الملفات
        $first = $v['spin'][''][0];
        $this->actingAs($this->owner)->patchJson(route('vehicles.view360.update', $this->car), ['kind' => 'spin', 'colour' => '', 'action' => 'reverse'])->assertOk();
        $this->assertSame($first, last(Vehicles::view360($this->car->refresh())['spin']['']));
        $this->actingAs($this->owner)->patchJson(route('vehicles.view360.update', $this->car), ['kind' => 'spin', 'colour' => '', 'action' => 'clear'])->assertOk();
        Storage::disk('local')->assertMissing($first);
        $this->assertSame([], Vehicles::view360($this->car->refresh())['spin']);
    }

    public function test_few_frames_do_not_show_a_spin_and_a_panorama_must_be_two_to_one(): void
    {
        $this->frames(3);
        $this->assertNull(Vehicles::view360Urls($this->car->refresh()));
        $this->get(route('store.product', [$this->store->slug, $this->car->public_id]))->assertOk()->assertDontSee('vehicle-360', false);

        $this->upload('pano', null, UploadedFile::fake()->image('square.jpg', 1000, 1000))->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload('spin', 'أحمر', UploadedFile::fake()->image('f.jpg', 100, 100))->assertUnprocessable()->assertJsonValidationErrors('colour');
    }

    public function test_another_establishment_cannot_upload_to_the_car(): void
    {
        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->postJson(route('vehicles.view360', $this->car), ['kind' => 'spin', 'image' => UploadedFile::fake()->image('f.jpg', 100, 100)])->assertStatus(404);
    }
}
