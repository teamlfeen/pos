<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** نقطة الاستلام على الخريطة ومكانها في الصفحة، ونافذة الفرع السحابي، واختيار الزبون بين النقطة والمحل (TAS-3047، طلب حسن #15) */
class PickupPointTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        // الثلاثاء 12:00 بتوقيت العرض
        $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الخيارات', 'owner_name' => 'سالم', 'email' => 'opts@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'opts@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->branch = $this->register->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
        $this->branch->refresh();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    public function test_point_location_from_the_map_gives_the_customer_directions(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'point' => ['on' => 1, 'name' => 'بوابة 3', 'note' => 'المدخل الخلفي', 'lat' => '24.8123456', 'lng' => '46.6123456']]);
        $p = MenuOrdering::point($this->branch);
        $this->assertEqualsWithDelta(24.8123456, $p['lat'], 0.0000001);
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=24.8123456,46.6123456', $p['map']);
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()
            ->assertSee('data-point-map', false)->assertSee('المدخل الخلفي')->assertSee('الاتجاهات')->assertSee('destination=24.8123456,46.6123456', false);
        // الرابط الملصوق يبقى هو رابط الاتجاهات، والإحداثيات من الخريطة مقدّمة عليه
        $this->enable(['point' => ['on' => 1, 'name' => 'بوابة 3', 'map' => 'https://maps.google.com/?q=24.5,46.5', 'lat' => '24.9', 'lng' => '46.9']]);
        $p = MenuOrdering::point($this->branch);
        $this->assertSame([24.9, 46.9, 'https://maps.google.com/?q=24.5,46.5'], [$p['lat'], $p['lng'], $p['map']]);
        // خط عرض بلا خط طول مرفوض
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['point' => ['on' => 1, 'name' => 'x', 'lat' => '24.9']]])
            ->assertSessionHasErrors('ordering.point.lng');
    }

    public function test_settings_page_puts_the_pickup_place_right_after_order_methods_with_search(): void
    {
        $html = $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertOk()->getContent();
        $methods = mb_strpos($html, 'طرق الطلب');
        $place = mb_strpos($html, 'مكان الاستلام');
        $zones = mb_strpos($html, 'مناطق التوصيل');
        $this->assertTrue($methods < $place && $place < $zones && $zones < mb_strpos($html, 'الطلب المجدول'));
        $this->assertSame(2, substr_count($html, 'data-map-search>')); // بحث قالب نقطة الاستلام وبحث مناطق التوصيل
        $this->assertStringContainsString('name="ordering[points][__i__][lat]"', $html);
        $this->assertStringContainsString('data-ms-me', $html);
    }

    public function test_cloud_branch_dialog_sets_the_pickup_point_without_touching_menu_settings(): void
    {
        $this->enable(['pickup' => ['on' => 1, 'minutes' => 25]]);
        $form = ['code' => $this->branch->code, 'name' => $this->branch->name, 'activity_id' => $this->branch->activity_id, 'site_type' => 'cloud', 'is_active' => 1];
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), $form + ['point' => ['on' => 1, 'name' => '']])
            ->assertSessionHasErrors('point.name');
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), $form + ['point' => ['on' => 1, 'name' => 'نقطة الملقا', 'note' => 'اتصل عند الوصول', 'lat' => '24.8', 'lng' => '46.6']])
            ->assertSessionHasNoErrors();
        $b = $this->branch->refresh();
        $this->assertSame('cloud', $b->site_type);
        $this->assertSame(['نقطة الملقا', 'اتصل عند الوصول', 24.8], [MenuOrdering::point($b)['name'], MenuOrdering::point($b)['note'], MenuOrdering::point($b)['lat']]);
        $this->assertSame(25, MenuOrdering::settings($b)['pickup']['minutes']); // بقية إعدادات الطلب كما هي
        $v = $b->formValues();
        $this->assertSame([1, 'نقطة الملقا', 24.8], [$v['point[on]'], $v['point[name]'], $v['point[lat]']]);
        // «لا» يوقف النقطة، وتعديل فرع بلا حقول النقطة لا يغيّرها
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), $form + ['point' => ['on' => 0]])->assertSessionHasNoErrors();
        $this->assertNull(MenuOrdering::point($b->refresh()));
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), $form + ['point' => ['on' => 1, 'name' => 'نقطة الملقا']])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('manage.update', ['branch', $this->branch->id]), ['site_type' => 'store'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('نقطة الملقا', MenuOrdering::point($b->refresh())['name']);
    }

    public function test_point_is_the_default_and_the_customer_may_pick_the_shop(): void
    {
        $this->enable(['pickup' => ['on' => 1], 'point' => ['on' => 1, 'name' => 'بوابة 3']]);
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertSee('name="fPlace" value="p:p1" checked', false)->assertSee('value="shop"', false);
        $id = $this->order(['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239990'])->assertCreated()->json('id');
        $this->assertSame('بوابة 3', TableRequest::findOrFail($id)->contact['point']);
        $id = $this->order(['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239991', 'place' => 'shop'])->assertCreated()->json('id');
        $this->assertArrayNotHasKey('point', TableRequest::findOrFail($id)->contact);
        // السحابي بلا محل: النقطة وحدها ولا يُقبل المحل
        $this->branch->forceFill(['site_type' => 'cloud'])->save();
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertDontSee('name="fPlace"', false);
        $id = $this->order(['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239992', 'place' => 'shop'])->assertCreated()->json('id');
        $this->assertSame('بوابة 3', TableRequest::findOrFail($id)->contact['point']);
    }

    public function test_cloud_branch_has_no_dine_in_and_picks_up_from_a_point(): void
    {
        // BUG-3291: المطعم السحابي بلا صالة، والاستلام من نقطة لا من محل
        $this->branch->forceFill(['site_type' => 'cloud'])->save();
        $html = $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-method="dine_in"', $html);
        $this->assertStringNotContainsString('محلي داخل المطعم', $html);
        $this->assertStringContainsString('استلام من نقطة', $html);
        $this->assertStringNotContainsString('استلام من المحل', $html);
        $this->assertLessThan(strpos($html, 'data-method="delivery"'), strpos($html, 'data-method="pickup"'));

        // لا يُفعَّل المحلي ولو أُرسل، والمفعّل من قبل يُعامل موقفًا
        $this->enable(['dine_in' => ['on' => 1], 'pickup' => ['on' => 1], 'point' => ['on' => 1, 'name' => 'بوابة 3']]);
        $this->assertFalse(MenuOrdering::settings($this->branch)['dine_in']['on']);
        $this->branch->forceFill(['menu_ordering' => ['dine_in' => ['on' => true]] + (array) $this->branch->menu_ordering])->save();
        $this->assertSame(['pickup'], MenuOrdering::enabled($this->branch->refresh()));
        $menu = MenuOrdering::forMenu($this->branch);
        $this->assertSame(['pickup'], array_keys($menu['methods']));
        $this->assertSame('استلام من نقطة', $menu['methods']['pickup']['label']);
        $this->order(['method' => 'dine_in', 'name' => 'سعد', 'phone' => '0551239993'])->assertStatus(422);
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertSee('استلام من نقطة')->assertDontSee('محلي داخل المطعم');

        // الفرع العادي كما هو
        $this->branch->forceFill(['site_type' => 'store'])->save();
        $this->assertSame('استلام من المحل', MenuOrdering::label($this->branch, 'pickup'));
        $this->assertArrayHasKey('dine_in', MenuOrdering::methods($this->branch));
    }

    public function test_cloud_branch_hides_pickup_until_the_point_is_set_and_shows_it_before_ordering(): void
    {
        // طلب حسن 06/12: يعرف الزبون مكان الاستلام قبل أن يطلب، فلا استلام في الفرع السحابي بلا نقطة محددة
        $this->branch->forceFill(['site_type' => 'cloud'])->save();
        $this->enable(['pickup' => ['on' => 1], 'curbside' => ['on' => 1], 'delivery' => ['on' => 1, 'fee' => 10]]);
        $this->assertSame(['delivery'], MenuOrdering::enabled($this->branch));
        $this->order(['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239993'])->assertStatus(422);
        $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertSee('لا يظهر الاستلام للزبون حتى تفعّل نقطة الاستلام');
        auth()->logout();

        $this->enable(['pickup' => ['on' => 1], 'curbside' => ['on' => 1], 'delivery' => ['on' => 1, 'fee' => 10], 'point' => ['on' => 1, 'name' => 'بوابة مجمع المطابخ', 'address' => 'طريق الملك فهد']]);
        $this->assertSame(['pickup', 'curbside', 'delivery'], MenuOrdering::enabled($this->branch));
        // اسم النقطة وعنوانها تحت زر الطريقة في نافذة الاختيار الأولى
        $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()->assertSee('بوابة مجمع المطابخ — طريق الملك فهد');
        $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertDontSee('لا يظهر الاستلام للزبون حتى تفعّل نقطة الاستلام');
    }

    public function test_cloud_restaurant_onboarding_points_the_first_order_to_the_menu(): void
    {
        // طلب حسن 06/12: المطعم السحابي يستقبل أول طلب من المنيو، لا «فعّل إضافة المتجر الإلكتروني»
        $this->branch->forceFill(['site_type' => 'cloud'])->save();
        $this->actingAs($this->owner)->get(route('onboarding', 'sale'))->assertOk()->assertSee('شارك رابط منيوك')
            ->assertSee($this->branch->fresh()->menuUrl(), false)->assertDontSee('فعّل إضافة المتجر الإلكتروني');
    }

    public function test_signup_does_not_copy_the_owner_mobile_to_the_main_branch(): void
    {
        $this->assertNull($this->branch->phone);
    }
}
