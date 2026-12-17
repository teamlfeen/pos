<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Party;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private Location $loc;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->loc = Location::whereIn('branch_id', $this->cashier->branchIds())->orderBy('id')->first();
        [$this->a, $this->b] = Product::where('type', 'stock')->where('track_batches', false)->whereDoesntHave('units')->take(2)->get()->all();
    }

    private function request(array $items, ?Location $loc = null, ?User $as = null): PurchaseRequest
    {
        $this->actingAs($as ?? $this->cashier)->post(route('purchase-requests.store'), [
            'location_id' => ($loc ?? $this->loc)->id, 'priority' => 'urgent', 'notes' => 'نفد من الرف',
            'items' => $items,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return PurchaseRequest::with('items')->latest('id')->first();
    }

    /** قرار على نسخة قديمة من الطلب (جهازان في اللحظة نفسها) لا يكتب فوق القرار المحفوظ */
    public function test_a_decision_on_a_stale_copy_does_not_overwrite_the_saved_status(): void
    {
        $svc = app(\App\Services\PurchaseRequestService::class);
        $req = $this->request([['product_id' => $this->a->id, 'quantity' => 5]]);
        $stale = PurchaseRequest::with('items')->find($req->id);
        $svc->cancel($req, $this->cashier);
        try {
            $svc->approve($stale, $this->owner);
            $this->fail('اعتُمد طلب ألغاه صاحبه');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame('cancelled', $req->fresh()->status);

        // إلغاء بنسخة قرأها صاحبها قبل الاعتماد: يُرد ويبقى الطلب معتمدًا
        $req2 = $this->request([['product_id' => $this->a->id, 'quantity' => 5]]);
        $stale2 = PurchaseRequest::with('items')->find($req2->id);
        $svc->approve($req2, $this->owner);
        try {
            $svc->cancel($stale2, $this->cashier);
            $this->fail('أُلغي طلب معتمد');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $this->assertSame('approved', $req2->fresh()->status);
    }

    public function test_staff_requests_reviewer_approves_with_less_and_merges_into_one_purchase_order(): void
    {
        $r1 = $this->request([['product_id' => $this->a->id, 'quantity' => 10, 'note' => 'أزرق'], ['product_id' => $this->b->id, 'quantity' => 4]]);
        $this->assertSame(['pending', 'urgent', 'web'], [$r1->status, $r1->priority, $r1->source]);
        $this->assertStringStartsWith('PRQ-', $r1->number);
        $r2 = $this->request([['product_id' => $this->a->id, 'quantity' => 5]]);

        // الموظف يشوف طلبه، ما يقدر يعتمد، وما يشوف أوامر الشراء
        $this->get(route('purchase-requests.show', $r1))->assertOk()->assertSee($r1->number);
        $this->post(route('purchase-requests.approve', $r1))->assertForbidden();
        $this->get(route('purchase-requests.index'))->assertOk()->assertSee($r1->number);

        $this->actingAs($this->owner);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('purchase-requests.index'))->assertOk()->assertSee($r1->number)->assertSee('عاجل');
        $this->post(route('purchase-requests.approve', $r1), ['quantities' => [$r1->items[0]->id => 8, $r1->items[1]->id => 4]])->assertRedirect();
        $this->post(route('purchase-requests.approve', $r2))->assertRedirect();
        $this->assertSame(8.0, $r1->items[0]->fresh()->approved_quantity);
        $this->assertNull($r1->items[1]->fresh()->approved_quantity);

        // الموظف ما يقدر يلغي بعد الاعتماد
        $this->actingAs($this->cashier)->post(route('purchase-requests.cancel', $r1))->assertSessionHasErrors('request');

        $this->actingAs($this->owner);
        $rows = $this->get(route('purchase-orders.create', ['requests' => [$r1->id, $r2->id]]))->assertOk()->assertSee($r1->number)->viewData('rows');
        $byProduct = collect($rows)->keyBy('product_id');
        $this->assertEquals(13, $byProduct[$this->a->id]['quantity']);
        $this->assertSame('أزرق', $byProduct[$this->a->id]['description']);
        $this->assertEquals(4, $byProduct[$this->b->id]['quantity']);

        $supplier = Party::where('is_supplier', true)->first();
        $this->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id, 'location_id' => $this->loc->id, 'purchase_request_ids' => [$r1->id, $r2->id],
            'items' => array_map(fn ($r) => $r + ['unit_cost' => 10], $rows),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $po = PurchaseOrder::latest('id')->first();
        $this->assertSame(['ordered', 'ordered'], [$r1->fresh()->status, $r2->fresh()->status]);
        $this->assertSame($po->id, $r1->fresh()->purchase_order_id);
        $this->get(route('purchase-orders.show', $po))->assertOk()->assertSee($r2->number);

        // ما يتحول مرة ثانية
        $this->get(route('purchase-orders.create', ['requests' => [$r1->id]]))->assertSessionHasErrors('requests');
    }

    public function test_requester_is_notified_on_approve_reject_and_order_in_app_and_web(): void
    {
        $r1 = $this->request([['product_id' => $this->a->id, 'quantity' => 10]]);
        $r2 = $this->request([['product_id' => $this->b->id, 'quantity' => 3]]);
        $mine = $this->request([['product_id' => $this->b->id, 'quantity' => 1]], null, $this->owner);

        $this->actingAs($this->owner)->post(route('purchase-requests.approve', $r1), ['quantities' => [$r1->items[0]->id => 6]])->assertRedirect();
        $this->travel(1)->minutes();
        $this->post(route('purchase-requests.reject', $r2), ['review_note' => 'متوفر بالمستودع'])->assertRedirect();
        $this->post(route('purchase-requests.approve', $mine))->assertRedirect();
        $this->assertSame(0, $this->owner->notifications()->count()); // ما يتنبّه على شي سواه بنفسه

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->cashier);
        $this->getJson('/api/v1/notifications/count')->assertOk()->assertJsonPath('unread_count', 2)
            ->assertJsonPath('latest.kind', 'purchase_request.rejected')->assertJsonPath('latest.tone', 'bad');
        $list = $this->getJson('/api/v1/notifications')->assertOk()->json();
        $this->assertSame(['purchase_request.rejected', 'purchase_request.approved'], array_column($list['data'], 'kind'));
        $this->assertStringContainsString('متوفر بالمستودع', $list['data'][0]['body']);
        $this->assertStringContainsString('بكميات معدّلة', $list['data'][1]['body']);
        $this->assertSame(['purchase_request', $r1->id], [$list['data'][1]['ref_type'], $list['data'][1]['ref_id']]);
        $this->postJson('/api/v1/notifications/'.$list['data'][0]['id'].'/read')->assertOk()->assertJsonPath('unread_count', 1);

        // أمر الشراء من الطلب المعتمد → إشعار «انطلب من المورد» برقم الأمر
        $this->app['auth']->forgetGuards();
        $supplier = Party::where('is_supplier', true)->first();
        $this->actingAs($this->owner)->post(route('purchase-orders.store'), [
            'party_id' => $supplier->id, 'location_id' => $this->loc->id, 'purchase_request_ids' => [$r1->id],
            'items' => [['product_id' => $this->a->id, 'quantity' => 6, 'unit_cost' => 10]],
        ])->assertSessionHasNoErrors();
        $po = PurchaseOrder::latest('id')->first();
        $n = $this->cashier->unreadNotifications()->first();
        $this->assertSame('purchase_request.ordered', $n->data['kind']);
        $this->assertStringContainsString($po->number, $n->data['body']);

        // الويب: الجرس يعرضها، والفتح يعلّمها مقروءة ويروح للطلب
        $this->actingAs($this->cashier)->get(route('purchase-requests.index'))->assertOk()->assertSee('إشعاراتي')->assertSee('انطلب من المورد');
        $this->get(route('my-notifications.open', $n->id))->assertRedirect(route('purchase-requests.show', $r1));
        $this->assertSame(1, $this->cashier->unreadNotifications()->count());
        $this->post(route('my-notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $this->cashier->unreadNotifications()->count());
        $this->get(route('my-notifications.open', $this->owner->id.'-x'))->assertNotFound();
    }

    public function test_reject_needs_reason_and_requests_for_different_locations_do_not_merge(): void
    {
        $other = Location::where('id', '!=', $this->loc->id)->whereIn('branch_id', $this->owner->branchIds())->first();
        $r1 = $this->request([['product_id' => $this->a->id, 'quantity' => 1]]);
        $r2 = $this->request([['product_id' => $this->a->id, 'quantity' => 1]], $other, $this->owner);

        $this->actingAs($this->owner)->post(route('purchase-requests.reject', $r1), [])->assertSessionHasErrors('review_note');
        $this->post(route('purchase-requests.approve', $r1), ['quantities' => [$r1->items[0]->id => 0]])->assertSessionHasErrors('quantities');
        $this->post(route('purchase-requests.approve', $r1))->assertRedirect();
        $this->post(route('purchase-requests.approve', $r2))->assertRedirect();
        $this->get(route('purchase-orders.create', ['requests' => [$r1->id, $r2->id]]))->assertSessionHasErrors('requests');

        $this->post(route('purchase-requests.reject', $r1), ['review_note' => 'متوفر بالمستودع'])->assertRedirect();
        $this->assertSame('rejected', $r1->fresh()->status);
        $this->actingAs($this->cashier)->get(route('purchase-requests.show', $r1))->assertOk()->assertSee('متوفر بالمستودع');
        // الموظف ما يشوف طلبات غيره
        $this->get(route('purchase-requests.show', $r2))->assertForbidden();
    }

    public function test_api_submit_list_and_cancel_from_staff_app(): void
    {
        Sanctum::actingAs($this->cashier);
        $locs = $this->getJson('/api/v1/purchase-requests/locations')->assertOk()->json('data');
        $this->assertNotEmpty($locs);
        $this->assertContains('request-purchase', $this->getJson('/api/v1/me')->json('user.permissions'));

        $res = $this->postJson('/api/v1/purchase-requests', ['location_id' => $this->loc->id, 'needed_by' => now()->addDay()->toDateString(),
            'items' => [['product_id' => $this->a->id, 'quantity' => 3, 'note' => 'للعرض']]])->assertCreated()->json('data');
        $this->assertSame(['pending', 3.0, 'للعرض'], [$res['status'], (float) $res['items'][0]['quantity'], $res['items'][0]['note']]);
        $this->assertSame('app', PurchaseRequest::find($res['id'])->source);
        $this->getJson('/api/v1/purchase-requests')->assertOk()->assertJsonPath('data.0.number', $res['number']);
        $this->postJson('/api/v1/purchase-requests', ['location_id' => 999999, 'items' => [['product_id' => $this->a->id, 'quantity' => 1]]])->assertUnprocessable();
        $this->postJson('/api/v1/purchase-requests/'.$res['key'].'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');

        Sanctum::actingAs(User::factory()->create(['establishment_id' => $this->cashier->establishment_id, 'role_id' => null]));
        $this->getJson('/api/v1/purchase-requests')->assertForbidden();
    }
}
