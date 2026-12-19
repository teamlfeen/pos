<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** TAS-3390: عنوان الفرع كعنوان التوصيل: العنوان المختصر و«جلب الموقع» و«من الخريطة» تملأ الحقول، والموقع المختار يحدد إحداثيات الفرع */
class BranchGeoAddressTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->activity = Activity::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'بقالة العنوان', 'mode' => 'retail', 'kind' => 'grocery', 'is_active' => true]);
    }

    private function save(array $extra)
    {
        return $this->actingAs($this->owner)->post(route('manage.store', 'branch'), ['activity_id' => $this->activity->id, 'code' => 'GEO', 'name' => 'فرع العنوان',
            'site_type' => 'store', 'is_active' => 1] + $extra);
    }

    public function test_branch_dialog_reuses_the_short_address_and_map_component(): void
    {
        // بلا مفتاح Google: العنوان المختصر بصيغته، وخريطة OpenStreetMap المضمّنة
        $html = $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="br-short" name="address[short_address]"', $html);
        $this->assertStringContainsString('pattern="[A-Za-z]{4}[0-9]{4}"', $html);
        $this->assertStringContainsString('data-addr-map', $html);
        $this->assertStringContainsString('name="map_url" class="input" dir="ltr" data-geo-url', $html);
        $this->assertStringContainsString('data-addr="building"', $html);
        $this->assertStringNotContainsString('data-geo-fetch', $html);

        // بمفتاح Google: «جلب الموقع» و«من الخريطة» بجوار العنوان المختصر لحقول address[...]
        PlatformSetting::put('maps', ['key' => Crypt::encryptString('AIzaTEST-local')]);
        $html = $this->actingAs($this->owner)->get(route('branches.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-geo-fetch data-geo="address"', $html);
        $this->assertStringContainsString('data-geo-map data-geo="address"', $html);
    }

    public function test_picked_location_fills_the_address_and_sets_branch_coordinates(): void
    {
        Queue::fake();
        $this->save(['address' => ['short_address' => 'rrrd2929', 'city' => 'الرياض', 'district' => 'الربوة', 'street' => 'الأمير محمد بن عبدالعزيز',
            'building_number' => '2929', 'additional_number' => '7311', 'postal_code' => '12814'],
            // ما تكتبه الخريطة: الإحداثيات في حقل الرابط، والحقلان المخفيان lat/lng لا يُحفظان في العنوان
            'map_url' => '24.692100, 46.756300', 'lat' => '24.6921', 'lng' => '46.7563'])->assertSessionHasNoErrors();

        $b = Branch::where('code', 'GEO')->firstOrFail();
        $this->assertSame('RRRD2929', $b->address['short_address']);
        $this->assertSame('2929', $b->address['building_number']);
        $this->assertArrayNotHasKey('lat', $b->address);
        $this->assertEqualsWithDelta(24.6921, $b->lat, 1e-6);
        $this->assertEqualsWithDelta(46.7563, $b->lng, 1e-6);
        // نافذة التعديل تفتح الخريطة على موقع الفرع
        $v = $b->formValues();
        $this->assertEqualsWithDelta(24.6921, $v['lat'], 1e-6);
        $this->assertSame('RRRD2929', $v['address[short_address]']);
    }

    public function test_short_address_format_is_validated_and_fields_stay_editable(): void
    {
        $this->save(['address' => ['short_address' => 'RRR2929']])->assertSessionHasErrors('address.short_address');
        $this->save(['address' => ['building_number' => '12']])->assertSessionHasErrors('address.building_number');
        // تعبئة يدوية بلا خريطة تبقى ممكنة
        $this->save(['address' => ['city' => 'جدة', 'street' => 'التحلية']])->assertSessionHasNoErrors();
        $this->assertSame('جدة', Branch::where('code', 'GEO')->firstOrFail()->address['city']);
    }
}
