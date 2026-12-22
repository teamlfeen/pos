<?php

namespace App\Http\Controllers;

use App\Models\CommunityCategory;
use App\Models\CommunityReply;
use App\Models\CommunityReport;
use App\Models\CommunityTopic;
use App\Services\Community;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مجتمع تجار لفين العام (TAS-3768): /community بالعربية و/en/community بالإنجليزية. القراءة للجميع وقابلة للفهرسة،
 * والكتابة (موضوع، رد، إعجاب، متابعة، بلاغ) لمستخدم مسجل باسم ظاهر يختاره أول مرة.
 */
class CommunityController extends Controller
{
    private function locale(Request $request): void
    {
        $l = $request->route('locale') ?? $request->input('locale');
        app()->setLocale($l === 'en' ? 'en' : 'ar');
    }

    public function home(Request $request): View
    {
        return $this->index($request, null);
    }

    public function category(Request $request, CommunityCategory $category): View
    {
        abort_unless($category->is_active, 404);

        return $this->index($request, $category);
    }

    private function index(Request $request, ?CommunityCategory $category): View
    {
        $this->locale($request);
        $filters = [
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
            'tag' => Community::normalizeTags((string) $request->query('tag', ''))[0] ?? '',
            'sort' => (string) $request->query('sort', 'latest'),
            'category' => $category?->id,
        ];

        return view('community.index', [
            'category' => $category,
            'categories' => Community::categories(),
            'topics' => Community::topics($filters),
            'filters' => $filters,
            'member' => Community::member($request->user()),
        ]);
    }

    public function show(Request $request, int $topic): View|RedirectResponse
    {
        $slug = $request->route('slug');
        $this->locale($request);
        $topic = CommunityTopic::with(['category', 'member', 'admin:id,name'])->findOrFail($topic);
        abort_unless($topic->category?->is_active, 404);
        if ($slug !== $topic->slug()) {
            return redirect()->to(Community::topicUrl($topic), 301);
        }
        Community::countView($topic);
        $replies = $topic->replies()->with(['member', 'admin:id,name'])->orderBy('created_at')->orderBy('id')->get();
        // أفضل إجابة أولًا
        if ($topic->best_reply_id) {
            $replies = $replies->sortBy(fn ($r) => $r->id === $topic->best_reply_id ? 0 : 1)->values();
        }
        $user = $request->user();

        return view('community.topic', [
            'topic' => $topic,
            'replies' => $replies,
            'categories' => Community::categories(),
            'member' => Community::member($user),
            'liked' => Community::likedBy($user, $topic),
            'following' => Community::isFollowing($topic, $user),
            'isAuthor' => $user && $topic->user_id === $user->id,
        ]);
    }

