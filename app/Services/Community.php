<?php

namespace App\Services;

use App\Models\CommunityCategory;
use App\Models\CommunityMember;
use App\Models\CommunityReply;
use App\Models\CommunityReport;
use App\Models\CommunityTopic;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\CommunityReplyPosted;
use App\Support\ProductImage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * مجتمع تجار لفين (TAS-3768): المواضيع والردود والإعجاب والمتابعة و«أفضل إجابة» والبلاغات، والإشراف من لوحة المنصة.
 * الصور webp على قرص local (مثل أخبار المنصة) وتُقدَّم من مسار عام. البحث بـ LIKE فيعمل على MySQL وSQLite.
 */
class Community
{
    public const SORTS = ['latest' => 'الأحدث', 'active' => 'الأكثر تفاعلًا', 'unanswered' => 'بلا ردود'];

    public const MAX_IMAGES = 4;

    public const MAX_TAGS = 5;

    /** قواعد الاسم الظاهر: 3–30 حرفًا، حروف وأرقام ومسافات و_ . - */
    public const NAME_RULE = '/^[\p{L}\p{N}][\p{L}\p{N} _.\-]{1,28}[\p{L}\p{N}]$/u';

    /** أسماء تشبه فريق المنصة لا يختارها تاجر */
    public const RESERVED = '/(lfeen|لفين|admin|مشرف|فريق|الدعم|support)/iu';

    public static function member(?User $user): ?CommunityMember
    {
        return $user ? CommunityMember::where('user_id', $user->id)->first() : null;
    }

    /** يمنع المحظور من أي كتابة في المجتمع */
    public static function assertCanWrite(User $user): void
    {
        $m = self::member($user);
        if ($m?->isBanned()) {
            throw ValidationException::withMessages(['community' => __('أُوقفت مشاركتك في المجتمع. السبب: :reason', ['reason' => $m->ban_reason ?: '—'])]);
        }
    }

