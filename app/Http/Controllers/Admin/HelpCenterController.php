<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpFeedback;
use App\Models\HelpSearch;
use App\Support\HelpCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * إدارة مركز المساعدة من لوحة المنصة (TAS-3748): الأقسام والمقالات (مسودة/منشورة، والعربية والإنجليزية، والأسئلة الشائعة،
 * والشاشات المرتبطة)، والإحصاءات: المشاهدات ونسبة «مفيدة»، وكلمات البحث التي لم تجد نتيجة، وآخر التقييمات السلبية.
 */
class HelpCenterController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $cat = (int) $request->query('category', 0);
        $status = (string) $request->query('status', '');

        $articles = HelpArticle::query()->with('category:id,name,name_en,slug')
            ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('title', 'like', "%{$q}%")->orWhere('title_en', 'like', "%{$q}%")->orWhere('slug', 'like', "%{$q}%")))
            ->when($cat, fn ($w) => $w->where('help_category_id', $cat))
            ->when(isset(HelpArticle::STATUSES[$status]), fn ($w) => $w->where('status', $status))
            ->orderBy(HelpCategory::select('sort')->whereColumn('help_categories.id', 'help_articles.help_category_id'))
            ->orderBy('sort')->orderBy('id')->paginate(25)->withQueryString();

        $votes = HelpArticle::query()->selectRaw('COALESCE(SUM(helpful_yes), 0) AS yes, COALESCE(SUM(helpful_no), 0) AS no, COALESCE(SUM(views), 0) AS views')->first();
        $rated = (int) $votes->yes + (int) $votes->no;

        return view('admin.help.index', [
            'articles' => $articles,
            'categories' => HelpCategory::query()->withCount(['articles', 'published'])->orderBy('sort')->orderBy('id')->get(),
            'filters' => ['q' => $q, 'category' => $cat ?: '', 'status' => $status],
            'stats' => [
                'published' => HelpArticle::where('status', HelpArticle::PUBLISHED)->count(),
                'drafts' => HelpArticle::where('status', HelpArticle::DRAFT)->count(),
                'views' => (int) $votes->views,
                'helpful' => $rated ? (int) round($votes->yes * 100 / $rated) : null,
                'rated' => $rated,
                'missed' => HelpSearch::where('misses', '>', 0)->count(),
            ],
            'missed' => HelpSearch::where('misses', '>', 0)->orderByDesc('misses')->orderByDesc('last_at')->limit(10)->get(),
            'negative' => HelpFeedback::query()->with('article:id,slug,title,help_category_id', 'article.category:id,slug')
                ->where('helpful', false)->latest()->limit(8)->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        HelpCategory::create($this->categoryData($request));

        return back()->with('status', __('أُضيف القسم.'));
    }

    public function updateCategory(Request $request, HelpCategory $category): RedirectResponse
    {
        $category->update($this->categoryData($request, $category));

        return back()->with('status', __('حُفظ القسم.'));
    }

    public function destroyCategory(HelpCategory $category): RedirectResponse
    {
        if ($category->articles()->exists()) {
            return back()->with('error', __('انقل مقالات القسم أو احذفها أولًا.'));
        }
        $category->delete();

        return back()->with('status', __('حُذف القسم.'));
    }

    public function create(Request $request): View
    {
        $article = new HelpArticle(['status' => HelpArticle::DRAFT, 'help_category_id' => (int) $request->query('category') ?: null, 'faqs' => []]);

        return $this->form($article);
    }

    public function edit(HelpArticle $article): View
    {
        return $this->form($article);
    }

    public function store(Request $request): RedirectResponse
    {
        $article = HelpArticle::create($this->articleData($request));

        return redirect()->route('admin.help.articles.edit', $article)->with('status', __('حُفظت المقالة.'));
    }

    public function update(Request $request, HelpArticle $article): RedirectResponse
    {
        $article->update($this->articleData($request, $article));

        return redirect()->route('admin.help.articles.edit', $article)->with('status', __('حُفظت المقالة.'));
    }

    public function destroy(HelpArticle $article): RedirectResponse
    {
        $article->delete();

        return redirect()->route('admin.help.index')->with('status', __('حُذفت المقالة.'));
    }

    /** نشر المقالة أو إعادتها مسودة من القائمة مباشرة */
    public function toggle(HelpArticle $article): RedirectResponse
    {
        $publish = $article->status !== HelpArticle::PUBLISHED;
        $article->update(['status' => $publish ? HelpArticle::PUBLISHED : HelpArticle::DRAFT, 'published_at' => $publish ? ($article->published_at ?? now()) : $article->published_at]);

        return back()->with('status', $publish ? __('نُشرت المقالة.') : __('أُعيدت المقالة مسودة.'));
    }

    /** يحذف كلمة بحث من قائمة «لم تجد نتيجة» بعد إضافة شرحها */
    public function dismissSearch(HelpSearch $search): RedirectResponse
    {
        $search->delete();

        return back()->with('status', __('أُزيلت الكلمة من القائمة.'));
    }

    private function form(HelpArticle $article): View
    {
        return view('admin.help.article', [
            'article' => $article,
            'categories' => HelpCategory::query()->orderBy('sort')->orderBy('id')->get(['id', 'name', 'name_en']),
            'preview' => $article->exists && $article->category ? HelpCenter::render($article->body)['html'] : null,
        ]);
    }

    private function categoryData(Request $request, ?HelpCategory $category = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name_en') ?: $request->input('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'slug' => ['required', 'regex:/^[a-z0-9-]+$/', 'max:80', 'not_in:search', Rule::unique('help_categories', 'slug')->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:300'],
            'description_en' => ['nullable', 'string', 'max:300'],
            'icon' => ['required', Rule::in(array_keys(HelpCategory::ICONS))],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], ['slug.required' => __('اكتب الاسم بالإنجليزية أو المعرّف في الرابط بحروف إنجليزية.')]);

        return $data + ['sort' => 0, 'is_active' => $request->boolean('is_active')];
    }

    private function articleData(Request $request, ?HelpArticle $article = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title_en') ?: ''))]);
        $data = $request->validate([
            'help_category_id' => ['required', 'exists:help_categories,id'],
            'title' => ['required', 'string', 'max:200'],
            'title_en' => ['nullable', 'string', 'max:200'],
            'slug' => ['required', 'regex:/^[a-z0-9-]+$/', 'max:120', Rule::unique('help_articles', 'slug')->ignore($article?->id)],
            'summary' => ['nullable', 'string', 'max:400'],
            'summary_en' => ['nullable', 'string', 'max:400'],
            'body' => ['required', 'string', 'max:60000'],
            'body_en' => ['nullable', 'string', 'max:60000'],
            'video_url' => ['nullable', 'url:https', 'max:300', 'regex:~(youtube\.com|youtu\.be|vimeo\.com)/~'],
            'countries' => ['nullable', 'array'],
            'countries.*' => [Rule::in(array_keys(HelpArticle::COUNTRIES))],
            'screens' => ['nullable', 'string', 'max:500'],
            'faqs' => ['nullable', 'array', 'max:20'],
            'faqs.*.q' => ['nullable', 'string', 'max:300'],
            'faqs.*.a' => ['nullable', 'string', 'max:2000'],
            'faqs.*.q_en' => ['nullable', 'string', 'max:300'],
            'faqs.*.a_en' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(array_keys(HelpArticle::STATUSES))],
            'is_featured' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'slug.required' => __('اكتب العنوان بالإنجليزية أو المعرّف في الرابط بحروف إنجليزية.'),
            'video_url.regex' => __('رابط الفيديو من يوتيوب أو فيميو فقط.'),
        ]);
        // الشاشات: أسماء مسارات لوحة التاجر مفصولة بفواصل أو أسطر
        $data['screens'] = collect(preg_split('/[\s,،]+/u', (string) ($data['screens'] ?? '')))->map(fn ($s) => trim($s))
            ->filter(fn ($s) => preg_match('/^[a-z0-9._-]+$/', $s))->unique()->values()->all() ?: null;
        $data['faqs'] = collect($data['faqs'] ?? [])->filter(fn ($f) => filled($f['q'] ?? null) && filled($f['a'] ?? null))
            ->map(fn ($f) => array_map(fn ($v) => trim((string) $v), array_intersect_key($f + ['q_en' => '', 'a_en' => ''], array_flip(['q', 'a', 'q_en', 'a_en']))))->values()->all() ?: null;
        $data['countries'] = array_values($data['countries'] ?? []) ?: null;
        $data['is_featured'] = $request->boolean('is_featured');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        if ($data['status'] === HelpArticle::PUBLISHED && ! $article?->published_at) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
