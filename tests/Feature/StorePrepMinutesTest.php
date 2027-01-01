<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مدة التجهيز يضبطها التاجر صراحة مع الاستلام (TAS-3771)، ولا تُعرض للعميل قبل ضبطها */
class StorePrepMinutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_prep_minutes_is_asked_with_pickup_and_hidden_from_customers_until_set(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'prep-shop', 'name' => 'متجر التجهيز', 'is_active' => true, 'pickup' => true, 'require_login' => false]);
        $this->assertNull($store->fresh()->prep_minutes); // بلا افتراضي

        $p = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $register->location_id)->pluck('product_id'))->firstOrFail();
        DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $p->id])->update(['quantity' => 5]);
        $page = $this->get(route('store.product', [$store->slug, $p->public_id], false))->assertOk();
        $page->assertSee('الاستلام من الفرع الذي تختاره')->assertDontSee('دقيقة تقريبًا');
        $this->get(route('store.checkout', [$store->slug], false))->assertOk()->assertDontSee('دقيقة تقريبًا');

        // النافذة: الاستلام بلا مدة مرفوض، ومعها تُحفظ وتظهر
        $form = $store->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source']) + ['pickup' => 1, 'is_active' => 1, 'reserve_on' => 'order'];
        $this->actingAs($owner)->put(route('online-stores.update', $store), $form + ['prep_minutes' => ''])->assertSessionHasErrors('prep_minutes');
        $this->put(route('online-stores.update', $store), $form + ['prep_minutes' => 45])->assertSessionHasNoErrors();
        $this->assertSame(45, (int) $store->fresh()->prep_minutes);
        // من لا يرسل الحقل (واجهات أخرى) يبقى كما هو
        $this->put(route('online-stores.update', $store), $form)->assertSessionHasNoErrors();
        $this->assertSame(45, (int) $store->fresh()->prep_minutes);
        auth()->logout();
        $this->get(route('store.product', [$store->slug, $p->public_id], false))->assertSee('خلال 45 دقيقة تقريبًا');

        // بلا استلام لا يُطلب
        $this->actingAs($owner)->put(route('online-stores.update', $store), ['pickup' => 0, 'delivery' => 1, 'prep_minutes' => ''] + $form)->assertSessionDoesntHaveErrors('prep_minutes');
    }
}
