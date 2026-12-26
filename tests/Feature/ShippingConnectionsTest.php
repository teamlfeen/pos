<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\OnlineStoreZone;
use App\Models\PlatformAdmin;
use App\Models\PlatformCarrier;
use App\Models\PlatformSetting;
use App\Models\ShippingCarrier;
use App\Models\User;
use App\Shipping\Carriers;
use App\Shipping\LegacyShipping;
use App\Shipping\Manual;
use App\Shipping\PlatformTorod;
use App\Shipping\Smsa;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** الشحن في صفحة واحدة (TAS-3760): تحويل صفحة شحن المتجر، وترحيل الربط القديم، وطرق الربط الثلاث، وتحكم المنصة بالربط الخاص */
class ShippingConnectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::preventStrayRequests();
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'ship-links', 'name' => 'متجر الربط', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        PlatformSetting::put('torod', ['client_id' => Crypt::encryptString('plat-id'), 'client_secret' => Crypt::encryptString('plat-sec'), 'test_mode' => true, 'active' => true]);
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
    }

    private function catalog(string $code = 'smsa', array $over = []): void
    {
        $this->actingAs($this->admin(), 'platform')->put(route('admin.shipping.catalog', $code), $over + ['cost' => 20, 'cost_per_kg' => 3, 'price' => 28, 'price_per_kg' => 4, 'base_weight' => 2, 'eta' => '1–3 أيام', 'is_active' => 1])
            ->assertSessionHasNoErrors();
    }

    private function legacy(float $margin = 5): ShippingCarrier
    {
        return $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => PlatformTorod::CODE, 'base_fee' => 0, 'base_weight' => 1, 'per_kg' => 0,
            'item_weight' => 0.5, 'is_active' => true, 'settings' => ['margin' => $margin, 'type' => 'normal']]);
    }

    public function test_store_shipping_page_redirects_to_the_single_section(): void
    {
        $this->actingAs($this->owner)->get(route('online-stores.shipping', $this->store))->assertRedirect(route('shipping.index', ['store' => $this->store->public_id]));
        $this->get(route('online-stores.shipping', [$this->store, 'tab' => 'zones']))->assertRedirect(route('shipping.zones', ['store' => $this->store->public_id]));
        $this->get(route('online-stores.index'))->assertOk()->assertSee(route('shipping.index', ['store' => $this->store->public_id]), false);
        // متجر منشأة أخرى لا يُحوَّل
        $other = OnlineStore::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($other) {
            $this->get(route('online-stores.shipping', $other))->assertNotFound();
        }
        // المناطق تعود إلى مناطق المتجر في القسم
        $this->post(route('online-stores.zones.store', $this->store), ['name' => 'شمال', 'cities' => ['جدة'], 'fee' => 15, 'is_active' => 1])
            ->assertRedirect(route('shipping.zones', ['store' => $this->store->public_id]));
        $this->get(route('shipping.zones', ['store' => $this->store->public_id]))->assertOk()->assertSee('الاستلام من الفرع متاح')->assertSee('التوصيل متاح');
    }

    public function test_legacy_integration_moves_to_enabled_carriers_with_its_margin(): void
    {
        $legacy = $this->legacy(5);
        $zone = OnlineStoreZone::create(['online_store_id' => $this->store->id, 'name' => 'جدة', 'cities' => ['جدة'], 'fee' => 10, 'is_active' => true, 'carriers' => [PlatformTorod::CODE]]);
        // لا شركة مفعّلة: يبقى الربط القديم يعمل فلا يفقد المتجر الشحن
        $this->assertSame(0, LegacyShipping::migrate());
        $this->assertTrue($legacy->fresh()->is_active);

        // تفعيل المنصة أول شركة يرحّل المتجر تلقائيًا: سعر المنصة + هامشه
        $this->catalog('smsa');
        $this->assertFalse($legacy->fresh()->is_active);
        $this->assertNotEmpty($legacy->fresh()->settings['migrated_at']);
        $row = $this->store->shippingCarriers()->where('code', 'smsa')->firstOrFail();
        $this->assertTrue($row->is_active && $row->fromCatalog() && $row->inSettings());
        $this->assertSame(25.0, (float) $row->base_fee);
        $this->assertSame(3.0, (float) $row->per_kg);
        $this->assertContains('smsa', $zone->fresh()->carriers);

        // شركة ثانية تُفعَّل بعد الترحيل لا تعيده، والمتجر يفعّلها بنفسه من القسم
        $this->catalog('aramex');
        $this->assertSame(0, $this->store->shippingCarriers()->where('code', 'aramex')->count());
        $this->actingAs($this->owner)->get(route('shipping.index'))->assertOk()->assertDontSee('data-legacy="'.PlatformTorod::CODE.'"', false);
    }

    public function test_migration_keeps_a_carrier_the_store_already_runs(): void
    {
        $this->legacy(0);
        $own = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'smsa', 'base_fee' => 33, 'base_weight' => 1, 'per_kg' => 0,
            'item_weight' => 0.5, 'is_active' => true, 'credentials' => ['api_key' => 'k-1'], 'settings' => ['via' => 'own']]);
        $this->catalog('smsa');
        $this->assertSame(33.0, (float) $own->fresh()->base_fee);
        $this->assertSame('contract', $own->fresh()->connection());
        $this->assertFalse($this->store->shippingCarriers()->where('code', PlatformTorod::CODE)->first()->is_active);
    }

    public function test_merchant_links_own_contract_with_keys_and_checks_it(): void
    {
        $this->catalog('smsa');
        $this->actingAs($this->owner)->get(route('shipping.index'))->assertOk()->assertSee('data-ship-via', false)->assertSee('عقدي مع الشركة')->assertSee('data-ship-cred="smsa"', false);

        $this->put(route('shipping.carriers.update', 'smsa'), ['via' => 'contract', 'price' => 30])->assertSessionHasErrors('credentials.api_key');
        $this->put(route('shipping.carriers.update', 'smsa'), ['via' => 'contract', 'price' => 30, 'credentials' => ['api_key' => 'my-smsa-key']])->assertSessionHasNoErrors()->assertRedirect(route('shipping.index'));
        $row = $this->store->shippingCarriers()->where('code', 'smsa')->firstOrFail();
        $this->assertSame('contract', $row->connection());
        $this->assertFalse(Carriers::billed($row));
        $this->assertInstanceOf(Smsa::class, Carriers::driver($row));
        $this->assertSame('my-smsa-key', $row->credentials['api_key']);
        $this->get(route('shipping.index'))->assertSee('بعقدك مع الشركة')->assertSee('data-contract-check', false)->assertDontSee('my-smsa-key');

        // الحقل الفارغ يُبقي المفتاح المحفوظ
        $this->put(route('shipping.carriers.update', 'smsa'), ['via' => 'contract', 'price' => 32, 'credentials' => ['api_key' => '']])->assertSessionHasNoErrors();
        $this->assertSame('my-smsa-key', $row->fresh()->credentials['api_key']);

        Http::fake(['*/api/track/single/0' => Http::sequence()->push(['message' => 'Unauthorized'], 401)->push(['message' => 'not found'], 404)]);
        $this->post(route('shipping.carriers.check', 'smsa'))->assertSessionHas('error');
        $this->post(route('shipping.carriers.check', 'smsa'))->assertSessionHas('status');
        $this->assertNotEmpty($row->fresh()->settings['checked_at']);
    }

    public function test_manual_and_platform_connections(): void
    {
        $this->catalog('smsa');
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['via' => 'manual', 'price' => 25])->assertSessionHasNoErrors();
        $row = $this->store->shippingCarriers()->where('code', 'smsa')->firstOrFail();
        $this->assertSame('manual', $row->connection());
        $this->assertInstanceOf(Manual::class, Carriers::driver($row));
        $this->assertFalse(Carriers::billed($row));
        $this->assertNull($row->credentials);

        // التحويل إلى «عبر لفين» من المكان نفسه
        $this->put(route('shipping.carriers.update', 'smsa'), ['via' => 'platform', 'price' => 28])->assertSessionHasNoErrors();
        $row->refresh();
        $this->assertSame('platform', $row->connection());
        $this->assertTrue(Carriers::billed($row));
        $this->assertArrayNotHasKey('manual', $row->settings);

        // الإيقاف يشمل أي طريقة ربط
        $this->delete(route('shipping.carriers.destroy', 'smsa'))->assertRedirect();
        $this->assertFalse($row->fresh()->is_active);
    }

    public function test_platform_controls_own_contracts_per_carrier(): void
    {
        $this->catalog('smsa');
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['via' => 'contract', 'price' => 30, 'credentials' => ['api_key' => 'k']])->assertSessionHasNoErrors();
        $this->actingAs($this->admin(), 'platform')->get(route('admin.shipping.edit'))->assertOk()->assertSee('حسابات التجار')->assertSee('data-contracts="smsa"', false);

        // المنصة توقف الربط الخاص لسمسا: لا يُضاف جديد، والقائم يتوقف للعميل
        $this->catalog('smsa', ['own_allowed' => 0]);
        $this->assertFalse(PlatformCarrier::contractAllowed('smsa'));
        $this->assertTrue($this->store->shippingCarriers()->where('code', 'smsa')->first()->platformStopped());
        $this->get(route('admin.shipping.edit'))->assertSee('الربط الخاص موقوف');
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'smsa'), ['via' => 'contract', 'price' => 30, 'credentials' => ['api_key' => 'k2']])->assertSessionHas('error');

        // شركة بلا ربط آلي لا تقبل «عقدي»
        $this->catalog('barq');
        $this->actingAs($this->owner)->put(route('shipping.carriers.update', 'barq'), ['via' => 'contract', 'price' => 30])->assertSessionHas('error');
    }

    public function test_settings_actions_need_the_settings_permission_and_own_establishment(): void
    {
        $this->catalog('smsa');
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn (User $u) => ! $u->can('settings'));
        if ($cashier) {
            $this->actingAs($cashier)->put(route('shipping.carriers.update', 'smsa'), ['via' => 'manual', 'price' => 25])->assertForbidden();
            $this->post(route('shipping.carriers.check', 'smsa'))->assertForbidden();
        }
        // ربط سابق في منشأة أخرى لا يُشغَّل من هنا
        $foreign = OnlineStore::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($foreign) {
            $c = $foreign->shippingCarriers()->create(['establishment_id' => $foreign->establishment_id, 'code' => 'test', 'base_fee' => 1, 'base_weight' => 1, 'per_kg' => 0, 'item_weight' => 0.5, 'is_active' => false, 'settings' => []]);
            $this->actingAs($this->owner)->put(route('shipping.legacy', $c), ['on' => 1])->assertNotFound();
        }
        // الشركة التجريبية سابقة في متجر المنشأة: تُشغَّل وتُوقف من القسم
        $t = $this->store->shippingCarriers()->create(['establishment_id' => $this->store->establishment_id, 'code' => 'test', 'base_fee' => 1, 'base_weight' => 1, 'per_kg' => 0, 'item_weight' => 0.5, 'is_active' => true, 'settings' => []]);
        $this->actingAs($this->owner)->get(route('shipping.index'))->assertSee('data-legacy="test"', false)->assertSee('data-lfeen-courier', false);
        $this->put(route('shipping.legacy', $t), ['on' => 0])->assertRedirect(route('shipping.index'));
        $this->assertFalse($t->fresh()->is_active);
    }
}
