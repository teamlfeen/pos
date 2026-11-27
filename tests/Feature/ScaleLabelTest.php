<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\ScaleBarcode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScaleLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_round_trips_with_parse_in_both_modes(): void
    {
        $s = ['enabled' => true, 'prefix' => '2', 'plu_digits' => 5, 'mode' => 'weight'];
        $this->assertSame('2010240012501', ScaleBarcode::build($s, '1024', 1.25)); // EAN-13 برقم تحقق صحيح
        $this->assertSame(['plu' => '1024', 'value' => 1.25], ScaleBarcode::parse(ScaleBarcode::build($s, '1024', 1.25), $s));
        $p = ['mode' => 'price', 'prefix' => '22', 'plu_digits' => 4] + $s;
        $this->assertSame(['plu' => '77', 'value' => 30.75], ScaleBarcode::parse(ScaleBarcode::build($p, '77', 30.75), $p));
        $this->assertNull(ScaleBarcode::build($s, '123456', 1)); // PLU أطول من الخانات
        $this->assertNull(ScaleBarcode::build($s, '1024', 1000)); // 1000 كجم ما تتسع في 6 خانات
    }

    public function test_pack_label_has_scale_barcode_weight_and_total_and_shelf_label_shows_per_kg(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $tomato = Product::where('establishment_id', $owner->establishment_id)->where('scale_code', '1024')->firstOrFail();
        $s = ScaleBarcode::settings($owner->establishment);
        $this->assertTrue($s['enabled']);

        $res = $this->actingAs($owner)->post(route('labels.print'), ['template' => '58x40', 'fields' => ['name', 'price'], 'items' => [
            ['product_id' => $tomato->id, 'copies' => 2, 'weight' => '1.25'],
            ['product_id' => $tomato->id, 'copies' => 1],
        ]])->assertOk();
        $labels = $res->viewData('labels');
        $this->assertCount(3, $labels);
        $perKg = $labels[2]['per_kg'];
        $this->assertSame(['plu' => '1024', 'value' => 1.25], ScaleBarcode::parse($labels[0]['code'], $s));
        $this->assertSame(round(1.25 * $perKg, 2), $labels[0]['price']);
        $this->assertArrayNotHasKey('weight', $labels[2]);
        $res->assertSee('الكيلو')->assertSee('/ كجم');
    }
}
