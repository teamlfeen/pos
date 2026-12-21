<?php

namespace App\Support;

use App\Mcp\Explain;
use App\Models\Conversation;
use App\Models\HelpArticle;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * زر «تحتاج مساعدة؟» العائم (TAS-3634): شرح النظام من مواضيع Explain نفسها التي يقرؤها المساعد الذكي (وشرح الشاشة الحالية أولًا)،
 * وحالة المساعد الذكي وتغييراته المنتظرة، ومحادثات الدعم المفتوحة مع فريق المنصة. كل قسم يظهر حسب صلاحية المستخدم.
 * الصفحة ترسم الزر وشارته فقط، ومحتوى اللوحة يُحمَّل عند فتحها أول مرة (me.help) فلا يزيد استعلامات كل صفحة ولا حجمها.
 */
class HelpPanel
{
    /** شاشات لا يظهر فيها الزر: البيع والمطبخ والعرض، حيث يغطي أزرار العمل */
    public const HIDDEN_ON = ['pos', 'pos.*', 'rentals.pos', 'kitchen.*', 'display.*', 'customer-screen.*', 'price-checkers.*', 'screen', 'onboarding*'];

    public static function visible(?User $u): bool
    {
        return $u && $u->establishment_id && UserPrefs::value($u, 'help_fab') && ! request()->routeIs(...self::HIDDEN_ON);
    }

    /** ما ينتظر المستخدم على الزر: تغييرات المساعد المنتظرة ورسائل الدعم غير المقروءة (كاش قصير، فلا يكلّف كل صفحة استعلامين) */
    public static function badge(User $u): int
    {
        return (int) Cache::remember('help-badge:'.$u->id, 30, function () use ($u) {
            $est = $u->establishment_id;

            return ($u->canRoute('ai-assistants.index') ? McpChange::where('establishment_id', $est)->where('status', 'pending')->count() : 0)
                + ($u->canRoute('support.index') ? (int) Conversation::where('establishment_id', $est)->where('channel', 'support')->where('status', 'open')->sum('merchant_unread') : 0);
        });
    }

    /**
     * محتوى اللوحة لشاشة $route. شرح الشاشات يتبع قائمة المستخدم نفسها: الموضوع الذي شاشته في القائمة يُعرض برابطها،
     * والذي أُخفيت شاشته عنه (إضافة موقوفة، أو صلاحية، أو نوع النشاط) لا يُعرض، والعام الذي لا شاشة له في القائمة يبقى بلا رابط.
     */
    public static function for(User $u, ?string $route = null): array
    {
        $current = self::currentTopic($route);
        $menu = collect(Navigation::groups($u, false))->when($u->can('settings-area'), fn ($c) => $c->merge(Navigation::groups($u, true)))
            ->flatten(1)->pluck(0)->filter()->flip();
        $hidden = collect(Navigation::allRoutes($u))->diffKeys($menu);
        $topics = collect(Explain::TOPICS)->reject(fn ($t) => $hidden->has($t[1]))->map(function ($t, $key) use ($u, $menu) {
            [$title, $route, $text] = $t;
            $url = $menu->has($route) || (Route::has($route) && $u->canRoute($route) && Addons::routeOn($u->establishment, $route)) ? route($route) : null;

            return ['key' => $key, 'title' => __($title), 'text' => __($text), 'url' => $url];
        })->values();
        $est = $u->establishment_id;
        $assistant = $u->canRoute('ai-assistants.index') ? [
            'url' => route('ai-assistants.index'),
            'connected' => McpGrant::where('establishment_id', $est)->whereNull('revoked_at')->count(),
            'pending' => McpChange::where('establishment_id', $est)->where('status', 'pending')->count(),
        ] : null;
        $support = $u->canRoute('support.index') ? [
            'url' => route('support.index'), 'new' => $u->can('support.create') ? route('support.index').'#new' : null,
            'open' => Conversation::where('establishment_id', $est)->where('channel', 'support')->where('status', 'open')->latest('updated_at')->limit(3)
                ->get(['id', 'public_id', 'subject', 'merchant_unread', 'updated_at'])
                ->map(fn ($c) => ['subject' => $c->subject, 'unread' => (int) $c->merchant_unread, 'url' => route('support.show', $c)])->all(),
        ] : null;

        // مقالات مركز المساعدة (TAS-3748): مقالات هذه الشاشة أولًا، وكل المقالات تدخل في البحث
        $link = fn ($a) => ['title' => $a->label(), 'summary' => (string) $a->intro(), 'category' => $a->category->label(), 'url' => HelpCenter::url('article', [$a->category, $a])];
        $articles = ['screen' => HelpCenter::forScreen($route)->map($link)->all(),
            'all' => HelpArticle::query()->live()->with('category')->orderBy('sort')->limit(200)->get()->map($link)->all(),
            'home' => HelpCenter::url('home')];

        return ['current' => $current, 'topics' => $topics->all(), 'articles' => $articles, 'assistant' => $assistant, 'support' => $support,
            'badge' => ($assistant['pending'] ?? 0) + collect($support['open'] ?? [])->sum('unread')];
    }

    /** موضوع الشاشة الحالية: مسار الموضوع نفسه، أو مسار من مجموعته (products.edit ← products) */
    public static function currentTopic(?string $route): ?string
    {
        if (! $route) {
            return null;
        }
        $base = fn ($r) => preg_replace('/\.(index|show|create|edit)$/', '', $r);
        foreach (Explain::TOPICS as $key => $t) {
            if ($t[1] === $route) {
                return $key;
            }
        }
        foreach (Explain::TOPICS as $key => $t) {
            if ($base($t[1]) === $base($route) || str_starts_with($route, $base($t[1]).'.')) {
                return $key;
            }
        }

        return null;
    }
}
