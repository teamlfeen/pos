<?php

namespace App\Http\Controllers;

use App\Models\OrgDocument;
use App\Models\OrgDocumentFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** وثائق المنشأة والفروع: إضافة وتعديل، وتجديد يحفظ النسخة السابقة، ومرفقات، وطباعة الوثيقة والقائمة */
class OrgDocumentController extends Controller
{
    public const MAX_FILES = 10;

    private const BACK = 'structure';

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data) {
            $doc = OrgDocument::create($data + ['establishment_id' => $request->user()->establishment_id, 'created_by' => $request->user()->id]);
            $this->storeFiles($request, $doc);
        });

        return $this->back(__('أُضيفت الوثيقة.'));
    }

    public function update(Request $request, OrgDocument $document): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        abort_if($document->archived_at, 403);
        $data = $this->validated($request, $document);
        DB::transaction(function () use ($request, $document, $data) {
            $document->update($data);
            $this->storeFiles($request, $document);
        });

        return $this->back(__('حُفظت الوثيقة.'));
    }

    /** التجديد: وثيقة جديدة بالبيانات الجديدة ومرفقاتها، والسابقة تُؤرشف وتبقى في سجلها */
    public function renew(Request $request, OrgDocument $document): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        abort_if($document->archived_at, 403);
        $data = $this->validated($request, $document, renewing: true);
        DB::transaction(function () use ($request, $document, $data) {
            $new = OrgDocument::create(['establishment_id' => $document->establishment_id, 'branch_id' => $document->branch_id, 'type' => $document->type,
                'title' => $document->title, 'replaces_id' => $document->id, 'created_by' => $request->user()->id] + $data);
            $document->update(['archived_at' => now()]);
            $this->storeFiles($request, $new);
        });

        return $this->back(__('جُدّدت الوثيقة، وحُفظت النسخة السابقة في سجلها.'));
    }

    public function destroy(Request $request, OrgDocument $document): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        // الحذف يشمل نسخها السابقة ومرفقاتها
        DB::transaction(function () use ($document) {
            foreach ([$document, ...$document->history()] as $doc) {
                $doc->files->each(fn (OrgDocumentFile $f) => Storage::disk('local')->delete($f->path));
                $doc->delete();
            }
        });

        return $this->back(__('حُذفت الوثيقة.'));
    }

    public function file(Request $request, OrgDocument $document, int $file): StreamedResponse
    {
        $this->authorizeDoc($request, $document);
        $f = $document->files()->findOrFail($file);
        abort_unless(Storage::disk('local')->exists($f->path), 404);

        return Storage::disk('local')->response($f->path, $f->name, ['Content-Type' => $f->mime ?: 'application/octet-stream'],
            $request->boolean('download') ? 'attachment' : 'inline');
    }

    public function destroyFile(Request $request, OrgDocument $document, int $file): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        abort_if($document->archived_at, 403);
        $f = $document->files()->findOrFail($file);
        Storage::disk('local')->delete($f->path);
        $f->delete();

        return $this->back(__('حُذف المرفق.'));
    }

    /** طباعة الوثيقة: بياناتها وسجلها، وصور مرفقاتها (وملفات PDF بأسمائها) */
    public function print(Request $request, OrgDocument $document): View
    {
        $this->authorizeDoc($request, $document);
        $document->load('files', 'branch', 'creator:id,public_id,name');

        return view('org-documents.print', ['docs' => collect([$document]), 'single' => true, 'est' => $request->user()->establishment,
            'title' => $document->label().($document->number ? ' '.$document->number : '')]);
    }

    /** طباعة قائمة الوثائق السارية بفلتر صفحة الوثائق (المالك والحالة) */
    public function printList(Request $request): View
    {
        $docs = self::filtered($request, $request->user()->establishment_id)->load('branch', 'files');

        return view('org-documents.print', ['docs' => $docs, 'single' => false, 'est' => $request->user()->establishment, 'title' => __('وثائق المنشأة والفروع')]);
    }

    /** الوثائق السارية بفلتر owner (est | رقم الفرع) وstate (expired|soon|valid|open)، مرتبة بأقرب انتهاء */
    public static function filtered(Request $request, int $estId)
    {
        $owner = (string) $request->query('doc_owner', '');
        $docs = OrgDocument::current()->with('branch:id,public_id,name', 'files', 'predecessor')->where('establishment_id', $estId)
            ->when($owner === 'est', fn ($q) => $q->whereNull('branch_id'))
            ->when(ctype_digit($owner), fn ($q) => $q->where('branch_id', (int) $owner))
            ->get()
            ->sortBy(fn (OrgDocument $d) => [$d->expires_on ? 0 : 1, $d->expires_on?->toDateString() ?? '', $d->id])->values();
        $state = (string) $request->query('doc_state', '');

        return $state ? $docs->filter(fn (OrgDocument $d) => $d->state()[0] === $state)->values() : $docs;
    }

    private function validated(Request $request, ?OrgDocument $document = null, bool $renewing = false): array
    {
        $est = $request->user()->establishment_id;
        $rules = [
            'number' => ['nullable', 'string', 'max:60'],
            'issuer' => ['nullable', 'string', 'max:120'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => [$renewing ? 'required' : 'nullable', 'date', 'after_or_equal:issued_on'],
            'alert_days' => ['required', 'integer', Rule::in(OrgDocument::ALERT_DAYS)],
            'notes' => ['nullable', 'string', 'max:500'],
            'files' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
        // النوع والمالك يُحددان عند الإضافة والتعديل، ويبقيان كما هما في التجديد
        if (! $renewing) {
            $rules += [
                'branch_id' => ['nullable', Rule::exists('branches', 'id')->where('establishment_id', $est)],
                'type' => ['required', Rule::in(array_keys(OrgDocument::types()))],
                'title' => ['nullable', 'required_if:type,'.OrgDocument::OTHER, 'string', 'max:120'],
            ];
        }
        $data = $request->validate($rules, [
            'files.*.mimes' => __('المرفق يجب أن يكون PDF أو صورة (JPG أو PNG أو WebP).'),
            'files.*.max' => __('حجم المرفق أكبر من 10 ميجابايت.'),
            'title.required_if' => __('اكتب اسم الوثيقة.'),
            'expires_on.after_or_equal' => __('تاريخ الانتهاء قبل تاريخ الإصدار.'),
        ], ['number' => __('رقم الوثيقة'), 'issuer' => __('جهة الإصدار'), 'issued_on' => __('تاريخ الإصدار'), 'expires_on' => __('تاريخ الانتهاء'), 'type' => __('نوع الوثيقة')]);
        unset($data['files']);
        if (! $renewing) {
            $data['branch_id'] = $data['branch_id'] ?? null;
            $data['title'] = $data['type'] === OrgDocument::OTHER ? trim((string) $data['title']) : null;
        }
        $existing = $document && ! $renewing ? $document->files()->count() : 0;
        if ($existing + count($request->file('files', [])) > self::MAX_FILES) {
            throw ValidationException::withMessages(['files' => __('الحد :max مرفقات لكل وثيقة.', ['max' => self::MAX_FILES])]);
        }

        return $data;
    }

    private function storeFiles(Request $request, OrgDocument $doc): void
    {
        foreach ($request->file('files', []) as $file) {
            $path = $file->store('org-documents/'.$doc->establishment_id, 'local');
            $doc->files()->create(['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 190), 'mime' => $file->getMimeType(), 'size' => (int) $file->getSize()]);
        }
    }

    private function authorizeDoc(Request $request, OrgDocument $document): void
    {
        abort_unless($document->establishment_id === $request->user()->establishment_id, 404);
    }

    private function back(string $status): RedirectResponse
    {
        return redirect(route(self::BACK).'#documents')->with('status', $status);
    }
}
