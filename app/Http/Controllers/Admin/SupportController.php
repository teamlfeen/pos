<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InboxController;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Services\Messaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** تذاكر دعم التجار في لوحة المنصة (TAS-2916): القائمة بفلاتر الحالة والتصنيف والأولوية، والرد، وتغيير الحالة والأولوية */
class SupportController extends Controller
{
    public const TABS = ['waiting' => 'بانتظار ردنا', 'open' => 'المفتوحة', 'closed' => 'المغلقة'];

    public function index(Request $request): View
    {
        $tab = isset(self::TABS[$t = (string) $request->query('tab')]) ? $t : 'waiting';
        $scope = fn ($q, string $k) => match ($k) {
            'waiting' => $q->where('status', 'open')->where('last_sender', 'merchant'),
            'open' => $q->where('status', 'open'),
            default => $q->where('status', 'closed'),
        };
        $base = fn () => Conversation::where('channel', 'support');
        $q = trim((string) $request->query('q'));

        return view('admin.support.index', [
            'tab' => $tab,
            'counts' => collect(self::TABS)->map(fn ($l, $k) => $scope($base(), $k)->count()),
            'tickets' => $scope($base(), $tab)
                ->when(isset(Conversation::CATEGORIES[$request->query('category')]), fn ($w) => $w->where('category', $request->query('category')))
                ->when(isset(Conversation::PRIORITIES[$request->query('priority')]), fn ($w) => $w->where('priority', $request->query('priority')))
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('subject', 'like', "%{$q}%")->orWhereHas('establishment', fn ($e) => $e->where('name', 'like', "%{$q}%"))))
                ->with('establishment:id,name', 'creator:id,name', 'latestMessage')
                // العاجل أولًا ثم الأقدم انتظارًا
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy($tab === 'closed' ? 'closed_at' : 'last_message_at', $tab === 'closed' ? 'desc' : 'asc')
                ->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Conversation $conversation): View
    {
        $c = $this->support($conversation);
        Messaging::markRead($c, 'other');

        return view('admin.support.show', [
            'c' => $c->load('establishment', 'creator:id,name,email,phone', 'messages.user:id,name', 'messages.admin:id,name'),
            'others' => Conversation::where('channel', 'support')->where('establishment_id', $c->establishment_id)->whereKeyNot($c->id)->latest('last_message_at')->limit(5)->get(),
        ]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->support($conversation);
        $data = $request->validate(Messaging::rules() + ['close' => ['nullable', 'boolean']], [], Messaging::attributes());
        Messaging::post($c, 'platform', $data['body'] ?? null, $request->file('files', []), admin: auth('platform')->user());
        if ($request->boolean('close')) {
            Messaging::close($c->refresh());
        }

        return redirect()->route('admin.support.show', $c)->with('status', __('أُرسل الرد إلى التاجر.'));
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->support($conversation);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Conversation::STATUSES))],
            'priority' => ['required', Rule::in(array_keys(Conversation::PRIORITIES))],
            'category' => ['required', Rule::in(array_keys(Conversation::CATEGORIES))],
        ]);
        $data['status'] === 'closed' && $c->isOpen() ? Messaging::close($c) : ($data['status'] === 'open' && ! $c->isOpen() ? Messaging::reopen($c) : null);
        $c->update(['priority' => $data['priority'], 'category' => $data['category']]);

        return back()->with('status', __('حُفظت التذكرة.'));
    }

    public function file(Request $request, Conversation $conversation, ConversationMessage $message, int $n): StreamedResponse
    {
        return InboxController::download($this->support($conversation), $message, $n, $request->boolean('download'));
    }

    private function support(Conversation $c): Conversation
    {
        abort_unless($c->channel === 'support', 404);

        return $c;
    }
}
