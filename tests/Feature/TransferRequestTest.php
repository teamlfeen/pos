<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use App\Models\Branch;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TransferRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $employee;

    private User $jedKeeper;

    private User $mainKeeper;

    private Product $a;

    private Product $b;

    private int $mainShow;

    private int $jedStore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->employee = User::where('email', 'employee@sabeel.test')->first();
        $store = User::where('email', 'store@sabeel.test')->first();
        // أمين مستودع لكل فرع لوحده
        // أرقام السيدر بالترتيب (العداد في MySQL لا يرجع للبداية بين الاختبارات)
        $locations = Location::orderBy('id')->pluck('id');
        [$this->mainShow, $this->jedStore] = [$locations[0], $locations[4]];
        $branches = Branch::where('establishment_id', $store->establishment_id)->orderBy('id')->pluck('id');
        foreach (['jedKeeper' => 2, 'mainKeeper' => 1] as $prop => $n) {
            $u = User::create(['establishment_id' => $store->establishment_id, 'name' => 'أمين '.$n, 'email' => "keeper{$n}@sabeel.test", 'role' => 'storekeeper', 'role_id' => $store->role_id, 'password' => 'Keeper@123']);
            $u->branches()->attach($branches[$n - 1], ['role' => 'storekeeper']);
            $this->{$prop} = $u;
        }
        [$this->a, $this->b] = Product::where('type', 'stock')->where('track_batches', false)->where('has_variants', false)->take(2)->get()->all();
        foreach ([$this->a, $this->b] as $p) {
            DB::table('stock_levels')->updateOrInsert(['location_id' => $this->jedStore, 'product_id' => $p->id], ['quantity' => 50]);
        }
    }

    private function level(int $loc, Product $p): float
    {
        return (float) DB::table('stock_levels')->where(['location_id' => $loc, 'product_id' => $p->id])->value('quantity');
    }

    private function submit(array $items = null): TransferRequest
    {
        $this->actingAs($this->employee)->post(route('transfer-requests.store'), [
            'from_location_id' => $this->jedStore, 'to_location_id' => $this->mainShow, 'priority' => 'urgent', 'notes' => 'نفد من المعرض',
            'items' => $items ?? [['product_id' => $this->a->id, 'quantity' => 10, 'note' => 'أزرق'], ['product_id' => $this->b->id, 'quantity' => 4], ['product_id' => $this->a->id, 'quantity' => 2]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        return TransferRequest::with('items')->latest('id')->first();
    }

    public function test_request_dispatch_by_source_branch_and_receive_from_app(): void
    {
        $r = $this->submit();
        $this->assertSame(['pending', 'urgent', $this->jedKeeper->branches()->value('branches.id')], [$r->status, $r->priority, $r->from_branch_id]);
        $this->assertStringStartsWith('TRQ-MAIN-', $r->number);
        $this->assertSame([12.0, 4.0], $r->items->pluck('quantity')->all()); // المكرر ينجمع

        // الطالب يشوف طلبه ما يصرفه، وأمين فرع الوجهة بس ما يصرف طلب من فرع ثاني
        $this->get(route('transfer-requests.show', $r))->assertOk()->assertSee($r->number)->assertDontSee('صرف وإرسال التحويل');
        $this->post(route('transfer-requests.dispatch', $r))->assertForbidden();
        $this->actingAs($this->mainKeeper)->post(route('transfer-requests.dispatch', $r))->assertForbidden();

        // أمين جدة يصرف بكمية أقل
        $this->actingAs($this->jedKeeper)->get(route('transfer-requests.index'))->assertOk()->assertSee('مطلوب منك صرفه');
        $this->get(route('transfer-requests.show', $r))->assertOk()->assertSee('صرف وإرسال التحويل');
        $this->post(route('transfer-requests.dispatch', $r), ['quantities' => [$r->items[0]->id => 8]])->assertRedirect()->assertSessionHasNoErrors();
        $r->refresh();
        $t = StockTransfer::findOrFail($r->stock_transfer_id);
        $this->assertSame(['sent', 'sent'], [$r->status, $t->status]);
        $this->assertSame([$this->jedStore, $this->mainShow], [$t->from_location_id, $t->to_location_id]);
        $this->assertEqualsWithDelta(42, $this->level($this->jedStore, $this->a), 0.001);
        $this->assertEqualsWithDelta(46, $this->level($this->jedStore, $this->b), 0.001);
        $n = $this->employee->unreadNotifications()->first();
        $this->assertSame('transfer_request.sent', $n->data['kind']);
        $this->assertStringContainsString('بكميات أقل', $n->data['body']);

        // التطبيق: الموظف بدون صلاحية مخزون ما يستلم، وأمين الوجهة يستلم كامل المرسل
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->employee);
        $this->getJson("/api/v1/transfer-requests/{$r->public_id}")->assertOk()->assertJsonPath('data.can_receive', false);
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive")->assertForbidden();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->mainKeeper);
        $before = $this->level($this->mainShow, $this->a);
        $this->getJson("/api/v1/transfer-requests/{$r->public_id}")->assertJsonPath('data.can_receive', true);
        // عجز بدون سبب ممنوع، وبسبب يمشي
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive", ['lines' => [$this->a->id => 7]])->assertJsonValidationErrors('receive_notes');
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive", ['lines' => [$this->a->id => 7], 'notes' => 'كرتون ناقص حبة'])
            ->assertOk()->assertJsonPath('data.status', 'received')->assertJsonPath('data.transfer.status', 'received');
        $this->assertEqualsWithDelta($before + 7, $this->level($this->mainShow, $this->a), 0.001);

        // تقرير التحويلات: المسار، المرسل = المستلم، والتلبية 12 من 16 = 75%
        $this->app['auth']->forgetGuards();
        $rows = (new \App\Reports\Stock\TransfersBetweenLocations)->rows(new \App\Reports\ReportContext(\Illuminate\Http\Request::create('/', 'GET', ['location' => $this->jedStore]), $this->owner,
            new \App\Support\DateRange(now()->subDay()->toImmutable(), now()->addDay()->toImmutable())));
        $this->assertCount(1, $rows);
        $this->assertSame([1, 0, 1], [$rows[0]['transfers'], $rows[0]['in_transit'], $rows[0]['requests']]);
        $this->assertEqualsWithDelta($rows[0]['sent_value'] - $rows[0]['short_value'], $rows[0]['received_value'], 0.001);
        $this->assertEqualsWithDelta((float) $this->a->cost, $rows[0]['short_value'], 0.01);
        $this->assertEquals(75.0, $rows[0]['fill_pct']);
        $this->actingAs($this->owner)->get(route('reports.show', 'transfers'))->assertOk()->assertSee('نسبة التلبية');
    }

    public function test_reject_cancel_and_transfer_cancel_sync(): void
    {
        $r1 = $this->submit();
        $this->actingAs($this->jedKeeper)->post(route('transfer-requests.reject', $r1), [])->assertSessionHasErrors('review_note');
        $this->post(route('transfer-requests.dispatch', $r1), ['quantities' => [$r1->items[0]->id => 0, $r1->items[1]->id => 0]])->assertSessionHasErrors('quantities');
        $this->post(route('transfer-requests.reject', $r1), ['review_note' => 'محجوز لعميل'])->assertRedirect();
        $this->assertSame('rejected', $r1->fresh()->status);
        $this->assertSame('transfer_request.rejected', $this->employee->unreadNotifications()->first()->data['kind']);

        $r2 = $this->submit();
        $this->post(route('transfer-requests.cancel', $r2))->assertRedirect();
        $this->assertSame('cancelled', $r2->fresh()->status);

        $r3 = $this->submit();
        $this->actingAs($this->jedKeeper)->post(route('transfer-requests.dispatch', $r3))->assertRedirect();
        $this->post(route('transfers.cancel', $r3->fresh()->transfer))->assertRedirect();
        $this->assertSame('cancelled', $r3->fresh()->status);
        $this->assertEqualsWithDelta(50, $this->level($this->jedStore, $this->a), 0.001);
    }

    public function test_a_stale_copy_cannot_dispatch_a_request_twice_or_after_cancel(): void
    {
        // صرفان متزامنان (نقرتان أو أمينا مخزن) يقرأ كل منهما الطلب «معلّقًا» قبل أن يُحفظ الأول
        $service = app(\App\Services\TransferRequestService::class);
        $r = $this->submit();
        $stale = TransferRequest::find($r->id);
        $service->dispatch(TransferRequest::find($r->id), $this->jedKeeper);
        try {
            $service->dispatch($stale, $this->jedKeeper);
            $this->fail('الصرف الثاني نجح');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame(1, StockTransfer::where('notes', 'like', '%'.$r->number.'%')->count());
        $this->assertEqualsWithDelta(38, $this->level($this->jedStore, $this->a), 0.001);

        // الإلغاء يسبق الصرف: لا تحويل ولا خصم
        $r2 = $this->submit([['product_id' => $this->b->id, 'quantity' => 3]]);
        $stale = TransferRequest::find($r2->id);
        $service->cancel(TransferRequest::find($r2->id), $this->employee);
        foreach (['dispatch' => fn () => $service->dispatch($stale, $this->jedKeeper), 'reject' => fn () => $service->reject($stale, $this->jedKeeper, 'x')] as $op => $call) {
            try {
                $call();
                $this->fail("$op نجح على طلب ملغي");
            } catch (\Illuminate\Validation\ValidationException) {
            }
        }
        $this->assertSame('cancelled', $r2->fresh()->status);
        $this->assertEqualsWithDelta(46, $this->level($this->jedStore, $this->b), 0.001);
    }

    public function test_app_dispatch_reject_and_receive_with_rejected_quantity(): void
    {
        $r = $this->submit();
        $r2 = $this->submit([['product_id' => $this->b->id, 'quantity' => 1]]);

        // الطالب ومن ليس من فرع المصدر ما يصرف ولا يرفض
        Sanctum::actingAs($this->employee);
        $this->getJson('/api/v1/transfer-requests')->assertJsonPath('meta.can_dispatch', false)->assertJsonPath('meta.to_dispatch', 0)->assertJsonPath('data.0.can_dispatch', false);
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/dispatch")->assertForbidden();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->mainKeeper);
        $this->getJson('/api/v1/transfer-requests?box=to_dispatch')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/reject", ['review_note' => 'x'])->assertForbidden();

        // أمين جدة: «مطلوب منك» فيه الطلبين، يرفض الثاني بسبب ويصرف الأول بكمية معدّلة
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->jedKeeper);
        $box = $this->getJson('/api/v1/transfer-requests?box=to_dispatch')->assertOk()->assertJsonPath('meta.to_dispatch', 2)->assertJsonPath('data.0.can_dispatch', true)->json();
        $this->assertSame($this->employee->name, $box['data'][0]['requester']);
        $this->postJson("/api/v1/transfer-requests/{$r2->public_id}/reject")->assertJsonValidationErrors('review_note');
        $this->postJson("/api/v1/transfer-requests/{$r2->public_id}/reject", ['review_note' => 'محجوز لعميل'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $itemA = collect($box['data'])->firstWhere('id', $r->id)['items'][0]['item_id'];
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/dispatch", ['quantities' => [$itemA => 10], 'review_note' => 'الباقي الأسبوع الجاي'])
            ->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.can_dispatch', false)->assertJsonPath('data.items.0.sent_quantity', 10);
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/dispatch")->assertForbidden();
        $this->assertEqualsWithDelta(40, $this->level($this->jedStore, $this->a), 0.001);
        $this->assertEqualsCanonicalizing(['transfer_request.rejected', 'transfer_request.sent'], $this->employee->unreadNotifications()->get()->pluck('data.kind')->all());

        // أمين الوجهة يستلم: 7 سليم + 2 تالف يرجع للمصدر + 1 عجز بملاحظة الصنف، وb مرفوض كله إتلاف
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->mainKeeper);
        $this->getJson("/api/v1/transfer-requests/{$r->public_id}")->assertJsonPath('data.reject_reasons.damaged', 'تالف');
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive", ['lines' => [$this->a->id => ['received' => 7, 'rejected' => 2]]])->assertJsonValidationErrors('received');
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive", ['lines' => [$this->a->id => ['received' => 7, 'rejected' => 2, 'reason' => 'bad']]])->assertJsonValidationErrors('lines.'.$this->a->id.'.reason');
        $mainA = $this->level($this->mainShow, $this->a);
        $this->postJson("/api/v1/transfer-requests/{$r->public_id}/receive", ['lines' => [
            $this->a->id => ['received' => 7, 'rejected' => 2, 'reason' => 'damaged', 'action' => 'return', 'note' => 'حبة ناقصة'],
            $this->b->id => ['received' => 0, 'rejected' => 4, 'reason' => 'expired', 'action' => 'waste'],
        ]])->assertOk()->assertJsonPath('data.status', 'received');
        $this->assertEqualsWithDelta($mainA + 7, $this->level($this->mainShow, $this->a), 0.001);
        $this->assertEqualsWithDelta(42, $this->level($this->jedStore, $this->a), 0.001); // التالف رجع
        $this->assertEqualsWithDelta(46, $this->level($this->jedStore, $this->b), 0.001); // المنتهي أُتلف
        $items = collect(StockTransfer::find($r->fresh()->stock_transfer_id)->items)->keyBy('product_id');
        $this->assertSame(['damaged', 'return', 'حبة ناقصة'], [$items[$this->a->id]['reject_reason'], $items[$this->a->id]['reject_action'], $items[$this->a->id]['note']]);
        $this->assertSame(['expired', 'waste'], [$items[$this->b->id]['reject_reason'], $items[$this->b->id]['reject_action']]);

        // السند A4 بعد الاستلام: المستلم والمرفوض وسببه، والـ PDF
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->mainKeeper)->get(route('transfer-requests.show', $r))->assertSee('طباعة السند');
        $this->get(route('transfer-requests.print', $r))->assertOk()->assertSee('سند تحويل مخزون — تسليم واستلام')->assertSee('منتهي الصلاحية')->assertSee('أُعيد للمصدر')->assertSee('حبة ناقصة');
        $this->get(route('transfer-requests.pdf', $r))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // قائمة التجهيز للطلب المعلّق، ومن خارج الفروع ما يشوفه
        $p = $this->submit();
        $this->actingAs($this->jedKeeper)->get(route('transfer-requests.print', $p))->assertOk()->assertSee('قائمة تجهيز')->assertSee('المتوفر بالمصدر');
        $other = User::create(['establishment_id' => $this->employee->establishment_id, 'name' => 'آخر', 'email' => 'other@sabeel.test', 'role' => 'cashier', 'role_id' => $this->employee->role_id, 'password' => 'Other@123']);
        $this->actingAs($other)->get(route('transfer-requests.print', $p))->assertNotFound();
    }

    public function test_app_endpoints_locations_products_store_and_list(): void
    {
        $this->actingAs($this->employee)->get(route('transfer-requests.create', ['to' => $this->mainShow, 'from' => $this->jedStore]))->assertOk()->assertSee('مطلوب من');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->employee);
        $loc = $this->getJson('/api/v1/transfer-requests/locations')->assertOk()->json();
        $this->assertCount(6, $loc['from']);
        $this->assertContains($this->mainShow, array_column($loc['to'], 'id'));
        $p = $this->getJson("/api/v1/transfer-requests/products?from={$this->jedStore}&to={$this->mainShow}&q=".urlencode($this->a->name))->assertOk()->json('data.0');
        $this->assertEquals([$this->a->id, 50], [$p['id'], $p['src']]);

        $this->postJson('/api/v1/transfer-requests', ['from_location_id' => $this->mainShow, 'to_location_id' => $this->mainShow, 'items' => [['product_id' => $this->a->id, 'quantity' => 1]]])
            ->assertJsonValidationErrors('from_location_id');
        $id = $this->postJson('/api/v1/transfer-requests', ['from_location_id' => $this->jedStore, 'to_location_id' => $this->mainShow, 'items' => [['product_id' => $this->b->id, 'quantity' => 3]]])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.items.0.src', 50)->json('data.id');
        $this->assertSame('app', TransferRequest::find($id)->source);
        $this->getJson('/api/v1/transfer-requests')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson('/api/v1/transfer-requests/'.\App\Models\TransferRequest::find($id)->public_id.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
    }
}
