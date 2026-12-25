<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** صفحة تأكيد طلب المنيو وإيصاله (TAS-3140): رقم الطلب وحالته، والأصناف والرسوم والضريبة، والطباعة والتحميل والرابط الدائم */
class MenuReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم الإيصال', 'owner_name' => 'سالم', 'email' => 'receipt@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'receipt@food.test')->first();
        $this->owner->establishment->update(['vat_number' => '311111111100003', 'cr_number' => '1010999888']);
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        $this->put(route('menu-settings.update', $this->register->branch), ['ordering' => [
            'pickup' => ['on' => 1, 'minutes' => 15], 'delivery' => ['on' => 1, 'fee' => 10],
        ]])->assertSessionHasNoErrors();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function token(): string
    {
        return $this->register->branch->fresh()->menuKey();
    }

    private function deliveryOrder()
    {
        return $this->postJson(route('branch.menu.order', $this->token()), [
            'method' => 'delivery', 'name' => 'أحمد', 'phone' => '0551234567', 'address' => 'حي النرجس، شارع 12', 'notes' => 'بدون بصل',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2, 'note' => 'مستوي جيدًا']],
        ])->assertCreated();
    }

    public function test_order_returns_a_permanent_receipt_link_that_follows_the_order_until_it_is_ready(): void
    {
        $res = $this->deliveryOrder();
        $req = TableRequest::findOrFail($res->json('id'));
        $receipt = route('branch.menu.receipt', [$this->token(), $req->public_id], false);
        $res->assertJsonPath('receipt', $receipt)->assertJsonPath('number', strtoupper(substr($req->public_id, -8)));
        $this->assertGreaterThan(0, $req->items[0]['vat']);

        $this->get($receipt)->assertOk()
            ->assertSee('تم إرسال طلبك')->assertSee('بانتظار تأكيد المطعم')->assertSee(strtoupper(substr($req->public_id, -8)))
            ->assertSee('برجر لحم')->assertSee('مستوي جيدًا')->assertSee('بدون بصل')->assertSee('توصيل')->assertSee('حي النرجس، شارع 12')
            ->assertSee('رسوم التوصيل')->assertSee('70.00')->assertSee('ضريبة القيمة المضافة (مشمولة)')->assertSee(number_format($req->items[0]['vat'], 2))
            // صفحة عامة (BUG-3559): العلامة التجارية والرقم الضريبي، بلا السجل التجاري
            ->assertSee('311111111100003')->assertDontSee('1010999888')->assertDontSee('السجل التجاري')->assertSee('مطعم الإيصال')
            ->assertSee('<svg', false)->assertSee('طباعة')->assertSee('تحميل PDF')->assertSee($receipt.'/pdf?dl=1', false)
            ->assertSee('هذا إيصال طلب وليس فاتورة ضريبية')
            // TAS-3397: سطر الدفع حسب الوسيلة (لم يختر الزبون دفعًا إلكترونيًا)، والضريبة لمنشأة مسجلة
            ->assertSee('data-pay-line', false)->assertSee('يُدفع عند التوصيل')->assertSee('الأسعار شاملة ضريبة القيمة المضافة.')
            ->assertDontSee('ما لم يُتفق على غير ذلك')->assertDontSee('مدفوع إلكترونيًا');

        $order = RestaurantOrder::findOrFail($this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk()->json('order.id'));
        auth()->logout();
        $this->get($receipt)->assertOk()->assertSee('طلب رقم '.$order->number)->assertSee('#'.$order->number)->assertSee('مؤكد وقيد التحضير');

        KitchenTicket::where('restaurant_order_id', $order->id)->update(['status' => 'ready']);
        $this->get($receipt)->assertSee('جاهز وفي الطريق إليك');
        $order->update(['status' => 'cancelled']);
        $this->get($receipt)->assertSee('اعتذر المطعم عن الطلب');
    }

    /** طلب حسن (25/12): إيصال الطلب المرفوض لا يعرض متابعة ولا طباعة، بل «أعد الطلب» الذي يعيد أصنافه إلى سلة المنيو */
    public function test_a_rejected_order_offers_to_order_again_instead_of_tracking(): void
    {
        $receipt = $this->deliveryOrder()->json('receipt');
        $req = TableRequest::latest('id')->first();
        $this->get($receipt)->assertSee('امسح الرمز لمتابعة الطلب.')->assertDontSee('data-order-again', false);

        $this->actingAs($this->owner)->postJson(route('restaurant.requests.reject', $req), ['register' => $this->register->id, 'reason' => 'نفدت بعض الأصناف'])->assertOk();
        auth()->logout();
        $page = $this->get($receipt)->assertOk()->assertSee('لم يُقبل طلبك')->assertDontSee('تم إرسال طلبك')->assertSee('اعتذر المطعم عن الطلب: نفدت بعض الأصناف')
            ->assertSee('?again='.$req->public_id, false)->assertDontSee('امسح الرمز لمتابعة الطلب.')->assertDontSee('onclick="print()"', false)->assertDontSee('تحميل PDF');

        // المنيو بالرابط يحمل أصناف الطلب لتعود إلى السلة، ورمز غير موجود لا يحمل شيئًا
        $menu = $this->register->branch->fresh()->menuUrl();
        $this->get($menu.'?again='.$req->public_id)->assertOk()->assertViewHas('again', [['product_id' => $this->burger->id, 'quantity' => 2, 'modifiers' => [], 'note' => 'مستوي جيدًا']]);
        $this->get($menu.'?again=AAAAAAAAAAAAAAAAAAAA')->assertOk()->assertViewHas('again', []);
    }

    /** طلب حسن (25/12): «المطعم» في صفحات الزبون باسم المنشأة حسب نشاطها، فمحل الحلويات «اعتذر محل الحلويات عن الطلب» */
    public function test_customer_pages_name_the_venue_by_its_activity(): void
    {
        $receipt = $this->deliveryOrder()->json('receipt');
        $req = TableRequest::latest('id')->first();
        $this->get($receipt)->assertSee('بانتظار تأكيد المطعم');
        $this->register->branch->activity->update(['kind' => 'sweets']);
        $this->get($receipt)->assertSee('بانتظار تأكيد محل الحلويات')->assertDontSee('بانتظار تأكيد المطعم');

        $req->update(['status' => 'rejected']);
        $this->get($receipt)->assertSee('اعتذر محل الحلويات عن الطلب')->assertDontSee('اعتذر المطعم');
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get($receipt)->assertSee('sweets shop declined')->assertDontSee('restaurant declined');
        $this->register->branch->activity->update(['kind' => 'cafe']);
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')->get($receipt)->assertSee('اعتذر المقهى عن الطلب');
    }

    /** BUG-3559: طلب الاستلام من نقطة يعرض اسمها وعنوانها وإرشاداتها وزر الاتجاهات في خرائط Google */
    public function test_pickup_point_receipt_shows_the_point_and_directions(): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->register->branch), ['ordering' => [
            'pickup' => ['on' => 1, 'minutes' => 15],
            'point' => ['on' => 1, 'name' => 'سوبر ماركت دبي', 'address' => 'حي الملقا', 'note' => 'اتصل عند الوصول', 'lat' => 16.87372, 'lng' => 42.63765],
        ]])->assertSessionHasNoErrors();
        auth()->logout();
        $res = $this->postJson(route('branch.menu.order', $this->token()), ['method' => 'pickup', 'name' => 'حسن', 'phone' => '0594468637',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertCreated();
        $req = TableRequest::findOrFail($res->json('id'));
        $page = $this->get(route('branch.menu.receipt', [$this->token(), $req->public_id]))->assertOk();
        // الطريقة «استلام من نقطة»، واسم النقطة يظهر مرة واحدة في قسمها
        $page->assertSee('استلام من نقطة')->assertDontSee('استلام من المحل');
        $this->assertSame(1, substr_count($page->getContent(), 'سوبر ماركت دبي'));
        $page->assertSee('data-point', false)->assertSee('سوبر ماركت دبي')->assertSee('حي الملقا')->assertSee('اتصل عند الوصول')
            ->assertSee('google.com/maps/dir/?api=1&amp;destination=16.87372,42.63765', false)->assertSee('الاتجاهات في خرائط Google');
    }

    /** TAS-3397: منشأة غير مسجلة في ضريبة القيمة المضافة: لا عبارة ضريبية ولا «فاتورة ضريبية» في الإيصال ولا في PDF، بالعربية والإنجليزية */
    public function test_receipt_of_an_establishment_without_vat_number_has_no_tax_wording(): void
    {
        $this->owner->establishment->update(['vat_number' => null]);
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $url = route('branch.menu.receipt', [$this->token(), $req->public_id]);
        $this->get($url)->assertOk()->assertSee('يُدفع عند التوصيل')->assertSee('70.00')
            ->assertSee('هذا إيصال طلب وليس فاتورة. تصدر الفاتورة عند تسليم الطلب.')->assertDontSee('ضريب')->assertDontSee('311111111100003');
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get($url)->assertOk()->assertSee('Pay on delivery')
            ->assertSee('This is an order receipt, not an invoice. The invoice is issued when the order is delivered.')->assertDontSee('VAT')->assertDontSee('tax invoice');

        // نص ملف PDF من القالب نفسه
        app()->setLocale('ar');
        $req->refresh();
        $html = view('restaurant.menu-receipt-pdf', \App\Support\MenuReceipt::data($req, [], false) + ['qr' => ''])->render();
        $this->assertStringContainsString('يُدفع عند التوصيل', $html);
        $this->assertStringContainsString('هذا إيصال طلب وليس فاتورة. تصدر الفاتورة عند تسليم الطلب.', $html);
        $this->assertStringNotContainsString('ضريب', $html);

        $this->owner->establishment->update(['vat_number' => '311111111100003']);
        $html = view('restaurant.menu-receipt-pdf', \App\Support\MenuReceipt::data($req->fresh(), [], false) + ['qr' => ''])->render();
        $this->assertStringContainsString('هذا إيصال طلب وليس فاتورة ضريبية. تصدر الفاتورة الضريبية عند تسليم الطلب.', $html);
        $this->assertStringContainsString('311111111100003', $html);
    }

    public function test_receipt_downloads_as_pdf_and_prints(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $pdf = route('branch.menu.receipt.pdf', [$this->token(), $req->public_id]);

        $res = $this->get($pdf.'?dl=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringStartsWith('attachment; filename="receipt-', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline', $this->get($pdf)->assertOk()->headers->get('Content-Disposition'));
    }

    public function test_receipt_is_in_english_and_menu_lines_link_to_it(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get(route('branch.menu.receipt', [$this->token(), $req->public_id]))->assertOk()
            ->assertSee('Your order has been sent')->assertSee('Awaiting restaurant confirmation')->assertSee('Order reference')->assertSee('Download PDF')
            ->assertSee('VAT (included)')->assertSee('dir="ltr"', false);
        $this->get('/m/'.$this->token())->assertOk()->assertSee('Receipt');
    }

    public function test_receipt_needs_the_exact_order_token_of_this_branch(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $this->get(route('branch.menu.receipt', [$this->token(), str_repeat('a', 20)]))->assertNotFound();
        $this->get('/m/'.$this->token().'/o/'.$req->id)->assertNotFound();

        // طلب من فرع آخر لا يُفتح من منيو هذا الفرع
        $other = tap($this->register->branch->replicate(['menu_token', 'menu_slug', 'public_id'])->fill(['code' => 'B2']))->save();
        $req->update(['branch_id' => $other->id]);
        $this->get(route('branch.menu.receipt', [$this->token(), $req->public_id]))->assertNotFound();
    }

    /** TAS-3399: كل طلب صف أعلى المنيو (المرجع ثم الرقم، والوقت، والحالة كما في الإيصال، والمبلغ) يفتح إيصاله في نافذة سفلية */
    public function test_menu_order_rows_carry_time_state_and_total_and_open_the_receipt_in_a_sheet(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $receipt = route('branch.menu.receipt', [$this->token(), $req->public_id], false);
        $status = fn () => $this->getJson(route('branch.menu.status', ['token' => $this->token(), 'ids' => $req->id]))->assertOk()->json('requests.0');

        $row = $status();
        $this->assertSame([strtoupper(substr($req->public_id, -8)), 'pending', 'بانتظار تأكيد المطعم', 70.0, $receipt, null, null],
            [$row['ref'], $row['state'], $row['state_label'], (float) $row['total'], $row['receipt'], $row['pay_url'], $row['number']]);
        $this->assertSame($req->created_at->toIso8601String(), $row['placed']);

        $order = RestaurantOrder::findOrFail($this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', $req), ['register' => $this->register->id])->assertOk()->json('order.id'));
        auth()->logout();
        $this->assertSame([$order->number, 'accepted', 'مؤكد وقيد التحضير'], [$status()['number'], $status()['state'], $status()['state_label']]);
        KitchenTicket::where('restaurant_order_id', $order->id)->update(['status' => 'ready']);
        $this->assertSame(['ready', 'جاهز وفي الطريق إليك'], [$status()['state'], $status()['state_label']]);
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9');
        $this->assertSame('Ready and on its way to you', $this->getJson(route('branch.menu.status', ['token' => $this->token(), 'ids' => $req->id]))->json('requests.0.state_label'));
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');

        // المنيو فيه النافذة السفلية، والإيصال المضمّن بلا زر العودة ولا التذييل، وروابطه تفتح في المنيو نفسه
        $this->get('/m/'.$this->token())->assertOk()->assertSee('id="mRc"', false)->assertSee('id="mRcFrame"', false)->assertSee('id="mOrd"', false)->assertSee('طلباتك النشطة (:n)')->assertSee('أكمل الدفع')
            ->assertSee('طلباتك السابقة (:n)')->assertSee('data-past-orders', false); // BUG-4390: طريق إلى «طلباتي» بلا طلب نشط
        $this->get($receipt.'?embed=1')->assertOk()->assertSee('<base target="_top">', false)->assertSee('#'.$order->number)
            ->assertDontSee('العودة إلى القائمة')->assertSee('تحميل PDF');
        $this->get($receipt)->assertOk()->assertDontSee('<base target="_top">', false)->assertSee('العودة إلى القائمة');
    }

    /** TAS-3401: كل طلب في تبويب من «طلباتي» (الحالية، والقادمة المجدولة، والسابقة)، وانتهاء مهلة الدفع حالة سابقة لا «بانتظار الدفع» */
    public function test_menu_orders_are_grouped_into_current_upcoming_and_past(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $row = fn () => $this->getJson(route('branch.menu.status', ['token' => $this->token(), 'ids' => $req->id]))->assertOk()->json('requests.0');

        $this->assertSame(['pending', 'current'], [$row()['state'], $row()['group']]);
        $this->assertNotEmpty($row()['way']);

        // مجدول لموعد لم يحن
        $req->update(['contact' => ['at' => now(config('app.display_timezone'))->addHours(3)->format('Y-m-d H:i')] + $req->contact]);
        $this->assertSame('upcoming', $row()['group']);
        $req->update(['contact' => array_diff_key($req->contact, ['at' => 1])]);

        // مفتوح منذ أكثر من 12 ساعة: سابق
        $req->forceFill(['created_at' => now()->subHours(13)])->save();
        $this->assertSame('past', $row()['group']);
        $req->forceFill(['created_at' => now()])->save();

        // بانتظار الدفع ولا رابط دفع مفتوح: انتهت المهلة
        $req->update(['status' => \App\Services\MenuPayments::UNPAID, 'pay_request_id' => null]);
        $this->assertSame(['expired', 'انتهت مهلة الدفع', 'past', null], [$row()['state'], $row()['state_label'], $row()['group'], $row()['pay_url']]);
        $this->get(route('branch.menu.receipt', [$this->token(), $req->public_id]))->assertOk()->assertSee('لم يُرسل طلبك')->assertSee('انتهت مهلة الدفع. أرسل الطلب من المنيو من جديد.')->assertDontSee('data-pay-now', false);

        $req->update(['status' => 'rejected']);
        $this->assertSame(['rejected', 'past'], [$row()['state'], $row()['group']]);
    }

    /** TAS-3401: الإيصال بمظهر المنيو: الفاتح دائمًا لا يتحول داكنًا مع الجهاز، وداخل المنيو يتبع مظهره الحالي */
    public function test_receipt_follows_the_menu_theme(): void
    {
        $req = TableRequest::findOrFail($this->deliveryOrder()->json('id'));
        $url = route('branch.menu.receipt', [$this->token(), $req->public_id]);

        $this->register->branch->forceFill(['menu_design' => ['mode' => 'light']])->save();
        $this->get($url)->assertOk()->assertDontSee("classList.add('dark')", false)->assertSee('<meta name="theme-color" content="#ffffff">', false);
        $this->get($url.'?embed=1&theme=dark')->assertOk()->assertSee("classList.add('dark')", false);
        $this->get($url.'?theme=dark')->assertOk()->assertDontSee("classList.add('dark')", false);
        $this->get($url.'?embed=1&theme=light')->assertOk()->assertDontSee("classList.add('dark')", false)->assertSee('bg-white dark:bg-slate-900 text-slate-900', false);

        $this->register->branch->forceFill(['menu_design' => ['mode' => 'toggle']])->save();
        $this->get($url)->assertOk()->assertSee('prefers-color-scheme: dark', false);
    }
}
