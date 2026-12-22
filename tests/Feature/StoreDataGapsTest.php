<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use App\Support\StoreNav;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** بيانات المنشأة والفرع الناقصة في قائمة واحدة بجاهزية المتجر (TAS-3771) */
class StoreDataGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_branch_address_and_contact_are_listed_with_a_link_to_the_branch_window(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $branch = Branch::findOrFail($register->branch_id);
        $branch->forceFill(['phone' => '0501112233', 'whatsapp' => null, 'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => '', 'building_number' => '', 'postal_code' => '12211']])->save();
        $owner->establishment->update(['address' => null]);
        $store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $branch->id, 'location_id' => $register->location_id,
            'slug' => 'gaps-shop', 'name' => 'متجر النواقص', 'is_active' => true, 'pickup' => true, 'delivery' => true]);

        $ready = collect(StoreNav::readiness($store))->keyBy('key');
        $this->assertFalse($ready['branch_address']['done']);
        $this->assertTrue($ready['branch_address']['required']); // التوصيل يحتاج عنوان المرسل
        $this->assertSame('ينقص: الشارع، رقم المبنى', $ready['branch_address']['hint']);
        $this->assertSame('ينقص: واتساب', $ready['branch_contact']['hint']);
        $this->assertSame(route('branches.index', ['edit' => $branch->public_id]), $ready['branch_contact']['url']);
        $this->assertArrayNotHasKey('legal', $ready->all()); // بلا دفع بحساب المنصة

        $html = $this->actingAs($owner)->get(route('online-stores.overview', ['store' => $store->public_id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-ready="branch_address" data-done="0"', $html);
        $this->assertStringContainsString('ينقص: الشارع، رقم المبنى', $html);

        // الرابط يفتح نافذة الفرع نفسه
        $this->get(route('branches.index', ['edit' => $branch->public_id]))->assertOk()->assertSee("openForm('dlg-branch'", false);

        $branch->forceFill(['whatsapp' => '0501112233', 'address' => ['city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية', 'building_number' => '1234', 'postal_code' => '12211']])->save();
        $ready = collect(StoreNav::readiness($store->fresh()))->keyBy('key');
        $this->assertTrue($ready['branch_address']['done'] && $ready['branch_contact']['done']);
    }
}
