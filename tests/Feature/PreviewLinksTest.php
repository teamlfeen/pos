<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\PreviewLink;
use App\Models\Product;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Platform\PreviewLinks;
use App\Services\BranchMenu;
use App\Services\MenuOrdering;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3176: روابط المعاينة من لوحة المنصة — حساب جاهز لنشاط مختار بمرفقاته، ودخول متكرر حتى انتهاء المدة أو الإيقاف */
class PreviewLinksTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->admin = PlatformAdmin::query()->firstOrFail();
    }

    private function make(string $kind, array $attachments, string $duration = 'week', array $extra = []): PreviewLink
    {
        $before = PreviewLink::max('id') ?? 0;
        $this->actingAs($this->admin, 'platform')->post(route('admin.preview-links.store'), ['kind' => $kind, 'attachments' => $attachments, 'duration' => $duration] + $extra)
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        return PreviewLink::where('id', '>', $before)->sole();
    }

    public function test_a_store_preview_is_a_ready_account_with_nothing_unreal(): void
    {
        $link = $this->make('mobiles', ['store'], 'week', ['note' => 'عميل جدة']);

        $this->assertSame(['store'], $link->attachments);
        $this->assertSame('mobiles', $link->profile);
        $this->assertSame($this->admin->id, $link->created_by);
        $this->assertTrue($link->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $est = $link->establishment;
        $this->assertSame('mobiles', $est->business_kind);
        $this->assertNull($est->vat_number);
        $this->assertNull($est->cr_number);
        $this->assertGreaterThan(5, Product::where('establishment_id', $est->id)->count());
        $this->assertGreaterThan(0, Invoice::where('establishment_id', $est->id)->count());
        $this->assertSame([DemoAccounts::NO_PHONE], Party::where('establishment_id', $est->id)->pluck('phone')->unique()->values()->all());
        $this->assertSame(DemoAccounts::NO_PHONE, $link->user->phone);
        $store = OnlineStore::where('establishment_id', $est->id)->sole();
        $this->assertSame(DemoAccounts::NO_PHONE, $store->phone);
        $this->assertStringEndsWith('@'.DemoAccounts::DOMAIN, $link->user->email);
        $this->assertArrayHasKey('store', PreviewLinks::links($link));
        $this->assertArrayNotHasKey('menu', PreviewLinks::links($link));

        // رابط ثانٍ للنشاط نفسه حساب مستقل
        $other = $this->make('mobiles', ['store']);
        $this->assertNotSame($link->establishment_id, $other->establishment_id);
    }

    public function test_a_menu_only_preview_has_no_store_and_a_view_only_menu(): void
    {
        $link = $this->make('supermarket', ['menu'], 'day');

        $est = $link->establishment;
        $this->assertFalse(OnlineStore::where('establishment_id', $est->id)->exists());
        $this->assertNotContains('online_store', $est->addons);
        $branch = Branch::where('establishment_id', $est->id)->orderBy('id')->first();
        $this->assertTrue(BranchMenu::enabled($branch));
        $this->assertSame([], MenuOrdering::enabled($branch));
        $this->get(PreviewLinks::links($link)['menu'])->assertOk();
    }

    public function test_an_ordering_menu_for_retail_brings_the_store_and_for_restaurants_takes_dine_in(): void
    {
        $retail = $this->make('supermarket', ['menu_order']);
        $this->assertSame(['store', 'menu_order'], $retail->attachments);
        $branch = Branch::where('establishment_id', $retail->establishment_id)->orderBy('id')->first();
        $this->assertSame(['pickup'], MenuOrdering::enabled($branch));

        $food = $this->make('restaurant', ['menu', 'menu_order']);
        $this->assertSame(['menu', 'menu_order'], $food->attachments);
        $branch = Branch::where('establishment_id', $food->establishment_id)->orderBy('id')->first();
        $this->assertEqualsCanonicalizing(['dine_in', 'pickup'], MenuOrdering::enabled($branch));
    }

    public function test_an_activity_without_its_own_items_borrows_its_sector_template_but_never_the_showroom(): void
    {
        $profiles = PreviewLinks::profiles();
        $this->assertSame('cars', $profiles['car_dealer']);
        $this->assertArrayNotHasKey('auto_parts', $profiles); // قطاع السيارات ليس فيه إلا المعرض
        $this->assertSame('supermarket', $profiles['grocery']);

        $link = $this->make('grocery', ['store']);
        $this->assertSame('grocery', $link->establishment->business_kind);
        $this->assertSame('supermarket', $link->profile);
    }

    public function test_the_link_enters_again_and_again_and_counts_visits(): void
    {
        $link = $this->make('cafe', ['menu']);
        auth('platform')->logout();

        $this->get($link->url())->assertRedirect();
        $this->assertAuthenticatedAs($link->user, 'web');
        $this->get(route('dashboard'))->assertOk();
        auth('web')->logout();
        $this->get($link->url())->assertRedirect();
        $this->assertAuthenticatedAs($link->user, 'web');

        $link->refresh();
        $this->assertSame(2, $link->visits);
        $this->assertNotNull($link->last_visit_at);
    }

    public function test_an_expired_or_stopped_link_is_refused_and_ends_the_open_session(): void
    {
        $link = $this->make('flowers', ['store'], 'day');
        auth('platform')->logout();
        $this->get($link->url());
        $this->assertAuthenticatedAs($link->user, 'web');

        // الإيقاف يُخرج الجلسة المفتوحة ويرفض الرابط
        $this->actingAs($this->admin, 'platform')->put(route('admin.preview-links.update', $link), ['active' => 0])->assertSessionHas('status');
        $this->assertSame('disabled', $link->refresh()->state());
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get($link->url())->assertRedirect(route('login'))->assertSessionHas('error');
        auth('platform')->logout();
        $this->get(route('login'))->assertSee('data-login-error', false)->assertSee(__('انتهت مدة رابط المعاينة أو أُوقف. اطلب رابطًا جديدًا.'));
        $this->assertGuest('web');

        // التشغيل يعيده
        $this->actingAs($this->admin, 'platform')->put(route('admin.preview-links.update', $link), ['active' => 1]);
        auth('web')->logout();
        $this->get($link->url());
        $this->assertAuthenticatedAs($link->user, 'web');

        // الانتهاء
        $this->travel(2)->days();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get($link->url())->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertSame('expired', $link->refresh()->state());

        // تمديد المنتهي يبدأ من الآن، وتاريخ محدد ينتهي بنهاية يومه
        $this->actingAs($this->admin, 'platform')->put(route('admin.preview-links.update', $link), ['duration' => 'week'])->assertSessionHas('status');
        $this->assertTrue($link->refresh()->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $until = now(config('app.display_timezone'))->addDays(20)->toDateString();
        $this->actingAs($this->admin, 'platform')->put(route('admin.preview-links.update', $link), ['duration' => 'date', 'until' => $until]);
        $this->assertSame($until.' 23:59', $link->refresh()->expires_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'));
        auth('web')->logout();
        $this->get($link->url());
        $this->assertAuthenticatedAs($link->user, 'web');
    }

    public function test_extending_a_live_link_adds_to_its_end(): void
    {
        $link = $this->make('pets', ['store'], 'week');
        $end = $link->expires_at;
        $this->actingAs($this->admin, 'platform')->put(route('admin.preview-links.update', $link), ['duration' => 'month']);
        $this->assertEquals($end->copy()->addDays(30)->timestamp, $link->refresh()->expires_at->timestamp);
    }

    public function test_a_bad_signature_or_a_real_account_is_never_opened(): void
    {
        $link = $this->make('stationery', ['store']);
        auth('platform')->logout();

        $this->get(route('preview.enter', ['link' => $link->id, 'sig' => str_repeat('a', 40)]))->assertNotFound();
        $this->get(route('preview.enter', ['link' => $link->id + 99, 'sig' => $link->signature()]))->assertNotFound();
        $this->assertGuest('web');

        // رابط يشير إلى حساب حقيقي (تلاعب بالبيانات) لا يفتحه
        $real = User::where('role', 'owner')->where('email', 'not like', '%@'.DemoAccounts::DOMAIN)->firstOrFail();
        $forged = PreviewLink::create(['kind' => 'stationery', 'profile' => 'stationery', 'attachments' => ['store'], 'secret' => 'x', 'user_id' => $real->id,
            'establishment_id' => $real->establishment_id, 'expires_at' => now()->addDay()]);
        $this->get($forged->url())->assertNotFound();
        $this->assertGuest('web');
        // ولا رابط بحساب معاينة من منشأة أخرى
        $forged->update(['user_id' => $link->user_id]);
        $this->get($forged->refresh()->url())->assertNotFound();
        $this->assertGuest('web');
    }

    public function test_the_admin_page_lists_links_and_validates_the_form(): void
    {
        $link = $this->make('perfumes', ['store', 'menu'], 'date', ['until' => now()->addDays(3)->toDateString()]);
        $link->update(['visits' => 4, 'last_visit_at' => now()]);

        $this->actingAs($this->admin, 'platform')->get(route('admin.preview-links.index'))->assertOk()
            ->assertSee('data-preview-link="'.$link->id.'"', false)->assertSee($link->url(), false)->assertSee(\App\Support\ActivityCatalog::kinds()['perfumes'], false)->assertSee('>4<', false);
        $this->post(route('admin.preview-links.store'), ['kind' => 'auto_parts', 'attachments' => ['store'], 'duration' => 'week'])->assertSessionHasErrors('kind');
        $this->post(route('admin.preview-links.store'), ['kind' => 'cafe', 'attachments' => ['bogus'], 'duration' => 'week'])->assertSessionHasErrors('attachments.0');
        $this->post(route('admin.preview-links.store'), ['kind' => 'cafe', 'attachments' => ['menu'], 'duration' => 'date', 'until' => now()->subDay()->toDateString()])->assertSessionHasErrors('until');
        $this->assertSame(1, PreviewLink::count());

        auth('platform')->logout();
        $this->get(route('admin.preview-links.index'))->assertRedirect();
        $this->post(route('admin.preview-links.store'), ['kind' => 'cafe', 'attachments' => ['menu'], 'duration' => 'week'])->assertRedirect();
        $this->assertSame(1, PreviewLink::count());
    }

    public function test_each_activity_gets_its_proper_experience_whatever_is_ticked(): void
    {
        // TAS-3803: المطعم والمقهى بالمنيو والطلب منه والطاولات والمطبخ، لا بمتجر بسلة ولو طُلب
        foreach (['restaurant', 'cafe'] as $kind) {
            $food = $this->make($kind, ['store']);
            $this->assertSame(['menu_order'], $food->attachments, $kind);
            $this->assertFalse(OnlineStore::where('establishment_id', $food->establishment_id)->exists(), $kind);
            $this->assertSame(['menu'], array_keys(PreviewLinks::links($food)), $kind);
            $branch = Branch::where('establishment_id', $food->establishment_id)->orderBy('id')->first();
            $this->assertEqualsCanonicalizing(['dine_in', 'pickup'], MenuOrdering::enabled($branch), $kind);
            $this->assertTrue(\App\Models\DiningTable::whereIn('branch_id', Branch::where('establishment_id', $food->establishment_id)->select('id'))->exists(), $kind);
            $est = $food->establishment;
            $this->assertTrue(\App\Support\Addons::on($est, 'restaurant'), $kind);
            $this->assertFalse(\App\Support\Addons::on($est, 'online_store') && $est->addons !== null && in_array('online_store', $est->addons, true), $kind);
        }

        // التجزئة بالمتجر افتراضيًا، والنادي ببوابته المستقلة بلا متجر ولا منيو
        $shop = $this->make('supermarket', []);
        $this->assertSame(['store'], $shop->attachments);
        $this->assertSame(['store'], array_keys(PreviewLinks::links($shop)));
        $gym = $this->make('gym', ['store', 'menu']);
        $this->assertSame([], $gym->attachments);
        $this->assertFalse(OnlineStore::where('establishment_id', $gym->establishment_id)->shops()->exists());
        $this->assertSame(['portal'], array_keys(PreviewLinks::links($gym)));
        $this->assertSame([[], ['menu', 'menu_order'], ['store', 'menu', 'menu_order']], [PreviewLinks::allowed('gym'), PreviewLinks::allowed('cafe'), PreviewLinks::allowed('pharmacy')]);

        // النموذج يحمل ما يصلح لكل نشاط
        $this->get(route('admin.preview-links.index'))->assertOk()->assertSee('value="cafe" data-allowed="menu,menu_order" data-defaults="menu_order"', false)
            ->assertSee('value="gym" data-allowed="" data-defaults=""', false);
    }
}

