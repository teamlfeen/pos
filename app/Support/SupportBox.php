<?php

namespace App\Support;

use App\Mcp\Explain;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\PlatformAdmin;
use App\Models\PlatformNews;
use App\Models\PlatformNewsRead;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\Messaging;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * صندوق الدعم في لوحة التاجر (TAS-3767، على نمط سلة): الرئيسية والرسائل والأخبار والتذاكر في نافذة زر المساعدة.
 * المحادثة الفورية مع دعم المنصة محادثة دعم من نوع chat (واحدة لكل منشأة، تُفتح من جديد مع أي رسالة)، والتذاكر من نوع ticket.
 * «مساعد لفين» يجيب من مقالات مركز المساعدة وشرح الشاشات نفسه، ويحيل إلى الفريق حين لا يجد جوابًا،
 * وحين تُضبط نماذج الذكاء في لوحة المنصة يحاور التاجر بها (AiSupport، TAS-4069) وينقل المحادثة إلى الفريق عند الحاجة.
 */
class SupportBox
{
    /** فترة سؤال الخادم عن الردود الجديدة والنافذة مفتوحة، وفترة تحديث الشارة والنافذة مغلقة (بالثواني) */
    public const POLL_OPEN = 4;

    public const POLL_IDLE = 45;

    public static function canChat(User $u): bool
    {
        return $u->canRoute('support.index');
    }

    /** المحادثة الفورية للمنشأة، أو null قبل أول رسالة */
    public static function chat(User $u): ?Conversation
    {
        return Conversation::where('establishment_id', $u->establishment_id)->where('channel', 'support')->where('kind', 'chat')->latest('id')->first();
    }

    /** يرسل رسالة التاجر: يبدأ المحادثة إن لم تكن، وإلا يضيف إليها ويعيد فتحها */
    public static function send(User $u, ?string $body, array $files = []): Conversation
    {
        $c = self::chat($u);
        if ($c) {
            Messaging::post($c, 'merchant', $body, $files, $u);
        } else {
            $c = Messaging::start([
                'establishment_id' => $u->establishment_id, 'channel' => 'support', 'kind' => 'chat',
                'subject' => __('محادثة مع دعم لفين'), 'category' => 'other', 'priority' => 'normal',
            ], 'merchant', $body, $files, $u);
        }
        self::forget($u);

        return $c->refresh();
    }

    /** رسائل المحادثة بعد $after بصيغة العرض في الصندوق */
    public static function messages(Conversation $c, int $after = 0): array
    {
        $tz = config('app.display_timezone', 'Asia/Riyadh');

        return $c->messages()->where('id', '>', $after)->with('user:id,name', 'admin:id,name')->limit(200)->get()
            ->map(fn (ConversationMessage $m) => [
                'id' => $m->id,
                'mine' => $m->sender === 'merchant',
                'sender' => $m->sender,
                'name' => match ($m->sender) {
                    'merchant' => $m->user?->name ?? __('أنت'),
                    'platform' => $m->admin?->name ? __(':name من دعم لفين', ['name' => Str::before($m->admin->name, ' ')]) : __('دعم لفين'),
                    default => __('دعم لفين'),
                },
                'body' => (string) $m->body,
                'time' => $m->created_at->timezone($tz)->format('H:i'),
                'date' => $m->created_at->timezone($tz)->format('Y-m-d'),
                'files' => collect($m->attachments ?? [])->map(fn ($f, $n) => [
                    'name' => $f['name'], 'image' => $m->isImage($n),
                    'url' => route('support.file', [$c, $m->id, $n]),
                ])->values()->all(),
            ])->all();
    }

    /** يجيب مساعد لفين: بالنموذج الذكي إن فُعّل (TAS-4069)، وإلا أقرب ثلاث نتائج من المقالات وشرح الشاشات بروابطها، أو إحالة إلى الفريق */
    public static function answer(User $u, string $q, array $history = []): array
    {
        // المساعد الذكي (TAS-4069) يأخذ المراجع الأقرب نفسها سياقًا (بنص المقالة كاملًا)، وإن تعطل أو انتهى حد اليوم فالبحث كما كان
        // حرف أو حرفان لا يُبحث بهما، فيرد المساعد بالخيارات بدل الخطأ (طلب حسن 28/12)
        $clear = mb_strlen(HelpCenter::norm($q)) >= 2;
        // التحية والمجاملة («هلا»، «اخبارك»، «شكرًا») يُرد عليها بتحية والمواضيع، لا بـ«لم أجد شرحًا» (طلب حسن 28/12)
        if ($clear && self::isGreeting($q)) {
            return ['text' => __('أهلًا بك! أنا مساعد لفين. اختر موضوعًا مما يلي، أو اكتب سؤالك، أو تحدّث مع فريق الدعم:'),
                'links' => [], 'choices' => self::choices($u), 'escalate' => self::canChat($u)];
        }
        $ai = $clear && AiSupport::canAsk($u);
        $links = $clear ? self::links($u, $q, $ai ? 5 : 3, $ai) : collect();
        if ($ai && ($r = AiSupport::reply($u, $q, $history, $links))) {
            return ['text' => $r['text'], 'links' => array_map(fn ($l) => Arr::except($l, 'body'), $r['links']), 'handoff' => $r['handoff'], 'ai' => true, 'escalate' => self::canChat($u)];
        }
        if ($links->isEmpty()) {
            return ['text' => $clear
                ? __('لم أجد شرحًا يطابق سؤالك. اختر موضوعًا مما يلي، أو اكتب سؤالك بكلمات أخرى، أو تحدّث مع فريق الدعم:')
                : __('كيف أساعدك؟ اختر موضوعًا مما يلي، أو اكتب سؤالك، أو تحدّث مع فريق الدعم:'),
                'links' => [], 'choices' => self::choices($u), 'escalate' => self::canChat($u)];
        }

        return [
            'text' => __('هذا أقرب ما وجدته في مركز المساعدة:'),
            'links' => $links->take(3)->map(fn ($l) => Arr::except($l, 'body'))->all(),
            'escalate' => self::canChat($u),
        ];
    }

