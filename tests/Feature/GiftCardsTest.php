<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\GiftCard;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Product;
use App\Models\User;
use App\Services\GiftCardService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GiftCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->product = Product::where('type', 'stock')->where('track_batches', false)->where('track_serials', false)->first();
        $this->product->update(['price' => 115, 'cost' => 60]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
        GiftCard::query()->delete(); // بيانات الديمو
    }

    private function balance(string $key): float
    {
        $a = LedgerAccount::where('establishment_id', $this->owner->establishment_id)->where('system_key', $key)->firstOrFail();

        return $a->natural((float) JournalLine::where('ledger_account_id', $a->id)->sum('debit'), (float) JournalLine::where('ledger_account_id', $a->id)->sum('credit'));
    }

    private function assertBooks(): void
    {
        $outstanding = (float) GiftCard::where('establishment_id', $this->owner->establishment_id)->sum('balance');
        $this->assertEqualsWithDelta($outstanding, $this->balance('gift_cards'), 0.001, 'ح/التزام البطاقات = أرصدة البطاقات');
        JournalEntry::with('lines')->get()->each(fn ($e) => $this->assertEqualsWithDelta((float) $e->lines->sum('debit'), (float) $e->lines->sum('credit'), 0.001, $e->number));
    }

    private function sell(float $amount, array $extra = []): GiftCard
    {
        $this->actingAs($this->owner)->post(route('gift-cards.store'), [
            'amount' => $amount, 'cash_register_id' => $this->register->id, 'method' => 'cash', 'recipient_name' => 'سارة', ...$extra,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return GiftCard::latest('id')->first();
    }

    private function sale(array $payments, int $qty = 2)
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $qty]],
            'payments' => $payments,
        ]);
    }

    public function test_sell_redeem_partially_return_to_card_and_books_stay_in_sync(): void
    {
        $card = $this->sell(300);
        $this->assertTrue(GiftCardService::validCode($card->code));
        $this->assertSame('active', $card->status);
        $this->assertSame('2027-11-25', $card->expires_on->format('Y-m-d')); // 12 شهر افتراضيًا
        $movement = CashMovement::where('category', 'gift_card')->latest('id')->first();
        $this->assertEqualsWithDelta(300, (float) $movement->amount, 0.001);
        $this->assertSame('gift_card', $movement->source_type);
        $this->assertEqualsWithDelta(300, $this->balance('gift_cards'), 0.001);
        $this->assertEqualsWithDelta(0, $this->balance('vat_output'), 0.001); // ما فيه ضريبة وقت بيع البطاقة

        // فاتورة 230: 200 من البطاقة (رقم بمسافات كما يُكتب) و30 نقدًا
        $res = $this->sale([['method' => 'gift_card', 'amount' => 200, 'gift_card' => $card->displayCode()], ['method' => 'cash', 'amount' => 30]])->assertCreated();
        $invoice = Invoice::find($res->json('id'));
        $this->assertEqualsWithDelta(100, (float) $card->fresh()->balance, 0.001);
        $this->assertSame($card->id, $invoice->payments()->where('method', 'gift_card')->value('gift_card_id'));
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEqualsWithDelta(30, (float) $invoice->vat, 0.001); // الضريبة كاملة على الفاتورة
        $this->assertBooks();

        // أكثر من الرصيد → مرفوض
        $this->sale([['method' => 'gift_card', 'amount' => 230, 'gift_card' => $card->code]])->assertStatus(422)->assertJsonFragment(['payments' => ['رصيد البطاقة '.$card->maskedCode().' هو 100.00 فقط.']]);
        // رقم بخانة خطأ → رسالة Luhn
        $wrong = substr($card->code, 0, 15).(((int) $card->code[15] + 1) % 10);
        $this->sale([['method' => 'gift_card', 'amount' => 10, 'gift_card' => $wrong], ['method' => 'cash', 'amount' => 220]])->assertStatus(422)->assertJsonFragment(['gift_card' => ['رقم البطاقة غير صحيح — تأكد من الأرقام.']]);

        // مرتجع قطعة (115): نصيب البطاقة 100 يرجع لها، و15 نقدًا
        $item = $invoice->items()->first();
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertSessionHasNoErrors();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $this->assertEqualsWithDelta(100, (float) $note->payments()->where('method', 'gift_card')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(15, (float) $note->payments()->where('method', 'cash')->sum('amount'), 0.001);
        $this->assertEqualsWithDelta(200, (float) $card->fresh()->balance, 0.001);
        // المرتجع الثاني: الباقي للبطاقة 100 (ما يتجاوز المسدد بها)
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $item->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(300, (float) $card->fresh()->balance, 0.001);
        $this->assertBooks();

        // الشاشات
        $this->get(route('gift-cards.index'))->assertOk()->assertSee($card->displayCode());
        $this->get(route('gift-cards.index', ['q' => $card->code]))->assertRedirect(route('gift-cards.show', $card));
        $this->get(route('gift-cards.show', $card))->assertOk()->assertSee('سجل البطاقة')->assertSee($invoice->number);
        $this->get(route('gift-cards.print', $card))->assertOk()->assertSee($card->displayCode());
        $this->get(route('gift-cards.print', [$card, 'format' => '80']))->assertOk()->assertSee('امسح الرمز لمعرفة الرصيد');
        $this->get(route('gift-cards.print', [$card, 'pdf' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('invoices.print', $invoice))->assertOk()->assertSee($card->maskedCode());
        $this->getJson(route('gift-cards.lookup', ['code' => $card->code]))->assertOk()->assertJson(['balance' => 300, 'problem' => null]);
        // تطبيق الموظف: فحص الرصيد
        \Laravel\Sanctum\Sanctum::actingAs($this->owner);
        $this->getJson('/api/v1/gift-cards/lookup?code='.urlencode($card->displayCode()))->assertOk()->assertJsonPath('data.balance', 300)->assertJsonPath('data.message', null);
        $this->getJson('/api/v1/gift-cards/lookup?code=6000000000000000')->assertStatus(422);
        $this->app['auth']->forgetGuards();
        auth()->guard('web')->logout();
        $this->get(route('gift-cards.public', $card->public_token))->assertOk()->assertSee('300.00')->assertDontSee($card->code);
    }

    public function test_store_credit_on_return_promo_expire_and_cancel(): void
    {
        // مرتجع نقدي عادي بطريقة «رصيد استرجاع» → قسيمة جديدة بالمبلغ ورقمها كامل في الإشعار
        $invoice = Invoice::find($this->sale([['method' => 'cash', 'amount' => 230]])->assertCreated()->json('id'));
        $this->actingAs($this->owner)->post(route('invoices.returns', $invoice), [
            'cash_register_id' => $this->register->id, 'items' => [['invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 1]], 'refund' => ['method' => 'gift_card'],
        ])->assertSessionHasNoErrors();
        $note = Invoice::where('kind', 'credit_note')->latest('id')->first();
        $credit = GiftCard::where('type', 'credit')->firstOrFail();
        $this->assertSame($note->id, $credit->invoice_id);
        $this->assertEqualsWithDelta(115, (float) $credit->balance, 0.001);
        $this->assertSame(0, CashMovement::where('source_type', 'invoice')->where('source_id', $note->id)->count());
        $this->get(route('invoices.print', $note))->assertOk()->assertSee($credit->displayCode());
        $this->assertBooks();

        // قسائم ترويجية (5 × 50): مصروف مقابل الالتزام
        $this->actingAs($this->owner)->post(route('gift-cards.promo'), ['amount' => 50, 'quantity' => 5, 'note' => 'حملة اليوم الوطني', 'expires_on' => '2026-12-31'])->assertSessionHasNoErrors();
        $promos = GiftCard::where('type', 'promo')->get();
        $this->assertCount(5, $promos);
        $this->assertCount(1, $promos->pluck('batch')->unique());
        $this->assertEqualsWithDelta(250, $this->balance('gift_card_promo'), 0.001);
        $this->get(route('gift-cards.batch', $promos->first()->batch))->assertOk();
        $this->assertBooks();

        // استخدام قسيمة كاملة ثم فحص الرصيد
        $p = $promos->first();
        $this->sale([['method' => 'gift_card', 'amount' => 50, 'gift_card' => $p->code], ['method' => 'cash', 'amount' => 65]], 1)->assertCreated();
        $this->assertSame('redeemed', $p->fresh()->status);
        $this->getJson(route('gift-cards.lookup', ['code' => $p->code]))->assertOk()->assertJson(['problem' => 'رصيد البطاقة مستخدم بالكامل.']);

        // الانتهاء: 4 قسائم ترويجية تعكس المصروف (200)
        Carbon::setTestNow(Carbon::parse('2027-01-02 09:00', config('app.display_timezone')));
        $this->artisan('gift-cards:expire')->assertSuccessful();
        $this->assertSame(4, GiftCard::where('status', 'expired')->count());
        $this->assertEqualsWithDelta(50, $this->balance('gift_card_promo'), 0.001);
        $this->sale([['method' => 'gift_card', 'amount' => 10, 'gift_card' => $promos->last()->code], ['method' => 'cash', 'amount' => 105]], 1)->assertStatus(422);
        $this->assertBooks();

        // إلغاء رصيد الاسترجاع بدون رد → إيراد أرصدة غير مستخدمة، وبطاقة مباعة بالرد نقدًا
        $this->actingAs($this->owner)->post(route('gift-cards.cancel', $credit), ['note' => 'تنازل العميل', 'refund' => 'none'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(115, $this->balance('gift_card_breakage'), 0.001);
        $sold = $this->sell(80);
        $this->actingAs($this->owner)->post(route('gift-cards.cancel', $sold), ['note' => 'طلب استرداد', 'refund' => 'cash', 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $sold->fresh()->status);
        $this->assertEqualsWithDelta(80, (float) CashMovement::where('category', 'gift_card_refund')->sum('amount'), 0.001);
        $this->assertBooks();

        // التقرير: آخر المدة = ح/2109
        $report = $this->get(route('reports.show', ['gift-cards', 'range' => 'custom', 'from' => '2026-11-01', 'to' => '2027-01-31']))->assertOk();
        $report->assertSee('بطاقات الهدايا والقسائم')->assertSee($sold->displayCode());
        $rows = (new \App\Reports\Parties\GiftCards)->rows(new \App\Reports\ReportContext(request()->merge(['range' => 'custom', 'from' => '2026-11-01', 'to' => '2027-01-31']), $this->owner, \App\Support\DateRange::fromRequest(request())));
        $this->assertEqualsWithDelta($this->balance('gift_cards'), $rows->sum('closing'), 0.001);
        $this->assertEqualsWithDelta(50, $rows->sum('used'), 0.001);

        // إعادة الترحيل تعطي نفس الأرصدة
        app(\App\Accounting\Ledger::class)->rebuild($this->owner->establishment_id);
        $this->assertBooks();
        $this->assertEqualsWithDelta(115, $this->balance('gift_card_breakage'), 0.001);
    }

    public function test_pin_topup_and_permissions(): void
    {
        $this->actingAs($this->owner)->put(route('gift-cards.settings'), ['validity_months' => 6, 'require_pin' => 1])->assertSessionHasNoErrors();
        $card = $this->sell(100);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $card->pin);
        $this->assertSame('2026-05-25', $card->expires_on->subYear()->format('Y-m-d'));
        $this->sale([['method' => 'gift_card', 'amount' => 100, 'gift_card' => $card->code], ['method' => 'cash', 'amount' => 130]])->assertStatus(422)->assertJsonFragment(['gift_card' => ['الرمز السري للبطاقة غير صحيح.']]);
        $this->sale([['method' => 'gift_card', 'amount' => 100, 'gift_card' => $card->code, 'gift_card_pin' => $card->pin], ['method' => 'cash', 'amount' => 130]])->assertCreated();

        $this->actingAs($this->owner)->post(route('gift-cards.top-up', $card), ['amount' => 50, 'cash_register_id' => $this->register->id, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(50, (float) $card->fresh()->balance, 0.001);
        $this->assertSame('active', $card->fresh()->status);
        $this->assertBooks();

        // شحن تزامن مع إلغاء البطاقة (مفقودة): الحالة تُقرأ بعد القفل، فلا تعود الملغاة نشطة ولا يُقبض مبلغ
        $stale = GiftCard::find($card->id);
        app(GiftCardService::class)->cancel($card->fresh(), $this->owner, 'بطاقة مفقودة');
        $movements = CashMovement::count();
        try {
            app(GiftCardService::class)->topUp($stale, $this->register, ['amount' => 70, 'method' => 'cash'], $this->owner);
            $this->fail('شُحنت بطاقة ملغاة');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertSame('cancelled', $card->fresh()->status);
        $this->assertEqualsWithDelta(0, (float) $card->fresh()->balance, 0.001);
        $this->assertSame($movements, CashMovement::count());
        $logs = DB::table('gift_card_transactions')->where('gift_card_id', $card->id)->count();
        try {
            app(GiftCardService::class)->cancel($stale, $this->owner, 'إلغاء مكرر');
            $this->fail('أُلغيت البطاقة مرتين');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('note', $e->errors());
        }
        $this->assertSame($logs, DB::table('gift_card_transactions')->where('gift_card_id', $card->id)->count());
        $this->assertBooks();

        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('role', '!=', 'owner')->whereHas('roleModel', fn ($q) => $q->where('name', 'كاشير'))->first();
        if ($cashier) {
            $this->actingAs($cashier)->post(route('gift-cards.promo'), ['amount' => 50, 'note' => 'x'])->assertForbidden();
            $this->actingAs($cashier)->post(route('gift-cards.cancel', $card), ['note' => 'x'])->assertForbidden();
        }
    }

    public function test_validity_choice_presets_custom_date_and_no_expiry(): void
    {
        // الافتراضي من الإعدادات (12 شهرًا)
        $this->assertSame('2027-11-25', $this->sell(100)->expires_on->toDateString());
        $this->assertSame('2027-11-25', $this->sell(100, ['validity' => ''])->expires_on->toDateString());
        // مدة جاهزة
        $this->assertSame('2027-05-25', $this->sell(100, ['validity' => '6'])->expires_on->toDateString());
        $this->assertSame('2028-11-25', $this->sell(100, ['validity' => '24'])->expires_on->toDateString());
        // بدون انتهاء رغم أن الافتراضي 12 شهرًا
        $this->assertNull($this->sell(100, ['validity' => 'none'])->expires_on);
        // تاريخ محدد: مطلوب ومستقبلي
        $this->actingAs($this->owner)->post(route('gift-cards.store'), ['amount' => 100, 'cash_register_id' => $this->register->id, 'method' => 'cash', 'validity' => 'custom'])
            ->assertSessionHasErrors('expires_on');
        $this->assertSame('2026-12-31', $this->sell(100, ['validity' => 'custom', 'expires_on' => '2026-12-31'])->expires_on->toDateString());
        // التاريخ المرسل مباشرة (عملاء قدامى) ما زال يُقبل
        $this->assertSame('2027-01-15', $this->sell(100, ['expires_on' => '2027-01-15'])->expires_on->toDateString());
        $this->actingAs($this->owner)->post(route('gift-cards.store'), ['amount' => 100, 'cash_register_id' => $this->register->id, 'method' => 'cash', 'validity' => '7'])
            ->assertSessionHasErrors('validity');
        // القسيمة الترويجية بالخيار نفسه
        $this->actingAs($this->owner)->post(route('gift-cards.promo'), ['amount' => 50, 'note' => 'حملة', 'validity' => '3'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-25', GiftCard::latest('id')->first()->expires_on->toDateString());
        // النافذة: قائمة المدد وآخرها «تاريخ محدد»
        $this->actingAs($this->owner)->get(route('gift-cards.index'))->assertOk()
            ->assertSeeInOrder(['name="validity"', 'الافتراضي (12 شهرًا)', '6 أشهر', 'سنتان', 'بدون انتهاء', 'تاريخ محدد…'], false);
    }

    public function test_print_carries_brand_logo_and_unbroken_number(): void
    {
        $card = $this->sell(150);
        $est = $this->owner->establishment;

        // بلا براند ولا شعار: اسم المنشأة في الرأس
        $this->actingAs($this->owner)->get(route('gift-cards.print', $card))->assertOk()
            ->assertSee($est->name)->assertDontSee('class="chip"', false)
            ->assertSeeInOrder(['رقم البطاقة', $card->displayCode(), 'صالحة حتى', $card->expires_on->format('m/y')]);

        // بالبراند والشعار: البراند في الوجهين والإيصال، والاسم النظامي سطر صغير في الإيصال
        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/gc.png', 'png');
        $est->update(['brand_name' => 'سبيل', 'settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/gc.png']])]);
        $logo = 'data:image/png;base64,'.base64_encode('png');
        $this->get(route('gift-cards.print', $card))->assertOk()
            ->assertSee('<span class="chip"><img src="'.$logo.'"', false)
            ->assertSeeInOrder(['class="brand">سبيل', 'class="brand">سبيل'], false);
        $this->get(route('gift-cards.print', [$card, 'format' => '80']))->assertOk()
            ->assertSeeInOrder(['<img class="logo" src="'.$logo.'"', 'سبيل', $est->name, __(GiftCard::TYPES[$card->type])], false);
        $this->get(route('gift-cards.print', [$card, 'format' => 'card', 'pdf' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // أزرار المقاس في نافذة المعاينة: الثلاثة كلها، والمحدد هو المقاس المعروض فعلًا (لا «حراري 80» فوق البطاقة)
        $bar = fn ($html) => preg_replace('/\s+/', ' ', $html);
        $html = $bar($this->get(route('gift-cards.print', $card))->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/href="\?format=card" data-pd-format data-pd-active /', $html);
        $this->assertDoesNotMatchRegularExpression('/href="\?format=80" data-pd-format data-pd-active /', $html);
        $html = $bar($this->get(route('gift-cards.print', [$card, 'format' => '80']))->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/href="\?format=80" data-pd-format data-pd-active /', $html);
        $this->assertDoesNotMatchRegularExpression('/href="\?format=card" data-pd-format data-pd-active /', $html);
    }

    public function test_monochrome_logo_is_white_on_the_black_face_and_colored_logo_keeps_its_chip(): void
    {
        $card = $this->sell(150);
        $est = $this->owner->establishment;
        $png = function (array $rgb) {
            $img = imagecreatetruecolor(40, 20);
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagefilledrectangle($img, 5, 5, 35, 15, imagecolorallocate($img, ...$rgb));
            ob_start();
            imagepng($img);

            return ob_get_clean();
        };

        // أسود على شفاف: يُعكس أبيض على الوجه الأسود بلا شريحة، ويبقى أسود على الظهر
        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/mono.png', $png([0, 0, 0]));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/mono.png']])]);
        $html = $this->actingAs($this->owner)->get(route('gift-cards.print', $card))->assertOk()
            ->assertSee('<img class="flogo" src="data:image/png;base64,', false)
            ->assertDontSee('class="chip"', false)->getContent();
        preg_match('/class="flogo" src="data:image\/png;base64,([^"]+)"/', $html, $m);
        $white = imagecreatefromstring(base64_decode($m[1]));
        $this->assertSame([255, 255, 255], array_values(array_slice(imagecolorsforindex($white, imagecolorat($white, 20, 10)), 0, 3)));
        $this->assertSame(127, imagecolorsforindex($white, imagecolorat($white, 0, 0))['alpha']);

        // ملوّن: يبقى كما هو على شريحة بيضاء
        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/color.png', $png([200, 30, 40]));
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/color.png']])]);
        $this->get(route('gift-cards.print', $card))->assertOk()
            ->assertSee('<span class="chip"><img', false)->assertDontSee('class="flogo"', false);
        $this->get(route('gift-cards.print', [$card, 'format' => 'card', 'pdf' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_expiry_reads_the_card_after_locking_it(): void
    {
        $spent = $this->sell(100, ['validity' => 'custom', 'expires_on' => '2026-12-31']);
        $extended = $this->sell(100, ['validity' => 'custom', 'expires_on' => '2026-12-31']);
        $this->assertSame('2026-12-31', $spent->expires_on->format('Y-m-d'));
        Carbon::setTestNow(Carbon::parse('2027-01-02 09:00', config('app.display_timezone')));
        // بعد أن قرأ أمر الانتهاء القائمة: سُدد 60 من بطاقة، ومُدّدت الأخرى (BUG-4349)
        $done = [];
        GiftCard::retrieved(function (GiftCard $card) use (&$done, $spent, $extended) {
            if (isset($done[$card->id]) || $card->status !== 'active') {
                return;
            }
            $done[$card->id] = true;
            match ($card->id) {
                $spent->id => DB::table('gift_cards')->where('id', $card->id)->update(['balance' => 40]),
                $extended->id => DB::table('gift_cards')->where('id', $card->id)->update(['expires_on' => '2027-06-30']),
                default => null,
            };
        });
        $this->assertSame(1, app(GiftCardService::class)->expire());
        $this->assertCount(2, $done);
        $this->assertSame('expired', $spent->fresh()->status);
        $this->assertEqualsWithDelta(-40, (float) $spent->transactions()->where('type', 'expire')->value('amount'), 0.001, 'الإيراد = الرصيد المتبقي فعلًا');
        $this->assertSame('active', $extended->fresh()->status);
        $this->assertEqualsWithDelta(100, (float) $extended->fresh()->balance, 0.001);
    }

    public function test_extend_refuses_a_card_expired_or_cancelled_meanwhile(): void
    {
        $card = $this->sell(100, ['validity' => 'custom', 'expires_on' => '2026-12-31']);
        // نسخة الصفحة قديمة: أُلغيت البطاقة من جهاز آخر قبل «تمديد» (BUG-4349)
        DB::table('gift_cards')->where('id', $card->id)->update(['status' => 'cancelled', 'balance' => 0]);
        try {
            app(GiftCardService::class)->extend($card, '2027-12-31', $this->owner);
            $this->fail('مُدّدت بطاقة ملغاة');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame('2026-12-31', $card->fresh()->expires_on->format('Y-m-d'));
        }
    }

    public function test_action_dialogs_are_titled_by_their_action_not_add(): void
    {
        $card = $this->sell(100);
        $this->actingAs($this->owner)->get(route('gift-cards.index'))->assertOk()
            ->assertSee('data-fixed-title="بيع بطاقة هدية"', false)->assertSee('data-fixed-title="إصدار قسائم ترويجية"', false)
            ->assertDontSee('إضافة بطاقة هدية')->assertDontSee('إضافة قسائم ترويجية');
        $this->get(route('gift-cards.show', $card))->assertOk()
            ->assertSee('data-fixed-title="إلغاء البطاقة"', false)->assertSee('data-fixed-title="تغيير تصميم البطاقة"', false)
            ->assertSee('data-fixed-title="شحن رصيد"', false)->assertSee('data-fixed-title="تمديد الصلاحية"', false)
            ->assertDontSee('إضافة إلغاء البطاقة')->assertDontSee('إضافة تصميم البطاقة')->assertDontSee('إضافة شحن رصيد');
    }
}
