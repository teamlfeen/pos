<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OrderEvent;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\Role;
use App\Models\User;
use App\Platform\ActivityAccess;
use App\Services\BranchChannels;
use App\Services\RegisterSessionService;
use App\Services\RestaurantOrders;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-3930: صفحة الطلبات تعرض حالة كل طلب مغلق (مكتمل، مرتجع جزئيًا، مرفوض ينتظر المرتجع، مرتجع بالكامل، ملغى)، و«الطلبات» تحت المبيعات */
class OrderStatesPageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ActivityAccess::saveDefaults(false, [], false);
        $this->signupStore([
            'store_name' => 'مطعم الحالات', 'owner_name' => 'سالم', 'email' => 'states@food.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'states@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['shop', 'menu'])]);
        BranchChannels::forget();
    }

    /** طلب استلام مدفوع في فرع بلا محل (فاتورته على صندوق القناة) */
    private function paidOrder(string $name): RestaurantOrder
    {
        $this->actingAs($this->owner)->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => $name, 'phone' => '0551112233',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $order = RestaurantOrder::latest('id')->firstOrFail();
        $this->post(route('menu-orders.action', [$order, 'complete']), ['method' => 'cash'])->assertSessionHas('status');

        return $order->fresh();
    }

    private function giveBack(RestaurantOrder $order, float $qty): void
    {
        $invoice = $order->invoice;
        $this->post(route('invoices.returns', $invoice), ['cash_register_id' => CashRegister::channel($this->register->branch)->id,
            'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => $qty]], 'refund' => ['method' => 'cash'], 'reason' => 'اختبار'])->assertSessionHasNoErrors();
    }

    private function tab(string $tab): string
    {
        return $this->actingAs($this->owner)->get(route('menu-orders.index', ['tab' => $tab]))->assertOk()->getContent();
    }

    private function row(string $html, RestaurantOrder $order): ?string
    {
        return preg_match('/<tr data-menu-order="'.$order->public_id.'"[^>]*>(.*?)<\/tr>/s', $html, $m) ? $m[1] : null;
    }

    public function test_each_closed_order_shows_its_real_state_in_the_right_tab(): void
    {
        DB::table('branches')->where('establishment_id', $this->owner->establishment_id)->update(['channels' => json_encode(['menu']), 'site_type' => 'cloud',
            'menu_ordering' => json_encode(['pickup' => ['on' => true]])]);
        BranchChannels::forget();
        \App\Models\RegisterSession::whereNull('closed_at')->update(['closed_at' => now()]);

        $done = $this->paidOrder('مكتمل');
        $partial = $this->paidOrder('جزئي');
        $this->giveBack($partial, 1);
        $rejected = $this->paidOrder('مرفوض');
        $ticket = KitchenTicket::where('restaurant_order_id', $rejected->id)->firstOrFail();
        $this->postJson(route('kitchen.tickets.cancel', $ticket), ['reason' => 'نفد أحد الأصناف'])->assertOk();
        $returned = $this->paidOrder('مرتجع');
        $this->giveBack($returned, 2);
        $this->post(route('menu-orders.store'), ['branch_id' => $this->register->branch_id, 'service' => 'pickup', 'name' => 'ملغى', 'phone' => '0551112244',
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $cancelled = RestaurantOrder::latest('id')->firstOrFail();
        $this->post(route('menu-orders.action', [$cancelled, 'cancel']), ['reason' => 'طلب العميل الإلغاء'])->assertSessionHas('status');

        // المكتملة: المكتمل والمرتجع جزئيًا فقط، لا المرفوض ولا المرتجع بالكامل
        $paid = $this->tab('paid');
        $this->assertStringContainsString('data-order-state="paid"', $this->row($paid, $done));
        $this->assertStringContainsString('data-order-state="partial"', $this->row($paid, $partial));
        $this->assertStringContainsString(__('مكتمل — مرتجع جزئيًا'), $this->row($paid, $partial));
        $this->assertNull($this->row($paid, $rejected));
        $this->assertNull($this->row($paid, $returned));
        $this->assertNull($this->row($paid, $cancelled));

        // المرتجعة: المرفوض بزر «إصدار المرتجع» الكامل، والمرتجع بالكامل بلا زر استرجاع
        $ret = $this->tab('returned');
        $this->assertStringContainsString(__('مرفوض — بانتظار المرتجع'), $this->row($ret, $rejected));
        $this->assertStringContainsString(e(route('invoices.show', [$rejected->invoice, 'return' => 1, 'all' => 1])), $this->row($ret, $rejected));
        $this->assertStringContainsString(__('مرتجع بالكامل'), $this->row($ret, $returned));
        $this->assertStringNotContainsString('data-menu-return', $this->row($ret, $returned));
        $this->assertNull($this->row($ret, $done));
        $this->assertNull($this->row($ret, $cancelled));

        $this->assertStringContainsString('data-order-state="cancelled"', $this->row($this->tab('cancelled'), $cancelled));

        // العدادات ومبيعات اليوم بلا المرتجع والمرفوض
        $res = $this->get(route('menu-orders.index'));
        $res->assertViewHas('counts', fn ($c) => $c['paid'] === 2 && $c['returned'] === 2 && $c['cancelled'] === 1);
        $res->assertViewHas('today', fn ($t) => abs($t['sales'] - (float) $done->total - (float) $partial->total) < 0.01);
    }

    public function test_orders_is_a_sales_link_named_orders(): void
    {
        $html = $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->getContent();
        $sales = mb_substr($html, mb_strpos($html, __('المبيعات')));
        $sales = mb_substr($sales, 0, mb_strpos($sales, __('الطلبات الداخلية')) ?: mb_strlen($sales));
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('menu-orders.index'), '#').'"[^>]*>.*?<span[^>]*>\s*'.preg_quote(__('الطلبات'), '#').'\s*</span>#su', $sales);
        $this->assertStringNotContainsString(__('طلبات المنيو').'</span>', $html);
        $this->actingAs($this->owner)->get(route('menu-orders.index'))->assertOk()->assertSeeInOrder(['<h1', '>'.__('الطلبات').'</h1>'], false);
    }
}