    /** خيارات الرد الآلي حين لا يجد المساعد جوابًا: المواضيع الأساسية المتاحة للمنشأة (بلا نقطة البيع لمن لا يبيع منها) */
    public static function choices(User $u): array
    {
        return collect(Explain::topics($u->establishment))->only(self::CHOICES)->sortBy(fn ($t, $k) => array_search($k, self::CHOICES))
            ->map(fn ($t) => __($t[0]))->values()->all();
    }

    private const CHOICES = ['pos', 'invoices', 'products', 'inventory', 'customers', 'reports'];

    /** كلمات التحية والمجاملة بعد التطبيع (HelpCenter::norm) */
    private const GREETINGS = ['هلا', 'اهلا', 'هلو', 'هاي', 'مرحبا', 'مرحبتين', 'السلام', 'سلام', 'عليكم', 'وعليكم', 'صباح', 'مساء', 'الخير', 'النور', 'اخبارك', 'شخبارك',
        'كيفك', 'كيف', 'حالك', 'الحال', 'شلونك', 'وش', 'يا', 'شكرا', 'مشكور', 'يعطيك', 'العافيه', 'تمام', 'hi', 'hello', 'hey', 'thanks', 'thank', 'you', 'good', 'morning', 'evening',
        'namaste', 'नमस्ते', 'नमस्कार', 'हैलो', 'हेलो', 'धन्यवाद', 'शुक्रिया', 'নমস্কার', 'হ্যালো', 'হাই', 'ধন্যবাদ', 'আসসালামু', 'আলাইকুম', 'সালাম'];

    /** رسالة كلها تحية أو مجاملة (حتى خمس كلمات) */
    private static function isGreeting(string $q): bool
    {
        $words = explode(' ', HelpCenter::norm($q));

        // التطبيع يفصل الكلمة الهندية والبنغالية عند علامات الحركات، فتُطبَّع القائمة بالطريقة نفسها
        $greetings = explode(' ', HelpCenter::norm(implode(' ', self::GREETINGS)));

        return count($words) <= 8 && array_diff($words, $greetings) === [];
    }

    /**
     * أقرب المقالات وشروح الشاشات لسؤال، مرتبة بالدرجة، ولكل شرح رابط شاشته (body = نص المقالة كاملًا للمساعد الذكي).
     * المساعد الذكي يأخذ المطابقة المرنة (ثلث كلمات السؤال) ليصله كل شرح قريب، والبحث الاحتياطي يلجأ إليها
     * حين لا تطابق الصارمة شيئًا، كسؤال فيه كلمات زائدة (مراجعة TAS-4069).
     */
    private static function links(User $u, string $q, int $limit, bool $body): Collection
    {
        $found = self::matches($u, $q, $limit, $body, $body);

        return $found->isEmpty() && ! $body ? self::matches($u, $q, $limit, false, true) : $found;
    }

