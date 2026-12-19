<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DiningTable;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** نوع اختيار الإضافات وتكرار الخيار بعدد (TAS-3640): بكج 6 حبات يوزّعها العميل على النكهات */
class ModifierQuantityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $box;

    private Product $dough;

    private ModifierGroup $flavours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'كوكيز التجربة', 'owner_name' => 'سارة', 'email' => 'qty@cookie.test', 'phone' => '0501112266',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'qty@cookie.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'بكج 6 حبات', 'sku' => 'BX6', 'type' => 'service', 'unit' => 'علبة', 'price' => 60, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'عجينة ماربل', 'sku' => 'DM1', 'type' => 'stock', 'unit' => 'حبة', 'price' => 0, 'cost' => 1.5, 'is_active' => 1, 'is_sellable' => 0])->assertSessionHasNoErrors();
        $this->box = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'BX6'])->firstOrFail();
        $this->dough = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'DM1'])->firstOrFail();
        app(StockService::class)->move($this->register->location_id, $this->dough, 50, 'manual_fill', null, $this->owner, 1.5);

        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'النكهات', 'kind' => 'multiple', 'required' => '1', 'min_select' => '6', 'max_select' => '6', 'allow_qty' => '1',
            'options' => [['name' => 'كلاسيك', 'price' => ''], ['name' => 'ماربل', 'price' => '1', 'product_id' => $this->dough->id, 'quantity' => '1'], ['name' => 'سموزر', 'price' => '2', 'max_qty' => '2']],
            'products' => [$this->box->id],
        ])->assertRedirect(route('restaurant.modifiers.index'))->assertSessionHasNoErrors();
        $this->flavours = ModifierGroup::where(['establishment_id' => $this->owner->establishment_id, 'name' => 'النكهات'])->firstOrFail();
    }

    private function opt(string $name): int
    {
        return ModifierOption::where('modifier_group_id', $this->flavours->id)->where('name', $name)->value('id');
    }

    /** كلاسيك 2، ماربل 3، سموزر 1 */
    private function mix(): array
    {
        return [$this->opt('ماربل'), $this->opt('كلاسيك'), $this->opt('ماربل'), $this->opt('سموزر'), $this->opt('كلاسيك'), $this->opt('ماربل')];
    }

    private function sell(array $items): TestResponse
    {
        return $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'items' => $items, 'payments' => [['method' => 'cash', 'amount' => 500]]]);
    }

    private function level(): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $this->dough->id])->value('quantity');
    }

    public function test_the_group_type_and_limits_are_set_in_settings(): void
    {
        $g = $this->flavours;
        $this->assertSame([6, 6, true, 'multiple'], [$g->min_select, $g->max_select, $g->allow_qty, $g->kind()]);
        $this->assertSame([null, null, 2], $g->options->pluck('max_qty')->all());
        $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk()->assertSee('اختر 6 · بالعدد')->assertSee('نوع الاختيار')->assertSee('يتكرر الخيار بعدد');

        // خيار واحد: لا تكرار ولا حدود أخرى، والنموذج القديم (required وmax_select بلا kind) يبقى يعمل
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'التغليف', 'kind' => 'single', 'required' => '1', 'max_select' => '6', 'allow_qty' => '1', 'options' => [['name' => 'علبة'], ['name' => 'كيس']]])->assertSessionHasNoErrors();
        $wrap = ModifierGroup::where('name', 'التغليف')->first();
        $this->assertSame([1, 1, false, 'إجباري · خيار واحد'], [$wrap->min_select, $wrap->max_select, $wrap->allow_qty, $wrap->ruleLabel()]);
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'صوص', 'required' => '0', 'max_select' => '2', 'options' => [['name' => 'أ'], ['name' => 'ب'], ['name' => 'ج']]])->assertSessionHasNoErrors();
        $this->assertSame([0, 2, false], [($s = ModifierGroup::where('name', 'صوص')->first())->min_select, $s->max_select, $s->allow_qty]);

        // بلا تكرار لا يزيد الحد الأدنى عن عدد الخيارات، والأدنى لا يتجاوز الأقصى
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'x', 'kind' => 'multiple', 'required' => '1', 'min_select' => '4', 'options' => [['name' => 'أ'], ['name' => 'ب']]])->assertSessionHasErrors('min_select');
        $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), ['name' => 'x', 'kind' => 'multiple', 'required' => '1', 'min_select' => '6', 'max_select' => '4', 'allow_qty' => '1', 'options' => [['name' => 'أ']]])->assertSessionHasErrors('min_select');
    }

    public function test_every_screen_receives_the_quantity_rule(): void
    {
        $pos = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->viewData('products')->firstWhere('id', $this->box->id);
        $this->assertTrue($pos['mods'][0]['qty']);
        $this->assertSame([null, null, 2], collect($pos['mods'][0]['options'])->pluck('max')->all());
        // تطبيق الموظف
        auth()->logout();
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'qty@cookie.test', 'password' => 'Secret123', 'device_name' => 'iPad'])->assertOk()->json('token');
        $item = collect($this->getJson('/api/v1/products?register_id='.$this->register->id, ['Authorization' => 'Bearer '.$token])->assertOk()->json('data'))->firstWhere('id', $this->box->id);
        $api = $item['modifiers'][0];
        $this->assertSame([true, 6, 6], [$api['allow_qty'], $api['min'], $api['max']]);
        $this->assertSame(2, $api['options'][2]['max_qty']);
    }

    public function test_quantities_are_priced_deducted_printed_and_returned(): void
    {
        $r = $this->sell([['product_id' => $this->box->id, 'quantity' => 2, 'modifiers' => $this->mix()]])->assertCreated();
        $line = Invoice::with('items')->findOrFail($r->json('id'))->items[0];
        // 60 + ماربل 1 × 3 + سموزر 2 × 1
        $this->assertEqualsWithDelta(65, (float) $line->line_total / 2, 0.01);
        $this->assertSame('كلاسيك ×2، ماربل ×3، سموزر', $line->modifiersText());
        $this->assertSame([2, 3, null], array_map(fn ($m) => $m['qty'] ?? null, $line->modifiers));
        $this->assertEquals(3.0, $line->modifiers[1]['price']);
        // ماربل يخصم حبة عجين عن كل حبة: 3 × 2 علبة، وتكلفتها في تكلفة السطر
        $this->assertEquals(44, $this->level());
        $this->assertEquals(4.5, (float) $line->unit_cost);
        $this->actingAs($this->owner)->get(route('invoices.print', $line->invoice))->assertOk()->assertSee('ماربل ×3');

        $this->actingAs($this->owner)->post(route('invoices.returns', $line->invoice), ['items' => [['invoice_item_id' => $line->id, 'quantity' => 1]], 'refund' => ['method' => 'cash'], 'reason' => 'خطأ', 'cash_register_id' => $this->register->id])->assertSessionHasNoErrors();
        $this->assertEquals(47, $this->level());
    }

    public function test_the_server_checks_the_total_and_each_option_limit(): void
    {
        [$c, $m, $s] = [$this->opt('كلاسيك'), $this->opt('ماربل'), $this->opt('سموزر')];
        $this->sell([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$c, $c, $m, $m, $m]]])->assertStatus(422)->assertJsonFragment(['«النكهات» في «بكج 6 حبات»: اختر 6 (اخترت 5).']);
        $this->sell([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$c, $c, $m, $m, $m, $m, $s]]])->assertStatus(422);
        $this->sell([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$c, $c, $c, $s, $s, $s]]])->assertStatus(422)->assertJsonFragment(['«سموزر» في «بكج 6 حبات»: 2 على الأكثر.']);
        $this->sell([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$c, $c, $c, $c, $c, $c]]])->assertCreated();

        // في مجموعة بلا تكرار يُحسب الرقم المكرر مرة واحدة كما كان
        $this->flavours->update(['allow_qty' => false, 'min_select' => 1, 'max_select' => 1]);
        $line = Invoice::with('items')->findOrFail($this->sell([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$m, $m]]])->assertCreated()->json('id'))->items[0];
        $this->assertSame('ماربل', $line->modifiersText());
        $this->assertEqualsWithDelta(61, (float) $line->line_total, 0.01);
    }

    public function test_the_kitchen_ticket_shows_counts_and_reordering_is_not_a_change(): void
    {
        $table = DiningTable::where('branch_id', $this->register->branch_id)->orderBy('id')->first();
        $body = fn ($items, $over = []) => $over + ['cash_register_id' => $this->register->id, 'service' => 'dine_in', 'table_id' => $table->id, 'total' => 0, 'items' => $items];
        $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => $this->mix()]]))->assertCreated();
        $order = RestaurantOrder::latest('id')->first();
        $this->assertSame('كلاسيك ×2، ماربل ×3، سموزر', KitchenTicket::latest('id')->first()->items[0]['mods']);
        $tickets = KitchenTicket::count();

        // الترتيب نفسه بعدد آخر لا يرسل شيئًا جديدًا، وتغيير العدد يلغي القديم ويرسل الجديد
        $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => array_reverse($this->mix())]], ['revision' => $order->revision]))->assertOk();
        $this->assertSame($tickets, KitchenTicket::count());
        $order->refresh();
        $c = $this->opt('كلاسيك');
        $this->actingAs($this->owner)->putJson(route('restaurant.orders.update', $order), $body([['product_id' => $this->box->id, 'quantity' => 1, 'modifiers' => [$c, $c, $c, $c, $c, $c]]], ['revision' => $order->revision]))->assertOk();
        $this->assertEquals([['name' => 'بكج 6 حبات', 'unit' => 'علبة', 'qty' => 1, 'note' => null, 'mods' => 'كلاسيك ×6'], ['name' => 'بكج 6 حبات', 'unit' => 'علبة', 'qty' => 1, 'note' => null, 'mods' => 'كلاسيك ×2، ماربل ×3، سموزر', 'void' => true]], KitchenTicket::latest('id')->first()->items);
    }

    public function test_the_assistant_lists_and_saves_quantity_groups(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $redirect = 'https://claude.ai/api/mcp/auth_callback';
        $client = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])->assertCreated()->json('client_id');
        $verifier = str_repeat('v', 50);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $scopes = ['products.read', 'products.write'];
        $location = $this->actingAs($this->owner)->post('/oauth/authorize', ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => $redirect, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's', 'scope' => implode(' ', $scopes), 'decision' => 'approve', 'scopes' => $scopes, 'needs_approval' => 0])->headers->get('Location');
        auth()->logout();
        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $token = $this->post('/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $client, 'redirect_uri' => $redirect, 'code_verifier' => $verifier])->assertOk()->json('access_token');
        $tool = function (string $name, array $args = []) use ($token) {
            $res = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]])->assertOk();

            return ['error' => $res->json('result.isError'), 'data' => json_decode($res->json('result.content.0.text'), true)];
        };

        $list = $tool('list_modifier_groups');
        $this->assertFalse($list['error']);
        $this->assertSame(['multiple', true, 6, 6], [$list['data'][0]['kind'], $list['data'][0]['allow_qty'], $list['data'][0]['min'], $list['data'][0]['max']]);
        $this->assertSame([['id' => $this->box->public_id, 'name' => 'بكج 6 حبات']], $list['data'][0]['products']);

        // التجربة لا تحفظ، ثم مجموعة جديدة بالتكرار، والتراجع يحذفها
        $args = ['name' => 'علبة 12', 'kind' => 'multiple', 'required' => true, 'min' => 12, 'max' => 12, 'allow_qty' => true, 'options' => [['name' => 'شوكولاتة'], ['name' => 'فانيلا', 'price' => 1, 'max_qty' => 4]], 'products' => [$this->box->public_id]];
        $dry = $tool('save_modifier_group', $args + ['dry_run' => true]);
        $this->assertTrue($dry['data']['dry_run']);
        $this->assertNull(ModifierGroup::where('name', 'علبة 12')->first());
        $saved = $tool('save_modifier_group', $args);
        $this->assertFalse($saved['error']);
        $g = ModifierGroup::where('name', 'علبة 12')->firstOrFail();
        // خيار من أصناف المتجر (TAS-3647): item بلا name، فيأخذ اسم الصنف، والمخزني يُخصم هو نفسه
        $mixed = $tool('save_modifier_group', ['name' => 'من الأصناف', 'kind' => 'multiple', 'options' => [['item' => $this->dough->public_id], ['name' => 'كلاسيك']]]);
        $this->assertFalse($mixed['error']);
        $o = ModifierOption::whereHas('group', fn ($q) => $q->where('name', 'من الأصناف'))->where('item_id', $this->dough->id)->firstOrFail();
        $this->assertSame(['عجينة ماربل', $this->dough->id], [$o->name, $o->product_id]);
        $this->assertSame($this->dough->public_id, collect($tool('list_modifier_groups')['data'])->firstWhere('name', 'من الأصناف')['options'][0]['item']);
        $this->assertSame([12, 12, true], [$g->min_select, $g->max_select, $g->allow_qty]);
        $this->assertSame([null, 4], $g->options->pluck('max_qty')->all());
        $this->assertSame([$this->box->id], $g->products()->pluck('products.id')->all());

        // التعديل يبقي الخيارات بأرقامها، وخيار واحد يلغي التكرار
        $edit = $tool('save_modifier_group', ['group' => $g->public_id, 'kind' => 'single']);
        $this->assertFalse($edit['error']);
        $this->assertSame([1, 1, false], [($g->refresh())->min_select, $g->max_select, $g->allow_qty]);
        $this->assertSame([null, null], $g->options()->pluck('max_qty')->all());
        $this->assertTrue($tool('save_modifier_group', ['group' => $g->public_id, 'kind' => 'multiple', 'required' => true, 'min' => 5, 'max' => 3])['error']);

        $u = $tool('undo_change', ['change' => $edit['data']['change_id']]);
        $this->assertFalse($u['error'], json_encode($u['data'], JSON_UNESCAPED_UNICODE));
        $this->assertTrue($g->refresh()->allow_qty);
        $this->assertFalse($tool('undo_change', ['change' => $saved['data']['change_id']])['error']);
        $this->assertNull(ModifierGroup::find($g->id));
    }
}
