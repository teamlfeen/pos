<?php

namespace App\Support;

use App\Mcp\Explain;
use App\Models\Conversation;
use App\Models\McpChange;
use App\Models\McpGrant;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * زر «تحتاج مساعدة؟» العائم (TAS-3634): شرح النظام من مواضيع Explain نفسها التي يقرؤها المساعد الذكي (وشرح الشاشة الحالية أولًا)،
 * وحالة المساعد الذكي وتغييراته المنتظرة، ومحادثات الدعم المفتوحة مع فريق المنصة. كل قسم يظهر حسب صلاحية المستخدم.
 */
class HelpPanel
{
    /** شاشات لا يظهر فيها الزر: البيع والمطبخ والعرض، حيث يغطي أزرار العمل */
    public const HIDDEN_ON = ['pos', 'pos.*', 'rentals.pos', 'kitchen.*', 'display.*', 'customer-screen.*', 'price-checkers.*', 'screen', 'onboarding*'];

    public static function visible(?User $u): bool
    {
        return $u && $u->establishment_id && UserPrefs::value($u, 'help_fab') && ! request()->routeIs(...self::HIDDEN_ON);
    }

    public static function for(User $u): array
    {
        $current = self::currentTopic(Route::currentRouteName());
        $topics = collect(Explain::TOPICS)->map(function ($t, $key) use ($u) {
            [$title, $route, $text] = $t;
            $url = Route::has($route) && $u->canRoute($route) ? route($route) : null;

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

        return ['current' => $current, 'topics' => $topics->all(), 'assistant' => $assistant, 'support' => $support,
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