    public function create(Request $request): View
    {
        $this->locale($request);

        return view('community.create', [
            'categories' => Community::categories(),
            'member' => Community::member($request->user()),
            'prefill' => [
                'title' => mb_substr(trim((string) $request->query('title', '')), 0, 200),
                'category' => (string) $request->query('category', ''),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->locale($request);
        $user = $request->user();
        Community::assertCanWrite($user);
        $data = $request->validate([
            'community_category_id' => ['required', Rule::exists('community_categories', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'min:8', 'max:200'],
            'body' => ['required', 'string', 'min:20', 'max:10000'],
            'tags' => ['nullable', 'string', 'max:200'],
            'images' => ['nullable', 'array', 'max:'.Community::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ] + $this->nameRules($request), $this->messages(), $this->attributes());
        $this->ensureMember($request);
        $topic = Community::createTopic($user, $data, $request->file('images', []));

        return redirect()->to(Community::topicUrl($topic))->with('status', __('نُشر موضوعك.'));
    }

    public function reply(Request $request, CommunityTopic $topic): RedirectResponse
    {
        $this->locale($request);
        abort_unless($topic->category?->is_active, 404);
        $user = $request->user();
        Community::assertCanWrite($user);
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:10000']] + $this->nameRules($request), $this->messages(), $this->attributes());
        $this->ensureMember($request);
        $reply = Community::reply($topic, $data['body'], $user);

        return redirect()->to(Community::topicUrl($topic).'#r'.$reply->id)->with('status', __('أُضيف ردك.'));
    }

    public function like(Request $request, string $type, int $id): JsonResponse|RedirectResponse
    {
        $this->locale($request);
        Community::assertCanWrite($request->user());
        $target = $type === 'topic' ? CommunityTopic::findOrFail($id) : CommunityReply::findOrFail($id);
        [$liked, $count] = Community::toggleLike($request->user(), $target);

        return $request->wantsJson() ? response()->json(['liked' => $liked, 'count' => $count]) : back();
    }

    public function follow(Request $request, CommunityTopic $topic): JsonResponse|RedirectResponse
    {
        $this->locale($request);
        Community::assertCanWrite($request->user());
        $on = Community::toggleFollow($topic, $request->user());
        $msg = $on ? __('ستصلك الردود الجديدة على هذا الموضوع في الإشعارات.') : __('أُلغيت متابعة الموضوع.');

        return $request->wantsJson() ? response()->json(['following' => $on, 'message' => $msg]) : back()->with('status', $msg);
    }

    /** «أفضل إجابة» من كاتب الموضوع فقط (وفريق المنصة من لوحته) */
    public function best(Request $request, CommunityTopic $topic): RedirectResponse
    {
        $this->locale($request);
        abort_unless($topic->user_id && $topic->user_id === $request->user()->id, 403);
        $data = $request->validate(['reply_id' => ['nullable', 'integer']]);
        $reply = ! empty($data['reply_id']) ? CommunityReply::where('community_topic_id', $topic->id)->findOrFail($data['reply_id']) : null;
        $same = $reply && $topic->best_reply_id === $reply->id;
        Community::markBest($topic, $same ? null : $reply);

        return back()->with('status', $same || ! $reply ? __('أُلغي اختيار أفضل إجابة.') : __('اخترت أفضل إجابة.'));
    }

    public function report(Request $request): RedirectResponse
    {
        $this->locale($request);
        Community::assertCanWrite($request->user());
        $data = $request->validate([
            'topic_id' => ['required', 'integer', 'exists:community_topics,id'],
            'reply_id' => ['nullable', 'integer'],
            'reason' => ['required', Rule::in(array_keys(CommunityReport::REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $topic = CommunityTopic::findOrFail($data['topic_id']);
        $reply = ! empty($data['reply_id']) ? CommunityReply::where('community_topic_id', $topic->id)->findOrFail($data['reply_id']) : null;
        Community::report($request->user(), $topic, $reply, $data['reason'], $data['note'] ?? null);

        return back()->with('status', __('شكرًا لك، وصل بلاغك إلى فريق المنصة لمراجعته.'));
    }

    /** الاسم الظاهر في المجتمع: يُختار أول مرة ويمكن تغييره */
    public function profile(Request $request): RedirectResponse
    {
        $this->locale($request);
        Community::assertCanWrite($request->user());
        $request->validate($this->nameRules($request, true), $this->messages(), $this->attributes());
        Community::setDisplayName($request->user(), (string) $request->input('display_name'));

        return back()->with('status', __('حُفظ اسمك في المجتمع.'));
    }

    public function image(CommunityTopic $topic, int $n): StreamedResponse
    {
        $path = $topic->images[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'public, max-age=604800']);
    }

    /** خريطة موقع المجتمع: الرئيسية والأقسام والمواضيع باللغتين */
    public function sitemap(): Response
    {
        $urls = [route('community.home'), route('community.en.home')];
        foreach (Community::categories() as $c) {
            array_push($urls, route('community.category', $c), route('community.en.category', $c));
        }
        CommunityTopic::query()->whereHas('category', fn ($c) => $c->where('is_active', true))->orderByDesc('last_activity_at')->limit(5000)
            ->get(['id', 'title', 'last_activity_at'])->each(function ($t) use (&$urls) {
                array_push($urls, Community::topicUrl($t, 'ar'), Community::topicUrl($t, 'en'));
            });
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(fn ($u) => '<url><loc>'.e($u).'</loc></url>', $urls)).'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** حقل الاسم الظاهر مطلوب لمن يكتب أول مرة (أو عند تغييره) */
    private function nameRules(Request $request, bool $always = false): array
    {
        $member = Community::member($request->user());
        if ($member && ! $always) {
            return [];
        }

        return ['display_name' => ['required', 'string', 'min:3', 'max:30', 'regex:'.Community::NAME_RULE, 'not_regex:'.Community::RESERVED,
            Rule::unique('community_members', 'display_name')->ignore($member?->id)]];
    }

    private function ensureMember(Request $request): void
    {
        if (! Community::member($request->user())) {
            Community::setDisplayName($request->user(), (string) $request->input('display_name'));
        }
    }

    private function messages(): array
    {
        return ['display_name.not_regex' => __('هذا الاسم محجوز لفريق المنصة.')];
    }

    private function attributes(): array
    {
        return ['display_name' => __('الاسم الظاهر'), 'title' => __('عنوان الموضوع'), 'body' => __('النص'), 'community_category_id' => __('القسم'),
            'tags' => __('الوسوم'), 'images' => __('الصور'), 'images.*' => __('الصورة')];
    }
}
