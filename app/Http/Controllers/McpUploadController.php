<?php

namespace App\Http\Controllers;

use App\Models\McpUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** صفحة الرفع العامة لرابط المساعد الذكي (TAS-2913): الرابط نفسه هو الإذن، ولا تحتاج دخولًا */
class McpUploadController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $up = $this->find($request, $token);

        return view('mcp-upload', ['up' => $up, 'est' => $up->establishment]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $up = $this->find($request, $token);
        abort_unless($up->canUpload(), 410);
        $left = $up->max_files - count($up->files ?? []);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.$left],
            'files.*' => ['file', 'max:'.$up->maxKb(), 'extensions:'.implode(',', $up->extensions())],
        ], [], ['files' => __('الملفات'), 'files.*' => __('الملف')]);

        DB::transaction(function () use ($request, $up) {
            $up = McpUpload::whereKey($up->id)->lockForUpdate()->first();
            $files = $up->files ?? [];
            foreach ($request->file('files') as $file) {
                if (count($files) >= $up->max_files) {
                    break;
                }
                $ext = strtolower($file->getClientOriginalExtension());
                $name = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 120);
                $path = $file->storeAs($up->dir(), (count($files) + 1).'-'.Str::random(8).'.'.$ext, 'local');
                $files[] = ['name' => $name, 'path' => $path, 'size' => $file->getSize(), 'ext' => $ext, 'at' => now()->toIso8601String()];
            }
            $up->update(['files' => $files]);
        });

        return redirect()->route('mcp-upload.show', [$token] + ($request->query('lang') ? ['lang' => $request->query('lang')] : []))->with('status', __('تم رفع الملفات. ارجع إلى المحادثة وأخبر المساعد.'));
    }

    private function find(Request $request, string $token): McpUpload
    {
        if (in_array($request->query('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        return McpUpload::with('establishment')->where('token', $token)->firstOrFail();
    }
}
