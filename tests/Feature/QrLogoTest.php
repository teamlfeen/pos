<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Barcode;
use App\Support\QrLogo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3806: شعار المتجر في وسط رموز QR للعملاء، بشعار مقصوص خاص أو شعار المنشأة، ويوقفه التاجر */
class QrLogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_qr_codes_carry_the_store_logo_and_the_merchant_controls_it(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'restaurant@lfeen.test')->firstOrFail();
        $est = $owner->establishment;
        $logo = imagecreatetruecolor(300, 120);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 180, 30, 30));
        ob_start();
        imagepng($logo);
        Storage::disk('local')->put('logos/r.png', (string) ob_get_clean());
        $est->forceFill(['settings' => array_merge($est->settings ?? [], ['invoice' => ['logo' => 'logos/r.png'] + ($est->settings['invoice'] ?? [])])])->save();
        $est->refresh();

        // افتراضيًا: شعار المنشأة في الوسط بتصحيح H، وبحجم 22% من الرمز
        $svg = Barcode::qrBrandedSvg('https://example.test/m/abc', 200, $est);
        $this->assertStringContainsString('<image x="78" y="78" width="44" height="44"', $svg);
        $this->assertNotNull(QrLogo::png($est, true));
        $branch = $est->branches()->orderBy('id')->first();
        $page = $this->actingAs($owner)->get(route('menu-settings.index', ['branch' => $branch->id]))->assertOk()->assertSee('data-qr-logo-form', false)->getContent();
        preg_match('~data:image/svg\+xml;base64,([A-Za-z0-9+/=]+)" alt="'.preg_quote(__('رمز QR للمنيو'), '~').'~u', $page, $m);
        $this->assertStringContainsString('<image', base64_decode($m[1]));
        // بطاقات الطاولات: الشعار داخل الرمز، فلا حرف فوقه
        $this->get(route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]))->assertOk()->assertDontSee('class="mark"', false);

        // شعار مقصوص خاص بالرمز، وشكل دائري
        $this->put(route('menu-settings.qr-logo'), ['on' => 1, 'shape' => 'circle', 'image' => UploadedFile::fake()->image('q.png', 512, 512)])->assertSessionHasNoErrors()->assertRedirect();
        $s = QrLogo::settings($est->fresh());
        $this->assertSame([true, 'circle'], [$s['on'], $s['shape']]);
        $this->assertSame($s['image'], QrLogo::path($est->fresh()));
        $this->put(route('menu-settings.qr-logo'), ['on' => 1, 'shape' => 'star'])->assertSessionHasErrors('shape');

        // حذف الخاص يعيد شعار المنشأة، والإيقاف يزيل الشعار ويعيد الحرف في بطاقات الطاولات إلى لا شيء
        $this->put(route('menu-settings.qr-logo'), ['on' => 1, 'shape' => 'rounded', 'remove_image' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($s['image']);
        $this->assertSame('logos/r.png', QrLogo::path($est->fresh()));
        $this->put(route('menu-settings.qr-logo'), ['on' => 0, 'shape' => 'rounded'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('<image', Barcode::qrBrandedSvg('https://example.test/m/abc', 200, $est->fresh()));
        $this->get(route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]))->assertOk()->assertDontSee('class="mark"', false);

        // المدير بلا صلاحية الإعدادات لا يغيّره
        $cashier = User::where('establishment_id', $est->id)->where('id', '!=', $owner->id)->get()->first(fn ($u) => ! $u->can('settings'));
        if ($cashier) {
            $this->actingAs($cashier)->put(route('menu-settings.qr-logo'), ['on' => 1, 'shape' => 'rounded'])->assertForbidden();
        }
    }
}
