<?php

namespace App\Http\Controllers;

use App\Models\PlatformNews;
use App\Services\Messaging;
use App\Support\HelpPanel;
use App\Support\SupportBox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * صندوق الدعم في نافذة زر المساعدة (TAS-3767): المحادثة الفورية مع دعم لفين (تسأل النافذة عن الردود كل بضع ثوانٍ وهي مفتوحة)،
 * وأسئلة مساعد لفين (والتحويل منه إلى الفريق، TAS-4069)، وقراءة الأخبار وصورها، وعدّادات الزر.
 */
class SupportBoxController extends Controller
{
    /** رسائل المحادثة بعد after، ويقرؤها التاجر لأن النافذة مفتوحة عليها */
    public function chat(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(SupportBox::canChat($u), 403);
        $after = max(0, (int) $request->query('after'));
        $c = SupportBox::chat($u);
        if ($c && $c->merchant_unread > 0) {
            Messaging::markRead($c, 'merchant');
            $this->readBell($request, $c->id);
            SupportBox::forget($u);
        }

        return $this->state($request, $c ? SupportBox::messages($c, $after) : []);
    }

    public function send(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(SupportBox::canChat($u), 403);
        $data = $request->validate(Messaging::rules(), [], Messaging::attributes());
        $c = SupportBox::send($u, $data['body'] ?? null, $request->file('files', []));

        return $this->state($request, SupportBox::messages($c, max(0, (int) $request->input('after'))));
    }

    /** عدّادات الزر والتبويبات (تُطلب كل دقيقة تقريبًا والصفحة ظاهرة) */
    public function poll(Request $request): JsonResponse
    {
        return $this->state($request);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:1000'], ...self::historyRules()], [], ['q' => __('السؤال')]);

        return response()->json(SupportBox::answer($request->user(), $data['q'], $data['history'] ?? []));
    }

    /** «تحدّث مع فريق الدعم» من المساعد الذكي (TAS-4069): تنتقل المحادثة معه إلى محادثة دعم لفين */
    public function handoff(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless(SupportBox::canChat($u), 403);
        $data = $request->validate(self::historyRules(true));
        $c = SupportBox::handoff($u, $data['history']);

        return $this->state($request, SupportBox::messages($c, max(0, (int) $request->input('after'))));
    }

    /** رسائل المحادثة مع المساعد كما في النافذة: [{role: user|assistant, text}] */
    private static function historyRules(bool $required = false): array
    {
        return [
            'history' => [$required ? 'required' : 'nullable', 'array', 'max:'.(\App\Support\AiSupport::HISTORY * 2)],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:4000'],
        ];
    }

    public function readNews(Request $request): JsonResponse
    {
        SupportBox::readAllNews($request->user());

        return $this->state($request);
    }

    public function newsImage(PlatformNews $news): StreamedResponse
    {
        abort_unless($news->is_published && $news->image_path && Storage::disk('local')->exists($news->image_path), 404);

        return Storage::disk('local')->response($news->image_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    private function state(Request $request, ?array $messages = null): JsonResponse
    {
        $u = $request->user();

        return response()->json(array_filter([
            'counts' => SupportBox::counts($u),
            'badge' => HelpPanel::badge($u),
            'messages' => $messages,
        ], fn ($v) => $v !== null))->header('Cache-Control', 'private, no-store');
    }

    /** إشعار «رد دعم المنصة» لهذه المحادثة يصير مقروءًا */
    private function readBell(Request $request, int $id): void
    {
        $request->user()->unreadNotifications()->latest()->limit(50)->get()
            ->filter(fn ($n) => ($n->data['ref_type'] ?? null) === 'support' && (int) ($n->data['ref_id'] ?? 0) === $id)->each->markAsRead();
    }
}
