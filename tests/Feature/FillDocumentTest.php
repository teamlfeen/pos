<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\FillDocument;
use App\Models\Role;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Support\InvoicePdf;
use App\Support\Permissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Tests\TestCase;

/** تعبئة المستندات والاتفاقيات (TAS-4065) */
class FillDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    /** اتفاقية من صفحتين A4 بخط عربي */
    private function agreement(): UploadedFile
    {
        $pdf = InvoicePdf::fromHtml('<h1>اتفاقية التاجر</h1><p>اسم المنشأة: ________</p><pagebreak /><p>التوقيع: ________</p>', 'اتفاقية');

        return UploadedFile::fake()->createWithContent('اتفاقية الراجحي.pdf', $pdf);
    }

    /** PDF 1.5 بجدول إحالات مضغوط (XRef stream) لا يقرؤه المستورد المجاني: صفحة طولية وأخرى عرضية */
    private function xrefPdf(): UploadedFile
    {
        $content = 'BT /F1 24 Tf 72 700 Td (XRef) Tj ET';
        $objs = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R 6 0 R] /Count 2 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            6 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 792 612] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        ];
        $out = "%PDF-1.5\n";
        $offs = [];
        foreach ($objs as $n => $o) {
            $offs[$n] = strlen($out);
            $out .= "$n 0 obj\n$o\nendobj\n";
        }
        $offs[7] = strlen($out);
        $rows = pack('CNn', 0, 0, 65535);
        foreach (range(1, 7) as $n) {
            $rows .= pack('CNn', 1, $offs[$n], 0);
        }
        $out .= "7 0 obj\n<< /Type /XRef /Size 8 /W [1 4 2] /Root 1 0 R /Length ".strlen($rows)." >>\nstream\n".$rows."\nendstream\nendobj\nstartxref\n".$offs[7]."\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('scan.pdf', $out);
    }

    private function upload(UploadedFile $file, array $extra = []): FillDocument
    {
        $this->actingAs($this->owner)->post(route('fill-documents.store'), ['file' => $file] + $extra)->assertRedirect();

        return FillDocument::latest('id')->firstOrFail();
    }

    private function pageCount(string $pdf): int
    {
        $path = tempnam(sys_get_temp_dir(), 'fd');
        file_put_contents($path, $pdf);

        return (new Mpdf(['tempDir' => sys_get_temp_dir()]))->setSourceFile($path);
    }

    public function test_uploads_a_pdf_and_opens_the_editor_with_its_pages_and_business_details(): void
    {
        $doc = $this->upload($this->agreement());

        $this->assertSame('pdf', $doc->kind);
        $this->assertSame('اتفاقية الراجحي', $doc->title);
        $this->assertFalse($doc->raster);
        $this->assertCount(2, $doc->pages);
        $this->assertEqualsWithDelta(210, $doc->pages[0]['w'], 0.5);
        $this->assertEqualsWithDelta(297, $doc->pages[0]['h'], 0.5);
        Storage::disk('local')->assertExists($doc->path);

        $this->get(route('fill-documents.show', $doc))->assertOk()->assertSee('data-fill-editor', false)
            ->assertSee($this->owner->establishment->name)->assertSee(__('من بيانات المنشأة'));
        $this->get(route('fill-documents.file', $doc))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('fill-documents.index'))->assertOk()->assertSee('اتفاقية الراجحي')->assertSee('صفحتان · بلا حقول')->assertDontSee('2 pages');
    }

    public function test_saves_cleaned_fields_and_merges_them_into_the_downloaded_pdf(): void
    {
        $doc = $this->upload($this->agreement());
        $sign = 'data:image/png;base64,'.base64_encode((function () {
            $im = imagecreatetruecolor(60, 20);
            imageline($im, 0, 10, 60, 10, imagecolorallocate($im, 255, 255, 255));
            ob_start();
            imagepng($im);

            return ob_get_clean();
        })());

        $this->putJson(route('fill-documents.update', $doc), ['fields' => [
            ['id' => 'a1', 'type' => 'text', 'page' => 0, 'x' => 0.5, 'y' => 0.2, 'w' => 0.4, 'h' => 0.03, 'size' => 12, 'value' => "مؤسسة لفين\nسطر ثانٍ", 'bind' => 'name', 'fixed' => true, 'font' => 'arial'],
            ['id' => 'a2', 'type' => 'check', 'page' => 0, 'x' => 0.1, 'y' => 0.5, 'w' => 0.03, 'h' => 0.02, 'value' => true],
            ['id' => 'a3', 'type' => 'sign', 'page' => 1, 'x' => 0.95, 'y' => 0.7, 'w' => 0.25, 'h' => 0.06, 'value' => $sign],
            ['id' => 'a4', 'type' => 'date', 'page' => 1, 'x' => -1, 'y' => 2, 'w' => 0.2, 'h' => 0.03, 'size' => 200, 'value' => '2026/12/28', 'font' => 'times'],
            // تُهمل: نوع غير معروف، وصفحة خارج المستند، وتوقيع ليس صورة PNG
            ['type' => 'script', 'page' => 0, 'value' => 'x'],
            ['type' => 'text', 'page' => 5, 'value' => 'x'],
            ['id' => 'a7', 'type' => 'sign', 'page' => 0, 'value' => 'data:text/html;base64,PHNjcmlwdD4='],
        ]])->assertOk()->assertJson(['ok' => true]);

        $fields = collect($doc->fresh()->fields)->keyBy('id');
        $this->assertCount(5, $fields);
        $this->assertSame('name', $fields['a1']['bind']);
        // العرض المختار يدويًا يبقى للنص فقط، والحقل الجديد يتبع نصه
        $this->assertSame([true, false, false], [$fields['a1']['fixed'], $fields['a2']['fixed'], $fields['a4']['fixed']]);
        // الخط المختار يبقى، والحقل بلا خط (محفوظ قبل اختيار الخطوط) يبقى بـ Cairo
        $this->assertSame(['arial', 'times', 'cairo'], [$fields['a1']['font'], $fields['a4']['font'], $fields['a2']['font']]);
        $this->assertSame('1', $fields['a2']['value']);
        $this->assertEqualsWithDelta(0.75, $fields['a3']['x'], 1e-6); // داخل الصفحة
        $this->assertSame([0.0, 0.97, 48.0], [(float) $fields['a4']['x'], (float) $fields['a4']['y'], (float) $fields['a4']['size']]);
        $this->assertSame('', $fields['a7']['value']);
        $this->assertSame($this->owner->id, $doc->fresh()->updated_by);

        $res = $this->get(route('fill-documents.pdf', [$doc, 'download' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertSame(2, $this->pageCount($res->getContent()));
        // الحقول تزيد حجم الملف عن المستند الفارغ (النص بخط Cairo والتوقيع صورة)
        $this->assertGreaterThan(strlen(\App\Services\DocumentFiller::render($doc->replicate()->fill(['fields' => []]))), strlen($res->getContent()));
    }

    public function test_a_pdf_the_server_cannot_import_is_rasterised_by_the_browser_then_downloads(): void
    {
        $doc = $this->upload($this->xrefPdf());
        $this->assertTrue($doc->raster);
        $this->assertSame([], $doc->pages);

        $this->get(route('fill-documents.pdf', $doc))->assertStatus(409);
        $this->get(route('fill-documents.show', $doc))->assertOk()->assertSee('&quot;rasterReady&quot;:false', false);

        $sizes = [['w' => 215.9, 'h' => 279.4], ['w' => 279.4, 'h' => 215.9]];
        $this->postJson(route('fill-documents.pages', $doc), ['sizes' => $sizes, 'from' => 1, 'images' => [UploadedFile::fake()->image('p1.jpg', 400, 520)]])
            ->assertOk()->assertJson(['ready' => false]);
        $this->postJson(route('fill-documents.pages', $doc), ['sizes' => $sizes, 'from' => 2, 'images' => [UploadedFile::fake()->image('p2.jpg', 520, 400)]])
            ->assertOk()->assertJson(['ready' => true]);
        $this->assertEquals($sizes, $doc->fresh()->pages);
        // صورة صفحة خارج المستند تُرفض
        $this->postJson(route('fill-documents.pages', $doc), ['sizes' => $sizes, 'from' => 3, 'images' => [UploadedFile::fake()->image('p3.jpg')]])->assertStatus(422);

        $this->putJson(route('fill-documents.update', $doc), ['fields' => [['type' => 'text', 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'w' => 0.5, 'h' => 0.05, 'value' => 'صفحة عرضية']]])->assertOk();
        $pdf = $this->get(route('fill-documents.pdf', $doc))->assertOk()->getContent();
        $this->assertSame(2, $this->pageCount($pdf));
    }

    public function test_an_image_becomes_an_a4_wide_page_and_broken_files_are_rejected(): void
    {
        $doc = $this->upload(UploadedFile::fake()->image('نموذج.png', 1000, 1500));
        $this->assertSame('image', $doc->kind);
        $this->assertEquals([['w' => 210, 'h' => 315]], $doc->pages);
        $this->putJson(route('fill-documents.update', $doc), ['fields' => [['type' => 'text', 'page' => 0, 'x' => 0.1, 'y' => 0.1, 'w' => 0.5, 'h' => 0.05, 'value' => 'نص']]])->assertOk();
        $this->assertSame(1, $this->pageCount($this->get(route('fill-documents.pdf', $doc))->assertOk()->getContent()));

        $count = FillDocument::count();
        $this->actingAs($this->owner)->post(route('fill-documents.store'), ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'not a pdf')])->assertSessionHasErrors('file');
        $this->post(route('fill-documents.store'), ['file' => UploadedFile::fake()->create('a.docx', 10)])->assertSessionHasErrors('file');
        $this->assertSame($count, FillDocument::count());
    }

    public function test_a_template_refills_the_same_agreement_with_current_business_details(): void
    {
        $est = $this->owner->establishment;
        StorePayoutAccount::create(['establishment_id' => $est->id, 'iban' => 'SA0380000000608010167519', 'bank_name' => 'مصرف الراجحي', 'holder' => $est->name, 'status' => 'approved']);
        $doc = $this->upload($this->agreement());
        $this->putJson(route('fill-documents.update', $doc), ['fields' => [
            ['id' => 'n1', 'type' => 'text', 'page' => 0, 'x' => 0.5, 'y' => 0.2, 'w' => 0.4, 'h' => 0.03, 'value' => $est->name, 'bind' => 'name'],
            ['id' => 'i1', 'type' => 'text', 'page' => 0, 'x' => 0.5, 'y' => 0.3, 'w' => 0.4, 'h' => 0.03, 'value' => 'قديم', 'bind' => 'iban'],
            ['id' => 'f1', 'type' => 'text', 'page' => 1, 'x' => 0.1, 'y' => 0.3, 'w' => 0.4, 'h' => 0.03, 'value' => 'فرع العليا'],
        ]])->assertOk();

        $this->post(route('fill-documents.save-template', $doc), ['title' => 'اتفاقية الراجحي (قالب)'])->assertRedirect()->assertSessionHas('status');
        $template = FillDocument::where('is_template', true)->firstOrFail();
        $this->assertSame('اتفاقية الراجحي (قالب)', $template->title);
        $this->assertNotSame($doc->path, $template->path);
        Storage::disk('local')->assertExists($template->path);
        $this->assertSame($template->id, $doc->fresh()->template_id);
        $this->get(route('fill-documents.index', ['tab' => 'templates']))->assertOk()->assertSee('اتفاقية الراجحي (قالب)')->assertSee(__('تعبئة من القالب'));

        // تغيّر اسم المنشأة: المستند الجديد من القالب يأخذ الاسم الحالي والآيبان، والنص الثابت كما حُفظ
        $est->update(['name' => 'مؤسسة لفين الجديدة']);
        $this->post(route('fill-documents.use', $template))->assertRedirect();
        $new = FillDocument::where('is_template', false)->latest('id')->firstOrFail();
        $this->assertNotSame($doc->id, $new->id);
        $this->assertSame($template->id, $new->template_id);
        $values = collect($new->fields)->pluck('value', 'id');
        $this->assertSame('مؤسسة لفين الجديدة', $values['n1']);
        $this->assertSame('SA0380000000608010167519', $values['i1']);
        $this->assertSame('فرع العليا', $values['f1']);
        Storage::disk('local')->assertExists($new->path);

        // تحديث القالب من المستند الذي أُنشئ منه
        $this->putJson(route('fill-documents.update', $new), ['fields' => [['id' => 'f1', 'type' => 'text', 'page' => 1, 'x' => 0.1, 'y' => 0.3, 'w' => 0.4, 'h' => 0.03, 'value' => 'فرع الملقا']]])->assertOk();
        $this->post(route('fill-documents.save-template', $new), ['update' => 1])->assertRedirect();
        $this->assertSame('فرع الملقا', $template->fresh()->fields[0]['value']);
        $this->assertSame(1, FillDocument::where('is_template', true)->count());

        // حذف القالب لا يحذف المستندات المعبأة منه
        $this->delete(route('fill-documents.destroy', $template))->assertRedirect(route('fill-documents.index', ['tab' => 'templates']));
        Storage::disk('local')->assertMissing($template->path);
        $this->assertNull($new->fresh()->template_id);
        Storage::disk('local')->assertExists($new->path);
    }

    public function test_documents_are_private_to_their_business_and_need_their_own_permission(): void
    {
        $doc = $this->upload($this->agreement());

        $other = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other);
        $this->get(route('fill-documents.show', $doc))->assertNotFound();
        $this->get(route('fill-documents.file', $doc))->assertNotFound();
        $this->get(route('fill-documents.pdf', $doc))->assertNotFound();
        $this->putJson(route('fill-documents.update', $doc), ['fields' => []])->assertNotFound();
        $this->get(route('fill-documents.index'))->assertOk()->assertDontSee($doc->title);

        $branches = Branch::where('establishment_id', $this->owner->establishment_id)->pluck('id');
        $make = function (array $actions) use ($branches) {
            $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'دور '.implode(' ', $actions), 'permissions' => Permissions::compile($actions)]);
            $u = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'موظف', 'email' => md5(microtime()).'@test.sa', 'role' => 'employee', 'role_id' => $role->id, 'password' => 'Pass@1234']);
            $u->branches()->attach($branches);

            return $u->fresh();
        };

        // دور بلا صلاحية المستندات
        $this->actingAs($make(['products.view']));
        $this->get(route('fill-documents.index'))->assertForbidden();
        $this->get(route('fill-documents.show', $doc))->assertForbidden();

        // عرض فقط: يفتح ولا يعدّل ولا يرفع
        $viewer = $make(['fill-documents.view']);
        $this->actingAs($viewer);
        $this->get(route('fill-documents.show', $doc))->assertOk()->assertSee(__('للعرض فقط: ليست لديك صلاحية تعديل المستندات'));
        $this->putJson(route('fill-documents.update', $doc), ['fields' => []])->assertForbidden();
        $this->post(route('fill-documents.store'), ['file' => $this->agreement()])->assertForbidden();
        $this->get(route('fill-documents.pdf', $doc))->assertForbidden();

        // تعبئة وتنزيل بلا حذف
        $this->actingAs($make(['fill-documents.view', 'fill-documents.edit', 'fill-documents.print']));
        $this->putJson(route('fill-documents.update', $doc), ['fields' => []])->assertOk();
        $this->get(route('fill-documents.pdf', $doc))->assertOk();
        $this->delete(route('fill-documents.destroy', $doc))->assertForbidden();
        $this->assertNotNull($doc->fresh());
    }
}
