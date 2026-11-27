<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableColumnsTest extends TestCase
{
    use RefreshDatabase;

    public function test_hidden_columns_saved_per_user_and_sent_to_pages(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $cashier = User::where('email', 'cashier@sabeel.test')->first();

        $this->actingAs($owner)->postJson(route('me.table-columns'), ['table' => 'products', 'hidden' => ['التكلفة', 'الباركود', 'التكلفة']])->assertNoContent();
        $this->postJson(route('me.table-columns'), ['table' => 'customers', 'hidden' => ['البريد']])->assertNoContent();
        $this->assertSame(['products' => ['التكلفة', 'الباركود'], 'customers' => ['البريد']], $owner->fresh()->ui_prefs['cols']);
        $this->get(route('products'))->assertOk()->assertSee('data-cols="products"', false)->assertSee('window.TABLE_COLS', false);

        // قائمة فاضية = يرجع الافتراضي، والمستخدم الثاني ما يتأثر
        $this->postJson(route('me.table-columns'), ['table' => 'products', 'hidden' => []])->assertNoContent();
        $this->assertSame(['customers' => ['البريد']], $owner->fresh()->ui_prefs['cols']);
        $this->assertNull($cashier->fresh()->ui_prefs);
        $this->postJson(route('me.table-columns'), ['table' => 'bad key!', 'hidden' => []])->assertUnprocessable();
    }
}
