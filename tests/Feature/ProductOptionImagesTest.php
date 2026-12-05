<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2871: صور لكل قيمة لون تُرفع مرة فتظهر لكل متغيراتها، وتتبدل في المتجر ونقطة البيع والتطبيق، مع حفظ الأصل والشفافية بعد إزالة الخلفية */
class ProductOptionImagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $parent;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'colors', 'name' => 'متجر الألوان', 'is_active' => true, 'pickup' => true]);
        $mk = fn ($extra) => Product::withTemplates()->create(array_replace(['establishment_id' => $est, 'price' => 100, 'tax_rate_id' => null, 'vat_rate' => 0, 'type' => 'service', 'is_active' => true], $extra));
        $this->parent = $mk(['sku' => 'BAG', 'name' => 'حقيبة جلد', 'has_variants' => true, 'variant_options' => [['name' => 'اللون', 'values' => ['أحمر', 'كحلي']], ['name' => 'المقاس', 'values' => ['S', 'L']]]]);
        foreach ([['أحمر', 'S'], ['أحمر', 'L'], ['كحلي', 'S'], ['كحلي', 'L']] as $i => [$c, $s]) {
            $mk(['sku' => 'BAG-0'.($i + 1), 'name' => "حقيبة جلد — {$c} / {$s}", 'parent_id' => $this->parent->id, 'variant_values' => ['اللون' => $c, 'المقاس' => $s]]);
        }
    }

    private function variant(string $color, string $size): Product
    {
        return Product::where('parent_id', $this->parent->id)->get()->first(fn ($v) => $v->variant_values === ['اللون' => $color, 'المقاس' => $size]);
    }

    private function upload(string $value, array $extra = [])
    {
        return $this->actingAs($this->owner)->post(route('products.variants.images.store', $this->parent), ['value' => $value, 'image' => UploadedFile::fake()->image('a.png', 300, 300)] + $extra, ['Accept' => 'application/json']);
    }

    public function test_images_per_color_apply_to_every_size_of_that_color(): void
    {
        $this->upload('أحمر')->assertStatus(422); // بلا خيار محدد
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'غير موجود'])->assertJsonValidationErrors('option');
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertOk()->assertJsonPath('option', 'اللون');

        $this->upload('أزرق')->assertJsonValidationErrors('value');
        $this->upload('أحمر')->assertOk();
        $red = $this->upload('أحمر')->assertOk()->json('images.أحمر');
        $this->assertCount(2, $red);
        $navy = $this->upload('كحلي')->assertOk()->json('images.كحلي');

        // كل مقاسات الأحمر تأخذ صور الأحمر، والصورة تُعرض من رابطها العام
        foreach (['S', 'L'] as $size) {
            $v = $this->variant('أحمر', $size);
            $this->assertSame(route('products.image', $red[0]['file']), $v->imageUrl());
            $this->assertCount(2, $v->galleryUrls());
        }
        $this->assertSame(route('products.image', $navy[0]['file']), $this->variant('كحلي', 'L')->imageUrl());
        $this->get(route('products.image', $red[0]['file']))->assertOk();
        $this->get(route('products.thumb', $red[1]['file']))->assertOk();
        // القالب بلا صورة يأخذ أول صورة لون
        $this->assertNotNull($this->parent->fresh()->imageUrl());

        // الغلاف: الثانية تصبح الأولى
        $this->actingAs($this->owner)->putJson(route('products.variants.images.order', $this->parent), ['value' => 'أحمر', 'files' => [$red[1]['file']]])
            ->assertOk()->assertJsonPath('images.أحمر.0.file', $red[1]['file']);
        $this->assertSame(route('products.image', $red[1]['file']), $this->variant('أحمر', 'S')->imageUrl());

        // المتغير الذي له صورته الخاصة يبقى عليها
        $own = $this->variant('أحمر', 'L');
        $own->forceFill(['image_path' => 'product-images/x/'.$own->id.'-ownownown1.webp'])->save();
        $this->assertSame(route('products.image', $own->id.'-ownownown1.webp'), $own->fresh()->imageUrl());

        // الحذف ينظف القيمة والملف
        $this->actingAs($this->owner)->deleteJson(route('products.variants.images.destroy', [$this->parent, $navy[0]['file']]))->assertOk();
        $this->assertArrayNotHasKey('كحلي', $this->parent->fresh()->option_images['values']);
        $this->get(route('products.image', $navy[0]['file']))->assertNotFound();
    }

    public function test_store_page_quick_view_and_app_show_the_color_images(): void
    {
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertOk();
        $red = $this->upload('أحمر')->json('images.أحمر.0.file');
        $navy = $this->upload('كحلي')->json('images.كحلي.0.file');

        // صفحة المنتج: صور كل متغير حسب لونه، وصورة اللون على زر المتغير
        $page = $this->get(route('store.product', [$this->store->slug, $this->parent->public_id]))->assertOk();
        $images = $page->viewData('images');
        $this->assertSame(route('products.image', $red), $images[$this->variant('أحمر', 'L')->id][0]);
        $this->assertSame(route('products.image', $navy), $images[$this->variant('كحلي', 'S')->id][0]);
        $page->assertSee('class="h-9 w-9 rounded-lg bg-white object-contain"', false);

        $quick = $this->getJson(route('store.quick', [$this->store->slug, $this->parent->public_id]))->assertOk();
        $this->assertTrue($quick->json('swatches'));
        $this->assertSame(route('products.image', $navy), $quick->json('images.'.$this->variant('كحلي', 'L')->id.'.0'));

        // دوائر البطاقة على خيار الصور (اللون) ولكل دائرة صورة لونها
        // واللون الذي لا يُعرف اسمه («رملي مطفي») تُعرض صورته في دائرته، والمعروف («أحمر») لونه
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertOk();
        $this->parent->forceFill(['variant_options' => [['name' => 'اللون', 'values' => ['أحمر', 'رملي مطفي']], ['name' => 'المقاس', 'values' => ['S', 'L']]],
            'option_images' => ['option' => 'اللون', 'values' => ['أحمر' => $this->parent->fresh()->option_images['values']['أحمر'], 'رملي مطفي' => $this->parent->fresh()->option_images['values']['كحلي']]]])->save();
        Product::where('parent_id', $this->parent->id)->get()->each(fn ($v) => $v->variant_values['اللون'] === 'كحلي' ? $v->update(['variant_values' => ['اللون' => 'رملي مطفي', 'المقاس' => $v->variant_values['المقاس']]]) : null);
        $list = $this->get('/s/colors/products?q='.urlencode('حقيبة'))->assertOk();
        $list->assertSee('aria-label="اللون"', false)->assertSee('<img src="'.route('products.thumb', $navy).'"', false);
    }

    public function test_background_removed_image_keeps_transparency_and_original(): void
    {
        $this->actingAs($this->owner)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertOk();
        $png = imagecreatetruecolor(40, 40);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
        ob_start();
        imagepng($png);
        $file = UploadedFile::fake()->createWithContent('cut.png', (string) ob_get_clean());

        $res = $this->actingAs($this->owner)->post(route('products.variants.images.store', $this->parent), ['value' => 'أحمر', 'image' => $file, 'transparent' => 1,
            'original' => UploadedFile::fake()->image('orig.jpg', 60, 60)], ['Accept' => 'application/json'])->assertOk();
        $path = $this->parent->fresh()->option_images['values']['أحمر'][0];
        $this->assertSame($res->json('images.أحمر.0.file'), basename($path));
        Storage::disk('local')->assertExists(dirname($path).'/originals/'.basename($path));
        $img = imagecreatefromstring(Storage::disk('local')->get($path));
        $this->assertSame(127, (imagecolorat($img, 5, 5) >> 24) & 0x7F, 'الخلفية شفافة');
    }

    public function test_only_stock_users_of_the_same_establishment_can_manage_images(): void
    {
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn ($u) => ! $u->can('stock'));
        if ($cashier) {
            $this->actingAs($cashier)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertForbidden();
        }
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->actingAs($other)->putJson(route('products.variants.image-option', $this->parent), ['option' => 'اللون'])->assertNotFound();
        }
        $this->actingAs($this->owner)->get(route('products.variants', $this->parent))->assertOk()->assertSee('الصور حسب الخيار')->assertSee('إزالة الخلفية');
    }
}
