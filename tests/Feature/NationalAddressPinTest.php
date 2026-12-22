<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** رمز العنوان الوطني (الدبوس فقط) بجوار كل عنوان للعميل (TAS-3807) */
class NationalAddressPinTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->actingAs($this->owner);
    }

    public function test_pin_uses_the_official_gradient_on_screen_and_black_on_paper(): void
    {
        $screen = Blade::render('<x-na-pin /><x-na-pin />');
        $this->assertSame(2, substr_count($screen, 'data-na-pin'));
        $this->assertStringContainsString('#16a6c9', $screen);
        $this->assertStringContainsString('class="na-mid"', $screen); // يفتح في الوضع الداكن
        preg_match_all('/linearGradient id="(na\w+)"/', $screen, $ids);
        $this->assertCount(2, array_unique($ids[1])); // معرّف تدرّج فريد لكل رمز
        $this->assertStringContainsString('aria-label="العنوان الوطني"', $screen);

        $paper = Blade::render('<x-na-pin :print="true" />');
        $this->assertMatchesRegularExpression('/<img src="data:image\/svg\+xml;base64,([^"]+)" width="12" height="12"/', $paper); // mPDF يقبل الصورة لا SVG المضمّن
        preg_match('/base64,([^"]+)"/', $paper, $m);
        $this->assertStringContainsString('stroke="#000"', base64_decode($m[1]));
        $this->assertStringNotContainsString('linearGradient', base64_decode($m[1]));
    }

    public function test_customer_profile_and_peek_show_the_pin_beside_each_address(): void
    {
        $p = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $p->addresses()->delete();
        $p->update(['address' => ['short_address' => 'RRRD2929', 'city' => 'الرياض', 'district' => 'النرجس']]);
        $this->post(route('parties.addresses.store', $p), ['kind' => 'address', 'label' => 'البيت', 'city' => 'الرياض', 'district' => 'الملقا'])->assertRedirect();

        $html = $this->get(route('parties.show', $p))->assertOk()->assertSee('الملقا')->getContent();
        // العنوان الافتراضي، والعنوان الوطني في الرأس، وبطاقة العنوان في تبويب العناوين
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'data-na-pin'));
    }

    public function test_pos_and_store_address_lists_get_the_script_version(): void
    {
        $register = \App\Models\CashRegister::whereHas('openSession')->firstOrFail();
        $this->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee('window.naPin ??=', false)->assertSee('${naPin()}', false);
    }
}
