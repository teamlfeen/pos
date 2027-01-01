<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3771: خط خاص يرفعه التاجر للمتجر (مثل PingAR LT) */
class StoreCustomFontTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'font-shop', 'name' => 'متجر الخط', 'is_active' => true, 'pickup' => true]);
    }

    private function save(array $style)
    {
        return $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['device' => 'general', 'style_form' => 1, 'style' => ['scale' => 'md', 'heading' => 'md', ...$style]]);
    }

    private function font(string $name, string $head): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $head.str_repeat("\0", 2048));
    }

    public function test_uploaded_font_becomes_the_store_font_with_cairo_behind_it(): void
    {
        $this->save(['font' => 'custom', 'font_name' => 'PingAR LT', 'font_upload' => $this->font('PingARLT-Regular.woff2', 'wOF2')])->assertSessionHasNoErrors();
        $style = $this->store->fresh()->designed()['style'];
        $this->assertSame(['custom', 'PingAR LT'], [$style['font'], $style['font_name']]);
        $this->assertMatchesRegularExpression('#^store-fonts/\d+/[a-z0-9]{16}\.woff2$#', $style['font_file']);
        Storage::disk('local')->assertExists($style['font_file']);

        $url = $this->store->fontUrl($style['font_file']);
        $this->get('/s/font-shop')->assertOk()
            ->assertSee("@font-face{font-family:'StoreFont';src:url('".$url."') format('woff2');font-display:swap}", false)
            ->assertSee(":root{--font-sans:'SaudiRiyal', 'StoreFont', 'Cairo'", false);
        $res = $this->get($url)->assertOk();
        $this->assertSame('font/woff2', $res->headers->get('Content-Type'));

        // الملف يبقى عند حفظ الخط بلا ملف جديد، ويبقى محفوظًا عند اختيار خط آخر للعودة إليه
        $this->save(['font' => 'custom', 'font_name' => 'PingAR LT'])->assertSessionHasNoErrors();
        $this->assertSame($style['font_file'], $this->store->fresh()->designed()['style']['font_file']);
        $this->save(['font' => 'naskh', 'font_name' => 'PingAR LT'])->assertSessionHasNoErrors();
        $this->get('/s/font-shop')->assertDontSee('StoreFont', false)->assertSee('Noto Naskh Arabic', false);
        $this->actingAs($this->owner)->get(route('online-stores.design', [$this->store, 'device' => 'general']))->assertOk()
            ->assertSee('خط خاص (ملف ترفعه) — PingAR LT')->assertSee('data-st-font-file', false);
    }

    public function test_every_format_is_checked_by_its_signature(): void
    {
        foreach (['a.ttf' => "\x00\x01\x00\x00", 'b.otf' => 'OTTO', 'c.woff' => 'wOFF', 'd.ttf' => 'true'] as $name => $head) {
            $this->save(['font' => 'custom', 'font_upload' => $this->font($name, $head)])->assertSessionHasNoErrors();
            $this->assertStringEndsWith('.'.pathinfo($name, PATHINFO_EXTENSION), $this->store->fresh()->designed()['style']['font_file']);
        }

        // ملف ليس خطًا (أو امتداده لا يطابق محتواه) يُرفض ولا يُحفظ
        $before = $this->store->fresh()->designed()['style']['font_file'];
        $this->save(['font' => 'custom', 'font_upload' => UploadedFile::fake()->image('logo.png')])->assertSessionHasErrors('style.font_upload');
        $this->save(['font' => 'custom', 'font_upload' => $this->font('x.woff2', 'OTTO')])->assertSessionHasErrors('style.font_upload');
        $this->save(['font' => 'custom', 'font_upload' => $this->font('x.svg', '<svg')])->assertSessionHasErrors('style.font_upload');
        $this->assertSame($before, $this->store->fresh()->designed()['style']['font_file']);
    }

    public function test_custom_without_a_file_is_refused_and_paths_from_the_request_are_ignored(): void
    {
        $this->save(['font' => 'custom'])->assertSessionHasErrors('style.font_upload');

        // مسار يرسله المتصفح لا يُعتمد (ملف منشأة أخرى مثلًا)
        Storage::disk('local')->put('store-fonts/999/abcdefghijklmnop.woff2', 'wOF2');
        $this->save(['font' => 'naskh', 'font_file' => 'store-fonts/999/abcdefghijklmnop.woff2'])->assertSessionHasNoErrors();
        $this->assertNull($this->store->fresh()->designed()['style']['font_file']);
        $this->get('/s/font-shop/font/abcdefghijklmnop.woff2')->assertNotFound();
    }
}
