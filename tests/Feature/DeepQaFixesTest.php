<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** إصلاحات الاختبار العميق الشامل (TAS-3072): لغة API ورسائله، وصفحة الخطأ، ونوافذ المنصة، وكمية طلب المتجر */
class DeepQaFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function apiLogin(string $lang = 'ar'): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'Employee@123', 'device_name' => 'qa'], ['Accept-Language' => $lang])
            ->assertOk()->json('access_token');
    }

    public function test_api_messages_follow_x_locale_and_default_to_arabic_even_with_a_browser_accept_language(): void
    {
        $en = $this->postJson('/api/v1/auth/login', [], ['X-Locale' => 'en'])->assertUnprocessable();
        $this->assertSame('en', $en->headers->get('Content-Language'));
        $this->assertStringNotContainsString('مطلوب', $en->json('errors.email.0'));

        $ar = $this->postJson('/api/v1/auth/login', [], ['Accept-Language' => 'en-US,en;q=0.9'])->assertUnprocessable(); // لغة المتصفح لا تقلب رسائل التطبيق
        $this->assertSame('ar', $ar->headers->get('Content-Language'));
        $this->assertStringContainsString('البريد الإلكتروني', $ar->json('errors.email.0')); // اسم الحقل بالعربية لا «email»
        $this->assertStringContainsString('أخرى', $ar->json('message')); // «(و1 أخطاء أخرى)» لا «(and 1 more error)»
    }

    public function test_api_errors_are_translated_and_hide_internal_model_names(): void
    {
        $this->getJson('/api/v1/me', ['X-Locale' => 'ar'])->assertUnauthorized()->assertExactJson(['message' => 'سجّل الدخول للمتابعة.']);
        $this->getJson('/api/v1/me', ['X-Locale' => 'en'])->assertUnauthorized()->assertExactJson(['message' => 'Sign in to continue.']);

        $token = $this->apiLogin();
        $missing = $this->deleteJson('/api/v1/auth/sessions/999999', [], ['Authorization' => 'Bearer '.$token, 'X-Locale' => 'ar'])->assertNotFound();
        $this->assertSame('العنصر غير موجود.', $missing->json('message'));
        $this->assertStringNotContainsString('App\\Models', $missing->getContent());

        $this->app['auth']->forgetGuards();
        $denied = $this->getJson('/api/v1/deliveries', ['Authorization' => 'Bearer '.$token, 'X-Locale' => 'en']);
        if ($denied->status() === 403) { // الموظف بلا صلاحية التوصيل في بيانات التجربة
            $this->assertSame('You do not have permission for this action.', $denied->json('message'));
        }
    }

    public function test_today_relative_date_rules_read_naturally(): void
    {
        $v = Validator::make(['birth_date' => '2999-01-01'], ['birth_date' => 'before_or_equal:today']);
        $this->assertSame('يجب ألا يكون تاريخ الميلاد بعد اليوم.', $v->errors()->first('birth_date'));
        app()->setLocale('en');
        $v = Validator::make(['expires_on' => '2000-01-01'], ['expires_on' => 'after_or_equal:today']);
        $this->assertStringContainsString('must not be before today', $v->errors()->first('expires_on'));
        $v = Validator::make(['a' => '2000-01-01', 'b' => '2001-01-01'], ['a' => 'after:b']);
        $this->assertStringContainsString('after b', $v->errors()->first('a')); // المقارنة بحقل آخر كما هي
    }

    public function test_unknown_page_uses_the_locale_cookie_and_admin_404_links_back_to_the_panel(): void
    {
        $this->get('/no-such-page-qa')->assertNotFound()->assertSee('الصفحة غير موجودة');
        $this->withUnencryptedCookie('locale', 'en')->get('/no-such-page-qa')->assertNotFound()->assertSee('Page not found')->assertDontSee('الصفحة غير موجودة');
        $this->get('/admin/no-such-page-qa')->assertNotFound()->assertSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_setting_the_locale_stores_a_plain_cookie_for_error_pages(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $owner->forceFill(['ui_prefs' => ['locale' => 'en'] + (array) $owner->ui_prefs])->save();
        $this->actingAs($owner)->get(route('dashboard'))->assertCookie('locale', 'en', false);
    }

    public function test_admin_dialog_reopens_with_its_errors_after_a_failed_save(): void
    {
        $admin = \App\Models\PlatformAdmin::firstOrFail();
        $this->actingAs($admin, 'platform')->from(route('admin.stores.index'))
            ->post(route('admin.stores.store'), ['_fd' => 'dlg-store', '_fd_action' => route('admin.stores.store'), 'owner_name' => 'مالك'])
            ->assertRedirect(route('admin.stores.index'));
        $page = $this->get(route('admin.stores.index'))->assertOk()->assertSee('window.FD_ERROR = {"id":"dlg-store"', false);
        $this->assertStringContainsString('اسم المتجر', $page->getContent()); // «حقل اسم المتجر مطلوب» لا «store name»
    }

    public function test_alert_links_are_cached_as_paths_so_each_portal_keeps_its_host(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        Cache::flush();
        foreach (Alerts::for($owner) as $a) {
            $this->assertStringStartsWith('/', $a['url'], $a['key']);
        }
    }

    public function test_store_rejects_a_fraction_of_a_piece_product(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'qa-shop', 'name' => 'متجر الفحص', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $product = Product::where('type', 'stock')->where('is_weighed', false)->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $store->location_id)->pluck('product_id'))->firstOrFail();
        $product->update(['price' => 40, 'order_step' => null, 'order_min' => null, 'order_max' => null]);
        DB::table('stock_levels')->where(['location_id' => $store->location_id, 'product_id' => $product->id])->update(['quantity' => 10]);
        $order = fn (float $qty) => $this->postJson(route('store.order', $store->slug), ['name' => 'سارة', 'phone' => '+966 55 111 2233', 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $product->id, 'quantity' => $qty]]]);

        $order(1.5)->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(0, OnlineOrder::count());
        $order(2)->assertSuccessful();
    }

    public function test_pos_is_not_opened_without_the_sell_permission(): void
    {
        $employee = User::where('email', 'employee@sabeel.test')->firstOrFail();
        $this->assertFalse($employee->can('sell'));
        $this->actingAs($employee)->get(route('pos'))
            ->assertRedirect($employee->can('request-invoice') ? route('invoice-requests.index') : null);
    }

    public function test_pos_products_carry_a_plain_description_and_a_translated_unit(): void
    {
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $product = Product::where('establishment_id', $owner->establishment_id)->where('unit', 'pcs')->where('is_active', true)->whereNull('parent_id')->firstOrFail();
        $product->update(['description' => "**مواصفات** السماعة\n# العنوان\n- بطارية تدوم"]);
        $owner->forceFill(['ui_prefs' => ['locale' => 'en'] + (array) $owner->ui_prefs])->save();

        $html = $this->actingAs($owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();
        $this->assertStringNotContainsString(trim(json_encode('**مواصفات**'), '"'), $html);
        $this->assertStringContainsString(trim(json_encode('مواصفات السماعة'), '"'), $html);
        $this->assertStringContainsString('"unit":"Piece"', $html);
    }

    public function test_floor_employee_cannot_manage_parties_but_can_quick_add_a_customer_without_opening_balance(): void
    {
        $employee = User::where('email', 'employee@sabeel.test')->firstOrFail();
        $this->actingAs($employee)->get(route('suppliers'))->assertForbidden();
        $this->get(route('customers'))->assertForbidden();
        $this->post(route('parties.store'), ['name' => 'مورد من موظف', 'is_supplier' => 1, 'opening_balance' => 1])->assertForbidden();
        $this->assertDatabaseMissing('parties', ['name' => 'مورد من موظف']);

        // إضافة عميل سريعة من نافذة طلب الفاتورة: مسموحة، والرصيد الافتتاحي لا يُقيَّد
        $this->postJson(route('parties.quick'), ['type' => 'customer', 'kind' => 'individual', 'name' => 'عميل سريع', 'phone' => '0551234987', 'opening_balance' => 50])->assertSuccessful();
        $this->assertEquals(0, (float) \App\Models\Party::where('name', 'عميل سريع')->value('balance'));

        $cashier = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($cashier)->get(route('suppliers'))->assertOk();
    }
}
