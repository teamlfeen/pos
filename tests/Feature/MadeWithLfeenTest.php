<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\Product;
use App\Models\User;
use App\Platform\MadeWithLfeen;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3191: شارة «صُنع بحب في لفين» أسفل كل متجر، وصفحتها للاشتراك، ونسب المشترك إلى المتجر الذي جاء منه */
class MadeWithLfeenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Cache::flush();
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
    }

    public function test_the_store_footer_shows_the_badge_linking_to_the_page_with_the_store(): void
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $this->est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'love-shop', 'name' => 'متجر الحب', 'is_active' => true, 'pickup' => true]);

        $this->get(route('store.show', $store->slug))->assertOk()
            ->assertSee('data-made-with-lfeen', false)
            ->assertSee('صُنع بحب عبر')
            ->assertSee('ابدأ مع لفين')->assertDontSee('أنشئ متجرك') // الدعوة «ابدأ مع لفين» في كل الصفحات (TAS-3964)
            ->assertSee(e(MadeWithLfeen::url($this->est)), false);
    }

    public function test_the_public_invoice_link_shows_the_badge_but_the_staff_print_does_not(): void
    {
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $p = Product::first();
        $p->update(['price' => 115]);
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);
        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $res = $this->actingAs($cashier)->postJson(route('pos.store'), ['cash_register_id' => $register->id,
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 115]]])->assertSuccessful();
        $invoice = Invoice::findOrFail($res->json('id'));
        auth()->logout();

        $this->get(route('invoices.public', $invoice->public_token))->assertOk()
            ->assertSee('data-made-with-lfeen', false)
            ->assertSee(e(MadeWithLfeen::url($this->est)), false);
        $this->actingAs($this->owner)->get(route('invoices.print', [$invoice, 'format' => 'a4']))->assertOk()
            ->assertDontSee('data-made-with-lfeen', false);
    }

    public function test_a_demo_store_badge_carries_no_store(): void
    {
        $this->est->forceFill(['is_demo' => true])->save();
        $this->assertStringNotContainsString('from=', MadeWithLfeen::url($this->est->fresh()));
        $this->assertStringContainsString('type=restaurant', MadeWithLfeen::url($this->est->fresh(), 'restaurant'));
    }

    public function test_the_page_hides_the_store_name_counts_one_click_per_visitor_and_links_to_signup(): void
    {
        $this->get(route('made', ['from' => $this->est->id, 'type' => 'restaurant']))->assertOk()
            ->assertDontSee('data-made-from', false)
            ->assertDontSee($this->est->name)
            ->assertSee('ابدأ مطعمك مجانًا')
            ->assertSee(e(route('signup', ['type' => 'restaurant'])), false)
            ->assertCookie(MadeWithLfeen::COOKIE, (string) $this->est->id);
        $this->assertSame(1, $this->est->fresh()->badge_clicks);

        // الزائر نفسه مرة أخرى لا يُحسب
        $this->withCookie(MadeWithLfeen::COOKIE, (string) $this->est->id)->get(route('made', ['from' => $this->est->id]))->assertOk();
        $this->assertSame(1, $this->est->fresh()->badge_clicks);

        // زائر جديد بلا متجر، وبالإنجليزية
        $this->defaultCookies = [];
        $this->get(route('made.en'))->assertOk()->assertSee('Start your store free')->assertDontSee('data-made-from', false);
        $this->get(route('made', ['from' => 999999]))->assertOk()->assertDontSee('data-made-from', false);
    }

    public function test_the_page_shows_only_the_brand_never_the_legal_name(): void
    {
        $this->est->forceFill(['name' => 'مؤسسة الاسم القانوني', 'name_en' => 'Legal Name Est', 'brand_name' => 'قهوة الحي', 'brand_name_en' => null])->save();
        $this->get(route('made', ['from' => $this->est->id]))->assertOk()
            ->assertSee('data-made-from', false)->assertSee('قهوة الحي')
            ->assertDontSee('مؤسسة الاسم القانوني')->assertDontSee('Legal Name Est');

        // الإنجليزية: العلامة الإنجليزية إن وُجدت
        $this->est->forceFill(['brand_name_en' => 'Hay Coffee'])->save();
        $this->get(route('made.en', ['from' => $this->est->id]))->assertOk()
            ->assertSee('Hay Coffee')->assertSee('runs on LFEEN System')->assertDontSee('Legal Name Est');
    }

    public function test_signup_after_the_badge_is_attributed_to_the_store_and_shown_to_the_admin(): void
    {
        $this->withCredentials()->withCookie(MadeWithLfeen::COOKIE, (string) $this->est->id)->signupStore([
            'store_name' => 'متجر من الشارة', 'owner_name' => 'سارة', 'email' => 'badge@store.test', 'phone' => '0501112388',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'yearly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertSessionHasNoErrors();
        $new = User::where('email', 'badge@store.test')->firstOrFail()->establishment;
        $this->assertSame($this->est->id, $new->referred_by_establishment_id);

        $this->est->forceFill(['badge_clicks' => 7])->save();
        $admin = PlatformAdmin::query()->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertSee('data-made-stats', false)->assertSee(__('النقرات :c · المشتركون منها :s', ['c' => 7, 's' => 1]));
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $new))->assertOk()
            ->assertSee('data-made-from', false)->assertSee($this->est->name);
    }

    /** BUG-4268: رأس الصفحتين العامتين يتسع في جوال 320px: شعار أصغر، وزر الوضع مخفي، وزر التجربة في رأس الرئيسية يكفي عنه زر أول الصفحة */
    public function test_public_headers_fit_narrow_phones(): void
    {
        $made = $this->get('/made-with-lfeen')->assertOk()->getContent();
        $this->assertStringContainsString('h-6 w-auto text-slate-950 sm:h-7', $made);
        $this->assertStringContainsString('size-9 max-sm:hidden', $made);

        $this->get('/welcome')->assertOk()->assertSee('btn btn-primary whitespace-nowrap max-[399px]:hidden', false);
    }
}