    private static function matches(User $u, string $q, int $limit, bool $body, bool $loose): Collection
    {
        $articles = HelpCenter::search($q, $limit, $loose);
        HelpCenter::record($q, $articles->count());
        // من لا يبيع من محل لا تُقترح له مقالات نقطة البيع، كما في المواضيع (TAS-4069)
        if (! PosControls::sellsPos($u->establishment)) {
            $articles = $articles->reject(fn ($a) => $a->category?->slug === 'pos'
                || ($a->screens && collect($a->screens)->every(fn ($s) => $s === 'pos' || str_starts_with($s, 'pos.'))))->values();
        }
        // شرح الشاشات (مراجعة TAS-3767) بالمطابقة نفسها، ويُرتَّب مع المقالات بالدرجة
        // والنص الإنجليزي دائمًا: كلمات الهندية والبنغالية تُترجم إلى الإنجليزية (HelpCenter::terms)
        $terms = HelpCenter::terms($q);
        // ومفتاح الموضوع (products، users…) مع العنوان: الواجهة الإنجليزية تقول Items والتاجر يكتب product
        $topics = collect(Explain::topics($u->establishment))->map(fn ($t, $k) => ['t' => $t, 'score' => HelpCenter::score($terms, [[__($t[0]).' '.$t[0].' '.__($t[0], [], 'en').' '.str_replace('_', ' ', $k).' '.(Explain::KEYWORDS[$k] ?? ''), 6], [__($t[2]).' '.$t[2].' '.__($t[2], [], 'en'), 1]], $loose)])
            ->filter(fn ($x) => $x['score'] !== null);

        return $articles->map(fn ($a) => ['title' => $a->label(), 'text' => (string) $a->intro(), 'url' => HelpCenter::url('article', [$a->category, $a]), 'kind' => 'article', 'score' => $a->score]
                + ($body ? ['body' => $a->text()] : []))
            ->merge($topics->map(fn ($x) => ['title' => __($x['t'][0]), 'text' => Str::limit(__($x['t'][2]), 220), 'url' => Route::has($x['t'][1]) ? route($x['t'][1]) : null, 'kind' => 'topic', 'score' => $x['score']]
                + ($body ? ['body' => __($x['t'][2])] : [])))
            ->sortByDesc('score')
            // الروابط المعروضة للتاجر: إن طابق أقربها بعنوانه (وزنه 6) فلا يُعرض ما طابق بنصه فقط،
            // فـ«add a customer» لا يقترح شركات الشحن لأن ملخصها ذكر العميل، وإلا فما لا يقل عن ثلث أقربها
            ->pipe(fn ($all) => $loose ? $all : $all->filter(fn ($l) => $all->max('score') >= 6 ? $l['score'] >= 6 : $l['score'] * 3 >= $all->max('score')))
            ->take($limit)->map(fn ($l) => Arr::except($l, 'score'))->values();
    }

    /** ينقل محادثة المساعد إلى محادثة دعم لفين (TAS-4069) ليكمل الفريق من حيث وقف */
    public static function handoff(User $u, array $history): Conversation
    {
        return self::send($u, AiSupport::transcript($u, $history));
    }

    /** الأخبار المنشورة مع حالة القراءة لهذا المستخدم */
    public static function news(User $u, int $limit = 20): Collection
    {
        $read = PlatformNewsRead::where('user_id', $u->id)->pluck('platform_news_id')->flip();

        return PlatformNews::query()->live()->latest('published_at')->latest('id')->limit($limit)->get()
            ->each(fn ($n) => $n->is_read = $read->has($n->id));
    }

    public static function unreadNews(User $u): int
    {
        return PlatformNews::query()->live()->unreadBy($u)->count();
    }

    /** يعلّم الأخبار المنشورة كلها مقروءة (عند فتح تبويب الأخبار) */
    public static function readAllNews(User $u): void
    {
        $ids = PlatformNews::query()->live()->unreadBy($u)->pluck('id');
        if ($ids->isNotEmpty()) {
            PlatformNewsRead::insertOrIgnore($ids->map(fn ($id) => ['platform_news_id' => $id, 'user_id' => $u->id, 'read_at' => now()])->all());
        }
        self::forget($u);
    }

    /** وجوه فريق الدعم في الرئيسية: الحروف الأولى لمن يرد على التذاكر من فريق المنصة */
    public static function team(int $limit = 4): array
    {
        return Cache::remember('support-box-team', 600, fn () => PlatformAdmin::query()->where('is_active', true)->with('role')->orderBy('id')->get()
            ->filter(fn ($a) => $a->allows('support', 'manage'))->take($limit)
            ->map(fn ($a) => mb_substr(trim($a->name), 0, 1))->values()->all());
    }

    /** اسم التحية: الاسم الأول للمستخدم */
    public static function firstName(User $u): string
    {
        return Str::before(trim((string) $u->name), ' ') ?: (string) $u->name;
    }

    /** تحية بحسب وقت اليوم في الرياض */
    public static function greeting(): string
    {
        $h = (int) now()->timezone(config('app.display_timezone', 'Asia/Riyadh'))->format('G');

        return $h >= 4 && $h < 12 ? __('صباح الخير') : __('مساء الخير');
    }

    /** الأعداد على الزر وعلى التبويبات */
    public static function counts(User $u): array
    {
        $est = $u->establishment_id;
        $support = fn (string $kind) => self::canChat($u)
            ? (int) Conversation::where('establishment_id', $est)->where('channel', 'support')->where('kind', $kind)->sum('merchant_unread') : 0;

        return ['messages' => $support('chat'), 'tickets' => $support('ticket'), 'news' => self::unreadNews($u)];
    }

    public static function forget(User $u): void
    {
        Cache::forget('help-badge:'.$u->id);
    }
}
