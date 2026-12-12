<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiscountBenefit;
use App\Models\DiscountCard;
use App\Models\DiscountCardUse;
use App\Models\DiscountCategory;
use App\Models\DiscountPartner;
use App\Models\DiscountPlan;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\DiscountCards;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** نشاط بطاقات الخصم (TAS-2984): الشبكة والمزايا، والبيع والإصدار والمرتجع، والتحقق والاستخدام بحدوده، والدليل والأقرب، والتقرير */
class DiscountCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
    }

    private function plan(array $extra = []): DiscountPlan
    {
        $this->actingAs($this->owner)->post(route('discount-cards.network.plans.store'), $extra + ['name' => 'فردية', 'name_en' => 'Single', 'months' => 12, 'price' => 199, 'members' => 1, 'is_active' => 1])
            ->assertRedirect()->assertSessionHasNoErrors();

        return DiscountPlan::latest('id')->firstOrFail();
    }

    private function partner(): DiscountPartner
    {
        $this->actingAs($this->owner)->post(route('discount-cards.network.categories.starter'))->assertSessionHasNoErrors();
        $dental = DiscountCategory::where('establishment_id', $this->est->id)->where('name', 'الأسنان')->firstOrFail();
        $this->actingAs($this->owner)->post(route('discount-cards.network.store'), [
            'name' => 'عيادات الابتسامة', 'name_en' => 'Smile Clinics', 'category' => $dental->public_id, 'headline' => 'حتى 30%', 'phone' => '0112345678',
            'is_active' => 1, 'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $p = DiscountPartner::latest('id')->firstOrFail();
        $this->assertSame('smile-clinics', $p->slug);
        $this->actingAs($this->owner)->post(route('discount-cards.network.branches.store', $p), ['name' => 'فرع العليا', 'city' => 'الرياض', 'point' => ['lat' => 24.69, 'lng' => 46.68]])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('discount-cards.network.branches.store', $p), ['name' => 'فرع الحمراء', 'city' => 'جدة', 'point' => ['lat' => 21.55, 'lng' => 39.17]])->assertSessionHasNoErrors();

        return $p->fresh();
    }

    private function benefit(DiscountPartner $p, array $d): DiscountBenefit
    {
        $this->actingAs($this->owner)->post(route('discount-cards.network.benefits.store', $p), $d + ['scope' => 'all', 'is_active' => 1])->assertSessionHasNoErrors();

        return DiscountBenefit::latest('id')->firstOrFail();
    }

    public function test_plan_creates_a_service_item_and_pos_sale_issues_cards_that_a_return_cancels(): void
    {
        $plan = $this->plan(['name' => 'عائلية', 'members' => 3, 'price' => 349]);
        $this->assertNotNull($plan->product_id);
        $this->assertSame('service', $plan->product->type);
        $this->assertSame(349.0, (float) $plan->product->price);

        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $party = Party::create(['establishment_id' => $this->est->id, 'name' => 'سارة الحربي', 'phone' => '0551112233', 'is_customer' => true]);
        $id = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $register->id, 'party_id' => $party->id,
            'items' => [['product_id' => $plan->product_id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 349]],
        ])->assertCreated()->json('id');
        $invoice = Invoice::findOrFail($id);
        $cards = DiscountCard::where('invoice_id', $invoice->id)->orderBy('id')->get();
        $this->assertCount(3, $cards); // بطاقة لكل فرد في الخطة العائلية
        $this->assertSame('سارة الحربي', $cards[0]->holder_name);
        $this->assertNull($cards[1]->holder_name);
        $this->assertSame('pos', $cards[0]->source);
        $this->assertTrue(DiscountCards::validNumber($cards[0]->number));
        $this->assertSame(now(config('app.display_timezone'))->addYear()->subDay()->toDateString(), $cards[0]->ends_on->toDateString());

        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $register->id, 'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(3, DiscountCard::where('invoice_id', $invoice->id)->where('status', 'cancelled')->count());
    }

    public function test_partner_verifies_card_and_records_use_with_cap_minimum_and_limit(): void
    {
        $plan = $this->plan();
        $p = $this->partner();
        $pct = $this->benefit($p, ['title' => 'خصم 20% على الكشف', 'type' => 'percent', 'value' => 20, 'max_discount' => 50, 'min_spend' => 100, 'limit_count' => 1, 'limit_period' => 'month']);
        $offer = $this->benefit($p, ['title' => 'تنظيف الأسنان بسعر خاص', 'type' => 'offer', 'scope' => 'item', 'scope_text' => 'تنظيف الأسنان', 'original_price' => 300]);
        $this->actingAs($this->owner)->post(route('discount-cards.store'), ['plan' => $plan->public_id, 'count' => 1, 'holder_name' => 'محمد', 'holder_phone' => '0500000000'])->assertRedirect();
        $card = DiscountCard::latest('id')->firstOrFail();
        auth()->logout();

        // الرقم بمسافات أو من رابط الصفحة الممسوح يجد البطاقة، ورقم خطأ لا
        $this->get(route('discount.verify', [$p->verify_token, 'card' => $card->displayNumber()]))->assertOk()->assertSee('محمد')->assertSee($pct->title)->assertSee($offer->title);
        $this->get(route('discount.verify', [$p->verify_token, 'card' => $card->publicUrl()]))->assertOk()->assertSee('محمد');
        $this->get(route('discount.verify', [$p->verify_token, 'card' => '1234567812345678']))->assertOk()->assertSee('البطاقة غير موجودة');

        $rec = fn (array $d) => $this->post(route('discount.record', $p->verify_token), $d + ['card' => $card->number]);
        $rec(['benefit' => $pct->public_id, 'bill' => 80])->assertSessionHasErrors('bill'); // تحت الحد الأدنى
        $rec(['benefit' => $pct->public_id, 'bill' => 400, 'reference' => 'INV-77'])->assertRedirect()->assertSessionHasNoErrors();
        $use = DiscountCardUse::latest('id')->firstOrFail();
        $this->assertSame(50.0, (float) $use->discount_amount); // 20% من 400 = 80، والسقف 50
        $rec(['benefit' => $pct->public_id, 'bill' => 200])->assertSessionHasErrors('benefit'); // مرة واحدة في الشهر
        $rec(['benefit' => $offer->public_id, 'bill' => 300, 'discount' => 120])->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertSame(2, $card->uses_count);
        $this->assertSame(170.0, (float) $card->saved_total);

        // الشريك يلغي ما أدخله خطأً فتعود الميزة متاحة
        $this->post(route('discount.void', [$p->verify_token, $use->id]))->assertRedirect();
        $this->assertSame(120.0, (float) $card->fresh()->saved_total);
        $rec(['benefit' => $pct->public_id, 'bill' => 100])->assertSessionHasNoErrors();
        $this->assertSame(20.0, (float) DiscountCardUse::latest('id')->value('discount_amount'));

        // بطاقة ملغاة أو منتهية لا يُطبق عليها خصم، ورابط تحقق قديم يتوقف
        app(DiscountCards::class)->cancel($card, 'فقدان');
        $rec(['benefit' => $offer->public_id, 'bill' => 300, 'discount' => 10])->assertSessionHasErrors('card');
        $old = $p->verify_token;
        $this->actingAs($this->owner)->post(route('discount-cards.network.token', $p))->assertRedirect();
        auth()->logout();
        $this->get(route('discount.verify', $old))->assertNotFound();
    }

    public function test_daily_limit_resets_at_local_midnight_not_utc(): void
    {
        // BUG-3268: استعمال أمس 22:00 بتوقيت الرياض لا يُحسب من حد اليوم
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 10:00', 'Asia/Riyadh'));
        $plan = $this->plan();
        $p = $this->partner();
        $b = $this->benefit($p, ['title' => 'قهوة مجانية', 'type' => 'percent', 'value' => 10, 'limit_count' => 1, 'limit_period' => 'day']);
        $this->actingAs($this->owner)->post(route('discount-cards.store'), ['plan' => $plan->public_id, 'count' => 1, 'holder_name' => 'سارة', 'holder_phone' => '0500000001'])->assertRedirect();
        $card = DiscountCard::latest('id')->firstOrFail();
        auth()->logout();
        $rec = fn () => $this->post(route('discount.record', $p->verify_token), ['card' => $card->number, 'benefit' => $b->public_id, 'bill' => 50]);
        $rec()->assertSessionHasNoErrors();
        DiscountCardUse::latest('id')->firstOrFail()->forceFill(['created_at' => \Illuminate\Support\Carbon::parse('2026-12-05 22:00', 'Asia/Riyadh')])->save();

        $this->assertSame(1, app(DiscountCards::class)->remaining($b, $card->fresh()));
        $rec()->assertSessionHasNoErrors();
        $rec()->assertSessionHasErrors('benefit');
    }

    public function test_benefit_limited_to_a_plan_and_out_of_dates_is_not_offered(): void
    {
        $single = $this->plan();
        $gold = $this->plan(['name' => 'ذهبية', 'price' => 499]);
        $p = $this->partner();
        $goldOnly = $this->benefit($p, ['title' => 'للذهبية فقط', 'type' => 'amount', 'value' => 40, 'plans' => [$gold->public_id]]);
        $this->assertSame([$gold->id], $goldOnly->plan_ids);
        $this->benefit($p, ['title' => 'عرض انتهى', 'type' => 'percent', 'value' => 10, 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->subDays(2)->toDateString()]);
        $card = app(DiscountCards::class)->issue($single, 1, ['holder_name' => 'ليلى'], $this->owner)->first();
        $this->assertCount(0, app(DiscountCards::class)->benefitsFor($p->load('benefits'), $card));
        $this->post(route('discount.record', $p->verify_token), ['card' => $card->number, 'benefit' => $goldOnly->public_id, 'bill' => 100])->assertSessionHasErrors('benefit');
        $goldCard = app(DiscountCards::class)->issue($gold, 1, [], $this->owner)->first();
        $this->assertCount(1, app(DiscountCards::class)->benefitsFor($p->load('benefits'), $goldCard));
    }

    public function test_public_directory_filters_finds_nearest_and_partner_page_shows_map_and_benefits(): void
    {
        $this->plan();
        $p = $this->partner();
        $this->benefit($p, ['title' => 'خصم 25% على التقويم', 'type' => 'percent', 'value' => 25]);
        DiscountPartner::create(['establishment_id' => $this->est->id, 'name' => 'شريك موقوف', 'slug' => 'stopped', 'is_active' => false]);
        DiscountPartner::create(['establishment_id' => $this->est->id, 'name' => 'عقد منتهٍ', 'slug' => 'expired', 'is_active' => true, 'contract_ends_on' => now()->subMonth()]);
        $medical = DiscountCategory::where('establishment_id', $this->est->id)->where('name', 'الطبية')->firstOrFail();
        $food = DiscountCategory::where('establishment_id', $this->est->id)->where('name', 'المطاعم والمقاهي')->firstOrFail();
        DiscountPartner::create(['establishment_id' => $this->est->id, 'name' => 'مطعم الديرة', 'slug' => 'deira', 'is_active' => true, 'discount_category_id' => $food->id])
            ->branches()->create(['name' => 'الرئيسي', 'city' => 'الرياض', 'lat' => 24.80, 'lng' => 46.70]);
        auth()->logout();

        $dir = route('discount.directory', $this->est->public_id);
        $this->get($dir)->assertOk()->assertSee('عيادات الابتسامة')->assertSee('مطعم الديرة')->assertDontSee('شريك موقوف')->assertDontSee('عقد منتهٍ')->assertSee('data-dmap', false);
        // الفئة الرئيسية تشمل فروعها
        $this->get($dir.'?category='.$medical->public_id)->assertOk()->assertSee('عيادات الابتسامة')->assertDontSee('مطعم الديرة');
        $this->get($dir.'?city='.urlencode('جدة'))->assertOk()->assertSee('عيادات الابتسامة')->assertDontSee('مطعم الديرة');
        $this->get($dir.'?q='.urlencode('التقويم'))->assertOk()->assertSee('عيادات الابتسامة')->assertDontSee('مطعم الديرة');
        // من جدة: فرع الحمراء أقرب من مطعم الرياض
        $html = $this->get($dir.'?lat=21.54&lng=39.17')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'مطعم الديرة'), strpos($html, 'عيادات الابتسامة'));

        $this->get(route('discount.partner', [$this->est->public_id, $p->slug]))->assertOk()->assertSee('خصم 25% على التقويم')->assertSee('فرع الحمراء')->assertSee('google.com/maps/dir', false);
        $this->get(route('discount.logo', [$this->est->public_id, $p->slug]))->assertOk();
        $this->get(route('discount.partner', [$this->est->public_id, 'stopped']))->assertNotFound();
        $this->get(route('discount.partner', [$this->est->public_id, 'en']))->assertNotFound();

        // إيقاف نشر الدليل يخفيه، وصفحة التحقق تبقى
        $this->actingAs($this->owner)->put(route('discount-cards.network.settings'), ['public' => 0, 'title' => 'شبكة سبيل'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get($dir)->assertNotFound();
        $this->get(route('discount.verify', $p->verify_token))->assertOk();
    }

    public function test_member_card_page_wallet_pass_and_staff_pages_and_report(): void
    {
        $plan = $this->plan();
        $p = $this->partner();
        $b = $this->benefit($p, ['title' => 'خصم 10%', 'type' => 'percent', 'value' => 10]);
        $card = app(DiscountCards::class)->issue($plan, 1, ['holder_name' => 'هند', 'holder_phone' => '0555555555'], $this->owner)->first();
        app(DiscountCards::class)->record($p, $card, ['benefit' => $b->public_id, 'bill' => 250]);

        $this->get($card->publicUrl())->assertOk()->assertSee('هند')->assertSee($card->displayNumber())->assertSee('data:image/svg+xml', false);
        $pass = WalletPass::for($card);
        $this->assertSame('discount', $pass->kind);
        $c = $pass->content();
        $this->assertSame($card->number, $c['code']);
        $this->assertSame(25.0, $c['saved']);
        $this->assertSame($card->publicUrl(), $pass->publicUrl());

        $this->actingAs($this->owner)->get(route('discount-cards.index'))->assertOk()->assertSee($card->displayNumber());
        $this->actingAs($this->owner)->get(route('discount-cards.index', ['q' => $card->number]))->assertOk()->assertSee('هند');
        $this->actingAs($this->owner)->get(route('discount-cards.show', $card))->assertOk()->assertSee('عيادات الابتسامة');
        $this->actingAs($this->owner)->get(route('discount-cards.network.index'))->assertOk()->assertSee('عيادات الابتسامة');
        $this->actingAs($this->owner)->get(route('discount-cards.network.show', $p))->assertOk()->assertSee($p->verify_token);
        $this->actingAs($this->owner)->get(route('discount-cards.network.categories'))->assertOk()->assertSee('البصريات');
        $this->actingAs($this->owner)->get(route('discount-cards.network.plans'))->assertOk()->assertSee('فردية');
        $r = app(DiscountCards::class)->report($this->est, now()->startOfMonth()->toDateString(), now()->toDateString());
        $this->assertSame(1, $r['uses']);
        $this->assertSame(25.0, $r['saved']);
        $this->assertSame(1, $r['active']);
        $this->actingAs($this->owner)->get(route('discount-cards.report'))->assertOk()->assertSee('عيادات الابتسامة');

        // التجديد من نهاية المدة، والإلغاء بسبب
        $end = $card->ends_on->copy();
        $this->actingAs($this->owner)->post(route('discount-cards.renew', $card))->assertRedirect();
        $this->assertSame($end->addYear()->toDateString(), $card->fresh()->ends_on->toDateString());
        $this->actingAs($this->owner)->post(route('discount-cards.cancel', $card), ['reason' => 'طلب العميل'])->assertRedirect();
        $this->assertSame('cancelled', $card->fresh()->state());
        $this->get($card->publicUrl())->assertOk()->assertSee('البطاقة ملغاة');
    }

    public function test_network_is_scoped_to_the_establishment(): void
    {
        $p = $this->partner();
        $intruder = User::where('establishment_id', '!=', $this->est->id)->get()->first(fn ($u) => $u->can('settings'));
        $this->assertNotNull($intruder);
        $other = $intruder->establishment;
        \App\Support\Addons::enableFor($other, 'discount_cards');
        $this->actingAs($intruder)->get(route('discount-cards.network.show', $p))->assertNotFound();
        $this->actingAs($intruder)->put(route('discount-cards.network.update', $p), ['name' => 'x'])->assertNotFound();

        // بطاقة من شبكة أخرى لا تُقبل عند الشريك
        $plan = DiscountPlan::create(['establishment_id' => $other->id, 'name' => 'أخرى', 'months' => 12, 'price' => 10]);
        $card = app(DiscountCards::class)->issue($plan, 1, [], null)->first();
        $this->assertNull(app(DiscountCards::class)->find($p, $card->number));
    }

    public function test_ai_assistant_reads_network_card_and_report_with_holder_masked(): void
    {
        $plan = $this->plan();
        $p = $this->partner();
        $b = $this->benefit($p, ['title' => 'خصم 15%', 'type' => 'percent', 'value' => 15]);
        $card = app(DiscountCards::class)->issue($plan, 1, ['holder_name' => 'عبير', 'holder_phone' => '0566666666'], $this->owner)->first();
        app(DiscountCards::class)->record($p, $card, ['benefit' => $b->public_id, 'bill' => 200]);
        $client = \App\Models\McpClient::create(['client_id' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Claude', 'redirect_uris' => ['https://claude.ai/cb']]);
        $grant = \App\Models\McpGrant::create(['establishment_id' => $this->est->id, 'user_id' => $this->owner->id, 'mcp_client_id' => $client->id, 'scopes' => [], 'access' => ['dashboard' => 'read', 'promotions' => 'read']]);
        $tools = new \App\Mcp\Tools($grant);

        [$net, $err] = $tools->call('get_discount_network', []);
        $this->assertFalse($err, json_encode($net, JSON_UNESCAPED_UNICODE));
        $this->assertSame('عيادات الابتسامة', $net['partners'][0]['name']);
        $this->assertSame(1, $net['partners'][0]['uses']);
        $this->assertSame(1, $net['plans'][0]['active_cards']);
        [$c, $err] = $tools->call('check_discount_card', ['number' => $card->displayNumber()]);
        $this->assertFalse($err);
        $this->assertSame('active', $c['state']);
        $this->assertSame(30.0, $c['saved']);
        $this->assertNotSame('عبير', $c['customer_name']); // محجوب حتى يُفتح قفل بيانات العملاء
        [$r, $err] = $tools->call('get_discount_cards_report', []);
        $this->assertFalse($err);
        $this->assertSame(30.0, $r['saved']);
        $this->assertSame('عيادات الابتسامة', $r['partners'][0]['partner']);
    }
}
