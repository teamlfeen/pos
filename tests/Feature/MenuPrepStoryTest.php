<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** طريقة التحضير في المنيو (TAS-4284): الجاهز يُسخَّن ويُكسر ويؤكل، والمفرزن يُفتح ويُخبز، بقصة متحركة في نافذة الصنف */
class MenuPrepStoryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مخبز القصص', 'owner_name' => 'سالم', 'email' => 'prep@cookies.test', 'phone' => '0501114284',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'prep@cookies.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'كوكيز ريد فلفت', 'sku' => 'RV', 'type' => 'service', 'unit' => 'حبة', 'price' => 7, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->cookie = Product::where(['establishment_id' => $est, 'sku' => 'RV'])->firstOrFail();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function values(): array
    {
        return collect($this->cookie->load('units', 'barcodes', 'branchPrices', 'components')->formValues())
            ->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all() + ['is_active' => 1, 'menu_form' => 1];
    }

    private function menu()
    {
        return $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk();
    }

    public function test_product_form_saves_prep_with_kind_defaults_and_clears_it(): void
    {
        $this->get(route('products'))->assertOk()->assertSee('name="prep_story"', false)->assertSee('name="prep_story_minutes"', false)->assertSee('name="prep_story_temp"', false)
            ->assertSee('name="prep_story_pieces"', false)->assertSee('مفرزن: يُفتح ويُخبز في الفرن');

        // الجاهز بلا مدة: دقيقة واحدة، والحرارة والقطع لا تُحفظ له
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'ready', 'prep_story_temp' => 200, 'prep_story_pieces' => 4])->assertSessionHasNoErrors();
        $this->assertSame(['kind' => 'ready'], $this->cookie->fresh()->prep);
        $this->assertSame(['kind' => 'ready', 'minutes' => 1, 'temp' => null, 'flavors' => ['red']], $this->cookie->fresh()->prepInfo());

        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_minutes' => 14, 'prep_story_pieces' => 4])->assertSessionHasNoErrors();
        $this->assertSame(['kind' => 'frozen', 'minutes' => 14, 'temp' => 180, 'pieces' => 4, 'mix' => false, 'flavors' => ['red', 'red', 'red', 'red']], $this->cookie->fresh()->prepInfo());
        $this->assertEquals(['prep_story' => 'frozen', 'prep_story_minutes' => 14, 'prep_story_temp' => null, 'prep_story_pieces' => 4],
            array_intersect_key($this->cookie->fresh()->formValues(), array_flip(['prep_story', 'prep_story_minutes', 'prep_story_temp', 'prep_story_pieces'])));

        // حفظ بلا قسم المنيو لا يمس الإعداد، وبلا نوع يمحوه
        $this->put(route('products.update', $this->cookie), array_diff_key($this->values(), ['menu_form' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('frozen', $this->cookie->fresh()->prep['kind']);
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->cookie->fresh()->prep);

        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'grill', 'prep_story_minutes' => 999, 'prep_story_temp' => 20, 'prep_story_pieces' => 30])
            ->assertSessionHasErrors(['prep_story', 'prep_story_minutes', 'prep_story_temp', 'prep_story_pieces']);
    }

    public function test_story_fields_leave_the_labour_prep_minutes_alone(): void
    {
        // وقت التحضير للعمالة (products.prep_minutes) يقبل الكسور ويُحفظ مستقلًا عن مدة القصة
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_minutes' => 0.5, 'prep_story' => 'frozen', 'prep_story_minutes' => 12])->assertSessionHasNoErrors();
        $p = $this->cookie->fresh();
        $this->assertEquals(0.5, $p->prep_minutes);
        $this->assertSame(12, $p->prep['minutes']);
        $this->assertEquals(0.5, $p->formValues()['prep_minutes']);
    }

    public function test_frozen_box_pieces_take_their_flavour_from_the_name_and_a_mix_takes_them_all(): void
    {
        $info = fn (string $name, string $en = '') => tap($this->cookie->fresh(), fn ($p) => $p->forceFill(['name' => $name, 'name_en' => $en ?: null, 'prep' => ['kind' => 'frozen']]))->prepInfo();
        $this->assertSame(array_fill(0, 6, 'matcha'), $info('بكج ماتشا مفرزن')['flavors']);
        $this->assertSame(array_fill(0, 6, 'classic'), $info('عجينة الجدة')['flavors']); // غير المعروف كلاسيك
        $this->assertSame(array_fill(0, 6, 'smores'), $info('بكج مفرزن', "Frozen S'mores Pack")['flavors']);
        $mix = $info('بكج مكس مفرزن', 'Frozen Your Choice');
        $this->assertTrue($mix['mix']);
        $this->assertSame(['red', 'marble', 'matcha', 'classic', 'smores', 'choco'], $mix['flavors']);
        $this->assertSame(6, $mix['pieces']);
    }

    public function test_menu_item_carries_prep_and_the_story_with_both_kinds(): void
    {
        $this->menu()->assertDontSee('\u0022prep\u0022:{', false);
        $this->cookie->forceFill(['prep' => ['kind' => 'frozen', 'minutes' => 12, 'temp' => 190]])->save();
        $this->menu()->assertSee('\u0022prep\u0022:{\u0022kind\u0022:\u0022frozen\u0022,\u0022minutes\u0022:12,\u0022temp\u0022:190,\u0022pieces\u0022:6,\u0022mix\u0022:false,\u0022flavors\u0022:[\u0022red\u0022', false)
            ->assertSee('id="mPrep"', false)->assertSee('id="psTpl"', false)->assertSee('id="mStory"', false)->assertSee('prepStory?.mount(', false)
            ->assertSee('data-ps="ready-1"', false)->assertSee('data-ps="frozen-2"', false)->assertSee('window.psArt', false)->assertSee('data-ps-ph="k"', false)->assertSee('images\/prep', false)->assertSee('data-ps-dough="win"', false)->assertSee('data-ps-tag', false)
            ->assertSee('سخّنها :n في المايكرويف')->assertSee('اخبزها على :temp° لمدة :n')->assertSee(':pcs بنكهات مختلفة، جاهزة ومقسّمة');

        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['اشتريتها جاهزة', 'سخّنها :n في المايكرويف', 'اكسرها نصفين', 'قطعة قطعة… بالهناء', 'افتح العلبة', ':pcs من العجين جاهزة ومقسّمة', ':pcs بنكهات مختلفة، جاهزة ومقسّمة', 'صفّها على الصينية',
            'اخبزها على :temp° لمدة :n', 'اتركها دقيقتين ثم قدّمها', 'أعد القصة', 'طريقة التحضير', 'شاهدها بملء الشاشة', 'حبة واحدة', 'حبتان', ':n حبات', ':n حبة', 'مكس',
            'طريقة التحضير في المنيو', 'عدد القطع في العلبة المفرزنة', 'افتح الكيس', 'صورة عبوة البراند في القصة', 'إزالة الصورة',
            'كيس المنتج أو علبته كما يستلمها العميل، ويفضَّل PNG بخلفية شفافة. تحل محل العبوة العامة في أول مشهد.', 'جاهز: يُسخَّن في المايكرويف ويؤكل', 'مفرزن: يُفتح ويُخبز في الفرن'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }

    public function test_brand_pack_image_replaces_the_generic_box_and_is_replaced_removed_and_copied(): void
    {
        Storage::fake('local');
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_pack' => UploadedFile::fake()->image('pouch.png', 300, 400)])->assertSessionHasNoErrors();
        $first = $this->cookie->fresh()->prep['pack'];
        Storage::disk('local')->assertExists($first);
        $url = route('products.image', basename($first));
        $this->assertSame($url, $this->cookie->fresh()->prepInfo()['pack']);
        $this->assertSame($url, $this->cookie->fresh()->formValues()['prep_story_pack_url']);
        $this->get($url)->assertOk();
        $this->menu()->assertSee('\\u0022pack\\u0022:\\u0022http', false)->assertSee(basename($first), false)->assertSee('ps-pouch', false)->assertSee('has-pack', false);

        // حفظ الصنف بلا ملف يُبقي الصورة، والملف الجديد يحل محل القديم ويحذفه
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_minutes' => 14])->assertSessionHasNoErrors();
        $this->assertSame($first, $this->cookie->fresh()->prep['pack']);
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_pack' => UploadedFile::fake()->image('pouch2.png', 300, 400)])->assertSessionHasNoErrors();
        $second = $this->cookie->fresh()->prep['pack'];
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        // النسخة تأخذ ملفها الخاص، فلا يحذف تعديل أحدهما صورة الآخر
        $this->post(route('products.duplicate', $this->cookie))->assertRedirect();
        $copy = Product::where('establishment_id', $this->owner->establishment_id)->latest('id')->first();
        $this->assertNotSame($second, $copy->prep['pack']);
        Storage::disk('local')->assertExists($copy->prep['pack']);

        // الإزالة وإيقاف القصة يحذفان الملف، وملف غير صورة مرفوض
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_pack_remove' => 1])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('pack', $this->cookie->fresh()->prep);
        $this->assertArrayNotHasKey('pack', $this->cookie->fresh()->prepInfo());
        Storage::disk('local')->assertMissing($second);
        $this->put(route('products.update', $copy), collect($copy->load('units', 'barcodes', 'branchPrices', 'components')->formValues())->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all() + ['is_active' => 1, 'menu_form' => 1, 'prep_story' => ''])->assertSessionHasNoErrors();
        $this->assertNull($copy->fresh()->prep);
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_story' => 'frozen', 'prep_story_pack' => UploadedFile::fake()->create('pouch.pdf', 10, 'application/pdf')])->assertSessionHasErrors('prep_story_pack');
    }
}
