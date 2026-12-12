<?php

namespace Tests\Feature;

use App\Models\Marketer;
use App\Models\MarketerCommission;
use App\Models\MarketerPayout;
use App\Models\OnlinePayment;
use App\Models\Plan;
use App\Models\PlatformAdmin;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Platform\Marketing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** التسويق بالعمولة للمنصة (TAS-2975): الرمز والرابط، والخصم والعمولة، والتعليق والاسترداد، والسحب، والبوابة */
class PlatformMarketingTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        Cache::flush();
        $this->plan = Plan::current();
        $this->plan->update(['price_yearly' => 1500]);
        config([
            'hyperpay.mode' => 'test', 'hyperpay.token' => 'test-token', 'hyperpay.webhook_secret' => str_repeat('0A', 32),
            'hyperpay.entities' => ['mada' => 'ENT-MADA', 'card' => 'ENT-CARD', 'applepay' => 'ENT-APPLE'],
        ]);
        Notification::fake();
        Http::fake(function (HttpRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                $r->method() === 'POST' && $path === '/v1/checkouts' => Http::response(['id' => 'CHK'.substr(md5($r['merchantTransactionId']), 0, 10), 'result' => ['code' => '000.200.100'], 'integrity' => 'sha384-abc']),
                $r->method() === 'GET' && str_starts_with($path, '/v1/checkouts/') => Http::response([
                    'id' => 'PAY-1', 'paymentType' => 'DB', 'paymentBrand' => 'VISA', 'amount' => number_format((float) OnlinePayment::query()->latest('id')->value('amount'), 2, '.', ''), 'currency' => 'SAR',
                    'result' => ['code' => '000.100.110', 'description' => 'ok'], 'merchantTransactionId' => OnlinePayment::query()->latest('id')->value('merchant_reference'),
                ]),
                default => Http::response([], 404),
            };
        });
    }

    private function admin(): PlatformAdmin
    {
        return PlatformAdmin::where('email', 'platform@sabeel.test')->first();
    }

    private function owner(): User
    {
        return User::where('email', 'trial@sabeel.test')->first();
    }

    private function marketer(array $over = []): Marketer
    {
        $this->actingAs($this->admin(), 'platform')->post(route('admin.marketers.store'), $over + ['name' => 'Sami Ali', 'phone' => '0555000111', 'iban' => 'SA03 8000 0000 6080 1016 7519'])->assertSessionHasNoErrors();

        return Marketer::latest('id')->first();
    }

    private function payOnline(string $cycle = 'yearly'): OnlinePayment
    {
        $this->actingAs($this->owner())->post(route('subscription.pay'), ['purpose' => 'subscription', 'plan_id' => $this->plan->id, 'cycle' => $cycle, 'method' => 'card'])->assertSessionHasNoErrors();
        $p = OnlinePayment::query()->latest('id')->first();
        $this->get("/settings/subscription/pay/{$p->public_id}/result?id={$p->checkout_id}&resourcePath=/v1/checkouts/{$p->checkout_id}/payment")->assertOk();

        return $p->fresh();
    }

    public function test_link_then_signup_attributes_the_store_and_online_payment_splits_hassans_example(): void
    {
        $m = $this->marketer();
        $this->assertSame(['SAMI', '0555000111'], [substr($m->code, 0, 4), $m->phone]);

        // الرابط يحفظ الرمز في كوكي ثم يفتح التسجيل
        $this->get(route('marketer.ref', $m->code))->assertRedirect(route('signup'))->assertCookie(Marketing::COOKIE, $m->code);

        // صاحب المتجر يكتب الرمز في صفحة الاشتراك قبل أول دفعة
        $est = $this->owner()->establishment;
        $this->actingAs($this->owner())->post(route('subscription.marketer'), ['marketer_code' => 'nope'])->assertSessionHasErrors('marketer_code');
        $this->post(route('subscription.marketer'), ['marketer_code' => strtolower($m->code)])->assertSessionHasNoErrors();
        $this->assertSame($m->id, $est->fresh()->marketer_id);
        $this->get(route('subscription.show'))->assertOk()->assertSee('data-marketer-applied', false)->assertSee('1,450.00')->assertSee('خصم المسوّق 50.00');

        $p = $this->payOnline();
        $this->assertSame(['paid', '1450.00', '1500.00', '50.00', $m->id], [$p->status, $p->amount, $p->list_amount, $p->discount, $p->marketer_id]);
        $sp = SubscriptionPayment::findOrFail($p->subscription_payment_id);
        $this->assertSame(['1450.00', '50.00'], [$sp->amount, $sp->discount]);
        $c = MarketerCommission::firstOrFail();
        $this->assertSame(['first', '1500.00', '50.00', '1450.00', '100.00', 'pending'], [$c->kind, $c->base, $c->discount, $c->paid, $c->amount, $c->state()]);
        $this->assertTrue($c->available_at->isFuture());
        $this->get(route('subscription.show'))->assertSee('بعد خصم المسوّق 50.00');

        // التجديد بالإعداد الافتراضي (أول اشتراك فقط): بلا خصم ولا عمولة
        $this->assertNull(Marketing::quote($est->fresh(), $this->plan->id, 'yearly', 1500));
        // الرمز لا يُغيَّر بعد الدفع
        $this->post(route('subscription.marketer'), ['marketer_code' => $m->code])->assertSessionHasErrors('marketer_code');
    }

    public function test_protections_self_use_limit_expiry_and_inactive(): void
    {
        $owner = $this->owner();
        $self = $this->marketer(['phone' => $owner->phone ?: '0500000001', 'name' => 'Owner Self']);
        if (! $owner->phone) {
            $owner->forceFill(['phone' => '0500000001'])->save();
        }
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => $self->code])->assertSessionHasErrors('marketer_code');

        $expired = $this->marketer(['phone' => '0555000222', 'name' => 'Old', 'expires_on' => now()->subDay()->toDateString()]);
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => $expired->code])->assertSessionHasErrors('marketer_code');

        $limited = $this->marketer(['phone' => '0555000333', 'name' => 'Limited', 'max_uses' => 1]);
        \App\Models\Establishment::whereKeyNot($owner->establishment_id)->first()->forceFill(['marketer_id' => $limited->id])->save();
        $this->assertFalse(Marketing::usable($limited->fresh()));
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => $limited->code])->assertSessionHasErrors('marketer_code');

        $ok = $this->marketer(['phone' => '0555000444', 'name' => 'Good']);
        $this->actingAs($this->admin(), 'platform')->post(route('admin.marketers.toggle', $ok))->assertRedirect();
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => $ok->code])->assertSessionHasErrors('marketer_code');
        $this->actingAs($this->admin(), 'platform')->post(route('admin.marketers.toggle', $ok));
        $this->actingAs($owner)->post(route('subscription.marketer'), ['marketer_code' => $ok->code])->assertSessionHasNoErrors();
    }

    public function test_manual_payment_hold_payout_and_refund_reversal(): void
    {
        $m = $this->marketer();
        $est = $this->owner()->establishment;
        Marketing::attach($est, $m->code);
        // المشرف يسجّل تحويلًا بنكيًا بالمبلغ بعد الخصم
        $this->actingAs($this->admin(), 'platform')->get(route('admin.stores.show', $est))->assertOk()->assertSee('data-marketer-hint', false);
        $this->post(route('admin.stores.payment', $est), ['plan_id' => $this->plan->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => 1450, 'method' => 'transfer', 'reference' => 'T-1'])->assertSessionHasNoErrors();
        $c = MarketerCommission::firstOrFail();
        $this->assertSame(['100.00', '50.00'], [$c->amount, $c->discount]);

        // قبل انتهاء التعليق لا يُسحب شيء
        $this->assertSame(0.0, Marketing::balances($m)['available']);
        $this->expectsValidation(fn () => Marketing::requestPayout($m));
        $c->update(['available_at' => now()->subMinute()]);
        $this->assertSame(100.0, Marketing::balances($m)['available']);

        $payout = Marketing::requestPayout($m);
        $this->assertSame(['pending', '100.00', 'SA0380000000608010167519'], [$payout->status, $payout->amount, $payout->iban]);
        $this->assertSame(100.0, Marketing::balances($m)['requested']);
        $this->actingAs($this->admin(), 'platform')->get(route('admin.marketers.index', ['tab' => 'payouts']))->assertOk()->assertSee('SA03 8000');
        $this->post(route('admin.marketers.payouts.pay', $payout), ['reference' => ''])->assertSessionHasErrors('reference');
        $this->put(route('admin.marketers.payouts.pay', $payout), ['reference' => 'TRX-77'])->assertSessionHasNoErrors();
        $this->assertSame(['paid', 'TRX-77'], [$payout->fresh()->status, $payout->fresh()->reference]);
        $this->assertSame(100.0, Marketing::balances($m)['paid']);

        // استرداد الاشتراك بعد صرف العمولة: تُخصم من رصيده القادم
        $sub = $est->subscription->fresh();
        $sub->update(['cancel_requested_at' => now(), 'cancel_refund' => true, 'cancel_reason' => 'x']);
        $this->post(route('admin.stores.refund', $est), ['amount' => 1450, 'reference' => 'R-1'])->assertSessionHasNoErrors();
        $rev = MarketerCommission::where('kind', 'reversal')->firstOrFail();
        $this->assertSame('-100.00', $rev->amount);
        $this->assertSame(-100.0, Marketing::balances($m)['available']);

        $r = Marketing::report()->firstWhere('marketer.id', $m->id);
        $this->assertSame([1450.0, 0.0, 100.0], [$r->sales, $r->earned, $r->paid]);
    }

    public function test_refund_before_payout_cancels_pending_commission_and_rejected_payout_returns_it(): void
    {
        $m = $this->marketer();
        $est = $this->owner()->establishment;
        Marketing::attach($est, $m->code);
        $this->payOnline();
        $c = MarketerCommission::firstOrFail();
        $c->update(['available_at' => now()->subMinute()]);
        $payout = Marketing::requestPayout($m);
        $this->actingAs($this->admin(), 'platform')->post(route('admin.marketers.payouts.reject', $payout), ['reason' => 'الآيبان غير صحيح'])->assertSessionHasNoErrors();
        $this->assertNull($c->fresh()->marketer_payout_id);
        $this->assertSame(100.0, Marketing::balances($m)['available']);

        $payout = Marketing::requestPayout($m);
        Marketing::reverseFor($est);
        $this->assertSame('reversed', $c->fresh()->status);
        $this->assertSame('0.00', $payout->fresh()->amount);
        $this->assertSame(0.0, Marketing::balances($m)['available']);
    }

    public function test_rates_per_plan_and_cycle_and_renewal_period(): void
    {
        $this->actingAs($this->admin(), 'platform')->put(route('admin.marketers.settings'), [
            'on' => 1, 'discount_type' => 'pct', 'discount' => 5, 'commission_type' => 'pct', 'commission' => 10,
            'renewals' => 'period', 'renewal_months' => 12, 'hold_days' => 14, 'cookie_days' => 30, 'min_payout' => 50,
            'rates' => [$this->plan->id => ['yearly' => ['discount' => 100, 'discount_type' => 'fixed', 'commission' => '', 'commission_type' => 'pct'], 'monthly' => ['discount' => '', 'commission' => '']]],
        ])->assertSessionHasNoErrors();
        $s = Marketing::settings();
        $this->assertSame(['fixed', 100.0, 'pct', 10.0], array_values(array_intersect_key(Marketing::rate($this->plan->id, 'yearly'), array_flip(['discount_type', 'discount', 'commission_type', 'commission']))));
        $this->assertArrayNotHasKey('monthly', $s['rates'][$this->plan->id]);
        $this->get(route('admin.marketers.index', ['tab' => 'settings']))->assertOk()->assertSee('1,400.00');
        $this->put(route('admin.marketers.settings'), ['on' => 1, 'discount_type' => 'pct', 'discount' => 150, 'commission_type' => 'pct', 'commission' => 10, 'renewals' => 'first', 'hold_days' => 1, 'cookie_days' => 1, 'min_payout' => 0])->assertSessionHasErrors('discount');

        $m = $this->marketer();
        $est = $this->owner()->establishment;
        Marketing::attach($est, $m->code);
        $q = Marketing::quote($est, $this->plan->id, 'yearly', 1500);
        $this->assertSame(['first', 100.0, 150.0], [$q['kind'], $q['discount'], $q['commission']]);
        $this->payOnline();
        $this->assertSame('renewal', Marketing::quote($est->fresh(), $this->plan->id, 'yearly', 1500)['kind']);
        $this->payOnline();
        $this->assertSame(['first', 'renewal'], MarketerCommission::orderBy('id')->pluck('kind')->all());
        MarketerCommission::where('kind', 'first')->update(['created_at' => now()->subMonths(13)]);
        $this->assertNull(Marketing::quote($est->fresh(), $this->plan->id, 'yearly', 1500));
    }

    public function test_marketer_own_discount_overrides_platform_rate_and_is_charged_online(): void
    {
        // كود VIP لأحمد عريشي (TAS-3201): من يستخدمه يأخذ خصم 15% بدل نسبة المنصة
        $m = $this->marketer(['name' => 'أحمد عريشي', 'phone' => '0555000222', 'code' => 'vip', 'discount' => 15, 'discount_type' => 'pct']);
        $this->assertSame(['VIP', 'pct', 15.0], [$m->code, $m->discount_type, $m->discount]);
        $this->get(route('admin.marketers.show', $m))->assertOk()->assertSee('خصم من يستخدم رمزه')->assertSee('15%');

        $est = $this->owner()->establishment;
        $this->actingAs($this->owner())->post(route('subscription.marketer'), ['marketer_code' => 'vip'])->assertSessionHasNoErrors();
        $this->get(route('subscription.show'))->assertOk()->assertSee('1,275.00')->assertSee('خصم المسوّق 225.00');
        $q = Marketing::quote($est->fresh(), $this->plan->id, 'yearly', 1500);
        $this->assertSame([225.0, 100.0], [$q['discount'], $q['commission']]); // العمولة تبقى من نسب المنصة

        $p = $this->payOnline();
        $this->assertSame(['paid', '1275.00', '1500.00', '225.00'], [$p->status, $p->amount, $p->list_amount, $p->discount]);

        // النسبة لا تتجاوز 100%، والنوع بلا قيمة مرفوض، والفارغ يعيد نسب المنصة
        $this->actingAs($this->admin(), 'platform')->put(route('admin.marketers.update', $m), ['name' => $m->name, 'phone' => $m->phone, 'discount' => 120, 'discount_type' => 'pct'])->assertSessionHasErrors('discount');
        $this->put(route('admin.marketers.update', $m), ['name' => $m->name, 'phone' => $m->phone, 'discount_type' => 'pct'])->assertSessionHasErrors('discount');
        $this->put(route('admin.marketers.update', $m), ['name' => $m->name, 'phone' => $m->phone, 'discount' => 15, 'discount_type' => ''])->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$m->fresh()->discount_type, $m->fresh()->discount]);
        $this->assertSame(['pct', 3.3333], [Marketing::rateFor($m->fresh(), $this->plan->id, 'yearly')['discount_type'], Marketing::rateFor($m->fresh(), $this->plan->id, 'yearly')['discount']]);
    }

    public function test_portal_login_by_phone_code_dashboard_and_payout_request(): void
    {
        $m = $this->marketer();
        $this->get(route('marketer.home'))->assertRedirect(route('marketer.login'));
        $this->post(route('marketer.code'), ['phone' => '0599999999'])->assertRedirect(route('marketer.login'));
        $this->assertFalse(Cache::has('mk-code:0599999999'), 'لا رمز لرقم غير مسجّل');
        Cache::forget('mk-wait:0555000111');
        $this->post(route('marketer.code'), ['phone' => '0555000111'])->assertSessionHas('marketer_debug');
        $code = session('marketer_debug');
        $this->post(route('marketer.verify'), ['phone' => '0555000111', 'code' => $code === '1111' ? '2222' : '1111'])->assertSessionHasErrors('code');
        $this->post(route('marketer.verify'), ['phone' => '0555000111', 'code' => $code])->assertRedirect(route('marketer.home'));
        $this->get(route('marketer.home'))->assertOk()->assertSee($m->code)->assertSee(route('marketer.ref', $m->code))->assertSee('data-marketer-balances', false);

        $est = $this->owner()->establishment;
        Marketing::attach($est, $m->code);
        app(\App\Platform\SubscriptionBilling::class)->record($est->subscription, ['plan_id' => $this->plan->id, 'cycle' => 'yearly', 'periods' => 1, 'amount' => 1450, 'method' => 'transfer']);
        MarketerCommission::query()->update(['available_at' => now()->subMinute()]);
        $this->get(route('marketer.home'))->assertOk()->assertSee($est->name)->assertSee('100.00');
        $this->post(route('marketer.payout'), ['iban' => 'SA12'])->assertSessionHasErrors('iban');
        $this->post(route('marketer.payout'), ['iban' => 'SA0380000000608010167519', 'holder' => 'Sami'])->assertSessionHasNoErrors();
        $this->assertSame(1, MarketerPayout::where('status', 'pending')->count());
        $this->post(route('marketer.payout'), [])->assertSessionHasErrors('payout');

        $this->actingAs($this->admin(), 'platform')->get(route('admin.marketers.show', $m))->assertOk()->assertSee($est->name)->assertSee('100.00');
        $this->get(route('admin.marketers.index'))->assertOk()->assertSee($m->code)->assertSee('1,450.00');
    }

    public function test_signup_after_the_link_attributes_the_new_store(): void
    {
        $m = $this->marketer();
        auth('platform')->logout();
        $this->withCredentials()->withCookie(Marketing::COOKIE, $m->code)->signupStore([
            'store_name' => 'متجر المسوّق', 'owner_name' => 'خالد', 'email' => 'mk@store.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'yearly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertSessionHasNoErrors();
        $est = User::where('email', 'mk@store.test')->firstOrFail()->establishment;
        $this->assertSame($m->id, $est->marketer_id);
        $this->assertNotNull($est->marketer_at);
    }

    private function expectsValidation(\Closure $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a validation error');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertTrue(true);
        }
    }
}
