<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\VideoProbe;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** المنيو الإلكتروني للبقالة والسوبرماركت (TAS-2970): بيانات الصنف وفيديوه، والمنيو لنشاط التجزئة */
class GroceryMenuTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->firstOrFail();
    }

    /** MP4 مصغّر: ftyp ثم moov › mvhd (الإصدار 0) بالمدة المطلوبة */
    public static function mp4(float $seconds): string
    {
        $box = fn (string $type, string $body) => pack('N', 8 + strlen($body)).$type.$body;
        $mvhd = $box('mvhd', "\0\0\0\0".pack('N4', 0, 0, 1000, (int) round($seconds * 1000)).str_repeat("\0", 80));

        return $box('ftyp', 'isom'.pack('N', 512).'isomiso2mp41').$box('moov', $mvhd).$box('mdat', str_repeat("\0", 64));
    }

    /** WebM مصغّر: رأس EBML (webm) ثم Segment بحجم مجهول › Info فيه TimecodeScale وDuration */
    public static function webm(float $seconds): string
    {
        $el = fn (string $id, string $body) => $id.chr(0x80 | strlen($body)).$body;
        $header = $el("\x1A\x45\xDF\xA3", $el("\x42\x82", 'webm').$el("\x42\x87", "\x04").$el("\x42\x85", "\x02"));
        $info = $el("\x15\x49\xA9\x66", $el("\x2A\xD7\xB1", "\x0F\x42\x40").$el("\x44\x89", pack('E', $seconds * 1000)));

        return $header."\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF".$info.$el("\x1F\x43\xB6\x75", str_repeat("\0", 20));
    }

    public function test_probe_reads_mp4_and_webm_duration(): void
    {
        $dir = sys_get_temp_dir();
        file_put_contents($a = $dir.'/probe-a.mp4', self::mp4(42.5));
        file_put_contents($b = $dir.'/probe-b.webm', self::webm(61));
        file_put_contents($c = $dir.'/probe-c.mp4', 'not a video at all');

        $this->assertEqualsWithDelta(42.5, VideoProbe::seconds($a), 0.01);
        $this->assertEqualsWithDelta(61, VideoProbe::seconds($b), 0.01);
        $this->assertNull(VideoProbe::seconds($c));
    }

    public function test_one_video_up_to_a_minute_with_replace_and_delete(): void
    {
        $url = route('products.video.store', $this->product);
        $video = fn (float $s, string $name = 'clip.mp4') => UploadedFile::fake()->createWithContent($name, self::mp4($s));

        // أطول من دقيقة يُرفض
        $this->actingAs($this->owner)->postJson($url, ['video' => $video(75)])->assertUnprocessable()->assertJsonValidationErrors('video');
        $this->assertNull($this->product->refresh()->video_path);

        $res = $this->postJson($url, ['video' => $video(30), 'poster' => UploadedFile::fake()->image('cover.jpg', 600, 400)])->assertOk();
        $this->product->refresh();
        $this->assertSame(30, $this->product->video_seconds);
        Storage::disk('local')->assertExists([$this->product->video_path, $this->product->video_poster]);
        $this->assertNotNull($res->json('video.poster'));
        $first = $this->product->video_path;
        $poster = $this->product->video_poster;

        // البث عام ويدعم الطلب الجزئي، والغلاف يُعرض من رابط الصور
        $this->get($res->json('video.url'))->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->get($res->json('video.poster'))->assertOk();

        // الفيديو الثاني يُرفض، والاستبدال يمسح القديم وغلافه
        $this->postJson($url, ['video' => $video(10)])->assertUnprocessable()->assertJsonValidationErrors('video');
        $this->postJson($url, ['video' => UploadedFile::fake()->createWithContent('clip.webm', self::webm(12)), 'replace' => 1])->assertOk();
        $this->product->refresh();
        $this->assertStringEndsWith('.webm', $this->product->video_path);
        $this->assertNull($this->product->video_poster);
        Storage::disk('local')->assertMissing([$first, $poster]);

        $this->deleteJson(route('products.video.destroy', $this->product))->assertOk();
        Storage::disk('local')->assertMissing($this->product->video_path);
        $this->assertNull($this->product->refresh()->video_path);
    }

    public function test_video_belongs_to_its_establishment(): void
    {
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if (! $other) {
            $this->markTestSkipped('لا توجد منشأة أخرى في البيانات التجريبية.');
        }
        $this->actingAs($other)->postJson(route('products.video.store', $this->product), ['video' => UploadedFile::fake()->createWithContent('a.mp4', self::mp4(5))])->assertForbidden();
    }

    public function test_grocery_fields_are_saved_from_the_product_dialog(): void
    {
        $values = collect($this->product->load('units', 'barcodes', 'branchPrices', 'components')->formValues())
            ->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all();
        $this->actingAs($this->owner)->put(route('products.update', $this->product), $values + [
            'is_active' => 1, 'grocery_form' => 1,
            'allergens' => ['milk', 'nuts', 'bogus'],
        ])->assertSessionHasErrors('allergens.2');

        $this->put(route('products.update', $this->product), $values + [
            'is_active' => 1, 'grocery_form' => 1,
            'allergens' => ['nuts', 'milk'], 'net_amount' => 500, 'net_unit' => 'g', 'pack_count' => 6,
            'order_step' => 2, 'order_min' => 2, 'order_max' => 12,
            'nutrition_energy' => 520, 'nutrition_sugars' => 48.5, 'nutrition_salt' => '',
        ])->assertSessionHasNoErrors();

        $p = $this->product->refresh();
        $this->assertSame(['milk', 'nuts'], $p->allergens); // بالترتيب المعتمد
        $this->assertSame('6 × 500 '.__('غ'), $p->sizeLabel());
        $this->assertEquals(['energy' => 520, 'sugars' => 48.5], $p->nutrition);
        $this->assertSame(['step' => 2.0, 'min' => 2.0, 'max' => 12.0, 'weighed' => false], $p->orderRules());

        // أعلى كمية أقل من أدناها تُرفض
        $this->put(route('products.update', $this->product), $values + ['is_active' => 1, 'grocery_form' => 1, 'order_min' => 5, 'order_max' => 3])->assertSessionHasErrors('order_max');
        // الحد الأعلى وحده مقبول، والأدنى يبقى 1 (TAS-2970)
        $this->put(route('products.update', $this->product), $values + ['is_active' => 1, 'grocery_form' => 1, 'order_min' => '', 'order_max' => 10])->assertSessionHasNoErrors();
        $this->assertSame(['step' => 1.0, 'min' => 1.0, 'max' => 10.0, 'weighed' => false], $this->product->refresh()->orderRules());
    }

    public function test_retail_menu_settings_offer_pickup_and_delivery_only(): void
    {
        $branch = \App\Models\CashRegister::whereHas('openSession')->firstOrFail()->branch;
        $this->assertSame('retail', $branch->activity?->mode);
        $this->owner->establishment->forceFill(['addons' => ['online_store', 'digital_menu']])->save();
        $this->assertSame(['pickup', 'delivery'], array_keys(\App\Services\MenuOrdering::methods($branch->fresh())));

        $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $branch->id]))->assertOk()
            ->assertSee('data-method="pickup"', false)->assertSee('data-method="delivery"', false)
            ->assertDontSee('data-method="dine_in"', false)->assertDontSee('data-method="curbside"', false)
            ->assertDontSee('name="ordering[point][on]"', false)->assertDontSee('data-zone-map', false)->assertDontSee('name="ordering[schedule][slot]"', false)
            ->assertDontSee(__('أقسام المطبخ'))->assertDontSee(__('قائمة طعام لكل فرع برابط ورمز QR، يتصفحها الزبون من جواله ويطلب منها بالطريقة التي توفرها: محلي، أو استلام، أو من السيارة، أو توصيل.'));

        // الحفظ بالتفعيل وحده يعمل
        $this->put(route('menu-settings.update', $branch), ['ordering' => ['pickup' => ['on' => 1], 'delivery' => ['on' => 0]]])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Services\MenuOrdering::settings($branch->fresh())['pickup']['on']);
    }

    public function test_order_quantity_rules(): void
    {
        $p = $this->product;
        $p->forceFill(['is_weighed' => true, 'order_step' => null, 'order_min' => 0.5, 'order_max' => 3])->save();
        $p->assertOrderQuantity(0.75);
        $this->assertSame(['step' => 0.25, 'min' => 0.5, 'max' => 3.0, 'weighed' => true], $p->orderRules());

        foreach ([0.25, 3.25, 0.6] as $bad) {
            try {
                $p->assertOrderQuantity($bad);
                $this->fail('كمية مقبولة خطأً: '.$bad);
            } catch (\Illuminate\Validation\ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_menu_items_carry_grocery_details_only_when_written(): void
    {
        $branch = \App\Models\Branch::where('establishment_id', $this->owner->establishment_id)->firstOrFail();
        $this->product->forceFill(['allergens' => ['sesame', 'gluten'], 'net_amount' => 1, 'net_unit' => 'l', 'nutrition' => ['energy' => 44],
            'video_path' => 'product-videos/1/'.$this->product->id.'-abcdefghijklmnop.mp4', 'video_seconds' => 20, 'is_weighed' => false, 'order_max' => 24])->save();

        $items = collect(app(\App\Services\TableRequests::class)->menu($branch))->pluck('items')->flatten(1)->keyBy('id');
        $item = $items[$this->product->id];
        $this->assertSame(['gluten', 'sesame'], $item['allergens']);
        $this->assertSame('1 '.__('لتر'), $item['size']);
        $this->assertSame(20, $item['video']['seconds']);
        $this->assertSame(24.0, $item['q']['max']);
        $this->assertSame('energy', $item['nutrition'][0]['code']);

        // صنف بلا بيانات بقالة لا يحمل مفاتيحها
        $plain = $items->first(fn ($i) => $i['id'] !== $this->product->id);
        $this->assertArrayNotHasKey('allergens', $plain);
        $this->assertArrayNotHasKey('video', $plain);
    }

    /** فرع تجزئة بإضافة المنيو الإلكتروني ومتجر الفرع: المنيو يفتح، والطلب استلامًا يصير طلبًا إلكترونيًا */
    public function test_retail_branch_menu_with_digital_menu_addon_places_an_online_order(): void
    {
        $est = $this->owner->establishment;
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $branch = $register->branch;
        $this->assertSame('retail', $branch->activity?->mode);
        $branch->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'delivery' => ['on' => true], 'dine_in' => ['on' => true]]])->save();
        $this->product->forceFill(['is_active' => true])->save();

        // بلا الإضافة: المنيو غير موجود لفرع التجزئة
        $est->forceFill(['addons' => ['online_store']])->save();
        $this->get(route('branch.menu', $branch->menu_token))->assertNotFound();

        $est->forceFill(['addons' => ['online_store', 'digital_menu']])->save();
        $this->get(route('branch.menu', $branch->menu_token))->assertOk();
        // بلا متجر للفرع: عرض فقط
        $this->assertSame([], \App\Services\MenuOrdering::enabled($branch->fresh()));

        \App\Models\OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $register->location_id,
            'slug' => 'grocery-menu', 'name' => 'بقالة الحي', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
        // الاستلام فقط: المحلي لا يُتاح للتجزئة، والتوصيل متوقف في المتجر
        $this->assertSame(['pickup'], \App\Services\MenuOrdering::enabled($branch->fresh()));

        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
        $url = route('branch.menu.order', $branch->menu_token);
        $this->postJson($url, ['method' => 'dine_in', 'name' => 'سارة', 'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertUnprocessable()->assertJsonValidationErrors('method');
        $res = $this->postJson($url, ['method' => 'pickup', 'name' => 'سارة', 'phone' => '0551234567', 'items' => [['product_id' => $this->product->id, 'quantity' => 2]]])->assertCreated();
        $order = \App\Models\OnlineOrder::where('online_store_id', \App\Models\OnlineStore::where('slug', 'grocery-menu')->value('id'))->sole();
        $this->assertSame($order->number, $res->json('number'));
        $this->assertSame('pickup', $order->fulfilment);
        $this->assertStringContainsString('المنيو', $order->notes);
        $this->assertNotNull($res->json('track'));
        $this->assertSame(0, \App\Models\TableRequest::where('branch_id', $branch->id)->count());
    }

    /** منيو التجزئة يعرض طرق دفع متجر الفرع (TAS-3389): البطاقة تحجز الطلب «بانتظار الدفع» وتنقل الزبون إلى صفحة الدفع في المتجر */
    public function test_retail_menu_pays_online_through_the_branch_store(): void
    {
        config(['hyperpay.mode' => 'simulator', 'hyperpay.token' => null, 'hyperpay.entities' => ['mada' => null, 'card' => null, 'applepay' => null, 'default' => null]]);
        $est = $this->owner->establishment;
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $branch = $register->branch;
        $branch->forceFill(['menu_ordering' => ['pickup' => ['on' => true]]])->save();
        $est->forceFill(['addons' => ['online_store', 'digital_menu']])->save();
        $this->product->forceFill(['is_active' => true])->save();
        \Illuminate\Support\Facades\DB::table('addon_prices')->where('addon_key', 'store_online_payment')->delete();
        $store = \App\Models\OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $register->location_id,
            'slug' => 'grocery-pay', 'name' => 'بقالة الحي', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'addons' => ['store_online_payment'], 'payments_status' => 'approved']);
        \Illuminate\Support\Facades\DB::table('stock_levels')->updateOrInsert(['location_id' => $register->location_id, 'product_id' => $this->product->id], ['quantity' => 50]);
        $this->assertContains('cards', array_column(\App\Services\MenuOrdering::forMenu($branch->fresh())['methods']['pickup']['pay'], 'key'));

        $res = $this->postJson(route('branch.menu.order', $branch->menu_token), ['method' => 'pickup', 'name' => 'سارة', 'phone' => '0551234567', 'pay' => 'cards',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated();
        $order = \App\Models\OnlineOrder::where('online_store_id', $store->id)->sole();
        $this->assertSame(['pending_payment', 'card'], [$order->status, $order->payment_method]);
        $this->assertSame(\App\Support\StoreDomain::route('store.pay', $order->public_token), $res->json('pay_url'));
    }

    /** نافذة الصنف فيها قسم البقالة والفيديو، وصفحة المنتج في المتجر تعرض الفيديو بلا صوت */
    public function test_product_dialog_section_and_store_page_video(): void
    {
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $store = \App\Models\OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'video-shop', 'name' => 'متجر الفيديو', 'is_active' => true, 'pickup' => true]);
        $this->product->forceFill(['is_active' => true])->save();

        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('name="grocery_form"', false)->assertSee('id="videoBox"', false)->assertSee('name="allergens[]"', false);

        $page = fn () => $this->get(route('store.product', [$store->slug, $this->product->public_id]));
        $page()->assertOk()->assertDontSee('data-product-video', false);
        $this->postJson(route('products.video.store', $this->product), ['video' => UploadedFile::fake()->createWithContent('clip.mp4', self::mp4(20))])->assertOk();
        $page()->assertOk()->assertSee('data-product-video', false)->assertSee('muted playsinline', false);
    }
}
