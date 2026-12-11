<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\PlatformRole;
use App\Platform\LfeenPoints;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نقاط لفين (TAS-3375): التفعيل والقواعد والمتاجر المشاركة من /admin بقرار إدارة لفين وحدها */
class LfeenPointsAdminTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
    }

    private function rules(array $over = []): array
    {
        return $over + ['enabled' => 1, 'earn_rate' => 2, 'point_value' => 0.05, 'issue_fee' => 0.06, 'min_redeem' => 100, 'max_redeem_pct' => 50, 'expiry_months' => 12, 'stores' => 'all'];
    }

    public function test_disabled_by_default_and_no_store_participates(): void
    {
        $store = Establishment::query()->real()->firstOrFail();

        $this->assertFalse(LfeenPoints::enabled());
        $this->assertFalse(LfeenPoints::participates($store));
        $this->actingAs($this->owner, 'platform')->get(route('admin.lfeen-points.index'))->assertOk()
            ->assertSee('data-lfeen-points-form', false)->assertSee('معطّل');
    }

    public function test_platform_admin_enables_the_program_for_selected_stores(): void
    {
        $in = Establishment::query()->real()->firstOrFail();
        $out = Establishment::create(['name' => 'متجر آخر']);
        $demo = Establishment::query()->where('is_demo', true)->first();

        $this->actingAs($this->owner, 'platform')->put(route('admin.lfeen-points.update'), $this->rules(['stores' => 'selected']))
            ->assertSessionHasErrors('store_ids');
        $this->put(route('admin.lfeen-points.update'), $this->rules(['stores' => 'selected', 'store_ids' => [$in->id]]))
            ->assertRedirect()->assertSessionHas('status');

        $s = LfeenPoints::settings();
        $this->assertTrue($s['enabled']);
        $this->assertSame(2.0, $s['earn_rate']);
        $this->assertSame([$in->id], $s['store_ids']);
        $this->assertTrue(LfeenPoints::participates($in));
        $this->assertFalse(LfeenPoints::participates($out));
        $this->assertSame(5.0, LfeenPoints::value(100));

        $this->put(route('admin.lfeen-points.update'), $this->rules());
        $this->assertTrue(LfeenPoints::participates($out));
        if ($demo) {
            $this->assertFalse(LfeenPoints::participates($demo));
        }

        $this->put(route('admin.lfeen-points.update'), $this->rules(['enabled' => 0]));
        $this->assertFalse(LfeenPoints::participates($in));
    }

    public function test_only_admins_with_the_area_can_change_it(): void
    {
        $r = PlatformRole::where('name', 'موظف خدمة العملاء')->firstOrFail();
        $agent = PlatformAdmin::create(['name' => 'عضو', 'email' => 'cs@lfeen.test', 'password' => 'Secret#12345', 'role_id' => $r->id, 'department_id' => $r->department_id]);

        $this->actingAs($agent, 'platform')->get(route('admin.lfeen-points.index'))->assertForbidden();
        $this->put(route('admin.lfeen-points.update'), $this->rules())->assertForbidden();
        $this->assertFalse(LfeenPoints::enabled());
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee(route('admin.lfeen-points.index'), false);

        $this->actingAs($this->owner, 'platform')->get(route('admin.dashboard'))->assertSee(route('admin.lfeen-points.index'), false);
    }
}