    public static function setDisplayName(User $user, string $name): CommunityMember
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        return CommunityMember::updateOrCreate(['user_id' => $user->id], ['display_name' => $name]);
    }

    /** الوسوم: بلا # ولا فواصل، بحروف صغيرة، والمسافات شرطات، وحتى 5 وسوم من 2–24 حرفًا */
    public static function normalizeTags(string|array|null $raw): array
    {
        $list = is_array($raw) ? $raw : preg_split('/[,،\n]+/u', (string) $raw);

        return collect($list)->map(fn ($t) => mb_strtolower(trim(preg_replace('/[\s_]+/u', '-', trim(str_replace(['#', ','], '', (string) $t))), '-')))
            ->filter(fn ($t) => mb_strlen($t) >= 2 && mb_strlen($t) <= 24 && preg_match('/^[\p{L}\p{N}-]+$/u', $t))
            ->unique()->take(self::MAX_TAGS)->values()->all();
    }

    /** @param  list<UploadedFile>  $files */
    public static function createTopic(User $user, array $data, array $files = []): CommunityTopic
    {
        $images = [];
        foreach (array_slice($files, 0, self::MAX_IMAGES) as $file) {
            $path = 'community/'.now()->format('Y/m').'/'.Str::lower(Str::random(20)).'.webp';
            Storage::disk('local')->put($path, ProductImage::encode($file, 1600));
            $images[] = $path;
        }
        $tags = self::normalizeTags($data['tags'] ?? null);

        return DB::transaction(function () use ($user, $data, $images, $tags) {
            $topic = CommunityTopic::create([
                'community_category_id' => $data['community_category_id'], 'user_id' => $user->id,
                'title' => trim($data['title']), 'body' => trim($data['body']),
                'tags' => $tags ? ','.implode(',', $tags).',' : null, 'images' => $images ?: null, 'last_activity_at' => now(),
            ]);
            self::follow($topic, $user);

            return $topic;
        });
    }

    /** رد من تاجر أو من فريق المنصة، ثم إشعار المتابعين (عدا كاتب الرد) */
    public static function reply(CommunityTopic $topic, string $body, ?User $user = null, ?PlatformAdmin $admin = null): CommunityReply
    {
        if ($topic->isClosed() && ! $admin) {
            throw ValidationException::withMessages(['body' => __('أُغلق هذا الموضوع، فلا يقبل ردودًا جديدة.')]);
        }
        $reply = DB::transaction(function () use ($topic, $body, $user, $admin) {
            $reply = $topic->replies()->create(['user_id' => $user?->id, 'platform_admin_id' => $admin?->id, 'body' => trim($body)]);
            DB::table('community_topics')->where('id', $topic->id)->update(['replies_count' => DB::raw('replies_count + 1'), 'last_activity_at' => now()]);
            if ($user) {
                self::follow($topic, $user);
            }

            return $reply;
        });

        $followers = User::query()->whereIn('id', DB::table('community_follows')->where('community_topic_id', $topic->id)->select('user_id'))
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))->get();
        foreach ($followers as $f) {
            if ($f->is_active !== false) {
                $f->notify(new CommunityReplyPosted($topic, $reply));
            }
        }

        return $reply;
    }

    public static function follow(CommunityTopic $topic, User $user): void
    {
        DB::table('community_follows')->insertOrIgnore(['community_topic_id' => $topic->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function isFollowing(CommunityTopic $topic, ?User $user): bool
    {
        return $user && DB::table('community_follows')->where('community_topic_id', $topic->id)->where('user_id', $user->id)->exists();
    }

    /** @return bool يتابع الآن؟ */
    public static function toggleFollow(CommunityTopic $topic, User $user): bool
    {
        if (self::isFollowing($topic, $user)) {
            DB::table('community_follows')->where('community_topic_id', $topic->id)->where('user_id', $user->id)->delete();

            return false;
        }
        self::follow($topic, $user);

        return true;
    }

    /** إعجاب واحد لكل مستخدم يُلغى بالضغط مرة أخرى. @return array{0: bool, 1: int} [أعجبه الآن، العدد] */
    public static function toggleLike(User $user, CommunityTopic|CommunityReply $target): array
    {
        $type = $target instanceof CommunityTopic ? 'topic' : 'reply';
        $table = $type === 'topic' ? 'community_topics' : 'community_replies';

        return DB::transaction(function () use ($user, $target, $type, $table) {
            $q = DB::table('community_likes')->where('user_id', $user->id)->where('likeable_type', $type)->where('likeable_id', $target->id);
            if ($q->exists()) {
                $q->delete();
                DB::table($table)->where('id', $target->id)->where('likes_count', '>', 0)->decrement('likes_count');
                $liked = false;
            } else {
                DB::table('community_likes')->insert(['user_id' => $user->id, 'likeable_type' => $type, 'likeable_id' => $target->id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table($table)->where('id', $target->id)->increment('likes_count');
                $liked = true;
            }

            return [$liked, (int) DB::table($table)->where('id', $target->id)->value('likes_count')];
        });
    }

    /** @return array{topic: bool, replies: list<int>} ما أعجب المستخدم في الموضوع */
    public static function likedBy(?User $user, CommunityTopic $topic): array
    {
        if (! $user) {
            return ['topic' => false, 'replies' => []];
        }
        $rows = DB::table('community_likes')->where('user_id', $user->id)
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('likeable_type', 'topic')->where('likeable_id', $topic->id))
                ->orWhere(fn ($x) => $x->where('likeable_type', 'reply')->whereIn('likeable_id', $topic->replies()->select('id'))))
            ->get(['likeable_type', 'likeable_id']);

        return ['topic' => $rows->contains('likeable_type', 'topic'), 'replies' => $rows->where('likeable_type', 'reply')->pluck('likeable_id')->map(fn ($v) => (int) $v)->all()];
    }

    /** «أفضل إجابة»: رد من الموضوع نفسه، أو null لإلغائها */
    public static function markBest(CommunityTopic $topic, ?CommunityReply $reply): void
    {
        abort_if($reply && $reply->community_topic_id !== $topic->id, 404);
        $topic->forceFill(['best_reply_id' => $reply?->id])->save();
    }

    public static function report(User $user, CommunityTopic $topic, ?CommunityReply $reply, string $reason, ?string $note): CommunityReport
    {
        return CommunityReport::firstOrCreate(
            ['user_id' => $user->id, 'community_topic_id' => $topic->id, 'community_reply_id' => $reply?->id, 'status' => 'open'],
            ['reason' => $reason, 'note' => $note],
        );
    }

    public static function deleteReply(CommunityReply $reply): void
    {
        DB::transaction(function () use ($reply) {
            DB::table('community_likes')->where('likeable_type', 'reply')->where('likeable_id', $reply->id)->delete();
            DB::table('community_topics')->where('id', $reply->community_topic_id)->where('best_reply_id', $reply->id)->update(['best_reply_id' => null]);
            DB::table('community_topics')->where('id', $reply->community_topic_id)->where('replies_count', '>', 0)->decrement('replies_count');
            $reply->delete();
        });
    }

    public static function deleteTopic(CommunityTopic $topic): void
    {
        DB::transaction(function () use ($topic) {
            DB::table('community_likes')->where(fn ($w) => $w->where('likeable_type', 'topic')->where('likeable_id', $topic->id))
                ->orWhere(fn ($w) => $w->where('likeable_type', 'reply')->whereIn('likeable_id', $topic->replies()->select('id')))->delete();
            $topic->delete();
        });
        foreach ($topic->images ?? [] as $path) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * قائمة المواضيع: بحث في العنوان والنص والوسوم، وقسم، ووسم، وترتيب (الأحدث نشاطًا، الأكثر تفاعلًا، بلا ردود). المثبّت أولًا في «الأحدث».
     *
     * @param  array{q?: string, category?: ?int, tag?: string, sort?: string}  $f
     */
    public static function topics(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $q = trim((string) ($f['q'] ?? ''));
        $sort = isset(self::SORTS[$f['sort'] ?? '']) ? $f['sort'] : 'latest';

        return CommunityTopic::query()->with(['category', 'member', 'admin:id,name'])
            ->whereHas('category', fn ($c) => $c->where('is_active', true))
            ->when($f['category'] ?? null, fn ($w, $id) => $w->where('community_category_id', $id))
            ->when(($f['tag'] ?? '') !== '', fn ($w) => $w->where('tags', 'like', '%,'.self::escapeLike($f['tag']).',%'))
            ->when($q !== '', function (Builder $w) use ($q) {
                foreach (array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
                    $like = '%'.self::escapeLike($word).'%';
                    $w->where(fn ($x) => $x->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhere('tags', 'like', $like));
                }
            })
            ->when($sort === 'unanswered', fn ($w) => $w->where('replies_count', 0))
            ->when($sort === 'active', fn ($w) => $w->orderByRaw('(replies_count + likes_count) DESC'), fn ($w) => $w->orderByDesc('is_pinned'))
            ->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    private static function escapeLike(string $s): string
    {
        // بلا محارف الأنماط: SQLite لا يعرف \ محرف هروب في LIKE دون ESCAPE
        return str_replace(['\\', '%', '_'], '', $s);
    }

    /** يزيد المشاهدات مرة لكل زائر في الجلسة */
    public static function countView(CommunityTopic $topic): void
    {
        $key = 'community-viewed.'.$topic->id;
        if (! session()->has($key)) {
            session()->put($key, true);
            DB::table('community_topics')->where('id', $topic->id)->increment('views');
        }
    }

    /**
     * «تحويل إلى مقالة»: مسودة في مركز المساعدة من عنوان الموضوع ونصه وأفضل إجابة، في قسم بالمعرّف نفسه إن وُجد وإلا أول قسم.
     */
    public static function toArticle(CommunityTopic $topic): HelpArticle
    {
        $cat = HelpCategory::where('slug', $topic->category?->slug)->first() ?? HelpCategory::orderBy('sort')->orderBy('id')->firstOrFail();
        $slug = 'community-'.$topic->id;
        for ($i = 2; HelpArticle::where('slug', $slug)->exists(); $i++) {
            $slug = 'community-'.$topic->id.'-'.$i;
        }
        $body = $topic->body;
        if ($best = $topic->bestReply) {
            $body .= "\n\n## ".__('الإجابة')."\n\n".$best->body;
        }

        return HelpArticle::create([
            'help_category_id' => $cat->id, 'slug' => $slug, 'title' => Str::limit($topic->title, 200, ''),
            'summary' => Str::limit($topic->excerpt(300), 400, ''), 'body' => $body, 'status' => HelpArticle::DRAFT,
        ]);
    }

    /** رابط صفحة عامة في المجتمع بلغة العرض الحالية */
    public static function url(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'community.en.'.$name : 'community.'.$name, $params);
    }

    public static function switchUrl(string $name, mixed $params = []): string
    {
        return route(app()->getLocale() === 'en' ? 'community.'.$name : 'community.en.'.$name, $params);
    }

    public static function topicUrl(CommunityTopic $topic, ?string $locale = null): string
    {
        $en = ($locale ?? app()->getLocale()) === 'en';

        return route($en ? 'community.en.topic' : 'community.topic', [$topic->id, $topic->slug()]);
    }

    /** الأقسام المفعلة بالترتيب */
    public static function categories()
    {
        return CommunityCategory::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }
}
