<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\User;
use App\Services\TableRequests;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * نافذة الصنف في المنيو (TAS-3125): معرض صور لكل خيار شراء، و«يُطلب معه» من المنتجات المكملة،
 * وترتيب صور المعرض ورفعها بدقة تكفي التكبير.
 */
class MenuItemGalleryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $box;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'كوكي مي', 'owner_name' => 'منى', 'email' => 'cookie@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'cookie@food.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner);
        $this->post(route('products.store'), ['name' => 'ريد فلفت مفرزن', 'sku' => 'RV', 'type' => 'stock', 'unit' => 'حبة', 'price' => 50, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->box = Product::where(['establishment_id' => $est, 'sku' => 'RV'])->first();
        $this->put(route('products.variants.options', $this->box), ['options' => [['name' => 'العلبة', 'values' => 'بوكس 10، بوكس 20']]])->assertSessionHasNoErrors();
        $rows = $this->boxes()->mapWithKeys(fn ($v, $k) => [$v->id => ['sku' => $v->sku, 'price' => $k === 'بوكس 10' ? 50 : 95, 'cost' => 0, 'is_active' => 1]])->all();
        $this->put(route('products.variants.update', $this->box), ['variants' => $rows])->assertSessionHasNoErrors();
        foreach ([['قهوة', 'CF', 12], ['حليب', 'MK', 5]] as [$name, $sku, $price]) {
            $this->post(route('products.store'), ['name' => $name, 'sku' => $sku, 'type' => 'service', 'unit' => 'كوب', 'price' => $price, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        $this->coffee = Product::where(['establishment_id' => $est, 'sku' => 'CF'])->first();
    }

    /** @return \Illuminate\Support\Collection<string, Product> */
    private function boxes()
    {
        return Product::where('parent_id', $this->box->id)->get()->keyBy(fn ($v) => $v->variant_values['العلبة']);
    }

    private function items()
    {
        return collect(app(TableRequests::class)->menu($this->branch->fresh()))->pluck('items')->flatten(1);
    }

    private function relate(Product $from, Product $to, string $kind = 'complement'): void
    {
        ProductRelation::create(['establishment_id' => $from->establishment_id, 'product_id' => $from->id, 'related_id' => $to->id, 'kind' => $kind]);
    }

    public function test_complements_show_as_goes_with_and_a_template_points_to_its_variant(): void
    {
        $milk = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'MK'])->first();
        $this->relate($this->coffee, $this->box);      // المكمل قالب متغيرات: يُستبدل بمتغير له في المنيو
        $this->relate($this->coffee, $milk, 'similar'); // المشابه لا يظهر في «يُطلب معه»
        $this->relate($this->box, $this->coffee);      // مكمل الأصل يظهر في كل خياراته
        $this->relate($this->boxes()['بوكس 20'], $milk);

        $items = $this->items();
        $rel = $items->firstWhere('id', $this->coffee->id)['rel'];
        $this->assertCount(1, $rel);
        $this->assertContains($rel[0], $this->boxes()->pluck('id')->all());
        $this->assertArrayNotHasKey('rel', $items->firstWhere('id', $milk->id), 'بلا مكملات لا يُرسل المفتاح');

        $opts = collect($items->firstWhere('name', 'ريد فلفت مفرزن')['opts'])->keyBy('name');
        $this->assertSame([$this->coffee->id], $opts['بوكس 10']['rel']);
        $this->assertSame([$milk->id, $this->coffee->id], $opts['بوكس 20']['rel']);

        auth()->logout();
        $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk()
            ->assertSee('id="mGal"', false)->assertSee('id="mZoom"', false)->assertSee('id="mRel"', false)->assertSee('يُطلب معه', false);
    }

    public function test_each_purchase_option_carries_its_own_gallery(): void
    {
        $b20 = $this->boxes()['بوكس 20'];
        foreach (['a', 'b'] as $n) {
            $this->postJson(route('products.gallery.store', $b20), ['image' => UploadedFile::fake()->image("$n.png", 900, 900)])->assertOk();
        }
        $opts = collect($this->items()->firstWhere('name', 'ريد فلفت مفرزن')['opts'])->keyBy('name');
        $this->assertCount(2, $opts['بوكس 20']['gallery']);
        // null يمحو معرض الخيار الآخر في نافذة الصنف عند التبديل
        $this->assertArrayHasKey('gallery', $opts['بوكس 10']);
        $this->assertNull($opts['بوكس 10']['gallery']);
    }

    public function test_gallery_photos_are_ordered_and_kept_sharp_for_zoom(): void
    {
        foreach ([1, 2, 3] as $n) {
            $this->postJson(route('products.gallery.store', $this->coffee), ['image' => UploadedFile::fake()->image("$n.png", 2400, 1200)])->assertOk();
        }
        $files = array_map('basename', $this->coffee->fresh()->gallery);
        [$w] = getimagesizefromstring(Storage::disk('local')->get($this->coffee->fresh()->gallery[0]));
        $this->assertSame(1600, $w);

        $res = $this->putJson(route('products.gallery.order', $this->coffee), ['files' => [$files[2], $files[0]]])->assertOk();
        // المنسية تبقى في الآخر بترتيبها
        $this->assertSame([$files[2], $files[0], $files[1]], array_map('basename', $this->coffee->fresh()->gallery));
        $this->assertSame($files[2], $res->json('gallery.0.file'));

        $this->putJson(route('products.gallery.order', $this->coffee), ['files' => ['../../.env']])->assertUnprocessable();
        auth()->logout();
        $this->signupStore([
            'store_name' => 'متجر آخر', 'owner_name' => 'سعد', 'email' => 'other@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ]);
        $this->actingAs(User::where('email', 'other@food.test')->first())->putJson(route('products.gallery.order', $this->coffee), ['files' => $files])->assertForbidden();
    }
}
