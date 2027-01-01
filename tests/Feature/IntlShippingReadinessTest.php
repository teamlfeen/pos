<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\DataImport;
use App\Models\Establishment;
use App\Models\HelpArticle;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\Product;
use App\Models\ProductLog;
use App\Models\User;
use App\Shipping\HsCodes;
use App\Shipping\IntlReadiness;
use App\Support\HelpCenterSeed;
use App\Support\WorldCountries;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** جاهزية الشحن الدولي (TAS-3759): رمز التنسيق الجمركي وبلد المنشأ والوزن والوصفان، ونسبة الجاهزية، والصفحة وأدواتها */
class IntlShippingReadinessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)
            ->whereNull('parent_id')->orderBy('id')->firstOrFail();
        $this->product->update(['hs_code' => null, 'origin_country' => null, 'weight' => null, 'description' => null, 'description_en' => null]);
    }

    private function csv(array $rows): UploadedFile
    {
        $h = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($h, $r);
        }
        rewind($h);

        return UploadedFile::fake()->createWithContent('intl.csv', stream_get_contents($h));
    }

    public function test_reference_lists_and_percent(): void
    {
        $this->assertGreaterThanOrEqual(120, count(HsCodes::ALL));
        $this->assertGreaterThanOrEqual(240, count(WorldCountries::ALL));
        $this->assertSame('SA', array_key_first(WorldCountries::options()));
        $this->assertSame('330300', HsCodes::search('عطور')[0]['code']);
        $this->assertSame('330300', HsCodes::search('3303')[0]['code']);
        $this->assertSame('080410', HsCodes::search('dates')[0]['code']);
        // المفرد يجد الجمع، وجمع التكسير كذلك
        $this->assertSame('851830', HsCodes::search('سماعة')[0]['code']);
        $this->assertSame('850440', HsCodes::search('شاحن')[0]['code']);
        $this->assertTrue(HsCodes::valid('3303.00.10'));
        $this->assertFalse(HsCodes::valid('12345'));
        $this->assertSame('CN', WorldCountries::resolve('الصين'));
        $this->assertSame('DE', WorldCountries::resolve('germany'));

        $p = $this->product;
        $this->assertSame(0, IntlReadiness::percent($p));
        $p->hs_code = '330300';
        $p->weight = 0.2;
        $this->assertSame(40, IntlReadiness::percent($p));
        $p->origin_country = 'FR';
        $p->description = 'عطر';
        $p->description_en = '   ';
        $this->assertSame(80, IntlReadiness::percent($p));
        $this->assertSame(['description_en'], IntlReadiness::missing($p));
        $p->description_en = 'Perfume';
        $this->assertSame(100, IntlReadiness::percent($p));
    }

    public function test_page_row_save_validation_and_log(): void
    {
        $this->actingAs($this->owner)->get(route('shipping.international'))->assertOk()
            ->assertSee('data-intl-table', false)->assertSee($this->product->name)->assertSee('data-learn-more', false)
            ->assertSee(route('help.article', ['shipping', HelpCenterSeed::INTL_SLUG]), false);
        $this->get(route('shipping.index'))->assertOk()->assertSee(route('shipping.international'), false);
        // الخدمات لا تظهر
        $service = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'service')->first();
        if ($service) {
            $this->get(route('shipping.international', ['q' => $service->sku]))->assertOk()->assertDontSee('data-name="'.e($service->name).'"', false);
        }

        $url = route('shipping.international.update', $this->product);
        $this->putJson($url, ['hs_code' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('hs_code');
        $this->putJson($url, ['hs_code' => '1234567890123'])->assertJsonValidationErrors('hs_code');
        $this->putJson($url, ['origin_country' => 'XX'])->assertJsonValidationErrors('origin_country');
        $this->putJson($url, ['origin_country' => 'CHN'])->assertJsonValidationErrors('origin_country');
        $this->putJson($url, ['weight' => '2000', 'weight_unit' => 'kg'])->assertJsonValidationErrors('weight');

        $res = $this->putJson($url, ['hs_code' => '3303.00', 'weight' => '250', 'weight_unit' => 'g', 'origin_country' => 'fr'])->assertOk();
        $this->assertSame(60, $res->json('percent'));
        $this->assertSame(['description', 'description_en'], $res->json('missing'));
        $p = $this->product->fresh();
        $this->assertSame(['330300', 0.25, 'FR'], [$p->hs_code, $p->weight, $p->origin_country]);

        // الوصفان من النافذة، وحقل غير مرسل لا يتغير
        $this->putJson($url, ['description' => 'عطر فرنسي', 'description_en' => 'French perfume'])->assertOk()->assertJsonPath('percent', 100);
        $this->assertSame('330300', $this->product->fresh()->hs_code);

        $log = ProductLog::where('product_id', $this->product->id)->where('action', 'intl_row')->oldest('id')->firstOrFail();
        $this->assertSame([null, '330300'], $log->changes['hs_code']);
        $this->assertSame([null, 'FR'], $log->changes['origin_country']);
        $this->assertSame($this->owner->id, $log->user_id);
        // سجل العمليات في الصفحة
        $this->get(route('shipping.international'))->assertSee('data-log-row', false)->assertSee('فرنسا');
    }

    public function test_filters(): void
    {
        $est = $this->owner->establishment_id;
        $other = Product::where('establishment_id', $est)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->whereKeyNot($this->product->id)->orderBy('id')->firstOrFail();
        $this->product->update(['hs_code' => '330300', 'weight' => 0.3, 'origin_country' => 'FR', 'description' => 'عطر', 'description_en' => 'Perfume']);
        $other->update(['hs_code' => '851713', 'weight' => null, 'origin_country' => 'CN', 'description' => 'جوال', 'description_en' => '']);

        $ids = fn (?string $f) => IntlReadiness::filter(IntlReadiness::eligible($est), $f)->pluck('products.id')->all();
        $this->assertContains($this->product->id, $ids('ready'));
        $this->assertNotContains($other->id, $ids('ready'));
        $this->assertContains($other->id, $ids('incomplete'));
        $this->assertNotContains($this->product->id, $ids('incomplete'));
        $this->assertContains($other->id, $ids('missing:weight'));
        $this->assertContains($other->id, $ids('missing:description_en'));
        $this->assertNotContains($other->id, $ids('missing:hs_code'));
        $this->assertNotContains($this->product->id, $ids('missing:weight'));
        $this->assertSame(count($ids(null)), count($ids('ready')) + count($ids('incomplete')));
        $this->assertSame(['total' => count($ids(null)), 'ready' => count($ids('ready'))], IntlReadiness::summary($est));

        $this->actingAs($this->owner)->get(route('shipping.international', ['filter' => 'ready']))->assertOk()->assertSee($this->product->name)->assertDontSee('data-name="'.e($other->name).'"', false);
        $this->get(route('shipping.international', ['filter' => 'missing:weight', 'q' => $other->sku]))->assertOk()->assertSee('data-name="'.e($other->name).'"', false);
    }

    public function test_bulk_fill(): void
    {
        $est = $this->owner->establishment_id;
        $two = Product::where('establishment_id', $est)->whereIn('type', IntlReadiness::TYPES)->whereNull('parent_id')->orderBy('id')->limit(2)->get();
        $foreign = Product::withoutGlobalScopes()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'name' => 'صنف آخر', 'sku' => 'OTHER-1', 'type' => 'stock', 'unit' => 'pcs', 'price' => 1, 'cost' => 0]);
        $ids = [...$two->pluck('id')->all(), $foreign->id];

        $this->actingAs($this->owner)->post(route('shipping.international.bulk'), ['ids' => $ids, 'field' => 'origin_country', 'value' => 'TR'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(['TR', 'TR'], Product::withTemplates()->whereIn('id', $two->pluck('id'))->pluck('origin_country')->all());
        $this->assertNull($foreign->fresh()->origin_country);
        $this->post(route('shipping.international.bulk'), ['ids' => $ids, 'field' => 'weight', 'value' => '500', 'weight_unit' => 'g'])->assertRedirect();
        $this->assertSame([0.5, 0.5], Product::withTemplates()->whereIn('id', $two->pluck('id'))->pluck('weight')->map(fn ($w) => (float) $w)->all());
        $this->postJson(route('shipping.international.bulk'), ['ids' => $ids, 'field' => 'hs_code', 'value' => 'abc'])->assertJsonValidationErrors('hs_code');
        $this->postJson(route('shipping.international.bulk'), ['ids' => $ids, 'field' => 'name', 'value' => 'x'])->assertJsonValidationErrors('field');
        $this->assertSame(2, ProductLog::where('action', 'intl_bulk')->whereIn('product_id', $two->pluck('id'))->whereNotNull('changes->origin_country')->count());
    }

    public function test_csv_export_and_import_by_sku(): void
    {
        $this->product->update(['hs_code' => '330300', 'origin_country' => 'FR']);
        $csv = $this->actingAs($this->owner)->get(route('shipping.international', ['export' => 'csv', 'q' => $this->product->sku]))->assertOk()->streamedContent();
        $this->assertStringContainsString('رمز التنسيق الجمركي', $csv);
        $this->assertStringContainsString($this->product->sku.',', $csv);
        $this->assertStringContainsString('330300', $csv);

        $file = $this->csv([
            ['رمز الصنف', 'HS Code', 'الوزن (كجم)', 'بلد المنشأ', 'Description EN'],
            [$this->product->sku, '0901.21', '1,5', 'البرازيل', 'Roasted coffee'],
            ['NO-SUCH-SKU', '090121', '', '', ''],
            [$this->product->sku, '12', '', '', ''],
        ]);
        $this->post(route('shipping.international.import'), ['file' => $file])->assertRedirect()
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1') && str_contains($s, '2'))->assertSessionHas('warning', fn ($w) => str_contains($w, 'NO-SUCH-SKU'));
        $p = $this->product->fresh();
        $this->assertSame(['090121', 1.5, 'BR', 'Roasted coffee'], [$p->hs_code, $p->weight, $p->origin_country, $p->description_en]);
        $this->assertTrue(ProductLog::where('product_id', $p->id)->where('action', 'intl_import')->exists());

        $this->post(route('shipping.international.import'), ['file' => $this->csv([['الاسم', 'HS'], ['x', '330300']])])->assertSessionHas('error');
    }

    public function test_permissions_and_other_establishment(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->assertFalse($cashier->can('settings'));
        $this->actingAs($cashier)->get(route('shipping.international'))->assertForbidden();
        $this->putJson(route('shipping.international.update', $this->product), ['hs_code' => '330300'])->assertForbidden();
        $this->post(route('shipping.international.bulk'), ['ids' => [$this->product->id], 'field' => 'hs_code', 'value' => '330300'])->assertForbidden();

        $foreign = Product::withoutGlobalScopes()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'name' => 'صنف آخر', 'sku' => 'OTHER-2', 'type' => 'stock', 'unit' => 'pcs', 'price' => 1, 'cost' => 0]);
        $this->actingAs($this->owner)->putJson(route('shipping.international.update', $foreign), ['hs_code' => '330300'])->assertNotFound();
        $service = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'service')->first();
        if ($service) {
            $this->putJson(route('shipping.international.update', $service), ['hs_code' => '330300'])->assertNotFound();
        }
        $this->getJson(route('shipping.international.hs', ['q' => 'قهوة']))->assertOk()->assertJsonPath('data.0.code', '090111')->assertJsonPath('data.1.code', '090121');
    }

    public function test_product_dialog_importer_and_api_fields(): void
    {
        // نافذة الصنف
        $form = fn (array $extra) => $extra + ['name' => $this->product->name, 'sku' => $this->product->sku, 'type' => 'stock', 'unit' => $this->product->unit ?: 'piece', 'price' => 50, 'cost' => 0, 'is_active' => 1];
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('name="hs_code"', false)->assertSee('name="origin_country"', false);
        $this->put(route('products.update', $this->product), $form(['hs_code' => '8517 13', 'origin_country' => 'cn']))->assertSessionHasNoErrors();
        $this->assertSame(['851713', 'CN'], [$this->product->fresh()->hs_code, $this->product->fresh()->origin_country]);
        $this->assertSame('851713', $this->product->fresh()->formValues()['hs_code']);
        $this->put(route('products.update', $this->product), $form(['hs_code' => '85', 'origin_country' => 'ZZ']))->assertSessionHasErrors(['hs_code', 'origin_country']);

        // الاستيراد العام للأصناف
        $h = fopen('php://temp', 'r+');
        foreach ([['الاسم', 'السعر', 'HS Code', 'بلد المنشأ'], ['عطر عود', '120', '330300', 'الإمارات'], ['تمر خلاص', '40', 'abc', 'Narnia']] as $r) {
            fputcsv($h, $r);
        }
        rewind($h);
        $this->post(route('imports.store'), ['type' => 'products', 'file' => UploadedFile::fake()->createWithContent('p.csv', stream_get_contents($h))])->assertRedirect();
        $import = DataImport::latest('id')->firstOrFail();
        $this->put(route('imports.update', $import), ['mode' => 'create', 'mapping' => $import->mapping(), 'location_id' => $import->options['location_id']])->assertRedirect();
        $this->post(route('imports.run', $import))->assertRedirect();
        $est = $this->owner->establishment_id;
        $oud = Product::where('establishment_id', $est)->where('name', 'عطر عود')->firstOrFail();
        $this->assertSame(['330300', 'AE'], [$oud->hs_code, $oud->origin_country]);
        $dates = Product::where('establishment_id', $est)->where('name', 'تمر خلاص')->firstOrFail();
        $this->assertSame([null, null], [$dates->hs_code, $dates->origin_country]);

        // الواجهة البرمجية العامة: القراءة والكتابة
        $this->post(route('developers.keys.store'), ['name' => 'تكامل', 'scopes' => ['products:write'], 'rate_limit' => 600])->assertSessionHasNoErrors();
        $key = session('api_key')['value'];
        $api = fn (string $m, string $uri, array $d = []) => $this->withHeaders(['Authorization' => 'Bearer '.$key, 'Idempotency-Key' => 'k-'.uniqid('', true)])->json($m, '/api/public/v1'.$uri, $d);
        $api('PATCH', '/products/'.$oud->public_id, ['hs_code' => '3303.00.10', 'origin_country' => 'fr', 'weight' => 0.35])->assertOk()
            ->assertJsonPath('hs_code', '33030010')->assertJsonPath('origin_country', 'FR')->assertJsonPath('weight', 0.35);
        $api('PATCH', '/products/'.$oud->public_id, ['hs_code' => '33'])->assertStatus(422);
        $api('GET', '/products/'.$oud->public_id)->assertOk()->assertJsonPath('hs_code', '33030010');

        // API v1 (تطبيق الموظف)
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'employee@lfeen.test', 'password' => 'Employee@123', 'device_name' => 'x'])->assertOk()->json('token');
        $register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($b) => $b->where('establishment_id', $est))->firstOrFail();
        $row = collect($this->getJson('/api/v1/products?per_page=200&register_id='.$register->id.'&q='.urlencode($this->product->name), ['Authorization' => 'Bearer '.$token])->assertOk()->json('data'))
            ->firstWhere('id', $this->product->id);
        $this->assertNotNull($row);
        $this->assertSame(['851713', 'CN'], [$row['hs_code'], $row['origin_country']]);
        $this->assertArrayHasKey('weight', $row);
    }

    public function test_help_article_and_order_helper(): void
    {
        $a = HelpArticle::where('slug', HelpCenterSeed::INTL_SLUG)->firstOrFail();
        $this->assertSame('shipping', $a->category->slug);
        $this->assertNotEmpty($a->body_en);
        $this->get(route('help.article', ['shipping', HelpCenterSeed::INTL_SLUG]))->assertOk()->assertSee('رمز التنسيق الجمركي');

        // أصناف الطلب غير الجاهزة للشحن الدولي
        $ready = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->whereKeyNot($this->product->id)->orderBy('id')->firstOrFail();
        $ready->update(['hs_code' => '330300', 'weight' => 0.3, 'origin_country' => 'FR', 'description' => 'عطر', 'description_en' => 'Perfume']);
        $order = new OnlineOrder;
        $order->setRelation('items', collect([new OnlineOrderItem(['product_id' => $this->product->id]), new OnlineOrderItem(['product_id' => $ready->id])]));
        $rows = IntlReadiness::notReadyFor($order);
        $this->assertSame([$this->product->id], $rows->pluck('product.id')->all());
        $this->assertSame(0, $rows[0]['percent']);
    }

    public function test_variant_template_passes_its_shipping_data_to_variants(): void
    {
        $parent = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('has_variants', true)->whereIn('type', IntlReadiness::TYPES)->first();
        if (! $parent) {
            $this->markTestSkipped('لا يوجد صنف بمتغيرات في البيانات التجريبية.');
        }
        $this->actingAs($this->owner)->get(route('shipping.international', ['q' => $parent->sku]))->assertOk()->assertSee('data-name="'.e($parent->name).'"', false);
        $this->putJson(route('shipping.international.update', $parent), ['hs_code' => '610910', 'origin_country' => 'TR', 'weight' => '300', 'weight_unit' => 'g'])->assertOk();
        $child = Product::where('parent_id', $parent->id)->firstOrFail();
        $this->assertSame(['610910', 'TR', 0.3], [$child->hs_code, $child->origin_country, (float) $child->weight]);
    }
}
