<?php

namespace App\Http\Controllers;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpFeedback;
use App\Support\HelpCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * مركز المساعدة العام (TAS-3748): /help بالعربية و/en/help بالإنجليزية، بلا دخول.
 * الرئيسية بالأقسام والأكثر قراءة، والبحث (صفحة واقتراحات فورية JSON)، وصفحة القسم، وصفحة المقالة، وتقييمها.
 */
class HelpCenterController extends Controller
{
    private function locale(Request $request): void
    {
        app()->setLocale($request->route('locale') === 'en' ? 'en' : 'ar');
    }

    public function home(Request $request): View
    {
        $this->locale($request);
        $categories = HelpCategory::query()->where('is_active', true)->withCount('published')->orderBy('sort')->orderBy('id')->get()
            ->filter(fn ($c) => $c->published_count > 0)->values();
        $live = HelpArticle::query()->live()->with('category');

        return view('help.home', [
            'categories' => $categories,
            'featured' => (clone $live)->where('is_featured', true)->orderBy('sort')->limit(6)->get(),
            'popular' => (clone $live)->orderByDesc('views')->orderBy('sort')->limit(10)->get(),
            'total' => (clone $live)->count(),
        ]);
    }

    public function search(Request $request): View|JsonResponse
    {
        $this->locale($request);
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $results = HelpCenter::search($q);

        if ($request->wantsJson()) {
            return response()->json(['results' => $results->take(8)->map(fn (HelpArticle $a) => [
                'title' => $a->label(), 'summary' => $a->intro(), 'category' => $a->category->label(),
                'url' => HelpCenter::url('article', [$a->category, $a]),
            ])->values()]);
        }
        if ($q !== '') {
            HelpCenter::record($q, $results->count());
        }

        return view('help.search', ['q' => $q, 'results' => $results]);
    }

    public function category(Request $request, HelpCategory $category): View
    {
        $this->locale($request);
        abort_unless($category->is_active, 404);

        return view('help.category', [
            'category' => $category,
            'articles' => $category->published()->get(),
            'categories' => HelpCategory::query()->where('is_active', true)->whereHas('published')->orderBy('sort')->get(),
        ]);
    }

    public function article(Request $request, HelpCategory $category, HelpArticle $article): View|RedirectResponse
    {
        $this->locale($request);
        abort_unless($article->isLive(), 404);
        // المقالة نُقلت إلى قسم آخر: الرابط القديم يحوّل إلى مكانها الجديد
        if ($article->help_category_id !== $category->id) {
            return redirect()->to(HelpCenter::url('article', [$article->category, $article]), 301);
        }
        HelpCenter::countView($article);

        return view('help.article', [
            'category' => $category,
            'article' => $article,
            'content' => HelpCenter::render($article->text()),
            'siblings' => $category->published()->get(['id', 'slug', 'title', 'title_en', 'help_category_id']),
            'related' => $category->published()->whereKeyNot($article->id)->orderByDesc('views')->limit(3)->get(),
            'voted' => HelpFeedback::where('help_article_id', $article->id)->where('visitor', $this->visitor($request))->value('helpful'),
        ]);
    }

    /** تقييم المقالة: تقييم واحد لكل زائر، وتغييره ينقل العدّاد من «نعم» إلى «لا» أو العكس */
    public function feedback(Request $request, HelpArticle $article): JsonResponse|RedirectResponse
    {
        abort_unless($article->isLive(), 404);
        $data = $request->validate([
            'helpful' => ['required', 'boolean'],
            'reason' => ['nullable', Rule::in(array_keys(HelpArticle::REASONS))],
            'comment' => ['nullable', 'string', 'max:500'],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
        ]);
        $helpful = (bool) $data['helpful'];
        $visitor = $this->visitor($request);

        DB::transaction(function () use ($article, $helpful, $data, $visitor) {
            $old = HelpFeedback::where('help_article_id', $article->id)->where('visitor', $visitor)->lockForUpdate()->first();
            if ($old && $old->helpful !== $helpful) {
                DB::table('help_articles')->where('id', $article->id)->where($old->helpful ? 'helpful_yes' : 'helpful_no', '>', 0)
                    ->decrement($old->helpful ? 'helpful_yes' : 'helpful_no');
            }
            if (! $old || $old->helpful !== $helpful) {
                DB::table('help_articles')->where('id', $article->id)->increment($helpful ? 'helpful_yes' : 'helpful_no');
            }
            HelpFeedback::updateOrCreate(['help_article_id' => $article->id, 'visitor' => $visitor], [
                'helpful' => $helpful, 'reason' => $helpful ? null : ($data['reason'] ?? null),
                'comment' => $helpful ? null : ($data['comment'] ?? null), 'locale' => $data['locale'] ?? 'ar',
            ]);
        });
        app()->setLocale($data['locale'] ?? 'ar');
        $msg = __('شكرًا لك، تقييمك يساعدنا على تحسين الشرح.');

        return $request->wantsJson() ? response()->json(['ok' => true, 'message' => $msg]) : back()->with('status', $msg);
    }

    /** بصمة زائر مجهولة الهوية: المستخدم المسجل برقمه، والزائر بعنوانه ومتصفحه، مع مفتاح التطبيق */
    private function visitor(Request $request): string
    {
        $who = $request->user() ? 'u'.$request->user()->id : $request->ip().'|'.$request->userAgent();

        return hash_hmac('sha256', $who, (string) config('app.key'));
    }
}
