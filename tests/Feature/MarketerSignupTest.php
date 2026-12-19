<?php

namespace Tests\Feature;

use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Platform\Marketing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** بوابة المسوقين (TAS-3127): التسجيل الذاتي، والاعتماد، والشروط، والإحصاءات، والكشف، والبنك، ومنع الغش */
class MarketerSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Cache::flush();
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function join(array $over = []): Marketer
    {
        $data = $over + ['name' => 'Nora Saleh', 'phone' => '0555123456', 'email' => 'nora@example.com', 'city' => 'الرياض', 'channels' => ['social', 'field'], 'terms' => '1'];
        $this->get(route('marketer.join'))->assertOk()->assertSee('data-join-form', false);
        $this->post(route('marketer.join.code'), $data)->assertRedirect(route('marketer.join'))->assertSessionHas('marketer_debug');
        $code = session('marketer_debug');
        $this->assertFalse(Marketer::where('name', $data['name'])->exists(), 'لا يُنشأ المسوّق قبل تأكيد الجوال');
        $this->post(route('marketer.join.verify'), ['phone' => $data['phone'], 'code' => '0000' === $code ? '1111' : '0000'])->assertSessionHasErrors('code');
        $this->post(route('marketer.join.verify'), ['phone' => $data['phone'], 'code' => $code])->assertRedirect(route('marketer.home'));

        return Marketer::where('name', $data['name'])->firstOrFail();
    }

    public function test_self_signup_waits_for_review_then_admin_approves_or_rejects(): void
    {
        $m = $this->join();
        $this->assertSame(['pending', null, 'الرياض', ['social', 'field']], [$m->status, $m->code, $m->city, $m->channels]);
        $this->assertNotNull($m->terms_at);
        $this->assertFalse(Marketing::usable($m));
        $this->get(route('marketer.home'))->assertOk()->assertSee('data-marketer-status="pending"', false)->assertDontSee('data-marketer-link', false);
        $this->post(route('marketer.payout'))->assertForbidden();

        // الأدمن: تبويب طلبات التسجيل، ثم الاعتماد يولّد الرمز
        $this->actingAs($this->admin(), 'platform')->get(route('admin.marketers.index', ['tab' => 'requests']))->assertOk()->assertSee('Nora Saleh')->assertSee('التواصل الاجتماعي');
        $this->get(route('admin.marketers.index'))->assertDontSee('Nora Saleh'); // التقرير للمعتمدين فقط
        $this->post(route('admin.marketers.approve', $m))->assertRedirect();
        $m->refresh();
        $this->assertSame('approved', $m->status);
        $this->assertNotNull($m->code);
        $this->assertTrue(Marketing::usable($m));
        $this->post(route('admin.marketers.approve', $m))->assertNotFound();

        $this->get(route('marketer.home'))->assertOk()->assertSee('data-marketer-link', false)->assertSee($m->code)->assertSee('data-marketer-stats', false)->assertSee('data:image/svg+xml', false);

        // طلب آخر يُرفض بسبب يراه المسوّق
        $this->post(route('marketer.logout'));
        $r = $this->join(['name' => 'Fake Promo', 'phone' => '0555999000', 'email' => 'f@example.com']);
        $this->actingAs($this->admin(), 'platform')->post(route('admin.marketers.reject', $r), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.marketers.reject', $r), ['reason' => 'بيانات غير مكتملة'])->assertRedirect();
        $this->assertSame(['rejected', 'بيانات غير مكتملة', null], [$r->fresh()->status, $r->fresh()->reject_reason, $r->fresh()->code]);
        $this->get(route('marketer.home'))->assertSee('data-marketer-status="rejected"', false)->assertSee('بيانات غير مكتملة');
    }

    public function test_auto_approve_validation_and_duplicates(): void
    {
        $this->post(route('marketer.join.code'), ['name' => 'X Y Z', 'phone' => '0555123456', 'email' => 'x@example.com', 'city' => 'جدة', 'channels' => ['social']])->assertSessionHasErrors('terms');
        $this->post(route('marketer.join.code'), ['name' => 'X Y Z', 'phone' => '0555123456', 'email' => 'x@example.com', 'city' => 'جدة', 'channels' => ['tv'], 'terms' => '1'])->assertSessionHasErrors('channels.0');

        PlatformSetting::put('marketing', ['auto_approve' => true] + PlatformSetting::get('marketing'));
        $m = $this->join();
        $this->assertTrue($m->approved());
        $this->assertTrue(Marketing::usable($m));

        Cache::flush();
        $this->post(route('marketer.logout'));
        $this->post(route('marketer.join.code'), ['name' => 'Again', 'phone' => '0555123456', 'email' => 'a@example.com', 'city' => 'جدة', 'channels' => ['social'], 'terms' => '1'])->assertSessionHasErrors('phone');
    }

    public function test_terms_page_shows_the_platform_rules(): void
    {
        PlatformSetting::put('marketing', ['hold_days' => 21, 'cookie_days' => 45, 'min_payout' => 150] + PlatformSetting::get('marketing'));
        $this->get(route('marketer.terms'))->assertOk()->assertSee('data-marketer-terms', false)->assertSee('21 يومًا')->assertSee('45 يومًا')->assertSee('150 ريال')->assertSee(Plan::current()->label());
        $this->get(route('marketer.login'))->assertSee(route('marketer.join'), false);
    }

    public function test_clicks_stats_statement_and_bank(): void
    {
        PlatformSetting::put('marketing', ['auto_approve' => true] + PlatformSetting::get('marketing'));
        $m = $this->join();
        $this->get(route('marketer.ref', $m->code))->assertRedirect(route('signup'));
        $this->get(route('marketer.ref', $m->code));
        $owner = User::where('email', 'trial@sabeel.test')->first();
        $est = $owner->establishment;
        $est->forceFill(['marketer_id' => $m->id, 'marketer_at' => now()])->save();
        MarketerCommission::create(['marketer_id' => $m->id, 'establishment_id' => $est->id, 'kind' => 'first', 'base' => 1500, 'discount' => 50, 'paid' => 1450, 'amount' => 100, 'status' => 'pending', 'available_at' => now()->addDays(30)]);
        MarketerCommission::create(['marketer_id' => $m->id, 'establishment_id' => $est->id, 'kind' => 'first', 'base' => 500, 'discount' => 0, 'paid' => 500, 'amount' => 30, 'status' => 'reversed', 'available_at' => now(), 'reversed_at' => now()]);

        $this->assertSame(['clicks' => 2, 'signups' => 1, 'paying' => 1, 'conversion' => 50.0, 'signup_rate' => 100.0], Marketing::stats($m));
        $short = \App\Http\Controllers\MarketerPortalController::short($est->name);
        $this->get(route('marketer.home'))->assertOk()->assertSee($short)->assertSee('تُستحق بعد انتهاء مدة الاسترداد')->assertSee('استرد المتجر اشتراكه');

        $csv = $this->get(route('marketer.statement'))->assertOk()->streamedContent();
        $this->assertStringContainsString('أُلغيت: استرد المتجر اشتراكه خلال مدة الاسترداد', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);

        $this->post(route('marketer.bank'), ['iban' => 'SA12', 'holder' => 'Nora'])->assertSessionHasErrors('iban');
        $this->post(route('marketer.bank'), ['iban' => 'SA03 8000 0000 6080 1016 7519', 'holder' => 'Nora Saleh'])->assertRedirect(route('marketer.home'));
        $this->assertSame('SA0380000000608010167519', $m->fresh()->iban);

        $this->post(route('marketer.logout'));
        $this->get(route('marketer.statement'))->assertForbidden();
    }

    public function test_no_commission_on_own_store_by_email_or_cr_and_custom_rate(): void
    {
        $owner = User::where('email', 'trial@sabeel.test')->first();
        $est = $owner->establishment;
        $est->forceFill(['cr_number' => '1010123456'])->save();
        $m = Marketer::create(['name' => 'Mona', 'phone' => '0555777000', 'email' => strtoupper($owner->email), 'code' => 'MONA1', 'status' => 'approved']);
        $this->assertTrue(Marketing::ownStore($est, $m));
        $m->update(['email' => 'other@example.com', 'cr_number' => '1010123456']);
        $this->assertTrue(Marketing::ownStore($est->fresh(), $m));
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => 'MONA1'])->assertSessionHasErrors('marketer_code');
        $m->update(['cr_number' => null]);
        $this->assertFalse(Marketing::ownStore($est->fresh(), $m));

        // النسبة الخاصة بالمسوّق تتقدم على نسب المنصة (من الأدمن)
        $this->actingAs($this->admin(), 'platform')->put(route('admin.marketers.update', $m), ['name' => 'Mona', 'phone' => '0555777000', 'commission_type' => 'pct', 'commission' => 150])->assertSessionHasErrors('commission');
        $this->put(route('admin.marketers.update', $m), ['name' => 'Mona', 'phone' => '0555777000', 'commission_type' => 'fixed', 'commission' => 250])->assertSessionHasNoErrors();
        $this->assertSame(['fixed', 250.0, 'MONA1'], [$m->fresh()->commission_type, $m->fresh()->commission, $m->fresh()->code]);
        $est->forceFill(['marketer_id' => $m->id])->save();
        $q = Marketing::quote($est->fresh(), Plan::current()->id, 'yearly', 1500);
        $this->assertSame(250.0, $q['commission']);
        $this->get(route('admin.marketers.show', $m))->assertOk()->assertSee('250.00');
    }
}
