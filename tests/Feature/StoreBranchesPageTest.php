<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/** TAS-2917: صفحة مواقع الفروع: عرض خريطة وقائمة أو أحدهما، وأزرار الاتصال وواتساب برسالة جاهزة، وحالة الدوام */
class StoreBranchesPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->branch = $register->branch;
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'branch-shop', 'name' => 'متجر الفروع', 'is_active' => true, 'pickup' => true, 'delivery' => false]);
    }

    public function test_branch_dialog_saves_whatsapp_and_rejects_bad_numbers(): void
    {
        $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->assertSee('name="whatsapp"', false);
        $base = $this->branch->fresh()->formValues(); // المتجر أضاف قناته إلى الفرع (TAS-3866)
        $this->put(route('manage.update', ['branch', $this->branch->id]), ['whatsapp' => '0551234567'] + $base)->assertSessionHasNoErrors();
        $this->assertSame('0551234567', $this->branch->fresh()->whatsapp);
        $this->assertSame('0551234567', $this->branch->fresh()->formValues()['whatsapp']);
        $this->put(route('manage.update', ['branch', $this->branch->id]), ['whatsapp' => 'call me'] + $base)->assertSessionHasErrors('whatsapp');
    }

    public function test_whatsapp_numbers_are_normalised_for_wa_me(): void
    {
        $this->assertSame('966551234567', OnlineStore::waNumber('0551234567'));
        $this->assertSame('966551234567', OnlineStore::waNumber('+966 55 123 4567'));
        $this->assertSame('966551234567', OnlineStore::waNumber('00966551234567'));
        $this->assertSame('966551234567', OnlineStore::waNumber('551234567'));
        $this->assertNull(OnlineStore::waNumber('12'));
        $this->assertNull(OnlineStore::waNumber(null));
    }

    public function test_cards_show_call_and_whatsapp_only_when_set_with_the_ready_message(): void
    {
        $this->branch->update(['phone' => '011 222 3344', 'whatsapp' => '0551234567']);
        $page = $this->get(route('store.branches', $this->store->slug))->assertOk();
        $page->assertSee('href="tel:0112223344"', false)->assertSee('data-wa>', false);
        $text = rawurlencode('مرحبًا، أتواصل معكم من '.$this->store->title().' بخصوص '.$this->branch->name);
        $page->assertSee('https://wa.me/966551234567?text='.$text, false);

        // رسالة التاجر بمتغيراتها
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['branches_page_form' => 1, 'branches_page' => ['view' => 'list', 'wa_text' => 'أهلًا {branch} — {store}']])->assertSessionHasNoErrors();
        $this->assertSame(['view' => 'list', 'wa_text' => 'أهلًا {branch} — {store}'], $this->store->fresh()->designed()['branches_page']);
        $this->get(route('store.branches', $this->store->slug))->assertSee('?text='.rawurlencode('أهلًا '.$this->branch->name.' — '.$this->store->title()), false);

        // بلا أرقام لا تظهر الأزرار
        $this->branch->update(['phone' => null, 'whatsapp' => null]);
        $this->get(route('store.branches', $this->store->slug))->assertDontSee('tel:0112223344', false)->assertDontSee('wa.me/966551234567', false);
    }

    public function test_view_setting_with_and_without_maps_key(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['branches_page_form' => 1, 'branches_page' => ['view' => 'bad']])->assertSessionHasErrors('branches_page.view');

        // بلا مفتاح خرائط: قائمة فقط مهما كان الإعداد
        $this->get(route('store.branches', $this->store->slug))->assertSee('data-view="list"', false)->assertDontSee('id="branchMap"', false);

        PlatformSetting::put('maps', ['key' => Crypt::encryptString('test-key')]);
        $this->get(route('store.branches', $this->store->slug))->assertSee('data-view="both"', false)->assertSee('data-view-switch>', false)->assertSee('data-branch-pop', false);
        $this->put(route('online-stores.design.update', $this->store), ['branches_page_form' => 1, 'branches_page' => ['view' => 'map']])->assertSessionHasNoErrors();
        $this->get(route('store.branches', $this->store->slug))->assertSee('data-view="map"', false)->assertDontSee('data-view-switch>', false); // لا قائمة العرض (اسمها يبقى في السكربت)

        // حفظ قسم آخر من التصميم لا يمس الإعداد
        $this->put(route('online-stores.design.update', $this->store), ['featured_form' => 1, 'featured' => []])->assertSessionHasNoErrors();
        $this->assertSame('map', $this->store->fresh()->designed()['branches_page']['view']);
    }

    public function test_open_status_follows_branch_hours(): void
    {
        $badge = fn (string $t) => '<span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>'.__($t);
        $this->branch->update(['menu_layout' => ['hours' => ['on' => true, 'from' => '08:00', 'to' => '22:00', 'days' => [0, 1, 2, 3, 4, 5, 6]]]]);
        Carbon::setTestNow(Carbon::parse('2026-12-03 12:00', config('app.display_timezone')));
        $this->get(route('store.branches', $this->store->slug))->assertSee($badge('مفتوح الآن'), false);
        Carbon::setTestNow(Carbon::parse('2026-12-03 23:30', config('app.display_timezone')));
        $this->get(route('store.branches', $this->store->slug))->assertSee($badge('مغلق الآن'), false);
        Carbon::setTestNow();

        // بلا ساعات محددة لا تظهر الحالة
        $this->branch->update(['menu_layout' => ['hours' => ['on' => false]]]);
        $this->get(route('store.branches', $this->store->slug))->assertDontSee($badge('مفتوح الآن'), false)->assertDontSee($badge('مغلق الآن'), false);
    }
}
