<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\ModifierGroup;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\MenuOrdering;
use App\Support\MenuDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * منيو المطعم أفضل من ovil.sa (TAS-3958): ملصقات هيئة الغذاء والدواء (الكافيين، والملح فوق 5 غ، ومدة حرق السعرات)
 * وعبارة المعلومات الغذائية أسفل القائمة، ومنيو المطعم والمقهى في حسابات المعاينة يطلب منه العميل بإضافاته وقيمه الغذائية.
 */
class MenuSfdaLabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الملصقات', 'owner_name' => 'سالم', 'email' => 'sfda@food.test', 'phone' => '0501113958',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'sfda@food.test')->first();
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first()->branch;
    }

    private function product(string $name, float $price, array $extra = []): Product
    {
        return Product::create(['establishment_id' => $this->owner->establishment_id, 'name' => $name, 'sku' => 'S'.crc32($name), 'type' => 'made', 'price' => $price, 'is_active' => true, 'is_sellable' => true] + $extra);
    }

    private function menu(string $lang = 'ar')
    {
        return $this->withHeader('Accept-Language', $lang)->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk();
    }

    public function test_cards_show_caffeine_and_the_high_salt_label_with_the_nutrition_note(): void
    {
        $this->product('مندي لحم', 65, ['calories' => 1150, 'nutrition' => ['sodium' => 2350]]);
        $this->product('قهوة مختصة', 18, ['calories' => 5, 'nutrition' => ['caffeine' => 150.4]]);
        $this->product('سلطة', 14, ['calories' => 180, 'nutrition' => ['sodium' => 2000]]); // الحد نفسه ليس «أكثر من 5 غ»

        $html = $this->menu()->assertSee(__(':n ملغ كافيين', ['n' => 150]))->assertSee('data-nutri-note', false)
            ->assertSee(__('معلومات غذائية'))->assertSee(__('يحتاج البالغون في المتوسط إلى 2000 سعرة حرارية في اليوم، ويحتاج الأطفال من 4 إلى 13 عامًا إلى 1200–1500 سعرة، وتختلف الاحتياجات من شخص لآخر.'))
            ->assertSee(__('الكافيين مكتوب بالملغ لكل كوب، ولا يُنصح البالغون بتجاوز 400 ملغ في اليوم.'))
            ->assertSee(__('تعني أن الصنف يحتوي على أكثر من 5 غ ملح (2000 ملغ صوديوم)، وهو الحد اليومي الموصى به.'))->getContent();
        $this->assertSame(1, substr_count($html, 'data-salt '), 'علامة الملح على المندي وحده');

        $this->menu('en')->assertSee('150 mg caffeine')->assertSee('High salt')->assertSee('Nutrition information');
    }

    public function test_the_item_payload_carries_the_labels_and_the_burn_time_in_proper_arabic(): void
    {
        $this->product('مندي لحم', 65, ['calories' => 1150, 'nutrition' => ['salt' => 5.5]]);
        $this->product('برجر', 32, ['calories' => 720]);
        $this->product('شاي', 5, ['calories' => 5, 'nutrition' => ['caffeine' => 40]]);

        $items = collect($this->menu()->viewData('menu'))->flatMap(fn ($c) => $c['items'])->keyBy('name');
        $this->assertTrue($items['مندي لحم']['salt']); // 5.5 غ ملح = 2200 ملغ صوديوم
        $this->assertSame('لحرقها: مشي 4 ساعات و27 دقيقة، أو جري ساعة و53 دقيقة', $items['مندي لحم']['burn']);
        $this->assertSame('لحرقها: مشي ساعتين و47 دقيقة، أو جري ساعة و11 دقيقة', $items['برجر']['burn']);
        $this->assertSame('لحرقها: مشي دقيقة واحدة، أو جري دقيقة واحدة', $items['شاي']['burn']);
        $this->assertSame(40, $items['شاي']['caf']);
        $this->assertArrayNotHasKey('salt', $items['برجر']);
        $this->assertArrayNotHasKey('caf', $items['برجر']);

        app()->setLocale('en');
        $this->assertSame('To burn it: walk 4 hr 27 min or run 1 hr 53 min', Product::burnText(1150));
        $this->assertSame('3 min', Product::minutesText(3));
    }

    public function test_no_labels_or_note_without_nutrition_data(): void
    {
        $this->product('خبز', 2);

        $this->menu()->assertDontSee('data-nutri-note', false)->assertDontSee('data-salt title=', false)->assertDontSee('text-slate-500" data-caf', false);
    }

    public function test_the_branch_dialog_lists_branches_with_address_status_directions_and_distance_data(): void
    {
        $this->product('برجر', 32);
        $this->branch->forceFill(['name' => 'فرع العليا', 'lat' => 24.69, 'lng' => 46.68, 'map_url' => 'https://maps.example/olaya'])->save();
        $jeddah = tap($this->branch->replicate(['public_id', 'menu_token', 'menu_slug']), fn ($b) => $b->forceFill(['name' => 'فرع جدة', 'code' => 'JED', 'lat' => 21.54, 'lng' => 39.17, 'map_url' => null])->save());
        // ساعات جدة انتهت الآن، والعليا بلا ساعات فلا حالة لها
        $jeddah->forceFill(['menu_layout' => ['hours' => ['on' => true, 'days' => [0, 1, 2, 3, 4, 5, 6], 'periods' => [['from' => '00:00', 'to' => '00:01']]]]])->save();
        $this->travelTo(now()->setTime(12, 0));

        $html = $this->menu()->assertSee('id="mBranches"', false)->assertSee(__('اختر الفرع'))->assertSee('data-branch-switch', false)
            ->assertSee($jeddah->fresh()->menuUrl())->assertSee('https://maps.example/olaya')->assertSee('data-lat="21.54"', false)
            ->assertSee('data-branch-near', false)->assertSee(__('الفرع الحالي'))->getContent();
        $this->assertSame(1, substr_count($html, 'data-branch-closed>'), 'جدة مغلقة الآن');
        $this->assertSame(0, substr_count($html, 'data-branch-open>'), 'بلا ساعات لا يُكتب «مفتوح الآن»');
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_the_restaurant_and_cafe_previews_order_from_the_menu_with_extras_and_facts(): void
    {
        $this->artisan('demo:accounts', ['keys' => ['restaurant', 'cafe']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('restaurant'))->firstOrFail()->establishment;
        $branch = $est->branches()->orderBy('id')->first();

        $this->assertSame(['dine_in', 'pickup', 'curbside', 'delivery'], MenuOrdering::enabled($branch));
        $this->assertSame('auto', MenuOrdering::acceptMode($branch));
        $this->assertSame(10.0, MenuOrdering::settings($branch)['delivery']['zones'][0]['radius']);
        $this->assertSame('app', MenuDesign::defaults($est->refresh())['layout']);
        $this->assertSame('Main dishes', \App\Models\Category::where(['establishment_id' => $est->id, 'name' => 'الأطباق الرئيسية'])->value('name_en'));

        $burger = Product::where('establishment_id', $est->id)->where('name_en', 'Beef burger')->firstOrFail();
        $this->assertSame(['اجعلها وجبة', 'إضافات', 'بدون'], $burger->modifierGroups()->orderBy('sort')->pluck('name')->all());
        $this->assertSame(720, (int) $burger->calories);
        $this->assertNotEmpty($burger->description_en);
        $this->assertContains('gluten', $burger->allergens);
        $this->assertSame(2, ProductRelation::where(['product_id' => $burger->id, 'kind' => 'complement'])->count());
        $this->assertTrue(Product::where('establishment_id', $est->id)->where('name_en', 'Lamb mandi')->firstOrFail()->highSalt());

        $this->withHeader('Accept-Language', 'ar')->get(route('branch.menu', $branch->menu_token))->assertOk()->assertSee(__('ملح مرتفع'))->assertSee('data-nutri-note', false)
            ->assertSee('اجعلها وجبة')->assertSee(MenuOrdering::METHODS['delivery']);

        $cafe = User::where('email', DemoAccounts::email('cafe'))->firstOrFail()->establishment;
        $latte = Product::where('establishment_id', $cafe->id)->where('name_en', 'Spanish latte')->firstOrFail();
        $this->assertSame(128, $latte->caffeineMg());
        $milk = $latte->modifierGroups()->where('name', 'الحليب')->firstOrFail();
        $this->assertSame([1, 1], [(int) $milk->min_select, (int) $milk->max_select]);

        // التشغيل مرة أخرى لا يكرر المجموعات ولا يغيّر ما ضبطه التاجر بعد ذلك
        $groups = ModifierGroup::where('establishment_id', $est->id)->count();
        MenuOrdering::save($branch->refresh(), ['pickup' => ['on' => true]]);
        $this->artisan('demo:accounts', ['keys' => ['restaurant']])->assertSuccessful();
        $this->assertSame($groups, ModifierGroup::where('establishment_id', $est->id)->count());
        $this->assertSame(['pickup'], MenuOrdering::enabled($branch->refresh()));
    }

    public function test_an_existing_preview_with_saved_ordering_is_completed_once(): void
    {
        // حساب معاينة قائم قبل TAS-3958: طرق طلبه محفوظة (استلام فقط) ولا علامة له، فيُستكمل مرة واحدة بلا تكرار للإضافات
        $this->artisan('demo:accounts', ['keys' => ['restaurant']])->assertSuccessful();
        $est = User::where('email', DemoAccounts::email('restaurant'))->firstOrFail()->establishment;
        $branch = $est->branches()->orderBy('id')->first();
        $groups = ModifierGroup::where('establishment_id', $est->id)->count();
        $est->forceFill(['settings' => array_diff_key((array) $est->settings, ['demo_menu' => 1])])->save();
        MenuOrdering::save($branch->refresh(), ['pickup' => ['on' => true]]);

        $this->artisan('demo:accounts', ['keys' => ['restaurant']])->assertSuccessful();
        $this->assertSame(['dine_in', 'pickup', 'curbside', 'delivery'], MenuOrdering::enabled($branch->refresh()));
        $this->assertSame($groups, ModifierGroup::where('establishment_id', $est->id)->count());
        $this->assertTrue((bool) $est->refresh()->settings['demo_menu']);
    }
}
