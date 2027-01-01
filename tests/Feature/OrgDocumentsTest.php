<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OrgDocument;
use App\Models\OrgDocumentFile;
use App\Models\User;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** وثائق المنشأة والفروع: الإضافة بمرفقات، والنوع المخصص، والتجديد مع السجل، والفلتر، والتنبيهات، والطباعة، والعزل بين المنشآت */
class OrgDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-25 10:00', config('app.display_timezone')));
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->branch = Branch::where('establishment_id', $this->owner->establishment_id)->orderBy('id')->firstOrFail();
    }

    private function add(array $data)
    {
        return $this->actingAs($this->owner)->from(route('structure'))->post(route('org-documents.store'), $data + ['alert_days' => 30]);
    }

    public function test_add_establishment_and_branch_documents_with_files_and_states(): void
    {
        $this->add(['type' => 'cr', 'number' => '1010123456', 'issuer' => 'وزارة التجارة', 'issued_on' => '2025-01-01', 'expires_on' => '2027-01-01',
            'files' => [UploadedFile::fake()->create('cr.pdf', 120, 'application/pdf'), UploadedFile::fake()->image('cr.jpg')]])
            ->assertSessionHasNoErrors()->assertRedirect(route('structure').'#documents');
        $this->add(['type' => 'municipal', 'branch_id' => $this->branch->id, 'number' => 'B-77', 'expires_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->add(['type' => 'civil_defense', 'branch_id' => $this->branch->id, 'expires_on' => '2026-11-01'])->assertSessionHasNoErrors();

        $cr = OrgDocument::where('type', 'cr')->firstOrFail();
        $this->assertNull($cr->branch_id);
        $this->assertCount(2, $cr->files);
        Storage::disk('local')->assertExists($cr->files->first()->path);
        $this->assertSame('valid', $cr->state()[0]);
        $this->assertSame('soon', OrgDocument::where('type', 'municipal')->first()->state()[0], '15 يومًا والتنبيه 30');
        $this->assertSame('expired', OrgDocument::where('type', 'civil_defense')->first()->state()[0]);

        $page = $this->get(route('structure'))->assertOk()->assertSee('data-documents', false)
            ->assertSee('السجل التجاري')->assertSee('رخصة البلدية')->assertSee('ترخيص الدفاع المدني')->assertSee('1010123456');
        // الأقرب انتهاءً أولًا
        $page->assertSeeInOrder(['ترخيص الدفاع المدني', 'رخصة البلدية', 'السجل التجاري']);
        // التفاصيل بزر «+» لكل صف، لا بالنقر على الصف (TAS-4286)
        $page->assertSee('data-doc-toggle', false)->assertSee('aria-controls="doc-more-'.$cr->public_id.'"', false)->assertDontSee("docDetails('".$cr->public_id."')\">", false)
            ->assertDontSee('cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-doc-row', false);
        // فلتر المالك والحالة
        $this->get(route('structure', ['doc_owner' => 'est']))->assertSee('data-doc-row="'.$cr->public_id.'"', false)
            ->assertDontSee('data-doc-row="'.OrgDocument::where('type', 'municipal')->value('public_id').'"', false);
        $this->get(route('structure', ['doc_state' => 'expired']))->assertSee('data-doc-row="'.OrgDocument::where('type', 'civil_defense')->value('public_id').'"', false)
            ->assertDontSee('data-doc-row="'.$cr->public_id.'"', false);

        // التنبيهات: واحدة منتهية وواحدة قريبة
        Alerts::forget($this->owner);
        $keys = collect(Alerts::for($this->owner))->pluck('count', 'key');
        $this->assertSame(1, $keys['org_docs_expired'] ?? null);
        $this->assertSame(1, $keys['org_docs_soon'] ?? null);

        // المرفق يُعرض لصاحب المنشأة
        $this->get(route('org-documents.file', [$cr, $cr->files->first()->id]))->assertOk();
    }

    public function test_other_type_needs_a_name_and_validation_messages(): void
    {
        $this->add(['type' => 'other'])->assertSessionHasErrors('title');
        $this->add(['type' => 'other', 'title' => 'شهادة الآيزو', 'issued_on' => '2026-01-01', 'expires_on' => '2025-01-01'])->assertSessionHasErrors('expires_on');
        $this->add(['type' => 'cr', 'files' => [UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')]])->assertSessionHasErrors('files.0');
        $this->add(['type' => 'other', 'title' => 'شهادة الآيزو'])->assertSessionHasNoErrors();
        $this->assertSame('شهادة الآيزو', OrgDocument::where('type', 'other')->first()->label());
    }

    public function test_renew_keeps_previous_version_in_history_and_print(): void
    {
        $this->add(['type' => 'municipal', 'branch_id' => $this->branch->id, 'number' => 'OLD-1', 'issued_on' => '2025-12-01', 'expires_on' => '2026-11-20',
            'files' => [UploadedFile::fake()->image('old.png')]])->assertSessionHasNoErrors();
        $old = OrgDocument::firstOrFail();
        $this->post(route('org-documents.renew', $old), ['alert_days' => 60])->assertSessionHasErrors('expires_on');
        $this->post(route('org-documents.renew', $old), ['number' => 'NEW-2', 'issued_on' => '2026-11-24', 'expires_on' => '2027-11-23', 'alert_days' => 60,
            'files' => [UploadedFile::fake()->image('new.png')]])->assertSessionHasNoErrors();

        $new = OrgDocument::current()->firstOrFail();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame([$this->branch->id, 'municipal', $old->id], [$new->branch_id, $new->type, $new->replaces_id]);
        $this->assertNotNull($old->fresh()->archived_at);
        $this->assertSame('valid', $new->state()[0]);
        $this->assertSame(['OLD-1'], collect($new->history())->pluck('number')->all());
        $this->assertCount(1, $old->fresh()->files, 'مرفقات النسخة السابقة باقية');
        // المؤرشفة لا تُعدَّل ولا تظهر في القائمة
        $this->put(route('org-documents.update', $old), ['type' => 'municipal', 'alert_days' => 30])->assertForbidden();
        $this->get(route('structure'))->assertSee('data-doc-row="'.$new->public_id.'"', false)->assertDontSee('data-doc-row="'.$old->public_id.'"', false);

        $this->get(route('org-documents.print', $new))->assertOk()->assertSeeInOrder(['رخصة البلدية', 'NEW-2', 'النسخ السابقة', 'OLD-1', 'new.png']);
        $this->get(route('org-documents.print-list'))->assertOk()->assertSee('وثائق المنشأة والفروع')->assertSee('NEW-2')->assertDontSee('OLD-1');

        // الحذف يشمل السجل والمرفقات
        $paths = OrgDocumentFile::pluck('path');
        $this->delete(route('org-documents.destroy', $new))->assertSessionHasNoErrors();
        $this->assertSame(0, OrgDocument::count());
        $paths->each(fn ($p) => Storage::disk('local')->assertMissing($p));
    }

    public function test_update_adds_files_and_other_establishments_cannot_reach_documents(): void
    {
        $this->add(['type' => 'vat', 'number' => '300000000000003'])->assertSessionHasNoErrors();
        $doc = OrgDocument::firstOrFail();
        $this->put(route('org-documents.update', $doc), ['type' => 'vat', 'number' => '300000000000003', 'issuer' => 'هيئة الزكاة والضريبة والجمارك', 'alert_days' => 90,
            'files' => [UploadedFile::fake()->create('vat.pdf', 50, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(['هيئة الزكاة والضريبة والجمارك', 90, 1], [$doc->fresh()->issuer, $doc->fresh()->alert_days, $doc->files()->count()]);

        // فرع منشأة أخرى مرفوض، ووثيقة منشأة أخرى غير موجودة
        $otherEst = Establishment::create(['name' => 'منشأة أخرى']);
        $other = User::factory()->create(['establishment_id' => null]);
        $other->forceFill(['establishment_id' => $otherEst->id, 'role' => 'owner'])->save();
        $foreignBranch = Branch::create(['establishment_id' => $otherEst->id, 'code' => 'X1', 'name' => 'فرع غريب', 'is_active' => true]);
        $this->add(['type' => 'municipal', 'branch_id' => $foreignBranch->id])->assertSessionHasErrors('branch_id');
        $file = $doc->files()->first();
        $this->actingAs($other)->get(route('org-documents.file', [$doc, $file->id]))->assertNotFound();
        $this->actingAs($other)->get(route('org-documents.print', $doc))->assertNotFound();
    }
}
