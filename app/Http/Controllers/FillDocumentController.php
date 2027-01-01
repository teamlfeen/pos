<?php

namespace App\Http\Controllers;

use App\Models\FillDocument;
use App\Services\DocumentFiller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** تعبئة المستندات والاتفاقيات (TAS-4065): الرفع، والمحرر، والحفظ التلقائي، والقوالب، وتنزيل PDF المدمج */
class FillDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $q = trim((string) $request->query('q'));
        $list = fn (bool $templates) => FillDocument::where('establishment_id', $est)->where('is_template', $templates)
            ->when($q !== '', fn ($w) => $w->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))
            ->with('editor:id,name')->latest('updated_at')->limit(200)->get();

        return view('fill-documents.index', ['documents' => $list(false), 'templates' => $list(true), 'q' => $q]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', DocumentFiller::MIMES), 'max:'.DocumentFiller::MAX_KB],
            'title' => ['nullable', 'string', 'max:150'],
        ], [], ['file' => __('الملف'), 'title' => __('اسم المستند')]);
        $user = $request->user();
        $file = $data['file'];
        [$kind, $path, $pages, $raster] = DocumentFiller::store($file, $user->establishment_id);
        if ($pages === null) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => __('تعذّرت قراءة الملف. تأكد أنه PDF أو صورة سليمة.')]);
        }
        $doc = FillDocument::create([
            'establishment_id' => $user->establishment_id,
            'title' => filled($data['title'] ?? null) ? $data['title'] : Str::limit(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: __('مستند'), 150, ''),
            'kind' => $kind, 'path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 190, ''),
            'pages' => $pages, 'raster' => $raster, 'fields' => [],
            'created_by' => $user->id, 'updated_by' => $user->id,
        ]);

        return redirect()->route('fill-documents.show', $doc);
    }

    public function show(Request $request, FillDocument $document): View
    {
        $this->authorizeDoc($request, $document);
        $profile = DocumentFiller::profile($request->user()->establishment, $request->user());

        return view('fill-documents.show', [
            'doc' => $document,
            'binds' => collect(DocumentFiller::BINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => __($label), 'value' => $profile[$key] ?? ''])->values(),
            'rasterReady' => DocumentFiller::rasterReady($document),
        ]);
    }

    /** الحفظ من المحرر (تلقائيًا بعد كل تعديل): الاسم والحقول */
    public function update(Request $request, FillDocument $document): JsonResponse
    {
        $this->authorizeDoc($request, $document);
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'fields' => ['present', 'array', 'max:'.FillDocument::MAX_FIELDS],
        ], [], ['title' => __('اسم المستند')]);
        $document->update(['fields' => DocumentFiller::clean($data['fields'], count($document->pages)), 'updated_by' => $request->user()->id]
            + (isset($data['title']) ? ['title' => $data['title']] : []));

        return response()->json(['ok' => true, 'saved_at' => $document->updated_at->toIso8601String(), 'fields' => $document->fields]);
    }

    public function file(Request $request, FillDocument $document): StreamedResponse
    {
        $this->authorizeDoc($request, $document);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->response($document->path, $document->file_name, [
            'Content-Type' => $document->kind === 'pdf' ? 'application/pdf' : (str_ends_with($document->path, '.png') ? 'image/png' : 'image/jpeg'),
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** صور الصفحات لملف PDF لا يُستورد: يرسمها المتصفح ويرفعها مرة واحدة مع مقاس كل صفحة */
    public function pages(Request $request, FillDocument $document): JsonResponse
    {
        $this->authorizeDoc($request, $document);
        abort_unless($document->raster, 404);
        $data = $request->validate([
            'sizes' => ['required', 'array', 'min:1', 'max:'.DocumentFiller::MAX_PAGES],
            'sizes.*.w' => ['required', 'numeric', 'min:20', 'max:2000'],
            'sizes.*.h' => ['required', 'numeric', 'min:20', 'max:2000'],
            'images' => ['required', 'array'],
            'images.*' => ['file', 'mimes:jpg,jpeg', 'max:8192'],
            'from' => ['required', 'integer', 'min:1'],
        ]);
        $disk = Storage::disk('local');
        foreach ($data['images'] as $i => $img) {
            $n = $data['from'] + $i;
            abort_if($n > count($data['sizes']), 422);
            $disk->putFileAs($document->rasterDir(), $img, "p{$n}.jpg");
        }
        $document->update(['pages' => array_map(fn ($s) => ['w' => round((float) $s['w'], 2), 'h' => round((float) $s['h'], 2)], array_values($data['sizes']))]);

        return response()->json(['ok' => true, 'ready' => DocumentFiller::rasterReady($document)]);
    }

    public function pdf(Request $request, FillDocument $document): Response
    {
        $this->authorizeDoc($request, $document);
        abort_unless(DocumentFiller::rasterReady($document), 409, __('افتح المستند في المحرر مرة حتى تُجهَّز صفحاته، ثم نزّله.'));
        $name = Str::slug($document->title, '-', null) ?: 'document';

        return response(DocumentFiller::render($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="document.pdf"; filename*=UTF-8\'\''.rawurlencode($name.'.pdf'),
        ]);
    }

    /** حفظ المستند قالبًا جديدًا، أو تحديث القالب الذي أُنشئ منه (update=1) */
    public function saveTemplate(Request $request, FillDocument $document): RedirectResponse|JsonResponse
    {
        $this->authorizeDoc($request, $document);
        abort_if($document->is_template, 422);
        $data = $request->validate(['title' => ['nullable', 'string', 'max:150'], 'update' => ['nullable', 'boolean']]);
        $user = $request->user();
        $template = $request->boolean('update') ? $document->template()->where('establishment_id', $user->establishment_id)->first() : null;
        if ($template) {
            $template->update(['fields' => $document->fields, 'updated_by' => $user->id] + (filled($data['title'] ?? null) ? ['title' => $data['title']] : []));
            $message = __('حُدّث القالب «:name».', ['name' => $template->title]);
        } else {
            $disk = Storage::disk('local');
            $path = 'fill-documents/'.$document->establishment_id.'/'.Str::random(32).'.'.pathinfo($document->path, PATHINFO_EXTENSION);
            $disk->copy($document->path, $path);
            $template = FillDocument::create([
                'establishment_id' => $document->establishment_id, 'is_template' => true,
                'title' => filled($data['title'] ?? null) ? $data['title'] : $document->title,
                'kind' => $document->kind, 'path' => $path, 'file_name' => $document->file_name, 'pages' => $document->pages,
                'raster' => $document->raster, 'fields' => $document->fields, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);
            foreach ($document->raster ? $disk->files($document->rasterDir()) : [] as $img) {
                $disk->copy($img, $template->rasterDir().'/'.basename($img));
            }
            $document->update(['template_id' => $template->id]);
            $message = __('حُفظ القالب «:name». ستجده في تبويب القوالب لتعبئة الاتفاقية نفسها مرة أخرى.', ['name' => $template->title]);
        }

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'template' => $template->public_id])
            : back()->with('status', $message);
    }

    /** مستند جديد من القالب: بيانات المنشأة المربوطة تُحدَّث وباقي القيم كما حُفظت */
    public function use(Request $request, FillDocument $document): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        abort_unless($document->is_template, 404);

        return redirect()->route('fill-documents.show', DocumentFiller::fromTemplate($document, $request->user()));
    }

    public function destroy(Request $request, FillDocument $document): RedirectResponse
    {
        $this->authorizeDoc($request, $document);
        $disk = Storage::disk('local');
        $disk->delete($document->path);
        $disk->deleteDirectory($document->rasterDir());
        $document->delete();

        return redirect()->route('fill-documents.index', $document->is_template ? ['tab' => 'templates'] : [])
            ->with('status', $document->is_template ? __('حُذف القالب.') : __('حُذف المستند.'));
    }

    private function authorizeDoc(Request $request, FillDocument $document): void
    {
        abort_unless($document->establishment_id === $request->user()->establishment_id, 404);
    }
}
