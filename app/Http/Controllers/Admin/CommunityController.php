<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommunityCategory;
use App\Models\CommunityMember;
use App\Models\CommunityReply;
use App\Models\CommunityReport;
use App\Models\CommunityTopic;
use App\Services\Community;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * الإشراف على مجتمع التجار من لوحة المنصة (TAS-3768): الأقسام، والمواضيع (تثبيت، إغلاق، نقل، حذف، رد بشارة «فريق لفين»،
 * أفضل إجابة، تحويل إلى مقالة مسودة في مركز المساعدة)، وطابور البلاغات، وحظر الأعضاء من الكتابة.
 */
class CommunityController extends Controller
{
    public const TABS = ['topics' => 'المواضيع', 'reports' => 'البلاغات', 'members' => 'الأعضاء الموقوفون'];

    public const STATUSES = ['reported' => 'عليها بلاغات', 'closed' => 'مغلقة', 'pinned' => 'مثبّتة'];

    public function index(Request $request): View
    {
        $tab = isset(self::TABS[$request->query('tab')]) ? $request->query('tab') : 'topics';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $status = (string) $request->query('status', '');
        $cat = (int) $request->query('category', 0);

        $topics = CommunityTopic::query()->with(['category:id,name,name_en,slug', 'member', 'admin:id,name'])
            ->withCount(['reports as open_reports' => fn ($r) => $r->where('status', 'open')])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', "%{$q}%")->orWhere('body', 'like', "%{$q}%")))
            ->when($cat, fn ($w) => $w->where('community_category_id', $cat))
            ->when($status === 'reported', fn ($w) => $w->whereHas('reports', fn ($r) => $r->where('status', 'open')))
            ->when($status === 'closed', fn ($w) => $w->whereNotNull('closed_at'))
            ->when($status === 'pinned', fn ($w) => $w->where('is_pinned', true))
            ->orderByDesc('last_activity_at')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.community.index', [
            'tab' => $tab,
            'topics' => $topics,
            'filters' => ['q' => $q, 'status' => $status, 'category' => $cat ?: ''],
            'categories' => CommunityCategory::withCount('topics')->orderBy('sort')->orderBy('id')->get(),
            'reports' => CommunityReport::with(['topic:id,title', 'reply:id,body,community_topic_id'])->where('status', 'open')->latest()->limit(100)->get(),
            'banned' => CommunityMember::whereNotNull('banned_at')->orderByDesc('banned_at')->get(),
            'stats' => [
                'topics' => CommunityTopic::count(),
                'replies' => CommunityReply::count(),
                'members' => CommunityMember::count(),
                'reports' => CommunityReport::where('status', 'open')->count(),
                'unanswered' => CommunityTopic::where('replies_count', 0)->count(),
            ],
        ]);
    }

    public function show(CommunityTopic $topic): View
    {
        $topic->load(['category', 'member', 'admin:id,name']);

        return view('admin.community.topic', [
            'topic' => $topic,
            'replies' => $topic->replies()->with(['member', 'admin:id,name'])->orderBy('created_at')->orderBy('id')->get(),
            'reports' => $topic->reports()->with('reply:id,body')->where('status', 'open')->latest()->get(),
            'categories' => CommunityCategory::orderBy('sort')->orderBy('id')->get(['id', 'name', 'name_en']),
            'author' => $topic->member,
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        CommunityCategory::create($this->categoryData($request));

        return back()->with('status', __('أُضيف القسم.'));
    }

    public function updateCategory(Request $request, CommunityCategory $category): RedirectResponse
    {
        $category->update($this->categoryData($request, $category));

        return back()->with('status', __('حُفظ القسم.'));
    }

    public function destroyCategory(CommunityCategory $category): RedirectResponse
    {
        if ($category->topics()->exists()) {
            return back()->with('error', __('انقل مواضيع القسم أو احذفها أولًا.'));
        }
        $category->delete();

        return back()->with('status', __('حُذف القسم.'));
    }

    public function pin(CommunityTopic $topic): RedirectResponse
    {
        $topic->forceFill(['is_pinned' => ! $topic->is_pinned])->save();

        return back()->with('status', $topic->is_pinned ? __('ثُبّت الموضوع في أعلى القائمة.') : __('أُلغي تثبيت الموضوع.'));
    }

    public function close(CommunityTopic $topic): RedirectResponse
    {
        $topic->forceFill(['closed_at' => $topic->closed_at ? null : now()])->save();

        return back()->with('status', $topic->closed_at ? __('أُغلق الموضوع، فلا يقبل ردودًا جديدة.') : __('أُعيد فتح الموضوع.'));
    }

    public function move(Request $request, CommunityTopic $topic): RedirectResponse
    {
        $data = $request->validate(['community_category_id' => ['required', 'exists:community_categories,id']]);
        $topic->forceFill($data)->save();

        return back()->with('status', __('نُقل الموضوع إلى قسم آخر.'));
    }

    public function destroy(CommunityTopic $topic): RedirectResponse
    {
        Community::deleteTopic($topic);

        return redirect()->route('admin.community.index')->with('status', __('حُذف الموضوع.'));
    }

    public function reply(Request $request, CommunityTopic $topic): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:10000']]);
        Community::reply($topic, $data['body'], null, $request->user('platform'));

        return back()->with('status', __('أُضيف ردك بشارة «فريق لفين».'));
    }

    public function best(Request $request, CommunityTopic $topic): RedirectResponse
    {
        $data = $request->validate(['reply_id' => ['nullable', 'integer']]);
        $reply = ! empty($data['reply_id']) ? CommunityReply::where('community_topic_id', $topic->id)->findOrFail($data['reply_id']) : null;
        Community::markBest($topic, $reply && $topic->best_reply_id === $reply->id ? null : $reply);

        return back()->with('status', __('حُفظت أفضل إجابة.'));
    }

    public function destroyReply(CommunityReply $reply): RedirectResponse
    {
        Community::deleteReply($reply);

        return back()->with('status', __('حُذف الرد.'));
    }

    /** «تحويل إلى مقالة»: مسودة غير منشورة في مركز المساعدة، ثم صفحة تعديلها */
    public function toArticle(CommunityTopic $topic): RedirectResponse
    {
        $article = Community::toArticle($topic->load('bestReply', 'category'));

        return redirect()->route('admin.help.articles.edit', $article->id)->with('status', __('أُنشئت مسودة مقالة من الموضوع. راجعها ثم انشرها.'));
    }

    public function dismissReport(Request $request, CommunityReport $report): RedirectResponse
    {
        $this->resolve($request, $report, 'dismissed');

        return back()->with('status', __('أُغلق البلاغ دون إجراء.'));
    }

    /** حذف المحتوى المبلَّغ عنه (الرد، أو الموضوع كله) وإغلاق كل بلاغاته */
    public function removeReported(Request $request, CommunityReport $report): RedirectResponse
    {
        $this->resolve($request, $report, 'removed');
        if ($report->reply) {
            Community::deleteReply($report->reply);
        } elseif ($report->topic) {
            Community::deleteTopic($report->topic);
        }

        return back()->with('status', __('حُذف المحتوى المبلَّغ عنه.'));
    }

    public function ban(Request $request, CommunityMember $member): RedirectResponse
    {
        $data = $request->validate(['ban_reason' => ['required', 'string', 'max:300']], [], ['ban_reason' => __('سبب الإيقاف')]);
        $member->forceFill(['banned_at' => now(), 'ban_reason' => $data['ban_reason'], 'banned_by' => $request->user('platform')->id])->save();

        return back()->with('status', __('أُوقف العضو عن الكتابة في المجتمع.'));
    }

    public function unban(CommunityMember $member): RedirectResponse
    {
        $member->forceFill(['banned_at' => null, 'ban_reason' => null, 'banned_by' => null])->save();

        return back()->with('status', __('أُعيدت للعضو صلاحية الكتابة.'));
    }

    private function resolve(Request $request, CommunityReport $report, string $status): void
    {
        $q = CommunityReport::where('status', 'open')->where('community_topic_id', $report->community_topic_id);
        // حذف الموضوع يغلق كل بلاغاته وبلاغات ردوده، وما عدا ذلك يخص الرد أو الموضوع نفسه
        if (! ($status === 'removed' && ! $report->community_reply_id)) {
            $report->community_reply_id ? $q->where('community_reply_id', $report->community_reply_id) : $q->whereNull('community_reply_id');
        }
        $q->update(['status' => $status, 'resolved_by' => $request->user('platform')->id, 'resolved_at' => now()]);
    }

    private function categoryData(Request $request, ?CommunityCategory $category = null): array
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name_en') ?: $request->input('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'slug' => ['filled', 'regex:/^[a-z0-9-]+$/', 'max:80', Rule::unique('community_categories', 'slug')->ignore($category?->id)],
            'description' => ['nullable', 'string', 'max:300'],
            'description_en' => ['nullable', 'string', 'max:300'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], ['slug.filled' => __('اكتب الاسم بالإنجليزية أو المعرّف في الرابط بحروف إنجليزية.')]);

        return array_merge($data, ['sort' => (int) ($data['sort'] ?? 0), 'is_active' => $request->boolean('is_active')]);
    }
}
