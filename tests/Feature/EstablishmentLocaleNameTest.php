<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Platform\StoreProvisioner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** اسم المنشأة والعلامة حسب لغة الواجهة، وكشف لغة الاسم عند التسجيل (TAS-2748) */
class EstablishmentLocaleNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_display_name_and_brand_follow_the_locale(): void
    {
        $est = new Establishment(['name' => 'مؤسسة الشخص المهم', 'name_en' => 'Important Person Trading Establishment', 'brand_name' => 'في اي بي | VIP']);
        $this->assertSame('مؤسسة الشخص المهم', $est->displayName('ar'));
        $this->assertSame('Important Person Trading Establishment', $est->displayName('en'));
        // العلامة تُعرض بقيمة حقلها كاملة، وفي الإنجليزية كذلك ما دام فيها حروف لاتينية
        $this->assertSame('في اي بي | VIP', $est->displayBrand('ar'));
        $this->assertSame('في اي بي | VIP', $est->displayBrand('en'));
        $this->assertSame('Important Person Trading Establishment', $est->displaySubtitle('en'));

        // المقابل المحفوظ يتقدّم
        $est->brand_name_en = 'V.I.P Store';
        $this->assertSame('V.I.P Store', $est->displayBrand('en'));

        // علامة عربية بلا مقابل: الاسم الإنجليزي للمنشأة في الواجهة الإنجليزية، فلا عنوان فرعي مكرر
        $est->forceFill(['brand_name' => 'النخبة', 'brand_name_en' => null]);
        $this->assertSame('Important Person Trading Establishment', $est->displayBrand('en'));
        $this->assertNull($est->displaySubtitle('en'));
        $this->assertSame('النخبة', $est->displayBrand('ar'));

        // بلا اسم إنجليزي ولا علامة: العربي في كل لغة
        $plain = new Establishment(['name' => 'متجر الأمل']);
        $this->assertSame('متجر الأمل', $plain->displayName('en'));
        $this->assertSame('متجر الأمل', $plain->displayBrand('en'));
        $this->assertNull($plain->displaySubtitle('en'));
    }

    public function test_dashboard_header_and_title_show_the_english_name_in_english(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $owner->establishment->forceFill(['name' => 'مؤسسة الشخص المهم', 'name_en' => 'Important Person Trading Establishment', 'brand_name' => 'في اي بي | VIP'])->save();

        $this->actingAs($owner)->get(route('dashboard'))->assertOk()
            ->assertSee('<title>في اي بي | VIP</title>', false)->assertSee('مؤسسة الشخص المهم');

        $owner->forceFill(['ui_prefs' => ['locale' => 'en'] + ($owner->ui_prefs ?? [])])->save();
        $this->actingAs($owner->fresh())->withSession(['locale' => 'en'])->get(route('dashboard'))->assertOk()
            ->assertSee('<title>في اي بي | VIP</title>', false)->assertSee('Important Person Trading Establishment')
            ->assertDontSee('مؤسسة الشخص المهم');
    }

    public function test_establishment_dialog_saves_the_english_brand(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($owner)->put(route('manage.establishment'), ['name' => 'متجر النخبة', 'name_en' => 'Elite Store', 'brand_name' => 'النخبة', 'brand_name_en' => 'Elite'])
            ->assertSessionHasNoErrors();
        $est = $owner->establishment->fresh();
        $this->assertSame('Elite', $est->brand_name_en);
        $this->assertSame('Elite', $est->displayBrand('en'));
        $this->assertSame('Elite', $est->formValues()['brand_name_en']);
    }

    public function test_menu_uses_the_brand_of_the_menu_language(): void
    {
        $food = User::where('email', 'restaurant@sabeel.test')->firstOrFail();
        $food->establishment->forceFill(['brand_name' => 'برجر البيت', 'brand_name_en' => 'Burger House'])->save();
        $branch = Branch::where('establishment_id', $food->establishment_id)->orderBy('id')->first();
        $token = $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token;

        $this->get('/m/'.$token.'?lang=ar');
        $this->get('/m/'.$token)->assertOk()->assertSee('<title>برجر البيت', false);
        $this->get('/m/'.$token.'?lang=en');
        $this->get('/m/'.$token)->assertOk()->assertSee('<title>Burger House', false)->assertDontSee('برجر البيت');
    }

    public function test_online_store_shows_its_english_name_in_the_english_interface(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $est = $owner->establishment;
        $est->forceFill(['name' => 'أسواق الوفرة', 'name_en' => 'Al Wafra Market', 'brand_name' => null, 'brand_name_en' => null])->save();
        $register = \App\Models\CashRegister::whereIn('branch_id', $est->branches()->pluck('id'))->firstOrFail();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'wafra-shop', 'name' => 'أسواق الوفرة', 'is_active' => true, 'pickup' => true]);

        // اسم المتجر هو اسم المنشأة بلا مقابل خاص: الاسم الإنجليزي للمنشأة في الرأس والعنوان
        $this->get('/s/'.$store->slug.'?lang=en');
        $this->get('/s/'.$store->slug)->assertOk()->assertSee('<title>Al Wafra Market', false)->assertSee('data-store-title>Al Wafra Market', false);
        $this->get('/s/'.$store->slug.'?lang=ar');
        $this->get('/s/'.$store->slug)->assertOk()->assertSee('<title>أسواق الوفرة', false);

        // اسم إنجليزي خاص بالمتجر من نافذته
        $this->actingAs($owner)->put(route('online-stores.update', $store), $store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['name_en' => 'Wafra Online', 'pickup' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Wafra Online', $store->fresh()->name_en);
        $this->assertSame('Wafra Online', $store->fresh()->title('en'));
        $this->assertSame('أسواق الوفرة', $store->fresh()->title('ar'));
        $this->actingAs($owner)->get(route('online-stores.index'))->assertOk()->assertSee('name="name_en"', false);

        // متجر باسم خاص عربي بلا مقابل: لا يُستبدل بالاسم القانوني للمنشأة
        $store->forceFill(['name' => 'ركن العروض', 'name_en' => null])->save();
        $this->assertSame('ركن العروض', $store->fresh()->title('en'));
    }

    public function test_store_name_language_is_detected_on_signup_and_admin_creation(): void
    {
        $this->assertSame(['متجر الأمل', null], StoreProvisioner::names('متجر الأمل'));
        $this->assertSame(['Hope Store', 'Hope Store'], StoreProvisioner::names('Hope Store'));
        $this->assertSame(['متجر الأمل', 'Hope Store'], StoreProvisioner::names('Hope Store', 'متجر الأمل'));
        $this->assertSame(['متجر الأمل', 'Hope Store'], StoreProvisioner::names('متجر الأمل', 'Hope Store'));

        config(['platform.signup_enabled' => true]);
        $this->get('/signup')->assertOk()->assertSee('name="store_name_other"', false)->assertSee('data-other-name', false);
        $this->signupStore([
            'store_name' => 'Sunrise Coffee', 'store_name_other' => 'قهوة الشروق', 'owner_name' => 'Sara', 'email' => 'sun@store.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertRedirect(route('onboarding', 'identity'));
        $est = User::where('email', 'sun@store.test')->firstOrFail()->establishment;
        $this->assertSame('قهوة الشروق', $est->name);
        $this->assertSame('Sunrise Coffee', $est->name_en);

        auth()->logout();
        $this->actingAs(PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail(), 'platform');
        $this->post('/admin/stores', ['store_name' => 'Blue Shop', 'owner_name' => 'Huda', 'email' => 'blue@store.test',
            'plan_id' => Plan::current()->id, 'cycle' => 'monthly', 'trial_days' => 0])->assertSessionHasNoErrors();
        $blue = User::where('email', 'blue@store.test')->firstOrFail()->establishment;
        $this->assertSame('Blue Shop', $blue->name);
        $this->assertSame('Blue Shop', $blue->name_en);
    }
}
