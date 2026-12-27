<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Platform\Onboarding;
use App\Platform\StoreProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** معالج ترحيب التاجر وقائمة «ابدأ هنا» (TAS-2976) */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = app(StoreProvisioner::class)->create(['store_name' => 'بقالة الحي', 'owner_name' => 'سعد العتيبي', 'email' => 'saad@grocery.test', 'password' => 'Secret123', 'business_kind' => 'grocery'], Plan::firstOrFail());
        $this->est = $this->owner->establishment;
    }

    public function test_new_store_sees_getting_started_on_the_dashboard_and_the_wizard_opens_at_the_first_open_step(): void
    {
        $steps = Onboarding::for($this->est)->steps();
        $this->assertTrue($steps['activity']['done']);
        $this->assertFalse($steps['identity']['done']);
        // بقالة بلا «المنيو الإلكتروني للتجزئة»: محل فقط، فلا خطوة متجر أو منيو لم تفعّله (TAS-3969)
        $this->assertArrayNotHasKey('channel', $steps);
        $this->assertSame(['done' => 1, 'total' => 6, 'percent' => 17], Onboarding::for($this->est)->progress());

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('data-getting-started', false)->assertSee('ابدأ هنا')->assertSee('1 من 6 خطوات مكتملة');
        $this->get(route('onboarding'))->assertRedirect(route('onboarding', 'identity'));
        $this->get(route('onboarding', 'identity'))->assertOk()->assertSee('الخطوة 2 من 6')->assertSee('data-logo-field', false)
            ->assertSee(route('manage.establishment'), false)->assertSee('مرحبًا سعد');
        $this->get(route('onboarding', 'activity'))->assertOk()->assertSee('بقالة')->assertSee('الصندوق «صندوق 1» في «الفرع الرئيسي»');
        $this->get(route('onboarding', 'nothing'))->assertNotFound();
    }

    public function test_identity_and_branch_steps_save_through_the_existing_forms_and_complete(): void
    {
        $this->actingAs($this->owner);
        $branch = Branch::where('establishment_id', $this->est->id)->firstOrFail();
        $branch->forceFill(['address' => ['postal_code' => '12345']])->save();

        $this->from(route('onboarding', 'identity'))->put(route('manage.establishment'), [
            'name' => 'بقالة الحي', 'brand_name' => 'الحي', 'vat_number' => '300000000000003',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->assertTrue(Onboarding::for($this->est->refresh())->steps()['identity']['done']);

        $this->get(route('onboarding', 'branch'))->assertOk()->assertSee('name="address[postal_code]" value="12345"', false)->assertSee('name="is_active" value="1"', false);
        $this->from(route('onboarding', 'branch'))->put(route('manage.update', ['branch', $branch->id]), [
            'code' => $branch->code, 'is_active' => 1, 'name' => 'فرع النخيل', 'phone' => '0551234567',
            'address' => ['city' => 'الرياض', 'district' => 'النخيل', 'postal_code' => '12345'],
        ])->assertRedirect(route('onboarding', 'branch'));
        $branch->refresh();
        $this->assertTrue($branch->is_active);
        $this->assertEquals(['city' => 'الرياض', 'district' => 'النخيل', 'postal_code' => '12345'], array_filter($branch->address));
        $steps = Onboarding::for($this->est->refresh())->steps();
        $this->assertTrue($steps['branch']['done']);
        $this->get(route('onboarding'))->assertRedirect(route('onboarding', 'products'));
    }

    public function test_quick_products_add_up_to_ten_rows_and_ignore_empty_ones(): void
    {
        $this->actingAs($this->owner);
        $cat = Category::where('establishment_id', $this->est->id)->firstOrFail();

        $this->post(route('onboarding.products'), ['items' => [['name' => '', 'price' => '']]])->assertSessionHasErrors('items');
        $this->post(route('onboarding.products'), ['items' => [['name' => 'حليب', 'price' => '']]])->assertSessionHasErrors('items.0.price');
        $other = app(StoreProvisioner::class)->create(['store_name' => 'أخرى', 'owner_name' => 'م', 'email' => 'o@x.test', 'password' => 'Secret123'], Plan::firstOrFail());
        $foreign = Category::where('establishment_id', $other->establishment_id)->firstOrFail();
        $this->post(route('onboarding.products'), ['items' => [['name' => 'حليب', 'price' => 5, 'category_id' => $foreign->id]]])->assertSessionHasErrors('items.0.category_id');
        $this->post(route('onboarding.products'), ['items' => array_fill(0, 11, ['name' => 'س', 'price' => 1])])->assertSessionHasErrors('items');
        $this->assertSame(0, Product::where('establishment_id', $this->est->id)->count());

        $this->post(route('onboarding.products'), ['items' => [
            ['name' => 'حليب طازج', 'price' => '6.50', 'category_id' => $cat->id],
            ['name' => '', 'price' => ''],
            ['name' => 'خبز', 'price' => '2'],
        ]])->assertRedirect(route('onboarding', 'products'))->assertSessionHas('status', 'أُضيف صنفان.');

        $products = Product::where('establishment_id', $this->est->id)->orderBy('id')->get();
        $this->assertSame(['حليب طازج', 'خبز'], $products->pluck('name')->all());
        $this->assertSame(['P00001', 'P00002'], $products->pluck('sku')->all());
        $this->assertSame($cat->id, $products[0]->category_id);
        $this->assertEquals(6.5, (float) $products[0]->price);
        $this->assertTrue($products[1]->is_sellable && $products[1]->is_active);
        $this->assertTrue(Onboarding::for($this->est)->steps()['products']['done']);
        $this->get(route('onboarding', 'products'))->assertOk()->assertSee('عندك صنفان')->assertSee('حليب طازج');
    }

    public function test_skipping_moves_on_and_keeps_the_step_open_in_the_list(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('onboarding.skip', 'payments'))->assertRedirect(route('onboarding', 'sale'));
        $this->post(route('onboarding.skip', 'nothing'))->assertNotFound();

        $steps = Onboarding::for($this->est->refresh())->steps();
        $this->assertTrue($steps['payments']['skipped']);
        $this->assertFalse($steps['payments']['done']);
        $this->assertSame(1, Onboarding::for($this->est)->progress()['done']);
        $this->get(route('dashboard'))->assertSee('تخطيتها');
        $this->get(route('onboarding', 'payments'))->assertOk()->assertSee('تخطيتها')->assertSee(route('accounts'), false);

        // الخطوة الأخيرة بعد التخطي: إلى لوحة التحكم
        $this->post(route('onboarding.skip', 'sale'))->assertRedirect(route('dashboard'));
    }

    public function test_hiding_the_list_keeps_the_wizard_reachable_from_settings(): void
    {
        $this->actingAs($this->owner);
        $this->from(route('dashboard'))->post(route('onboarding.hide'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-getting-started', false);
        $this->get(route('settings.home'))->assertOk()->assertSee(route('onboarding'), false);

        $this->post(route('onboarding.hide'), ['show' => 1])->assertRedirect(route('onboarding'));
        $this->get(route('dashboard'))->assertSee('data-getting-started', false);
    }

    public function test_only_the_owner_sees_and_uses_the_wizard(): void
    {
        $cashier = User::create(['establishment_id' => $this->est->id, 'name' => 'كاشير', 'email' => 'c@grocery.test', 'password' => 'Secret123', 'role' => 'cashier']);
        $this->actingAs($cashier);
        $this->get(route('onboarding', 'identity'))->assertForbidden();
        $this->post(route('onboarding.products'), ['items' => [['name' => 'حليب', 'price' => 5]]])->assertForbidden();
        $this->post(route('onboarding.skip', 'payments'))->assertForbidden();
        $this->assertSame(0, Product::where('establishment_id', $this->est->id)->count());
    }

    public function test_restaurant_channel_step_offers_the_menu_and_completes_with_a_saved_menu_design(): void
    {
        $owner = app(StoreProvisioner::class)->create(['store_name' => 'مطعم', 'owner_name' => 'م', 'email' => 'r@x.test', 'password' => 'Secret123', 'business_mode' => 'restaurant'], Plan::firstOrFail());
        $this->actingAs($owner)->get(route('onboarding', 'channel'))->assertOk()->assertSee('تصميم المنيو');
        $this->get(route('onboarding', 'activity'))->assertOk()->assertSee('الطاولات وشاشة المطبخ جاهزة');
        $est = $owner->establishment;
        $this->assertFalse(Onboarding::for($est)->steps()['channel']['done']);
        $est->forceFill(['settings' => ['menu_design' => ['theme' => 'light']] + (array) $est->settings])->save();
        $this->assertTrue(Onboarding::for($est)->steps()['channel']['done']);
    }

    public function test_wizard_renders_in_english(): void
    {
        $this->actingAs($this->owner)->withSession(['locale' => 'en'])->get(route('onboarding', 'products'))->assertOk()
            ->assertSee('Getting started')->assertSee('First products')->assertSee('Skip for now')->assertSee('Import from a file');
    }

    /** المتجر السحابي (طلب حسن #24): بلا خطوة الفرع والصندوق، والدفع إلكتروني، وأول بيع طلب من المتجر */
    public function test_cloud_store_steps_skip_branch_and_register_and_count_the_first_online_order(): void
    {
        Branch::where('establishment_id', $this->est->id)->update(['site_type' => 'cloud', 'channels' => json_encode(['store'])]);
        $flow = Onboarding::for($this->est->fresh());
        $steps = $flow->steps();
        $this->assertArrayNotHasKey('branch', $steps);
        $this->assertSame(['الدفع الإلكتروني', 'متجرك الإلكتروني', 'أول طلب'], [$steps['payments']['title'], $steps['channel']['title'], $steps['sale']['title']]);
        $this->assertSame(6, $flow->progress()['total']);

        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('الفرع والصندوق')->assertSee('أول طلب')->assertSee('1 من 6 خطوات مكتملة');
        $this->get(route('onboarding', 'branch'))->assertNotFound();
        $this->get(route('onboarding', 'payments'))->assertOk()->assertSee('البطاقات وآبل باي')->assertDontSee('جاهز في صندوقك من أول يوم.');
        $this->get(route('onboarding', 'sale'))->assertOk()->assertSee('شارك رابط متجرك')->assertDontSee('افتح نقطة البيع');

        // فرع بمحل يعيد الخطوات المعتادة
        Branch::where('establishment_id', $this->est->id)->update(['site_type' => 'store']);
        $this->assertArrayHasKey('branch', Onboarding::for($this->est->fresh())->steps());
    }

    /** متجر إلكتروني فقط بعمل حر (TAS-3558): إعداد منيو محفوظ لا يُكمل خطوة المتجر، ونص الهوية بلا رقم ضريبي ولا منيو */
    public function test_store_only_channel_step_needs_a_real_store_and_identity_text_follows_the_business(): void
    {
        Branch::where('establishment_id', $this->est->id)->update(['site_type' => 'cloud', 'channels' => json_encode(['store'])]);
        $this->est->forceFill(['legal_type' => 'freelance', 'settings' => ['menu_design' => ['theme' => 'light']] + (array) $this->est->settings])->save();
        $this->assertFalse(Onboarding::for($this->est->fresh())->steps()['channel']['done']);

        $this->actingAs($this->owner)->get(route('onboarding', 'identity'))->assertOk()
            ->assertSee('شعارك واسمك التجاري يظهران في فواتيرك ومتجرك.')->assertSee('يظهر في فواتيرك ومتجرك وبطاقة المحفظة.')
            ->assertDontSee('ورقمك الضريبي')->assertDontSee('المنيو');
        $this->get(route('structure'))->assertOk()->assertSee('شارات التوثيق في تذييل متجرك الإلكتروني');

        // متجر روابط الدفع الداخلي (payment_only) لا يظهر في صفحة المتاجر، فلا يُكمل الخطوة
        \App\Models\OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $this->est->branches()->value('id'), 'location_id' => $this->est->locations()->value('locations.id'), 'name' => 'روابط الدفع', 'slug' => 'pay-'.$this->est->id, 'is_active' => false, 'payment_only' => true]);
        $this->assertFalse(Onboarding::for($this->est->fresh())->steps()['channel']['done']);
        $this->get(route('onboarding', 'channel'))->assertOk()->assertDontSee('فتح المتجر');

        \App\Models\OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $this->est->branches()->value('id'), 'location_id' => $this->est->locations()->value('locations.id'), 'name' => 'المتجر', 'slug' => 'shop-'.$this->est->id, 'is_active' => true]);
        $this->assertTrue(Onboarding::for($this->est->fresh())->steps()['channel']['done']);
    }

    public function test_shop_only_identity_text_names_the_invoices_and_the_vat_number_only(): void
    {
        $this->actingAs($this->owner)->get(route('onboarding', 'identity'))->assertOk()
            ->assertSee('شعارك واسمك التجاري ورقمك الضريبي تظهر في فواتيرك.')->assertDontSee('والمتجر والمنيو');
        $this->get(route('structure'))->assertOk()->assertSee('وتراجعها المنصة وتعتمدها.')->assertDontSee('تذييل متجرك الإلكتروني');
        $this->withSession(['locale' => 'en'])->get(route('onboarding', 'identity'))->assertOk()->assertSee('Your logo, brand name and VAT number appear on your invoices.');
    }
}
