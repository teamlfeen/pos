<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\BookableService;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\EstablishmentDomain;
use App\Models\GymCheckin;
use App\Models\GymMembership;
use App\Models\GymPlan;
use App\Models\Invoice;
use App\Models\Location;
use App\Models\OnlineOrder;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Plan;
use App\Models\User;
use App\Models\WalletPass;
use App\Platform\DemoAccounts;
use App\Platform\StoreProvisioner;
use App\Services\Bookings;
use App\Services\GymMemberships;
use App\Services\OnlineOrderService;
use App\Services\PaymentAccount;
use App\Support\Addons;
use App\Support\Brand;
use App\Wallet\ApplePass;
use App\Wallet\GoogleWallet;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** النادي الرياضي (TAS-3615): الباقات، والاشتراك والتمديد من نقطة البيع، والمرتجع، والتجميد وفكّه، والتعويض، والدخول بالرمز */
class GymMembershipsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function plan(array $extra = []): GymPlan
    {
        $this->actingAs($this->owner)->post(route('gym.plans.store'), $extra + ['name' => 'شهري', 'name_en' => 'Monthly', 'category' => 'رجال', 'gender' => 'male',
            'period' => 1, 'period_unit' => 'month', 'price' => 300, 'freeze_days' => 10, 'freeze_times' => 2, 'is_active' => 1, 'online' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();

        return GymPlan::latest('id')->firstOrFail();
    }

    private function member(string $name = 'خالد العتيبي'): Party
    {
        return Party::create(['establishment_id' => $this->est->id, 'name' => $name, 'phone' => '05'.random_int(10000000, 99999999), 'is_customer' => true]);
    }

    private function sell(GymPlan $plan, ?Party $party, float $qty = 1)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'party_id' => $party?->id,
            'items' => [['product_id' => $plan->product_id, 'quantity' => $qty]],
            'payments' => [['method' => 'cash', 'amount' => round((float) $plan->price * $qty, 2)]],
        ]);
    }

    private function today(): CarbonImmutable
    {
        return GymMemberships::today();
    }

    public function test_plan_is_a_service_item_and_pos_sale_subscribes_then_extends_in_the_same_category(): void
    {
        $plan = $this->plan();
        $this->assertSame('service', $plan->product->type);
        $this->assertSame(300.0, (float) $plan->product->price);
        $this->assertSame('شهر واحد', $plan->periodLabel());
        $this->assertSame(['زيارة واحدة', '10 زيارات', '11 زيارة', '3 أشهر'], [GymPlan::countLabel(1, 'visit'), GymPlan::countLabel(10, 'visit'), GymPlan::countLabel(11, 'visit'), GymPlan::countLabel(3, 'month')]);

        $party = $this->member();
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->assertSame('pos', $m->source);
        $this->assertSame($this->today()->toDateString(), $m->starts_on->toDateString());
        $this->assertSame($plan->endFrom($this->today())->toDateString(), $m->ends_on->toDateString());
        $this->assertSame('active', $m->state());
        $this->assertSame(10, $m->freeze_days_total);
        $this->assertSame(10, strlen($m->number));

        // باقة ربع سنوية من الفئة نفسها: تمديد للعضوية نفسها بعد نهايتها، لا عضوية جديدة
        $quarter = $this->plan(['name' => 'ربع سنوي', 'period' => 3, 'price' => 800, 'freeze_days' => 15]);
        $end = CarbonImmutable::parse($m->ends_on->toDateString());
        $this->sell($quarter, $party)->assertCreated();
        $this->assertSame(1, GymMembership::where('party_id', $party->id)->count());
        $m->refresh();
        $this->assertSame($quarter->endFrom($end->addDay())->toDateString(), $m->ends_on->toDateString());
        $this->assertSame($quarter->id, $m->gym_plan_id);
        $this->assertSame(25, $m->freeze_days_total);
        $this->assertSame(['extended', 'created'], $m->logs()->pluck('action')->all());

        // فئة أخرى (نساء): عضوية مستقلة
        $women = $this->plan(['name' => 'شهري', 'category' => 'نساء', 'gender' => 'female']);
        $this->sell($women, $party)->assertCreated();
        $this->assertSame(2, GymMembership::where('party_id', $party->id)->count());
    }

    public function test_sale_without_a_customer_is_refused_and_return_cancels_or_reverses_the_extension(): void
    {
        $plan = $this->plan();
        $this->sell($plan, null)->assertUnprocessable()->assertJsonValidationErrors('party_id');
        $this->assertSame(0, GymMembership::count());

        $party = $this->member();
        $first = Invoice::findOrFail($this->sell($plan, $party)->assertCreated()->json('id'));
        $m = GymMembership::where('party_id', $party->id)->sole();
        $endAfterFirst = $m->ends_on->toDateString();
        $second = Invoice::findOrFail($this->sell($plan, $party)->assertCreated()->json('id'));
        $this->assertNotSame($endAfterFirst, $m->fresh()->ends_on->toDateString());

        // مرتجع التمديد: تعود النهاية كما كانت، والعضوية تبقى
        $this->actingAs($this->owner)->post(route('invoices.returns', $second), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $second->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($endAfterFirst, $m->fresh()->ends_on->toDateString());
        $this->assertSame('active', $m->fresh()->status);

        // مرتجع الاشتراك الأول: تُلغى العضوية
        $this->actingAs($this->owner)->post(route('invoices.returns', $first), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $first->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $m->fresh()->state());
    }

    public function test_freeze_pushes_the_end_respects_the_balance_and_early_unfreeze_returns_unused_days(): void
    {
        $plan = $this->plan(['freeze_days' => 10, 'freeze_times' => 1]);
        $party = $this->member();
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $end = CarbonImmutable::parse($m->ends_on->toDateString());

        // أكثر من الرصيد مرفوض
        $this->actingAs($this->owner)->post(route('gym.freeze', $m), ['from' => $this->today()->toDateString(), 'days' => 11])->assertSessionHasErrors('days');
        $this->actingAs($this->owner)->post(route('gym.freeze', $m), ['from' => $this->today()->toDateString(), 'days' => 7])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame('frozen', $m->state());
        $this->assertSame($end->addDays(7)->toDateString(), $m->ends_on->toDateString());
        $this->assertSame(3, $m->freezeDaysLeft());

        // الدخول مرفوض أثناء التجميد
        $c = app(GymMemberships::class)->checkin($this->est, GymMemberships::qrPayload($m), null, $this->owner);
        $this->assertFalse($c->allowed);
        $this->assertSame('frozen', $c->reason);

        // بعد يومين يفك التجميد: تعود خمسة أيام (اليوم الثالث حتى السابع)
        CarbonImmutable::setTestNow(now()->addDays(2));
        $this->actingAs($this->owner)->post(route('gym.unfreeze', $m))->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame('active', $m->state());
        $this->assertSame($end->addDays(2)->toDateString(), $m->ends_on->toDateString());
        $this->assertSame(2, $m->freeze_days_used);
        // مرة التجميد الوحيدة استُخدمت
        $this->actingAs($this->owner)->post(route('gym.freeze', $m), ['from' => GymMemberships::today()->toDateString(), 'days' => 1])->assertSessionHasErrors('days');
        // والإدارة تتجاوز الرصيد
        $this->actingAs($this->owner)->post(route('gym.freeze', $m), ['from' => GymMemberships::today()->toDateString(), 'days' => 1, 'override' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['frozen', 'unfrozen', 'frozen', 'created'], $m->logs()->pluck('action')->all());
    }

    public function test_compensation_cancel_and_reactivate_are_logged_with_the_user(): void
    {
        $plan = $this->plan();
        $party = $this->member();
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $end = CarbonImmutable::parse($m->ends_on->toDateString());

        $this->actingAs($this->owner)->post(route('gym.compensate', $m), ['days' => 3])->assertSessionHasErrors('note');
        $this->actingAs($this->owner)->post(route('gym.compensate', $m), ['days' => 3, 'note' => 'صيانة المسبح'])->assertSessionHasNoErrors();
        $this->assertSame($end->addDays(3)->toDateString(), $m->fresh()->ends_on->toDateString());
        $log = $m->logs()->first();
        $this->assertSame(['compensated', 3, $this->owner->id, 'صيانة المسبح'], [$log->action, $log->days, $log->user_id, $log->note]);

        $this->actingAs($this->owner)->post(route('gym.cancel', $m), ['reason' => 'طلب المشترك'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $m->fresh()->state());
        $this->actingAs($this->owner)->post(route('gym.reactivate', $m))->assertSessionHasNoErrors();
        $this->assertSame('active', $m->fresh()->state());
    }

    public function test_reception_scan_accepts_the_rotating_code_counts_one_visit_a_day_and_refuses_bad_states(): void
    {
        $plan = $this->plan(['visits' => 2]);
        $party = $this->member('نورة السبيعي');
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();

        $this->actingAs($this->owner)->get(route('gym.reception'))->assertOk()->assertSee(__('الاستقبال والدخول'));
        $ok = $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => GymMemberships::qrPayload($m)])->assertOk();
        $ok->assertJson(['allowed' => true, 'counted' => true, 'member' => ['name' => 'نورة السبيعي', 'number' => $m->number]]);
        // دخول ثانٍ في اليوم نفسه مسموح ولا يُحسب زيارة
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $m->number])->assertJson(['allowed' => true, 'counted' => false]);
        $this->assertSame(1, $m->fresh()->visits_used);

        // رمز قديم (قبل 5 دقائق) مرفوض: لقطة شاشة لا تصلح
        $old = GymMemberships::qrPayload($m, time() - 300);
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $old])->assertJson(['allowed' => false]);
        $this->assertSame('code', GymCheckin::latest('id')->first()->reason);

        // الرقم الثابت يُرفض إذا أوقفته الإعدادات
        $this->actingAs($this->owner)->put(route('gym.settings'), ['member_freeze' => 1, 'online' => 1])->assertSessionHasNoErrors();
        // وصار الرقم بحثًا: يظهر المشترك ليختاره الموظف، ولا يدخل وحده
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $m->number])->assertJsonPath('matches.0.number', $m->number)->assertJsonMissingPath('allowed');

        // اليوم التالي: الزيارة الثانية، ثم استُنفد الرصيد
        CarbonImmutable::setTestNow(now()->addDay());
        $this->travel(1)->days();
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => GymMemberships::qrPayload($m)])->assertJson(['allowed' => true, 'counted' => true]);
        $this->assertSame('exhausted', $m->fresh()->state());
        $this->travel(1)->days();
        CarbonImmutable::setTestNow(now());
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => GymMemberships::qrPayload($m)])->assertJson(['allowed' => false]);

        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => '1234567890'])->assertExactJson(['matches' => []]);
    }

    public function test_reception_finds_a_member_by_name_mobile_national_id_or_number_and_checks_in_the_chosen_one(): void
    {
        $plan = $this->plan();
        $party = $this->member('ريم القحطاني');
        $party->forceFill(['phone' => '0551234567', 'national_id' => '1098765432'])->save();
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->sell($plan, $this->member('ريم الشهري'))->assertCreated();

        // الجوال بأي صيغة، ورقم الهوية، وجزء من الاسم: لا يُسجَّل شيء حتى يختار الموظف
        foreach (['0551234567', '+966 55 123 4567', '551234567', '1098765432', 'القحطاني'] as $q) {
            $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $q])->assertOk()
                ->assertJsonCount(1, 'matches')->assertJsonPath('matches.0.name', 'ريم القحطاني');
        }
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => 'ريم'])->assertJsonCount(2, 'matches');
        $this->assertSame(0, GymCheckin::count());

        // رقم العضوية كاملًا مع الرقم الثابت المفعّل يُدخل مباشرة كما كان
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $m->number])->assertJson(['allowed' => true, 'counted' => true]);

        // الدخول من نتيجة البحث
        $url = $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => 'القحطاني'])->json('matches.0.checkin');
        $this->actingAs($this->owner)->postJson($url)->assertOk()->assertJson(['allowed' => true, 'counted' => false, 'member' => ['number' => $m->number]]);
        $this->assertSame(2, GymCheckin::where('gym_membership_id', $m->id)->count());
    }

    public function test_branch_limited_plan_refuses_other_branches_and_expired_membership_is_refused(): void
    {
        $main = Branch::where('establishment_id', $this->est->id)->orderBy('id')->firstOrFail();
        $other = Branch::create(['establishment_id' => $this->est->id, 'name' => 'فرع الشمال', 'code' => 'N'.random_int(100, 999)]);
        $plan = $this->plan(['branch_ids' => [$main->id]]);
        $party = $this->member();
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();

        $gym = app(GymMemberships::class);
        $this->assertTrue($gym->checkin($this->est, GymMemberships::qrPayload($m), $main->id, $this->owner)->allowed);
        $c = $gym->checkin($this->est, GymMemberships::qrPayload($m), $other->id, $this->owner);
        $this->assertSame([false, 'branch'], [$c->allowed, $c->reason]);

        $m->update(['ends_on' => $this->today()->subDay()->toDateString()]);
        $c = $gym->checkin($this->est, $m->number, $main->id, $this->owner);
        $this->assertSame([false, 'expired'], [$c->allowed, $c->reason]);

        // شراء باقة بعد الانتهاء: يبدأ من اليوم برصيد جديد
        $this->sell($plan, $party)->assertCreated();
        $m->refresh();
        $this->assertSame($this->today()->toDateString(), $m->starts_on->toDateString());
        $this->assertSame('active', $m->state());
    }

    public function test_manual_member_pages_and_scoping(): void
    {
        $plan = $this->plan();
        $party = $this->member();
        $this->actingAs($this->owner)->post(route('gym.store'), ['party_id' => $party->id, 'plan' => $plan->public_id,
            'starts_on' => $this->today()->subDays(10)->toDateString(), 'note' => 'منقول من النظام السابق'])->assertRedirect()->assertSessionHasNoErrors();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->assertSame('manual', $m->source);
        $this->assertSame($this->today()->subDays(10)->toDateString(), $m->starts_on->toDateString());

        $this->actingAs($this->owner)->get(route('gym.index'))->assertOk()->assertSee($party->name);
        $this->actingAs($this->owner)->get(route('gym.index', ['q' => $m->number]))->assertOk()->assertSee($party->name);
        $this->actingAs($this->owner)->get(route('gym.show', $m))->assertOk()->assertSee($m->number)->assertSee('منقول من النظام السابق');
        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()->assertSee('شهري');
        $this->actingAs($this->owner)->post(route('gym.checkin', $m))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->get(route('gym.checkins'))->assertOk()->assertSee($party->name);

        // منشأة أخرى لا ترى العضوية ولا يقبل استقبالها رقمها
        $intruder = User::where('establishment_id', '!=', $this->est->id)->get()->first(fn ($u) => $u->can('settings'));
        $this->assertNotNull($intruder);
        Addons::enableFor($intruder->establishment, 'gym');
        $this->actingAs($intruder)->get(route('gym.show', $m))->assertNotFound();
        $this->actingAs($intruder)->post(route('gym.freeze', $m), ['from' => $this->today()->toDateString(), 'days' => 1])->assertNotFound();
        $this->actingAs($intruder)->postJson(route('gym.scan'), ['code' => $m->number])->assertExactJson(['matches' => []]);
        $this->actingAs($intruder)->postJson(route('gym.reception.checkin', $m))->assertNotFound();
    }

    public function test_member_portal_shows_the_rotating_code_and_lets_the_member_freeze_within_the_allowance(): void
    {
        $plan = $this->plan(['freeze_days' => 5, 'freeze_times' => 1]);
        $this->plan(['name' => 'سنوي', 'period' => 1, 'period_unit' => 'year', 'price' => 2400]);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'gym-club', 'name' => 'نادي القوة', 'is_active' => true, 'pickup' => true]);
        auth()->logout();

        // بلا دخول: إلى صفحة الدخول ثم العودة إلى العضوية
        $this->get(route('store.membership', ['gym-club'], false))->assertRedirect();
        $code = $this->postJson(route('store.login.code', ['gym-club'], false), ['phone' => '0554443322'])->assertOk()->json('debug_code');
        $this->postJson(route('store.login.verify', ['gym-club'], false), ['phone' => '0554443322', 'code' => $code])->assertOk();
        $this->postJson(route('store.login.name', ['gym-club'], false), ['name' => 'ريم القحطاني', 'email' => 'reem@example.com'])->assertOk();
        $party = Party::where('establishment_id', $this->est->id)->where('phone', '0554443322')->firstOrFail();

        // بلا عضوية: الباقات للاشتراك
        $this->get(route('store.membership', ['gym-club'], false))->assertOk()->assertSee(__('لا عضوية بعد'))->assertSee('سنوي')->assertSee(__('اشترك'));

        $m = app(GymMemberships::class)->subscribe($plan, $party, ['source' => 'pos'], $this->owner);
        $this->get(route('store.membership', ['gym-club'], false))->assertOk()->assertSee($m->number)->assertSee(__('مدّد'))->assertSee(__('تجميد العضوية'));
        $qr = $this->getJson(route('store.membership.code', ['gym-club', $m->public_id], false))->assertOk()->assertJson(['state' => 'active'])->json();
        $this->assertStringContainsString('<svg', $qr['svg']);
        $this->assertTrue($qr['expires_in'] >= 1 && $qr['expires_in'] <= 30);

        // بطاقة المحفظة: رقم العضوية للاستقبال، والباقة والنهاية
        $pass = WalletPass::where('gym_membership_id', $m->id)->sole();
        $c = $pass->content();
        $this->assertSame(['gym', $m->number, 'ريم القحطاني'], [$c['kind'], $c['code'], $c['holder']]);
        $this->assertStringContainsString('/membership', $pass->publicUrl());
        $apple = ApplePass::json($pass);
        $this->assertSame($m->number, $apple['barcodes'][0]['message'] ?? $apple['barcode']['message'] ?? null);
        $google = GoogleWallet::objectBody($pass);
        $this->assertSame([$m->number, 'ريم القحطاني'], [$google['accountId'], $google['accountName']]);
        $this->assertArrayHasKey('programName', GoogleWallet::classBody($pass));

        // التجميد من البوابة في حدود الرصيد، ويُسجَّل باسم المشترك
        $this->post(route('store.membership.freeze', ['gym-club', $m->public_id], false), ['from' => $this->today()->toDateString(), 'days' => 6])->assertSessionHasErrors('days');
        $this->post(route('store.membership.freeze', ['gym-club', $m->public_id], false), ['from' => $this->today()->toDateString(), 'days' => 3])->assertSessionHasNoErrors();
        $this->assertSame('frozen', $m->fresh()->state());
        $this->assertSame('member', $m->logs()->first()->by);
        $this->post(route('store.membership.unfreeze', ['gym-club', $m->public_id], false))->assertSessionHasNoErrors();
        $this->assertSame('active', $m->fresh()->state());

        // عضوية مشترك آخر لا تُفتح
        $otherM = app(GymMemberships::class)->subscribe($plan, $this->member('آخر'), [], $this->owner);
        $this->getJson(route('store.membership.code', ['gym-club', $otherM->public_id], false))->assertNotFound();

        // إيقاف التجميد من البوابة في الإعدادات
        $this->est->update(['settings' => ['gym' => ['static_number' => true, 'member_freeze' => false, 'online' => true]] + (array) $this->est->settings]);
        $this->post(route('store.membership.freeze', ['gym-club', $m->public_id], false), ['from' => $this->today()->toDateString(), 'days' => 1])->assertForbidden();
    }

    public function test_member_portal_lives_on_the_fit_host_and_keeps_the_member_session_there(): void
    {
        config(['app.url' => 'https://pos.lfeen.com', 'brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'fit' => 'fit.lfeen.com']]);
        $at = ['establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id, 'is_active' => true, 'pickup' => true, 'require_login' => false];
        // متجر النادي (إن وُجد) مستقل عن البوابة (TAS-3618)
        OnlineStore::create($at + ['slug' => 'gym-shop', 'name' => 'متجر القوة']);
        OnlineStore::create($at + ['slug' => 'gym-club', 'name' => 'نادي القوة', 'gym_portal' => true]);
        $plan = $this->plan(['description' => 'دخول غير محدود']); // للنادي بوابة، فلا تُنشأ أخرى
        $this->assertSame(2, OnlineStore::where('establishment_id', $this->est->id)->count());
        $this->assertSame('https://fit.lfeen.com/gym-club', GymMemberships::portalUrl($this->est));
        // المالك يرى الرابط في صفحة الباقات، ولا يرى البوابة بين متاجره
        $this->actingAs($this->owner)->get('https://pos.lfeen.com'.route('gym.plans', [], false))->assertOk()->assertSee(__('بوابة المشتركين'))->assertSee('https://fit.lfeen.com/gym-club');
        $this->actingAs($this->owner)->get('https://pos.lfeen.com'.route('online-stores.index', [], false))->assertOk()->assertSee('متجر القوة')->assertDontSee('نادي القوة');
        auth()->logout();

        // الزائر: صفحة البوابة نفسها، بالباقات ودخول المشتركين، بلا سلة ولا تسوق
        $guest = $this->get('https://fit.lfeen.com/gym-club')->assertOk()->assertSee('data-fit-header', false)->assertSee(__('دخول المشتركين'))
            ->assertSee('شهري')->assertSee('دخول غير محدود')->assertDontSee('data-cart-link', false)->assertDontSee('data-store-header', false)->getContent();
        $this->assertStringContainsString('https://fit.lfeen.com/gym-club/membership/join/'.$plan->public_id, $guest);
        $this->get('https://fit.lfeen.com/gym-club/membership/join/'.$plan->public_id)->assertRedirect();
        $code = $this->postJson('https://fit.lfeen.com'.route('store.login.code', ['gym-club'], false), ['phone' => '0554443323'])->assertOk()->json('debug_code');
        $this->postJson('https://fit.lfeen.com'.route('store.login.verify', ['gym-club'], false), ['phone' => '0554443323', 'code' => $code])->assertOk();
        $this->postJson('https://fit.lfeen.com'.route('store.login.name', ['gym-club'], false), ['name' => 'سارة الدوسري', 'email' => 'sara@example.com'])->assertOk();
        $m = app(GymMemberships::class)->subscribe($plan, Party::where('establishment_id', $this->est->id)->where('phone', '0554443323')->firstOrFail(), ['source' => 'pos'], $this->owner);

        // العضوية ورمزها المتجدد وروابط الصفحة كلها على نطاق النادي
        $page = $this->get('https://fit.lfeen.com/gym-club')->assertOk()->assertSee($m->number)->assertSee('data-fit-tabs', false)->getContent();
        $this->assertStringContainsString('https://fit.lfeen.com/gym-club/membership/'.$m->public_id.'/code', $page);
        $this->getJson("https://fit.lfeen.com/gym-club/membership/{$m->public_id}/code")->assertOk()->assertJson(['state' => 'active']);
        $this->post("https://fit.lfeen.com/gym-club/membership/{$m->public_id}/freeze", ['from' => $this->today()->toDateString(), 'days' => 2])->assertSessionHasNoErrors();
        // لا واجهة متجر للبوابة، والرابط الطويل يعمل أيضًا
        $this->get('https://fit.lfeen.com/gym-club/store')->assertRedirect('https://fit.lfeen.com/gym-club');
        $this->get('https://fit.lfeen.com/s/gym-club/membership')->assertOk();
        $this->get('https://fit.lfeen.com/no-such-club')->assertRedirect('https://pos.lfeen.com/no-such-club');
        // البوابة لا تفتح على نطاق المتجر: كل صفحاتها إلى fit، و«عضويتي» في متجر النادي إلى البوابة، وبقية المتجر تبقى عليه
        $this->get('https://store.lfeen.com/gym-club')->assertStatus(301)->assertRedirect('https://fit.lfeen.com/gym-club');
        $this->get('https://store.lfeen.com/s/gym-club/membership?x=1')->assertStatus(301)->assertRedirect('https://fit.lfeen.com/gym-club?x=1');
        $this->get('https://store.lfeen.com/gym-club/orders')->assertStatus(301)->assertRedirect('https://fit.lfeen.com/gym-club/orders');
        $this->get('https://store.lfeen.com/gym-shop/membership')->assertStatus(301)->assertRedirect('https://fit.lfeen.com/gym-club');
        $this->get('https://store.lfeen.com/gym-shop')->assertOk();
        // بطاقة المحفظة تفتح البوابة على نطاق النادي
        $this->assertSame('https://fit.lfeen.com/gym-club', WalletPass::where('gym_membership_id', $m->id)->sole()->publicUrl());
        $this->assertSame('/gym-club/store?x=1', Brand::shortPath('fit', '/s/gym-club?x=1'));
        $this->assertSame('/gym-club?next=membership', Brand::shortPath('fit', '/s/gym-club/membership?next=membership'));

        // النادي الذي له نطاق خاص يبقى على نطاقه
        EstablishmentDomain::create(['establishment_id' => $this->est->id, 'purpose' => 'store', 'domain' => 'club.example.com', 'verified_at' => now()]);
        $this->assertSame('https://club.example.com/s/gym-club/membership', GymMemberships::portalUrl($this->est->fresh()));
        $this->get('https://store.lfeen.com/gym-shop/membership')->assertOk();
    }

    public function test_new_gym_gets_its_member_portal_without_creating_a_store(): void
    {
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'fit' => 'fit.lfeen.com']]);
        $gym = fn (string $email) => app(StoreProvisioner::class)->create(['store_name' => 'نادي القمة', 'store_name_other' => 'Summit Gym', 'owner_name' => 'ماجد',
            'email' => $email, 'password' => 'Secret123', 'business_kind' => 'gym'], Plan::firstOrFail())->establishment;

        $est = $gym('summit@x.test');
        $store = OnlineStore::where('establishment_id', $est->id)->sole();
        $this->assertSame(['summit-gym', true, false, true], [$store->slug, $store->is_active, $store->payment_only, $store->gym_portal]);
        $this->assertSame('https://fit.lfeen.com/summit-gym', GymMemberships::portalUrl($est));
        // الاسم نفسه لنادٍ آخر يأخذ رابطًا مختلفًا، وغير النادي لا يُنشأ له متجر
        $this->assertSame('summit-gym-2', OnlineStore::where('establishment_id', $gym('summit2@x.test')->id)->value('slug'));
        $shop = app(StoreProvisioner::class)->create(['store_name' => 'بقالة', 'owner_name' => 'م', 'email' => 'shop@x.test', 'password' => 'Secret123'], Plan::firstOrFail())->establishment;
        $this->assertFalse(OnlineStore::where('establishment_id', $shop->id)->exists());
        $this->assertNull(GymMemberships::ensurePortal($shop));
        // وحساب الدفع الداخلي (إن وُجد) يصير هو البوابة بدل متجر ثانٍ
        Addons::enableFor($shop, 'gym');
        $hidden = PaymentAccount::ensure($shop);
        $this->assertSame($hidden->id, GymMemberships::ensurePortal($shop->fresh())->id);
        $this->assertSame([false, true, true], [$hidden->fresh()->payment_only, $hidden->fresh()->is_active, $hidden->fresh()->gym_portal]);
    }

    public function test_online_order_subscribes_on_payment_once_and_its_invoice_links_without_extending_again(): void
    {
        $plan = $this->plan();
        $party = $this->member('هند');
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'gym-online', 'name' => 'نادي', 'is_active' => true, 'pickup' => true]);
        $order = app(OnlineOrderService::class)->place($store->load('establishment', 'branch'), ['name' => $party->name, 'phone' => $party->phone, 'fulfilment' => 'pickup',
            'items' => [['product_id' => $plan->product_id, 'quantity' => 1]]], $party);

        $gym = app(GymMemberships::class);
        $this->assertCount(1, $gym->fromOrder($order->fresh()));
        $this->assertCount(0, $gym->fromOrder($order->fresh())); // تأكيد الدفع مرتين لا يمدّد مرتين
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->assertSame(['online', $order->id], [$m->source, $m->online_order_id]);
        $end = $m->ends_on->toDateString();

        $invoice = app(OnlineOrderService::class)->invoice($order->fresh(), $this->register, [['method' => 'cash', 'amount' => (float) $order->total]], $this->owner);
        $m->refresh();
        $this->assertSame($invoice->id, $m->invoice_id);
        $this->assertSame($end, $m->ends_on->toDateString());
        $this->assertSame(1, GymMembership::where('party_id', $party->id)->count());
    }

    public function test_trainer_sessions_are_deducted_from_the_membership_and_returned_on_cancel_and_classes_are_free_for_members(): void
    {
        $plan = $this->plan(['pt_sessions' => 2]);
        $party = $this->member('سلطان');
        $this->sell($plan, $party)->assertCreated();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->assertSame(2, $m->pt_sessions_left);

        $branch = $this->owner->branchIds()->first();
        $hours = collect(range(0, 6))->mapWithKeys(fn ($d) => [$d => [['06:00', '22:00']]])->all();
        $this->actingAs($this->owner)->post(route('appointments.setup.services.store'), ['name' => 'تدريب شخصي', 'duration' => 60, 'price' => 150, 'modes' => 'in_person',
            'prepay' => 'none', 'is_active' => 1, 'gym_cover' => 'pt'])->assertSessionHasNoErrors();
        $pt = BookableService::where('name', 'تدريب شخصي')->sole();
        $this->actingAs($this->owner)->post(route('appointments.setup.services.store'), ['name' => 'يوغا', 'duration' => 60, 'price' => 40, 'modes' => 'in_person',
            'prepay' => 'none', 'is_active' => 1, 'gym_cover' => 'members'])->assertSessionHasNoErrors();
        $yoga = BookableService::where('name', 'يوغا')->sole();
        $this->actingAs($this->owner)->post(route('appointments.setup.providers.store'), ['branch_id' => $branch, 'name' => 'الكابتن فهد', 'title' => 'مدرب شخصي', 'gap' => 0,
            'capacity' => 1, 'modes' => 'in_person', 'is_active' => 1, 'services' => [$pt->id], 'hours' => $hours])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('appointments.setup.providers.store'), ['branch_id' => $branch, 'name' => 'قاعة اليوغا', 'gap' => 0,
            'capacity' => 2, 'modes' => 'in_person', 'is_active' => 1, 'services' => [$yoga->id], 'hours' => $hours])->assertSessionHasNoErrors();
        $day = $this->today()->addDay()->toDateString();

        $book = fn (BookableService $s, string $time, ?Party $p) => $this->actingAs($this->owner)->post(route('appointments.store'), array_filter([
            'service_id' => $s->id, 'provider_id' => AppointmentProvider::whereHas('services', fn ($q) => $q->whereKey($s->id))->value('id'), 'mode' => 'in_person', 'date' => $day, 'time' => $time,
            'party_id' => $p?->id, 'customer_name' => $p ? null : 'زائر', 'customer_phone' => $p ? null : '0500000001',
        ]));

        // جلسة مدرب: تُخصم من العضوية بلا سعر، والإلغاء يعيدها
        $book($pt, '07:00', $party)->assertSessionHasNoErrors();
        $a = Appointment::where('bookable_service_id', $pt->id)->sole();
        $this->assertSame([$m->id, '0.00'], [$a->gym_membership_id, $a->price]);
        $this->assertSame(1, $m->fresh()->pt_sessions_left);
        $this->actingAs($this->owner)->post(route('appointments.cancel', $a))->assertSessionHasNoErrors();
        $this->assertSame(2, $m->fresh()->pt_sessions_left);
        $this->assertSame(['pt_returned', 'pt_used'], $m->logs()->limit(2)->pluck('action')->all());

        // الحصة: مجانية للمشترك، وبسعرها لغير المشترك، والسعة مقعدان
        $book($yoga, '18:00', $party)->assertSessionHasNoErrors();
        $book($yoga, '18:00', null)->assertSessionHasNoErrors();
        $prices = Appointment::where('bookable_service_id', $yoga->id)->orderBy('id')->pluck('price')->all();
        $this->assertSame(['0.00', '40.00'], $prices);
        $book($yoga, '18:00', $this->member('ثالث'))->assertSessionHasErrors('time');

        // بلا جلسات متبقية: تُدفع كغيرها
        $m->update(['pt_sessions_left' => 0]);
        $book($pt, '09:00', $party)->assertSessionHasNoErrors();
        $this->assertSame(['150.00', null], [Appointment::where('bookable_service_id', $pt->id)->latest('id')->first()->price, Appointment::where('bookable_service_id', $pt->id)->latest('id')->first()->gym_membership_id]);
    }

    public function test_gym_demo_account_has_plans_members_in_several_states_a_trainer_and_a_class(): void
    {
        Storage::fake('public');
        $r = app(DemoAccounts::class)->create('gym', 'secret-123');
        $this->assertSame('created', $r['status']);
        $est = User::where('email', $r['email'])->firstOrFail()->establishment;
        $this->assertSame('gym', $est->business_kind);
        $this->assertTrue(GymMemberships::on($est));
        $this->assertSame(7, GymPlan::where('establishment_id', $est->id)->count());
        $states = GymMembership::where('establishment_id', $est->id)->get()->map->state()->countBy()->all();
        $this->assertSame(8, array_sum($states));
        $this->assertSame([1, 1], [$states['frozen'] ?? 0, $states['expired'] ?? 0]);
        $this->assertGreaterThanOrEqual(1, GymMembership::where('establishment_id', $est->id)->whereBetween('ends_on', [$this->today()->toDateString(), $this->today()->addDays(7)->toDateString()])->count());
        $this->assertGreaterThan(30, GymCheckin::where('establishment_id', $est->id)->count());
        $this->assertSame(['members', 'pt'], BookableService::where('establishment_id', $est->id)->orderBy('gym_cover')->pluck('gym_cover')->all());
        $owner = User::where('email', $r['email'])->firstOrFail();
        $this->actingAs($owner)->get(route('gym.index'))->assertOk()->assertSee('سارة المالكي');
        $this->actingAs($owner)->get(route('gym.reception'))->assertOk()->assertSee(__('رمز غير معروف'));
        // تاريخ للتقارير: تجديد بعد الانتهاء، ومشتركة لم تجدد، ومنقطع، ومواعيد مدربين
        $rep = $this->actingAs($owner)->get(route('gym.reports'))->assertOk()->viewData('r');
        $this->assertSame(['due' => 2, 'renewed' => 1, 'ended' => 1], $rep['renewal']);
        $this->assertSame(['ريم القحطاني'], $rep['lapsed']->map->holderName()->all());
        $this->assertSame(['تركي الدوسري'], $rep['idle']->map->holderName()->all());
        $this->assertSame([3, 3], $rep['trainers']->pluck('total')->all());
        // تاريخ النهاية في سجل الاشتراك يطابق العضوية بعد تأريخها، وآخر الزيارات بالأحدث وقتًا
        foreach (GymMembership::where('establishment_id', $est->id)->with('logs')->get() as $m) {
            $this->assertSame($m->ends_on->format('Y-m-d'), $m->logs->whereNotNull('ends_after')->first()->ends_after->format('Y-m-d'), $m->holderName());
        }
        $sara = GymMembership::where('establishment_id', $est->id)->get()->first(fn ($m) => $m->holderName() === 'سارة المالكي');
        $this->assertSame('female', $sara->plan->gender);
        $times = $sara->checkins->pluck('created_at')->map->getTimestamp()->all();
        $this->assertGreaterThan(1, count($times));
        $this->assertSame($times, collect($times)->sortDesc()->values()->all());
    }

    public function test_reports_show_the_renewal_rate_follow_up_lists_and_attendance_and_the_dashboard_shows_the_club(): void
    {
        $plan = $this->plan();
        $gold = $this->plan(['name' => 'ذهبي', 'category' => 'ذهبي', 'gender' => 'any']);
        $add = function (string $name, int $ago, ?GymPlan $p = null) use ($plan): GymMembership {
            $party = $this->member($name);
            $this->actingAs($this->owner)->post(route('gym.store'), ['party_id' => $party->id, 'plan' => ($p ?? $plan)->public_id,
                'starts_on' => $this->today()->subDays($ago)->toDateString(), 'note' => 'منقول'])->assertSessionHasNoErrors();

            return GymMembership::where('party_id', $party->id)->sole();
        };
        $late = $add('مجدد متأخر', 40);      // انتهت قبل نحو 10 أيام ثم جدّد
        $lapsed = $add('لم يجدد', 35);       // انتهت قبل نحو 5 أيام بلا تجديد
        $switch = $add('انتقل للذهبي', 36);  // انتهت ثم اشترك في فئة أخرى
        $idle = $add('منقطع', 20);           // نشطة منذ 20 يومًا بلا زيارة، وتنتهي خلال 14 يومًا
        $fresh = $add('حاضر', 0);
        $this->sell($plan, $late->party)->assertCreated();
        $this->actingAs($this->owner)->post(route('gym.store'), ['party_id' => $switch->party_id, 'plan' => $gold->public_id,
            'starts_on' => $this->today()->toDateString(), 'note' => 'ترقية'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => GymMemberships::qrPayload($fresh)])->assertJson(['allowed' => true]);
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $lapsed->number])->assertJson(['allowed' => false]);

        $res = $this->actingAs($this->owner)->get(route('gym.reports'))->assertOk()->assertSee(__('نسبة التجديد'))->assertSee('67%');
        $r = $res->viewData('r');
        $this->assertSame(['due' => 3, 'renewed' => 2, 'ended' => 1], $r['renewal']);
        $this->assertSame([6, 1, 1, 1, 1], [$r['kpi']['new'], $r['kpi']['extended'], $r['kpi']['visits'], $r['kpi']['visitors'], $r['kpi']['denied']]);
        $this->assertSame([$lapsed->id], $r['lapsed']->pluck('id')->all());
        $this->assertSame([$idle->id], $r['idle']->pluck('id')->all());
        $this->assertSame([$idle->id], $r['expiring']->pluck('id')->all());
        $this->assertSame(1, array_sum($r['attendance']['hours']));
        $this->assertSame(30, count($r['attendance']['days']));
        $this->assertSame(1, $r['denied']['expired']);
        $this->assertSame(['ذهبي' => [1, 1, 0], 'شهري' => [3, 5, 1]],
            $r['plans']->mapWithKeys(fn ($p) => [$p['plan']->name => [$p['active'], $p['new'], $p['extended']]])->all());

        // فترة مخصصة لا يدخلها شيء، والمدى يُقصر على 92 يومًا
        $old = $this->actingAs($this->owner)->get(route('gym.reports', ['range' => 'custom', 'from' => '2020-01-01', 'to' => '2020-12-31']))->assertOk()->viewData('r');
        $this->assertSame([0, 92], [$old['kpi']['new'], count($old['attendance']['days'])]);

        // لوحة التحكم تعرض أرقام النادي، والتقارير لمن له صلاحية التقارير فقط
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertSee(__('النادي الرياضي'))->assertSee(route('gym.reports'));
        $cashier = User::where('establishment_id', $this->est->id)->get()->first(fn ($u) => $u->can('sell') && ! $u->can('reports'));
        $this->assertNotNull($cashier);
        $this->actingAs($cashier)->get(route('gym.reports'))->assertForbidden();
        $this->actingAs($cashier)->get(route('gym.index'))->assertOk()->assertDontSee(route('gym.reports'));
    }

    public function test_plan_categories_follow_the_merchant_sort_not_the_alphabet_in_admin_portal_and_reports(): void
    {
        // أبجديًا: (بلا فئة) ثم رجال ثم طلاب ثم نساء؛ وبالترتيب: رجال ثم نساء ثم طلاب ثم بلا فئة
        $this->plan(['name' => 'زيارة يوم', 'category' => null, 'gender' => 'any', 'period_unit' => 'day', 'price' => 60, 'sort' => 90]);
        $this->plan(['name' => 'طلابي', 'category' => 'طلاب', 'gender' => 'any', 'price' => 249, 'sort' => 80]);
        $this->plan(['name' => 'نسائي', 'category' => 'نساء', 'gender' => 'female', 'price' => 329, 'sort' => 50]);
        $this->plan(['name' => 'رجالي سنوي', 'period_unit' => 'year', 'price' => 2799, 'sort' => 40]);
        $this->plan(['name' => 'رجالي', 'price' => 349, 'sort' => 10, 'pt_sessions' => 2, 'description' => 'دخول غير محدود وتقييم بدني مجاني', 'description_en' => 'Unlimited access and a free assessment']);
        $expected = ['رجالي', 'رجالي سنوي', 'نسائي', 'طلابي', 'زيارة يوم'];

        $this->assertSame($expected, GymPlan::where('establishment_id', $this->est->id)->ordered()->pluck('name')->all());
        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()->assertSeeInOrder($expected)->assertSeeInOrder(['رجال', 'نساء', 'طلاب', __('بلا فئة')]);
        $this->actingAs($this->owner)->get(route('gym.reports'))->assertOk()->assertSeeInOrder($expected);

        OnlineStore::create(['require_login' => false, 'establishment_id' => $this->est->id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'gym-club', 'name' => 'نادي القوة', 'is_active' => true, 'pickup' => true]);
        auth()->logout();
        // صفحة الدخول من «عضويتي» تخاطب المشترك لا المتسوق
        $this->get(route('store.login', ['gym-club', 'next' => 'membership'], false))->assertOk()->assertSee(__('ادخل برقم جوالك المسجّل في النادي لعرض عضويتك ورمز الدخول.'));
        $this->get(route('store.login', ['gym-club'], false))->assertOk()->assertSee(__('ادخل برقم جوالك لمتابعة طلباتك.'));
        $code = $this->postJson(route('store.login.code', ['gym-club'], false), ['phone' => '0554443322'])->assertOk()->json('debug_code');
        $this->postJson(route('store.login.verify', ['gym-club'], false), ['phone' => '0554443322', 'code' => $code])->assertOk();
        $this->postJson(route('store.login.name', ['gym-club'], false), ['name' => 'سعد المالكي', 'email' => 'saad@example.com'])->assertOk();
        $this->get(route('store.membership', ['gym-club'], false))->assertOk()->assertSeeInOrder($expected)
            ->assertSee('دخول غير محدود وتقييم بدني مجاني')->assertSee(GymPlan::countLabel(2, 'pt'));
        $this->followingRedirects()->get(route('store.membership', ['gym-club', 'lang' => 'en'], false))->assertOk()->assertSee('Unlimited access and a free assessment');
    }

    public function test_a_late_evening_visit_belongs_to_its_own_day_in_the_log_the_dashboard_and_the_daily_count(): void
    {
        $plan = $this->plan(['visits' => 10]);
        $party = $this->member('سعد المالكي');
        $this->sell($plan, $party)->assertSuccessful();
        $m = GymMembership::where('party_id', $party->id)->sole();
        $m->update(['starts_on' => $this->today()->subDays(3)->toDateString()]);
        $at = fn (int $days, int $h, int $i) => tap(now(config('app.display_timezone'))->addDays($days)->setTime($h, $i), function ($t) {
            Carbon::setTestNow($t);
            CarbonImmutable::setTestNow($t);
        });

        // أمس 22:00 ثم اليوم 21:30 (بعد 21:00 بتوقيت الرياض = بعد منتصف الليل UTC): زيارتان محسوبتان في يومين
        $at(-1, 22, 0);
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $m->number])->assertJson(['allowed' => true, 'counted' => true]);
        $at(1, 21, 30);
        $this->actingAs($this->owner)->postJson(route('gym.scan'), ['code' => $m->number])->assertJson(['allowed' => true, 'counted' => true]);
        $this->assertSame(2, $m->refresh()->visits_used);

        $this->actingAs($this->owner)->get(route('gym.checkins'))->assertOk()->assertSee('سعد المالكي')->assertSee('21:30')->assertDontSee('22:00');
        $this->assertSame(1, app(GymMemberships::class)->figures($this->est)['today']);
        Carbon::setTestNow();
    }

    public function test_member_subscribes_from_the_portal_in_one_step_pays_and_lands_on_the_membership(): void
    {
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'portal-demo']);
        $est = User::where('email', $r['email'])->sole()->establishment;
        $portal = GymMemberships::portal($est);
        $this->assertSame('مكتب الاستقبال', Location::where('type', 'showroom')->whereIn('branch_id', $est->branches()->pluck('id'))->value('name'));
        // نادي المعاينة بلا متجر: بوابته وحدها، ورابطه رابطها
        $this->assertNotNull($portal);
        $this->assertFalse(OnlineStore::where('establishment_id', $est->id)->shops()->exists());
        $this->assertSame(GymMemberships::portalUrl($est), $r['store']);
        $plan = GymPlan::where('establishment_id', $est->id)->where('category', 'رجال')->where('name', 'شهري')->sole();
        $slug = $portal->slug;

        $this->postJson(route('store.login.code', [$slug], false), ['phone' => '0559998877'])->assertOk();
        $this->postJson(route('store.login.verify', [$slug], false), ['phone' => '0559998877', 'code' => '111111'])->assertOk();
        $this->postJson(route('store.login.name', [$slug], false), ['name' => 'فهد العتيبي', 'email' => 'fahad@example.com'])->assertOk();
        $party = Party::where('establishment_id', $est->id)->where('phone', '0559998877')->sole();

        $this->get(route('store.membership', [$slug], false))->assertOk()->assertSee(route('store.membership.join', [$slug, $plan->public_id]));
        $this->get(route('store.membership.join', [$slug, $plan->public_id], false))->assertOk()->assertSee($plan->displayName())
            ->assertSee('data-join-form', false)->assertSee(__('تبدأ عضويتك فور الدفع، ويظهر رمز الدخول في «عضويتي».'));
        $this->post(route('store.membership.subscribe', [$slug, $plan->public_id], false), ['payment' => 'card'])->assertSessionHasErrors('consent');
        $this->post(route('store.membership.subscribe', [$slug, $plan->public_id], false), ['payment' => 'cod', 'consent' => 1])->assertSessionHasErrors('payment');
        $this->post(route('store.membership.subscribe', [$slug, $plan->public_id], false), ['payment' => 'card', 'consent' => 1])->assertRedirect();
        $order = OnlineOrder::where('online_store_id', $portal->id)->sole();
        $this->assertSame(['pending_payment', (float) $plan->price], [$order->status, (float) $order->total]);
        $this->assertSame(0, GymMembership::where('party_id', $party->id)->count()); // لا عضوية قبل الدفع
        $this->get(route('store.track', $order->public_token, false))->assertOk();

        // الدفع بمحاكي التجربة، ثم العودة إلى «عضويتي» بالعضوية جاهزة
        $this->postJson(route('store.pay.card', $order->public_token), ['brand' => 'mada'])->assertOk();
        $p = OnlinePayment::where('online_order_id', $order->id)->sole();
        $this->postJson('/payments/simulator/'.$p->checkout_id, ['number' => '4111 1111 1111 1111', 'month' => '12', 'year' => '2031'])->assertOk();
        $this->getJson(route('api.payments.verify', $p->link_token))->assertOk()->assertJson(['isSuccessful' => true]);
        $m = GymMembership::where('party_id', $party->id)->sole();
        $this->assertSame([$plan->id, 'online'], [$m->gym_plan_id, $m->source]);
        $this->get(route('store.track', $order->public_token, false))->assertRedirect(route('store.membership', [$slug]));
        $this->get(route('store.membership', [$slug], false))->assertOk()->assertSee($m->number);

        // الحجز داخل البوابة على fit: بيانات المشترك معبأة، والحصة المشمولة بلا سعر، والتدريب الشخصي بسعره (الباقة الشهرية بلا جلسات)
        config(['brand.hosts' => ['pos' => 'pos.lfeen.com', 'store' => 'store.lfeen.com', 'fit' => 'fit.lfeen.com']]);
        $this->assertSame("https://fit.lfeen.com/{$slug}/book", Bookings::publicUrl($est));
        $book = $this->get("https://fit.lfeen.com/{$slug}/book")->assertOk()->assertSee('data-fit-header', false);
        $this->assertSame(1, substr_count($book->getContent(), 'data-covered'));
        $book->assertSee(__('مشمولة في عضويتك'));

        // وصف الخدمة بلغة الصفحة: الإنجليزي إن وُجد، وإلا العربي
        BookableService::where('establishment_id', $est->id)->where('gym_cover', 'members')->update(['description' => 'مرونة وتوازن', 'description_en' => 'Flexibility and balance']);
        $this->get("https://fit.lfeen.com/{$slug}/book")->assertSee('مرونة وتوازن')->assertDontSee('Flexibility and balance');
        $this->followingRedirects()->get("https://fit.lfeen.com/{$slug}/book?lang=en")->assertSee('Flexibility and balance')->assertDontSee('مرونة وتوازن');
    }

    public function test_portal_shows_a_cover_category_cards_with_images_and_pricing_cards_the_merchant_designs(): void
    {
        Storage::fake('local');
        $monthly = $this->plan(['features' => "حصة تقييم InBody مجانية\n\nمنشفة وخزانة", 'features_en' => 'Free InBody assessment', 'description' => 'للمبتدئين']);
        $this->plan(['name' => 'سنوي', 'name_en' => 'Yearly', 'period_unit' => 'year', 'price' => 2400, 'badge' => 'popular']);
        $this->plan(['name' => 'نسائي', 'category' => 'نساء', 'gender' => 'female', 'price' => 329, 'badge' => 'value']);
        $this->assertSame(['حصة تقييم InBody مجانية', 'منشفة وخزانة'], $monthly->fresh()->features);
        $portal = GymMemberships::portal($this->est->fresh());
        $this->assertNotNull($portal);

        // الغلاف والعبارة، وصورة الفئة وعبارتها من صفحة الباقات
        $this->actingAs($this->owner)->post(route('gym.portal'), ['cover' => UploadedFile::fake()->image('gym.jpg', 1600, 900), 'headline' => 'قوتك تبدأ هنا', 'headline_en' => 'Your strength starts here'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('gym.portal.category'), ['category' => 'رجال', 'image' => UploadedFile::fake()->image('men.jpg', 900, 1100), 'tagline' => 'صالة حديد كاملة'])
            ->assertRedirect()->assertSessionHasNoErrors();
        // فئة ليست في الباقات تُرفض
        $this->actingAs($this->owner)->post(route('gym.portal.category'), ['category' => 'أطفال'])->assertSessionHasErrors('category');
        $look = GymMemberships::look($this->est->fresh());
        $this->assertSame('قوتك تبدأ هنا', $look['headline']);
        Storage::disk('local')->assertExists([$look['cover'], $look['categories']['رجال']['image']]);
        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()->assertSee('صالة حديد كاملة')->assertSee('data-cat-edit', false);

        // استبدال صورة الفئة يحذف القديمة
        $old = $look['categories']['رجال']['image'];
        $this->actingAs($this->owner)->post(route('gym.portal.category'), ['category' => 'رجال', 'image' => UploadedFile::fake()->image('men2.jpg', 900, 1100), 'tagline' => 'صالة حديد كاملة']);
        Storage::disk('local')->assertMissing($old);
        $look = GymMemberships::look($this->est->fresh());

        auth()->logout();
        $page = $this->get(route('store.membership', [$portal->slug], false))->assertOk()
            ->assertSee('data-gym-hero', false)->assertSee('قوتك تبدأ هنا')->assertSee(route('store.page-image', [$portal->slug, basename($look['cover'])], false))
            ->assertSee('data-cat-card', false)->assertSee(route('store.page-image', [$portal->slug, basename($look['categories']['رجال']['image'])], false))->assertSee('صالة حديد كاملة')
            ->assertSee(__('الأكثر طلبًا'))->assertSee(__('الأوفر'))->assertSee('حصة تقييم InBody مجانية')->assertSee('منشفة وخزانة')
            // السنوي 200 شهريًا مقابل 300 للشهري: وفّر 33%
            ->assertSee(__('يعادل :p شهريًا', ['p' => '200']))->assertSee(__('اشترك الآن'))->assertSee(__('وفّر :n%', ['n' => 33]))
            ->assertSeeInOrder(['رجال', 'نساء'])->getContent();
        $this->assertStringNotContainsString('data-guest', $page);
        $this->get(route('store.page-image', [$portal->slug, basename($look['cover'])], false))->assertOk();
        $this->followingRedirects()->get(route('store.membership', [$portal->slug, 'lang' => 'en'], false))->assertOk()
            ->assertSee('Your strength starts here')->assertSee('Free InBody assessment')->assertDontSee('منشفة وخزانة');
    }

    public function test_each_club_designs_its_own_portal_theme_sections_features_gallery_and_category_badges(): void
    {
        Storage::fake('local');
        $this->plan();
        $this->plan(['name' => 'نسائي', 'category' => 'نساء', 'gender' => 'female', 'price' => 329]);
        $portal = GymMemberships::portal($this->est->fresh());
        Branch::where('establishment_id', $this->est->id)->update(['address' => ['city' => 'الرياض', 'district' => 'الملقا']]);

        $this->actingAs($this->owner)->get(route('gym.portal.design'))->assertOk()->assertSee(__('تصميم البوابة'))->assertSee('data-pv-frame', false);
        // صفحة الباقات بطاقات نادٍ: السعر والمدة والمشتركون، بلا رمز صنف البيع
        $this->actingAs($this->owner)->get(route('gym.plans'))->assertOk()->assertSee('data-plan-card', false)->assertSee(__('مشترك نشط'))->assertDontSee(__('صنف البيع:'));

        // المظهر: اللون والوضع والخط والزوايا، والأقسام بترتيب التاجر مع إخفاء المدربين
        $order = ['plans', 'features', 'categories', 'gallery', 'branches', 'cta', 'trainers'];
        $this->actingAs($this->owner)->put(route('gym.portal.theme'), ['accent' => '#E11D48', 'mode' => 'dark', 'font' => 'tahoma', 'radius' => 'sharp', 'hero' => 'full',
            'sections' => $order, 'shown' => array_diff($order, ['trainers'])])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('gym.portal.theme'), ['accent' => 'red', 'mode' => 'neon', 'radius' => 'x', 'hero' => 'full', 'sections' => ['x']])
            ->assertSessionHasErrors(['accent', 'mode', 'radius', 'sections.0']);
        $this->actingAs($this->owner)->post(route('gym.portal'), ['headline' => 'قوتك تبدأ اليوم', 'mark' => 'اليوم', 'headline_en' => 'Strength starts today', 'mark_en' => 'today'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('gym.portal.features'), ['features' => [
            ['icon' => 'pool', 'title' => 'مسبح أولمبي', 'title_en' => 'Olympic pool', 'text' => 'مدفأ طوال العام'],
            ['icon' => 'coach', 'title' => ''],
        ]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->put(route('gym.portal.features'), ['features' => [['icon' => 'rocket', 'title' => 'x']]])->assertSessionHasErrors('features.0.icon');
        $this->actingAs($this->owner)->post(route('gym.portal.category'), ['category' => 'نساء', 'audience' => 'women'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('gym.portal.gallery'), ['images' => [UploadedFile::fake()->image('a.jpg', 1200, 900), UploadedFile::fake()->image('b.jpg', 1200, 900)]])->assertSessionHasNoErrors();

        $look = GymMemberships::look($this->est->fresh());
        $this->assertSame(['accent' => '#e11d48', 'mode' => 'dark', 'font' => 'tahoma', 'radius' => 'sharp', 'hero' => 'full'], $look['theme']);
        $this->assertSame($order, $look['sections']);
        $this->assertSame(['trainers'], $look['hidden']);
        $this->assertCount(1, $look['features']);
        $this->assertCount(2, $look['gallery']);
        Storage::disk('local')->assertExists($look['gallery']);

        // حذف صورة من المعرض يحذف ملفها
        $first = $look['gallery'][0];
        $this->actingAs($this->owner)->delete(route('gym.portal.gallery.remove', 0))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($first);
        $this->actingAs($this->owner)->delete(route('gym.portal.gallery.remove', 5))->assertNotFound();
        $look = GymMemberships::look($this->est->fresh());

        auth()->logout();
        $page = $this->get(route('store.membership', [$portal->slug], false))->assertOk()
            ->assertSee('--gp-a:#e11d48', false)->assertSee('Tahoma', false)->assertSee('<span class="gp-text">اليوم</span>', false)
            ->assertSee('مسبح أولمبي')->assertSee('مدفأ طوال العام')->assertSee('data-cat-audience', false)->assertSee(__('نساء فقط'))
            ->assertSee('data-gym-branches', false)->assertSee('الملقا')->assertSee(route('store.page-image', [$portal->slug, basename($look['gallery'][0])], false))
            ->assertSee('data-gym-cta', false)
            // ترتيب التاجر: الباقات قبل نقاط التميز، والمعرض قبل الفروع
            ->assertSeeInOrder(['data-gym-plans', 'data-gym-features', 'data-gym-gallery', 'data-gym-branches', 'data-gym-cta'], false)->getContent();
        $this->assertStringContainsString('})("dark")', $page);
        // الفرع بالإنجليزية من بيانات نافذته: الاسم والعنوان (TAS-3618)
        Branch::where('establishment_id', $this->est->id)->update(['contact_info' => ['name_en' => 'Al Malqa Branch', 'address_en' => 'Anas Ibn Malik Rd, Al Malqa, Riyadh']]);
        $this->followingRedirects()->get(route('store.membership', [$portal->slug, 'lang' => 'en'], false))->assertOk()
            ->assertSee('<span class="gp-text">today</span>', false)->assertSee('Olympic pool')
            ->assertSee('Al Malqa Branch')->assertSee('Anas Ibn Malik Rd, Al Malqa, Riyadh')->assertDontSee('الرياض، الملقا');
    }
}
