<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PlatformControlChange;
use App\Models\Product;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Services\Rentals;
use App\Support\SalesPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ضوابط المنصة لنقطة البيع والتأجير (TAS-3020): التثبيت بسبب، والسجل قبل وبعد، والتطبيق في نقطة البيع والخادم، والقفل عند التاجر */
class PosControlsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->first();
    }

    private function est(): Establishment
    {
        return $this->owner->establishment()->first();
    }

    private function control(array $c, ?string $reason = 'قرار الإدارة بعد المراجعة')
    {
        return $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.pos-controls', $this->est()), ['c' => $c, 'reason' => $reason]);
    }

    public function test_platform_locks_settings_with_a_reason_and_logs_before_and_after(): void
    {
        $this->control(['credit' => '0', 'bnpl' => '', 'contract_payment' => 'required', 'pos_mode' => 'touch', 'discount_cap' => '10', 'max_tabs' => '3'])
            ->assertRedirect(route('admin.stores.show', $this->est()).'#pos-controls')->assertSessionHasNoErrors();

        $est = $this->est();
        $this->assertFalse(SalesPolicy::for($est)['pos']['credit']);
        $this->assertTrue(SalesPolicy::for($est, raw: true)['pos']['credit'], 'إعداد التاجر المحفوظ لا يُمس');
        $this->assertTrue(SalesPolicy::for($est)['pos']['bnpl']);
        $this->assertSame(10.0, SalesPolicy::for($est)['discount_cap']);
        $this->assertSame('required', Rentals::settings($est)['contract_payment']);
        $this->assertSame('touch', PosControls::registerMode($this->register->fresh()));
        $this->assertSame(3, PosControls::maxTabs($est));

        $log = PlatformControlChange::where('establishment_id', $est->id)->get()->keyBy('control');
        $this->assertCount(5, $log);
        $this->assertEquals(['locked' => false, 'value' => null], $log['credit']->old_value);
        $this->assertEquals(['locked' => true, 'value' => false], $log['credit']->new_value);
        $this->assertSame($this->admin()->id, $log['credit']->platform_admin_id);
        $this->assertSame('قرار الإدارة بعد المراجعة', $log['credit']->reason);

        // نفس القيم مرة أخرى لا تُسجَّل
        $this->control(['credit' => '0', 'discount_cap' => '10'], 'تأكيد')->assertSessionHasNoErrors();
        $this->assertSame(5, PlatformControlChange::count());

        // الإعادة للتاجر تُسجَّل وتعيد قيمته
        $this->control(['credit' => '', 'discount_cap' => '15'], 'وُثّق السجل التجاري');
        $this->assertTrue(SalesPolicy::for($this->est())['pos']['credit']);
        $this->assertSame(15.0, SalesPolicy::for($this->est())['discount_cap']);
        $back = PlatformControlChange::where('control', 'credit')->latest('id')->first();
        $this->assertEquals(['locked' => false, 'value' => null], $back->new_value);
        $this->assertSame(__('حسب إعداد التاجر'), $back->after());

        $html = $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $this->est()))->assertOk()->getContent();
        $this->assertStringContainsString('id="pos-controls"', $html);
        $this->assertStringContainsString('data-pc="discount_cap" data-pc-state="locked"', $html);
        $this->assertStringContainsString('data-pc="credit" data-pc-state="merchant"', $html);
        $this->assertStringContainsString('وُثّق السجل التجاري', $html);
        $this->assertStringContainsString(e(__('مثبّت: :v', ['v' => '15%'])), $html);
    }

    public function test_reason_is_required_and_values_are_validated(): void
    {
        $this->control(['credit' => '0'], '')->assertSessionHasErrors('reason');
        $this->control(['discount_cap' => '120'])->assertSessionHasErrors('c.discount_cap');
        $this->control(['max_tabs' => '0'])->assertSessionHasErrors('c.max_tabs');
        $this->control(['pos_mode' => 'tablet'])->assertSessionHasErrors('c.pos_mode');
        $this->assertSame(0, PlatformControlChange::count());
        $this->assertSame([], PosControls::locks($this->est()));
    }

    public function test_only_platform_admins_change_controls(): void
    {
        $this->actingAs($this->owner)->put(route('admin.stores.pos-controls', $this->est()), ['c' => ['credit' => '1'], 'reason' => 'محاولة'])
            ->assertRedirect(route('admin.login'));
        $this->assertSame(0, PlatformControlChange::count());
    }

    public function test_merchant_sees_the_lock_and_cannot_change_the_locked_value(): void
    {
        $this->control(['credit' => '0', 'discount_cap' => '5'], 'الآجل موقوف حتى التوثيق');

        $html = $this->actingAs($this->owner->fresh())->get(route('sales-policies.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-platform-lock="credit"', $html);
        $this->assertStringContainsString('data-platform-lock="discount_cap"', $html);
        $this->assertStringContainsString('الآجل موقوف حتى التوثيق', $html);
        $this->assertStringNotContainsString('data-platform-lock="bnpl"', $html);

        // التاجر يحفظ «على الحساب» = لا، والحد 50: المقفل يبقى بقيمة المنصة، والمحفوظ يبقى كما كان
        $this->actingAs($this->owner->fresh())->put(route('sales-policies.update', 'pos'), ['credit' => 0, 'bnpl' => 0, 'customer_prompt' => 'off'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner->fresh())->put(route('sales-policies.update', 'discount'), ['discount_cap' => 50])->assertSessionHasNoErrors();
        $raw = SalesPolicy::for($this->est(), raw: true);
        $this->assertTrue($raw['pos']['credit']);
        $this->assertFalse($raw['pos']['bnpl'], 'غير المقفل يحفظه التاجر');
        $this->assertNull($raw['discount_cap']);
        $this->assertSame(5.0, SalesPolicy::for($this->est())['discount_cap']);
    }

    public function test_locked_credit_is_rejected_by_the_server(): void
    {
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-PC', 'name' => 'عميل آجل', 'is_customer' => true]);
        $this->control(['credit' => '0']);

        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $this->actingAs($this->owner->fresh())->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => (float) $product->price]],
            'payments' => [['method' => 'credit', 'amount' => 1], ['method' => 'cash', 'amount' => 100000]],
        ])->assertStatus(422)->assertJsonValidationErrors('payments.0.method');
    }

    public function test_pos_uses_the_locked_screen_mode_and_open_invoice_limit(): void
    {
        $this->register->update(['pos_mode' => 'keys']);
        $this->control(['pos_mode' => 'touch', 'max_tabs' => '2'], 'صناديق لمس في كل الفروع');

        $html = $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('let TOUCH = true;', $html);
        $this->assertStringContainsString('MAX_TABS = 2;', $html);

        $page = $this->actingAs($this->owner->fresh())->get(route('registers'))->assertOk()->getContent();
        $this->assertStringContainsString('data-platform-lock="pos_mode"', $page);

        // تعديل الصندوق لا يغيّر شاشته المحفوظة ما دامت مثبّتة
        $r = $this->register->fresh();
        $this->actingAs($this->owner->fresh())->put(route('manage.update', ['register', $r->id]), [
            'branch_id' => $r->branch_id, 'location_id' => $r->location_id, 'cash_account_id' => $r->cash_account_id, 'code' => $r->code, 'name' => $r->name,
            'printer_type' => $r->printer_type, 'pos_mode' => 'keys', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('keys', $r->fresh()->pos_mode);
        $this->assertSame('touch', PosControls::registerMode($r->fresh()));
    }

    public function test_locked_contract_payment_is_kept_when_the_merchant_saves_rental_settings(): void
    {
        $this->control(['contract_payment' => 'required'], 'عقود الإيجار بدفع فقط');
        $est = $this->est();
        $this->assertSame('optional', Rentals::settings($est, raw: true)['contract_payment']);
        $this->assertSame('required', Rentals::settings($est)['contract_payment']);
    }

    /** منشأة بلا فواتير (بقالة التجربة) بإضافات محددة */
    /** منشأة التجربة بإضافاتها وقنوات فروعها (TAS-3920: نقطة البيع من قناة «المحل»)، والافتراضي متجر إلكتروني وحده */
    private function storeWith(array $addons, array $channels = ['store']): Establishment
    {
        $est = User::where('email', 'trial@lfeen.test')->first()->establishment()->first();
        $est->forceFill(['addons' => $addons])->save();
        DB::table('branches')->where('establishment_id', $est->id)->update(['channels' => json_encode($channels), 'site_type' => in_array('shop', $channels, true) ? 'store' : 'cloud']);
        BranchChannels::forget();
        $this->assertFalse(DB::table('invoices')->where('establishment_id', $est->id)->exists());

        return $est->refresh();
    }

    private function settingsPage(Establishment $est)
    {
        return $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $est))->assertOk();
    }

    public function test_online_only_store_sees_only_its_own_controls(): void
    {
        // BUG-4209: متجر منتجات رقمية ظهرت له «نقطة البيع والتأجير»
        $est = $this->storeWith(['online_store', 'promotions', 'messages']);
        $this->assertSame(['online'], PosControls::scopes($est));
        // وقنوات الفرع (TAS-3866) ومزوّد الرسائل الخاص (TAS-3868) تخص كل منشأة
        $this->assertSame(['online_reserve', 'branch_channels', 'own_sms'], array_keys(PosControls::applicable($est)));

        $this->settingsPage($est)->assertSee('data-pc-keys="online_reserve,branch_channels,own_sms"', false)->assertSee('ضوابط المتجر الإلكتروني')
            ->assertDontSee('نقطة البيع والتأجير')->assertDontSee('name="c[credit]"', false)->assertDontSee('name="c[contract_payment]"', false);

        // ما لا يخص المنشأة لا يُثبَّت ولو أُرسل
        $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.pos-controls', $est), ['c' => ['credit' => '0', 'online_reserve' => 'accept'], 'reason' => 'قرار الإدارة'])
            ->assertSessionHasNoErrors();
        $this->assertNull(PosControls::lock($est->refresh(), 'credit'));
        $this->assertSame('accept', PosControls::lock($est, 'online_reserve')['value']);
    }

    public function test_controls_follow_the_channels_the_store_sells_on(): void
    {
        $est = $this->storeWith([], ['shop', 'menu']);
        $this->assertSame(['pos'], PosControls::scopes($est));
        $this->settingsPage($est)->assertSee('ضوابط نقطة البيع')->assertDontSee('name="c[contract_payment]"', false)->assertDontSee('name="c[online_reserve]"', false);

        $est = $this->storeWith(['rental', 'online_store']);
        $this->assertSame(['rental', 'online'], PosControls::scopes($est));
        $this->assertSame('ضوابط التأجير والمتجر الإلكتروني', PosControls::title(PosControls::applicable($est)));

        // المنشأة القديمة (الإضافات null، وفروعها محلات) كما كانت، والمطعم بلا محل لا يبيع من الصندوق: المنيو وحده ليس محلًا (TAS-3920)
        $this->assertSame(['pos', 'rental', 'online'], PosControls::scopes($this->est()));
        Activity::query()->where('establishment_id', $est->id)->update(['mode' => 'restaurant']);
        $this->assertSame(['rental', 'online'], PosControls::scopes($est));
    }

    public function test_an_online_store_that_sold_from_the_register_still_follows_its_channels(): void
    {
        $est = $this->storeWith(['online_store']);
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => (float) $product->price]],
            'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();
        // فرع هذه المنشأة محل فتبقى نقطة البيع، أما المتجر الإلكتروني فلا يجعله بيع سابق من الصندوق نقطة بيع (طلب حسن 24/12)
        $this->assertSame(['pos', 'online'], PosControls::scopes($this->est()->forceFill(['addons' => ['online_store']])));
        $this->assertSame(['online'], PosControls::scopes($est));
    }

    public function test_a_lock_outside_the_store_channels_stays_visible_until_it_is_released(): void
    {
        $est = $this->storeWith([], ['shop']);
        $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.pos-controls', $est), ['c' => ['credit' => '0'], 'reason' => 'قرار الإدارة'])->assertSessionHasNoErrors();
        $est = $this->storeWith(['online_store']);

        $this->assertSame(['credit', 'online_reserve', 'branch_channels', 'own_sms'], array_keys(PosControls::applicable($est->refresh())));
        $this->settingsPage($est)->assertSee('name="c[credit]"', false);
        $this->actingAs($this->admin(), 'platform')->put(route('admin.stores.pos-controls', $est), ['c' => ['credit' => ''], 'reason' => 'فتح القفل'])->assertSessionHasNoErrors();
        $this->assertNull(PosControls::lock($est->refresh(), 'credit'));
        $this->assertSame(['online_reserve', 'branch_channels', 'own_sms'], array_keys(PosControls::applicable($est)));
    }

    public function test_channels_tab_shows_only_the_store_channels(): void
    {
        // BUG-4209: لا منيو للفروع في متجر إلكتروني وحده، ولا قسم متجر إلكتروني لمنشأة بلا إضافته
        $this->settingsPage($this->storeWith(['online_store']))->assertSee('id="online-stores"', false)->assertDontSee('id="branch-menus"', false)->assertDontSee('المنيو المفعّل');
        $this->settingsPage($this->storeWith(['restaurant']))->assertSee('id="branch-menus"', false)->assertDontSee('id="online-stores"', false);
        $this->settingsPage($this->est())->assertSee('id="branch-menus"', false)->assertSee('id="online-stores"', false);
    }
}
