<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** حذف التصنيفات الجاهزة غير المستخدمة دفعة واحدة (TAS-3771) */
class UnusedCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_unused_categories_are_listed_and_deleted_together_keeping_used_trees(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@lfeen.test')->first();
        $est = $owner->establishment_id;
        $mk = fn (string $name, ?Category $parent = null) => Category::create(['establishment_id' => $est, 'name' => $name, 'parent_id' => $parent?->id]);
        $perfume = $mk('عطور');
        $oud = $mk('عود', $perfume);               // شجرة فارغة كاملة: تُحذف بفروعها
        $incense = $mk('بخور');
        $hair = $mk('عناية');
        $oil = $mk('زيوت شعر', $hair);             // فيه صنف: يبقى ويحمي أباه
        $extra = $mk('هدايا');                     // تصنيف إضافي لصنف: يبقى
        $p = Product::where('establishment_id', $est)->where('type', 'stock')->whereNull('parent_id')->firstOrFail();
        $p->update(['category_id' => $oil->id]);
        $p->extraCategories()->attach($extra->id);

        $html = $this->actingAs($owner)->get(route('products'))->assertOk()->getContent();
        $this->assertStringContainsString('data-delete-unused', $html);
        $unused = \App\Http\Controllers\ProductController::unusedCategoryIds($est);
        $this->assertEqualsCanonicalizing([], array_intersect($unused, [$hair->id, $oil->id, $extra->id]));
        $this->assertContains($oud->id, $unused);

        $this->from(route('products'))->delete(route('categories.destroy-unused'))->assertRedirect(route('products'))
            ->assertSessionHas('status', fn ($m) => str_starts_with($m, 'حُذف')); // مفتاح الجمع في ar.json وإلا عاد إلى الإنجليزية
        $this->assertDatabaseMissing('categories', ['id' => $perfume->id]);
        $this->assertDatabaseMissing('categories', ['id' => $oud->id]);
        $this->assertDatabaseMissing('categories', ['id' => $incense->id]);
        foreach ([$hair, $oil, $extra] as $c) {
            $this->assertDatabaseHas('categories', ['id' => $c->id]);
        }
        $this->assertSame([], \App\Http\Controllers\ProductController::unusedCategoryIds($est));
        $this->assertStringNotContainsString('data-delete-unused', $this->get(route('products'))->getContent());

        // الكاشير بلا صلاحية المخزون مرفوض
        $this->actingAs(User::where('email', 'cashier@lfeen.test')->first())->delete(route('categories.destroy-unused'))->assertForbidden();
    }
}
