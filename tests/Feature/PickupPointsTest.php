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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** أكثر من نقطة استلام (TAS-3234): لكل نقطة اسمها وعنوانها وأوقاتها وصورتها وموقعها، ويراها الزبون كلها على الخريطة ويختار قبل الطلب */
class PickupPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم النقاط', 'owner_name' => 'سالم', 'email' => 'points@food.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'points@food.test')->first();
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first()->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function save(array $points, array $extra = [])
    {
        $res = $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => $extra + [
            'pickup' => ['on' => 1], 'curbside' => ['on' => 1], 'point' => ['on' => 1], 'points_sent' => 1, 'points' => $points,
        ]]);
        auth()->logout();
        $this->branch->refresh();

        return $res;
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->branch->menu_token), $data + ['method' => 'pickup', 'name' => 'سعد', 'phone' => '0551239990', 'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]]);
    }

    private function three(): array
    {
        return [
            ['name' => 'بوابة 3', 'address' => 'حي العليا', 'hours' => 'يوميًا من 4 عصرًا', 'note' => 'المدخل الشمالي', 'lat' => '24.71', 'lng' => '46.67'],
            ['name' => 'سوبر ماركت دبي', 'address' => 'حي الملقا', 'lat' => '24.80', 'lng' => '46.62'],
            ['name' => 'محطة الياسمين', 'on' => 0],
        ];
    }

    public function test_merchant_saves_several_points_with_stable_ids_hours_and_photo(): void
    {
        Storage::fake('local');
        $points = $this->three();
        $points[0]['photo'] = UploadedFile::fake()->image('gate.jpg', 1200, 800);
        $this->save($points)->assertSessionHasNoErrors();
        $raw = MenuOrdering::rawPoints($this->branch);
        $this->assertCount(3, $raw);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{6}$/', $raw[0]['id']);
        Storage::disk('local')->assertExists($photo = $raw[0]['photo']);
        // الظاهرة للزبون نقطتان (الثالثة موقوفة)، والأولى هي الافتراضية، والنسخة القديمة point = الأولى للتوافق
        $this->assertSame(['بوابة 3', 'سوبر ماركت دبي'], array_column(MenuOrdering::points($this->branch), 'name'));
        $this->assertSame('يوميًا من 4 عصرًا', MenuOrdering::point($this->branch)['hours']);
        $this->assertNotNull(MenuOrdering::point($this->branch)['photo']);
        $this->assertSame('بوابة 3', $this->branch->menu_ordering['point']['name']);
        $this->assertSame('سوبر ماركت دبي', MenuOrdering::point($this->branch, $raw[1]['id'])['name']);

        // تعديل بالمعرّف نفسه يُبقي الصورة، وحذف النقطة يحذف صورتها
        $this->save([['id' => $raw[0]['id'], 'name' => 'بوابة 3 — الشمالية'], ['id' => $raw[1]['id'], 'name' => 'سوبر ماركت دبي']])->assertSessionHasNoErrors();
        $this->assertSame($photo, MenuOrdering::rawPoints($this->branch)[0]['photo']);
        $this->save([['id' => $raw[1]['id'], 'name' => 'سوبر ماركت دبي']])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($photo);
        $this->assertSame([$raw[1]['id']], array_column(MenuOrdering::rawPoints($this->branch), 'id'));
    }

    public function test_points_are_validated_and_capped(): void
    {
        $this->save([['name' => '', 'address' => 'بلا اسم']])->assertSessionHasErrors('ordering.points.0.name');
        $this->assertStringContainsString('اسم نقطة الاستلام', session('errors')->first('ordering.points.0.name'));
        // تفعيل الاستلام من نقطة بلا أي نقطة مرفوض برسالة مفهومة لا بأسماء الحقول (TAS-3047)
        $this->save([])->assertSessionHasErrors(['ordering.points' => 'أضف نقطة استلام واحدة على الأقل، أو أوقف نقطة الاستلام.']);
        $this->save(array_fill(0, MenuOrdering::MAX_POINTS + 1, ['name' => 'نقطة']))->assertSessionHasErrors('ordering.points');
        $this->save([['name' => 'نقطة', 'lat' => '24.7']])->assertSessionHasErrors('ordering.points.0.lng');
    }

    public function test_customer_sees_every_point_on_one_map_and_picks_one_before_ordering(): void
    {
        $this->save($this->three())->assertSessionHasNoErrors();
        [$a, $b] = MenuOrdering::points($this->branch);
        $html = $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()
            ->assertSee('id="mPoints"', false)->assertSee('data-points-map', false)->assertSee('data-points-open', false)
            ->assertSee('عرض مواقع الاستلام على الخريطة')->assertSee('الاستلام من هنا')->assertSee('يوميًا من 4 عصرًا')
            ->assertSee('name="fPlace" value="p:'.$a['id'].'" checked', false)->assertSee('value="p:'.$b['id'].'"', false)
            ->assertDontSee('محطة الياسمين')->getContent();
        $this->assertStringContainsString('نقاط الاستلام (2)', $html);
        // دبوس الشعار على الخريطة (TAS-3396) يتبع شعار المنيو: بلا شعار تبقى العلامة المرقمة
        $this->assertSame(\App\Support\MenuDesign::logoPath($this->branch) ? 2 : 0, substr_count($html, 'data-pin-logo='));

        $id = $this->order(['place' => 'point', 'point_id' => $b['id']])->assertCreated()->json('id');
        $c = TableRequest::findOrFail($id)->contact;
        $this->assertSame(['سوبر ماركت دبي', $b['id']], [$c['point'], $c['point_id']]);
        // بلا اختيار: الأولى
        $id = $this->order(['phone' => '0551239991'])->assertCreated()->json('id');
        $this->assertSame($a['id'], TableRequest::findOrFail($id)->contact['point_id']);
        // نقطة موقوفة أو غير موجودة مرفوضة
        $off = MenuOrdering::rawPoints($this->branch)[2]['id'];
        $this->order(['phone' => '0551239992', 'point_id' => $off])->assertUnprocessable()->assertJsonValidationErrors('point_id');
    }

    public function test_receipt_shows_the_chosen_point_and_old_orders_match_by_name(): void
    {
        $this->save($this->three())->assertSessionHasNoErrors();
        [, $b] = MenuOrdering::points($this->branch);
        $receipt = $this->order(['point_id' => $b['id']])->assertCreated()->json('receipt');
        $this->get($receipt)->assertOk()->assertSee('سوبر ماركت دبي')->assertSee('حي الملقا')->assertSee('destination=24.8,46.62', false);
        $this->assertSame('سوبر ماركت دبي', MenuOrdering::pointOf($this->branch, ['point' => 'سوبر ماركت دبي'])['name']);
    }

    public function test_old_single_point_still_works_and_the_branch_dialog_edits_the_first_point(): void
    {
        // الصيغة القديمة: نقطة واحدة في point تصير أول نقطة بمعرّف ثابت
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => ['pickup' => ['on' => 1], 'point' => ['on' => 1, 'name' => 'بوابة 3']]])->assertSessionHasNoErrors();
        $this->branch->refresh();
        $this->assertSame([['p1', 'بوابة 3']], array_map(fn ($p) => [$p['id'], $p['name']], MenuOrdering::points($this->branch)));
        // ونقاط مخزّنة قبل TAS-3234 بلا points
        $this->branch->forceFill(['menu_ordering' => ['pickup' => ['on' => true], 'point' => ['on' => true, 'name' => 'القديمة', 'lat' => 24.7, 'lng' => 46.6]]])->save();
        $this->assertSame('القديمة', MenuOrdering::point($this->branch->refresh())['name']);
        $this->assertSame(24.7, MenuOrdering::origin($this->branch)['lat'] ?? 24.7);

        $this->save($this->three())->assertSessionHasNoErrors();
        $ids = array_column(MenuOrdering::rawPoints($this->branch), 'id');
        MenuOrdering::savePoint($this->branch, ['on' => 1, 'name' => 'بوابة 3 من نافذة الفرع']);
        $this->branch->save();
        $raw = MenuOrdering::rawPoints($this->branch->refresh());
        $this->assertSame($ids, array_column($raw, 'id'));
        $this->assertSame(['بوابة 3 من نافذة الفرع', 'سوبر ماركت دبي', 'محطة الياسمين'], array_column($raw, 'name'));
        $this->assertSame('يوميًا من 4 عصرًا', $raw[0]['hours']);
    }

    public function test_settings_page_lists_point_cards_with_an_add_template(): void
    {
        $this->save($this->three())->assertSessionHasNoErrors();
        $html = $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertOk()->getContent();
        // ثلاث بطاقات وبطاقة القالب
        $this->assertSame(4, substr_count($html, 'data-point '));
        $this->assertStringContainsString('data-point-tpl', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('name="ordering[points][__i__][name]"', $html);
        $this->assertStringContainsString('+ إضافة نقطة استلام', $html);
    }

    public function test_ordering_menu_has_one_floating_cart_button_instead_of_the_bottom_bar(): void
    {
        $this->save($this->three())->assertSessionHasNoErrors();
        $this->branch->update(['phone' => '0501112266']);
        $html = $this->get(route('branch.menu', $this->branch->menu_token))->assertOk()
            ->assertSee('data-cart-dock', false)->assertSee('id="mCartBtn"', false)->assertSee('عرض السلة')
            ->assertDontSee('mCartHint', false)->assertDontSee('اختر أصنافك من القائمة')
            // الاتصال باقٍ في أيقونات التواصل لا في الشريط
            ->assertSee('data-contact="phone"', false)->getContent();
        // الشريط زر السلة وحده: لا اتصال ولا موقع قبله
        $dock = \Illuminate\Support\Str::before(\Illuminate\Support\Str::after($html, 'data-cart-dock'), '</button>');
        $this->assertStringContainsString('id="mCartBtn"', $dock);
        $this->assertStringNotContainsString('tel:', $dock);
        $this->assertSame(1, substr_count($dock, '<button'));
    }
}
