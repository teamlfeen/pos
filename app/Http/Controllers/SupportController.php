<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Services\Messaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** تذاكر دعم المنصة من لوحة التاجر (TAS-2916): فتح تذكرة بتصنيف وأولوية ومرفقات، ومتابعة ردود فريق المنصة */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        $this->allowed($request);
        $est = $request->user()->establishment;
        $status = in_array($s = (string) $request->query('status'), ['open', 'closed'], true) ? $s : 'open';

        return view('support.index', [
            'status' => $status,
            'counts' => Conversation::where('establishment_id', $est->id)->where('channel', 'support')->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'tickets' => Conversation::where('establishment_id', $est->id)->where('channel', 'support')->where('status', $status)
                ->with('creator:id,name', 'latestMessage')->orderByDesc('last_message_at')->paginate(20)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allowed($request);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(Conversation::CATEGORIES))],
            'priority' => ['required', Rule::in(array_keys(Conversation::PRIORITIES))],
            'body' => ['required', 'string', 'max:5000'],
        ] + array_diff_key(Messaging::rules(), ['body' => 1]), [], Messaging::attributes() + ['subject' => __('الموضوع'), 'category' => __('التصنيف'), 'priority' => __('الأولوية')]);

        $c = Messaging::start([
            'establishment_id' => $request->user()->establishment_id, 'channel' => 'support', 'kind' => 'ticket',
            'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'], 'due_at' => Conversation::dueFor($data['priority']),
        ], 'merchant', $data['body'], $request->file('files', []), $request->user());

        return redirect()->route('support.show', $c)->with('status', __('وصلت تذكرتك إلى فريق المنصة، وستصلك الردود هنا وفي الإشعارات.'));
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $c = $this->own($request, $conversation);
        Messaging::markRead($c, 'merchant');
        $request->user()->unreadNotifications()->latest()->limit(50)->get()
            ->filter(fn ($n) => ($n->data['ref_type'] ?? null) === 'support' && (int) ($n->data['ref_id'] ?? 0) === $c->id)->each->markAsRead();

        return view('support.show', ['c' => $c->load('creator:id,name', 'messages.user:id,name', 'messages.admin:id,name')]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->own($request, $conversation);
        $data = $request->validate(Messaging::rules(), [], Messaging::attributes());
        Messaging::post($c, 'merchant', $data['body'] ?? null, $request->file('files', []), $request->user());

        return redirect()->route('support.show', $c)->with('status', __('أُرسل ردك إلى فريق المنصة.'));
    }

    public function close(Request $request, Conversation $conversation): RedirectResponse
    {
        Messaging::close($this->own($request, $conversation));

        return back()->with('status', __('أُغلقت التذكرة. تُفتح من جديد إذا أضفت ردًّا.'));
    }

    public function file(Request $request, Conversation $conversation, ConversationMessage $message, int $n): StreamedResponse
    {
        return InboxController::download($this->own($request, $conversation), $message, $n, $request->boolean('download'));
    }

    /** مثل سجل الصلاحيات (صفحة support): الإعدادات */
    private function allowed(Request $request): void
    {
        abort_unless($request->user()->hasPermission('settings'), 403);
    }

    private function own(Request $request, Conversation $c): Conversation
    {
        $this->allowed($request);
        abort_unless($c->establishment_id === $request->user()->establishment_id && $c->channel === 'support', 404);

        return $c;
    }
}
