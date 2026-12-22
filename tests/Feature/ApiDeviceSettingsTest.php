<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\DeviceSettingsController;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إعدادات جهاز التطبيق تعود بعد حذف التطبيق وتثبيته (BUG-4671): الطابعة ووضع البيع محفوظان بطراز الجهاز */
class ApiDeviceSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'cashier@lfeen.test')->firstOrFail();
    }

    public function test_settings_saved_for_a_model_come_back_after_a_new_install(): void
    {
        $this->actingAs($this->user, 'sanctum');
        $this->getJson('/api/v1/device-settings?model=HONOR NDL2-W09')->assertOk()->assertJsonPath('data', null);

        $printer = ['kind' => 'bluetooth', 'name' => 'XP-80', 'address' => '86:67:7A:00:11:22', 'paper' => 'thermal80', 'mode' => 'insecure', 'port' => 9100, 'secret' => 'x'];
        $this->putJson('/api/v1/device-settings', ['model' => 'HONOR NDL2-W09', 'printer' => $printer, 'auto_print' => true])->assertOk();
        $this->putJson('/api/v1/device-settings', ['model' => 'HONOR NDL2-W09', 'sell_mode' => true])->assertOk();

        // جلسة جديدة بعد إعادة التثبيت، والطراز نفسه بحروف ومسافات مختلفة
        $data = $this->getJson('/api/v1/device-settings?model='.urlencode('honor  ndl2-w09'))->assertOk()->json('data');
        $this->assertEquals(['kind' => 'bluetooth', 'name' => 'XP-80', 'address' => '86:67:7A:00:11:22', 'paper' => 'thermal80', 'mode' => 'insecure', 'port' => 9100], $data['printer']);
        $this->assertTrue($data['sell_mode']);
        $this->assertTrue($data['auto_print']);
        $this->assertArrayNotHasKey('at', $data);

        // طابعة البوليصات (TAS-3840) تُحفظ بجانبها، وnull يمسحها
        $label = ['kind' => 'bluetooth', 'name' => 'POS-9200-L', 'address' => 'DC:0D:30:00:00:01', 'paper' => 'label100', 'mode' => 'auto'];
        $this->putJson('/api/v1/device-settings', ['model' => 'HONOR NDL2-W09', 'label_printer' => $label])->assertOk()->assertJsonPath('data.label_printer.paper', 'label100');
        $this->assertSame('XP-80', $this->getJson('/api/v1/device-settings?model=HONOR NDL2-W09')->json('data.printer.name'));
        $this->putJson('/api/v1/device-settings', ['model' => 'HONOR NDL2-W09', 'label_printer' => null])->assertOk()->assertJsonPath('data.label_printer', null);

                $this->getJson('/api/v1/device-settings?model=SUNMI V2s')->assertOk()->assertJsonPath('data', null);
        $this->putJson('/api/v1/device-settings', ['model' => 'X', 'printer' => ['kind' => 'fax']])->assertStatus(422)->assertJsonValidationErrors('printer.kind');
    }

    public function test_only_the_latest_devices_are_kept(): void
    {
        $this->actingAs($this->user, 'sanctum');
        for ($i = 0; $i <= DeviceSettingsController::MAX_DEVICES; $i++) {
            $this->travel(1)->minutes();
            $this->putJson('/api/v1/device-settings', ['model' => "Tab $i", 'sell_mode' => true])->assertOk();
        }
        $this->assertCount(DeviceSettingsController::MAX_DEVICES, $this->user->fresh()->ui_prefs['devices']);
        $this->getJson('/api/v1/device-settings?model=Tab 0')->assertOk()->assertJsonPath('data', null);
        $this->getJson('/api/v1/device-settings?model=Tab '.DeviceSettingsController::MAX_DEVICES)->assertOk()->assertJsonPath('data.sell_mode', true);
    }
}
