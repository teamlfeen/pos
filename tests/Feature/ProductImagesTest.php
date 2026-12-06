<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->product = Product::where('type', 'stock')->whereNull('parent_id')->firstOrFail();
    }

    private function upload(Product $p, UploadedFile $file)
    {
        return $this->actingAs($this->owner)->post(route('products.image.upload', $p), ['image' => $file]);
    }

    public function test_upload_shrinks_to_webp_and_serves_it_publicly(): void
    {
        $this->upload($this->product, UploadedFile::fake()->image('big.png', 2400, 1200))->assertRedirect()->assertSessionHas('status');
        $path = $this->product->fresh()->image_path;
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('local')->assertExists($path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([1600, 800], [$w, $h]); // تكفي التكبير في معرض المنيو (TAS-3125)

        auth()->logout();
        $res = $this->get($this->product->fresh()->imageUrl())->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertStringContainsString('immutable', $res->headers->get('Cache-Control'));
        $this->get(route('products.image', $this->product->id.'-abcdefghij.webp'))->assertNotFound();

        // صورة جديدة تحذف القديمة
        $this->upload($this->product, UploadedFile::fake()->image('new.jpg', 300, 300));
        Storage::disk('local')->assertMissing($path);
    }

    public function test_image_shows_in_pos_app_catalog_and_variants_inherit_the_parent_image(): void
    {
        $this->upload($this->product, UploadedFile::fake()->image('p.jpg', 400, 400));
        $url = $this->product->fresh()->imageUrl();
        $register = CashRegister::whereHas('openSession')->first();
        $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->assertSee(str_replace('/', '\/', $url), false);

        $shoe = Product::withoutGlobalScope('templates')->where('sku', 'SHOE')->firstOrFail();
        $this->upload($shoe, UploadedFile::fake()->image('shoe.jpg', 500, 500))->assertRedirect();
        $variant = Product::where('parent_id', $shoe->id)->first();
        $this->assertSame($shoe->fresh()->imageUrl(), $variant->imageUrl());

        $token = $this->postJson('/api/v1/auth/login', ['email' => 'employee@sabeel.test', 'password' => 'Employee@123', 'device_name' => 'test'])->json('token');
        $data = collect($this->getJson('/api/v1/products?grouped=1&per_page=100&register_id='.$register->id, ['Authorization' => 'Bearer '.$token])->assertOk()->json('data'));
        $this->assertSame($url, $data->firstWhere('id', $this->product->id)['image']);
        $this->assertSame($shoe->fresh()->imageUrl(), $data->firstWhere('parent_id', $shoe->id)['group']['image']);
    }

    public function test_validation_remove_and_permissions(): void
    {
        $this->upload($this->product, UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf'))->assertSessionHasErrors('image');
        $this->upload($this->product, UploadedFile::fake()->image('p.jpg'));
        $path = $this->product->fresh()->image_path;

        $employee = User::where('email', 'employee@sabeel.test')->first();
        $this->actingAs($employee)->delete(route('products.image.remove', $this->product))->assertForbidden();

        $this->actingAs($this->owner)->delete(route('products.image.remove', $this->product))->assertRedirect();
        $this->assertNull($this->product->fresh()->image_path);
        Storage::disk('local')->assertMissing($path);
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('openImage', false);
    }
}
