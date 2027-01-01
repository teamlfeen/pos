<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformNews;
use App\Support\ProductImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** أخبار المنصة للتجار (TAS-3767): تُكتب بصورة ووسم ورابط، وتظهر في تبويب «الأخبار» بصندوق الدعم مع عدد من قرأها */
class PlatformNewsController extends Controller
{
    public function index(): View
    {
        return view('admin.help.news', [
            'news' => PlatformNews::query()->withCount('reads')->with('author:id,name')->latest('id')->paginate(25),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        PlatformNews::create($this->data($request) + ['platform_admin_id' => auth('platform')->id()]);

        return back()->with('status', __('حُفظ الخبر.'));
    }

    public function update(Request $request, PlatformNews $news): RedirectResponse
    {
        $news->update($this->data($request, $news));

        return back()->with('status', __('حُفظ الخبر.'));
    }

    public function destroy(PlatformNews $news): RedirectResponse
    {
        $news->image_path && Storage::disk('local')->delete($news->image_path);
        $news->delete();

        return back()->with('status', __('حُذف الخبر.'));
    }

    public function image(PlatformNews $news): StreamedResponse
    {
        abort_unless($news->image_path && Storage::disk('local')->exists($news->image_path), 404);

        return Storage::disk('local')->response($news->image_path);
    }

    private function data(Request $request, ?PlatformNews $news = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'title_en' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:3000'],
            'body_en' => ['nullable', 'string', 'max:3000'],
            'tag' => ['required', Rule::in(array_keys(PlatformNews::TAGS))],
            'link_url' => ['nullable', 'url:https', 'max:500'],
            'published_at' => ['nullable', 'date'],
            'is_published' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_image' => ['nullable', 'boolean'],
        ], [], [
            'title' => __('العنوان'), 'title_en' => __('العنوان بالإنجليزية'), 'body' => __('النص'), 'body_en' => __('النص بالإنجليزية'),
            'tag' => __('الوسم'), 'link_url' => __('الرابط'), 'published_at' => __('وقت النشر'), 'image' => __('الصورة'),
        ]);
        $out = collect($data)->only(['title', 'title_en', 'body', 'body_en', 'tag', 'link_url'])->all();
        $out['is_published'] = $request->boolean('is_published');
        // وقت النشر بتوقيت الرياض، وفارغ مع النشر = الآن
        $tz = config('app.display_timezone', 'Asia/Riyadh');
        $out['published_at'] = ! empty($data['published_at'])
            ? \Illuminate\Support\Carbon::parse($data['published_at'], $tz)->timezone(config('app.timezone'))
            : ($out['is_published'] ? ($news?->published_at ?? now()) : null);
        if ($request->boolean('remove_image') || $request->hasFile('image')) {
            $news?->image_path && Storage::disk('local')->delete($news->image_path);
            $out['image_path'] = null;
        }
        if ($file = $request->file('image')) {
            $out['image_path'] = 'platform-news/'.Str::lower(Str::random(16)).'.webp';
            Storage::disk('local')->put($out['image_path'], ProductImage::encode($file, 1200));
        }

        return $out;
    }
}
