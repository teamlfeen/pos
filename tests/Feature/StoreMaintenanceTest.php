<?php

namespace Tests\Feature;

use App\Http\Middleware\StoreGate;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Services\MessageCredits;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2920: حالة المتجر (مفتوح، مغلق مؤقتًا، صيانة)، وشريط «مغلق» الثابت، ومعاينة التاجر، وصفحة الصيانة و«أبلغني عند الافتتاح» */
class StoreMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        MessageCredits::move($this->owner->establishment_id, 'grant', 10); // رسائل العملاء الثانوية من رصيد المنشأة (TAS-2883)
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'fix-shop', 'name' => 'متجر الصيانة', 'is_active' => true, 'pickup' => true, 'phone' => '0551112222']);
    }

    private function saveState(string $state, array $page = [])
    {
        return $this->actingAs($this->owner)->put(route('online-stores.maintenance.update', $this->store), ['state' => $state, 'logo' => 1, 'countdown' => 1, 'notify' => 1, ...$page]);
    }

    public function test_open_store_has_no_state_bar(): void
    {
        $this->get('/s/fix-shop')->assertOk()->assertDontSee('data-store-state', false)->assertDontSee('style="--closed-h', false);
    }

    public function test_closed_store_shows_a_fixed_bar_above_the_header_and_still_lists_products(): void
    {
        $this->store->update(OnlineStore::stateFields('closed'));
        $html = $this->get('/s/fix-shop')->assertOk()
            ->assertSee('data-store-state="closed"', false)->assertSee('style="--closed-h:2rem"', false)
            ->assertSee('المتجر مغلق حاليًا، ونستقبل الطلبات قريبًا')->assertDontSee('data-store-preview', false)->getContent();
        // الشريط قبل رأس المتجر، والرأس يلتصق تحته
        $this->assertLessThan(strpos($html, 'data-store-header'), strpos($html, 'data-store-state'));
        $this->assertStringContainsString('top-[var(--closed-h,0px)]', $html);
        $this->get('/s/fix-shop/products')->assertOk()->assertDontSee('data-maintenance', false);
    }

    public function test_maintenance_hides_the_store_from_customers(): void
    {
        $this->saveState('maintenance', ['title' => 'نرتّب الرفوف'])->assertRedirect();
        $this->assertFalse($this->store->fresh()->is_active);
        auth()->logout();

        foreach (['/s/fix-shop', '/s/fix-shop/products', '/s/fix-shop/cart', '/s/fix-shop/checkout'] as $url) {
            $this->get($url)->assertStatus(503)->assertSee('data-maintenance', false)->assertSee('نرتّب الرفوف')->assertDontSee('data-store-header', false);
        }
        $this->postJson('/s/fix-shop/order', [])->assertStatus(503);
        // ?maintenance=1 لا يفتح شيئًا للعميل
        $this->get('/s/fix-shop?maintenance=1')->assertStatus(503)->assertDontSee('data-preview-bar', false);
    }

    public function test_merchant_sees_the_full_store_with_a_preview_bar(): void
    {
        $this->store->update(OnlineStore::stateFields('maintenance'));
        $this->actingAs($this->owner)->get('/s/fix-shop')->assertOk()
            ->assertSee('data-store-preview', false)->assertSee('معاينة: المتجر في الصيانة، والعملاء يرون صفحة الصيانة')->assertSee('data-store-header', false);
        $this->actingAs($this->owner)->get('/s/fix-shop?maintenance=1')->assertOk()->assertSee('data-maintenance', false)->assertSee('data-preview-bar', false);

        $this->store->update(OnlineStore::stateFields('closed'));
        $this->actingAs($this->owner)->get('/s/fix-shop')->assertOk()->assertSee('معاينة: المتجر مغلق للعملاء');
    }

    public function test_signed_preview_link_opens_the_store_for_this_session_only(): void
    {
        $this->store->update(OnlineStore::stateFields('maintenance'));
        $this->get('/s/fix-shop/preview')->assertForbidden();

        $url = StoreGate::previewUrl($this->store);
        $this->get($url)->assertRedirect($this->store->url());
        $this->get('/s/fix-shop')->assertOk()->assertSee('data-store-preview', false);

        $this->flushSession();
        $this->get('/s/fix-shop')->assertStatus(503);
        $this->get(StoreGate::previewUrl($this->store, true))->assertRedirect($this->store->url().'?maintenance=1');
    }

    public function test_merchant_designs_the_maintenance_page_in_both_languages(): void
    {
        Storage::fake('local');
        $this->saveState('maintenance', [
            'title' => 'نعود بعد الجرد', 'title_en' => 'Back after stocktake', 'text' => 'نحدّث الأسعار.', 'text_en' => 'Updating prices.',
            'image' => UploadedFile::fake()->image('m.jpg', 1200, 500), 'return_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'phone' => '0553334444', 'whatsapp' => '0553334444',
        ])->assertRedirect(route('online-stores.maintenance', $this->store));
        $page = $this->store->fresh()->maintenancePage();
        $this->assertNotNull($page['image']);
        Storage::disk('local')->assertExists($page['image']);
        auth()->logout();

        $this->get('/s/fix-shop')->assertStatus(503)->assertSee('نعود بعد الجرد')->assertSee('نحدّث الأسعار.')
            ->assertSee('data-countdown', false)->assertSee('data-m-image', false)->assertSee('data-notify-form', false)->assertSee('wa.me/966553334444', false)
            ->assertHeader('Retry-After');
        $this->get('/s/fix-shop/banner/'.basename($page['image']))->assertOk();
        $this->withSession(['store_lang' => 'en'])->get('/s/fix-shop')->assertStatus(503)->assertSee('Back after stocktake')->assertSee('Updating prices.')->assertSee('lang="en"', false);

        // بلا تصميم: القالب الجاهز
        $this->saveState('maintenance', ['countdown' => 0, 'notify' => 0, 'remove_image' => 1]);
        auth()->logout();
        $this->withSession(['store_lang' => 'ar'])->get('/s/fix-shop')->assertSee('نعود قريبًا')->assertDontSee('data-countdown', false)->assertDontSee('<form', false)->assertDontSee('data-m-image', false);
        $this->withSession(['store_lang' => 'en'])->get('/s/fix-shop')->assertSee("We'll be back soon");
    }

    public function test_notify_me_collects_phones_and_texts_them_when_the_store_opens(): void
    {
        $this->saveState('maintenance');
        auth()->logout();
        $this->postJson('/s/fix-shop/notify-open', ['phone' => '0559998888'])->assertOk()->assertJson(['ok' => true, 'already' => false]);
        $this->postJson('/s/fix-shop/notify-open', ['phone' => '+966559998888'])->assertOk()->assertJson(['already' => true]);
        $this->postJson('/s/fix-shop/notify-open', ['phone' => 'abc'])->assertStatus(422);
        $this->assertSame(1, $this->store->openAlerts()->count());

        $this->actingAs($this->owner)->get(route('online-stores.maintenance', $this->store))->assertOk()->assertSee('data-waiting', false)->assertSee('data-preview-frame', false);
        $this->saveState('open')->assertSessionHas('status', 'تم الحفظ، وأُبلغ 1 ممن طلبوا التنبيه بالافتتاح.');
        $this->assertNotNull($this->store->openAlerts()->first()->notified_at);
        $this->assertTrue($this->store->fresh()->is_active);
        // المتجر المفتوح لا يجمع جوالات
        $this->postJson('/s/fix-shop/notify-open', ['phone' => '0559998888'])->assertNotFound();
    }

    public function test_store_dialog_sets_the_state_and_old_clients_still_send_is_active(): void
    {
        $base = ['name' => 'متجر الصيانة', 'slug' => 'fix-shop', 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id, 'pickup' => 1];
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $base + ['state' => 'maintenance'])->assertRedirect();
        $this->assertSame('maintenance', $this->store->fresh()->state());
        $this->actingAs($this->owner)->get(route('online-stores.index'))->assertSee('data-state-badge="maintenance"', false)->assertSee('data-preview-link', false);

        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $base + ['is_active' => 1])->assertRedirect();
        $this->assertSame('open', $this->store->fresh()->state());
        $this->actingAs($this->owner)->put(route('online-stores.update', $this->store), $base + ['state' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $this->store->fresh()->state());
    }

    public function test_other_merchant_cannot_edit_or_preview_without_a_link(): void
    {
        $this->store->update(OnlineStore::stateFields('maintenance'));
        $other = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->assertNotSame(200, $this->actingAs($other)->get(route('online-stores.maintenance', $this->store))->status());
            $this->actingAs($other)->get('/s/fix-shop')->assertStatus(503);
        }
        $this->assertTrue(true);
    }
}
