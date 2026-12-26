<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\MessageTemplate;
use App\Models\OnlineOrder;
use App\Models\Party;
use App\Services\Messaging;
use App\Services\OnlineOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * صندوق رسائل التاجر مع عملائه (TAS-2916): المحادثات بتبويبات (بانتظار الرد، والمسندة إليّ، والمفتوحة، والمغلقة)،
 * والرد بمرفقات وردود جاهزة، والإسناد إلى موظف، والإغلاق، وإعدادات إبلاغ العميل والرد الآلي.
 */
class InboxController extends Controller
{
    public const TABS = ['waiting' => 'بانتظار الرد', 'mine' => 'المسندة إليّ', 'open' => 'المفتوحة', 'closed' => 'المغلقة', 'all' => 'الكل'];

    public function index(Request $request): View
    {
        $this->allowed($request);
        $u = $request->user();
        $est = $u->establishment;
        $tab = isset(self::TABS[$t = (string) $request->query('tab')]) ? $t : 'waiting';
        $base = fn () => Conversation::where('establishment_id', $est->id)->where('channel', 'customer');
        $scope = fn ($q, string $k) => match ($k) {
            'waiting' => $q->where('status', 'open')->where('last_sender', 'customer'),
            'mine' => $q->where('status', 'open')->where('assigned_user_id', $u->id),
            'open' => $q->where('status', 'open'),
            'closed' => $q->where('status', 'closed'),
            default => $q,
        };
        $q = trim((string) $request->query('q'));

        return view('inbox.index', [
            'tab' => $tab,
            'counts' => collect(self::TABS)->keys()->reject(fn ($k) => $k === 'all')->mapWithKeys(fn ($k) => [$k => $scope($base(), $k)->count()]),
            'conversations' => $scope($base(), $tab)
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('subject', 'like', "%{$q}%")
                    ->orWhereHas('party', fn ($p) => $p->where('name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"))
                    ->orWhereHas('order', fn ($o) => $o->where('number', 'like', "%{$q}%"))))
                ->with('party:id,public_id,name,phone', 'order:id,public_id,number', 'assignee:id,name', 'latestMessage')
                ->orderByDesc('last_message_at')->paginate(20)->withQueryString(),
            'templates' => MessageTemplate::where('establishment_id', $est->id)->orderBy('title')->get(),
            'settings' => Messaging::settings($est),
            'prefill' => $this->prefill($request),
        ]);
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $c = $this->own($request, $conversation);
        Messaging::markRead($c, 'merchant');
        $this->clearBell($request, $c);

        return view('inbox.show', [
            'c' => $c->load('party', 'order', 'invoice', 'assignee', 'store', 'messages.user:id,name'),
            'templates' => MessageTemplate::where('establishment_id', $c->establishment_id)->orderBy('title')->get(),
            'staff' => Messaging::staff($request->user()->establishment),
            'history' => $c->party_id ? Conversation::where('establishment_id', $c->establishment_id)->where('channel', 'customer')
                ->where('party_id', $c->party_id)->whereKeyNot($c->id)->latest('last_message_at')->limit(5)->get() : collect(),
        ]);
    }

    /** محادثة جديدة يبدأها التاجر: العميل من ملفه أو طلبه أو برقم جواله */
    public function store(Request $request): RedirectResponse
    {
        $this->allowed($request);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'party' => ['nullable', 'string', 'max:24'],
            'order' => ['nullable', 'string', 'max:24'],
            'phone' => ['nullable', 'string', 'max:20', 'required_without_all:party,order'],
            'subject' => ['required', 'string', 'max:160'],
        ] + Messaging::rules(), [], Messaging::attributes() + ['phone' => __('جوال العميل'), 'subject' => __('الموضوع')]);

        $order = $data['order'] ?? null ? OnlineOrder::where('establishment_id', $est->id)->where('public_id', $data['order'])->firstOrFail() : null;
        $party = $order?->party ?? (($data['party'] ?? null) ? Party::where('establishment_id', $est->id)->where('public_id', $data['party'])->firstOrFail() : null);
        if (! $party) {
            $phone = OnlineOrderService::phone((string) $data['phone']);
            $party = $phone ? Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $phone)->orderBy('id')->first() : null;
            $party ?? throw ValidationException::withMessages(['phone' => __('لا يوجد عميل بهذا الجوال. أضفه من صفحة العملاء أولًا.')]);
        }

        $c = Messaging::start([
            'establishment_id' => $est->id, 'channel' => 'customer', 'online_store_id' => $order?->online_store_id ?? Messaging::storeFor($est)?->id,
            'party_id' => $party->id, 'online_order_id' => $order?->id, 'subject' => $data['subject'], 'assigned_user_id' => $request->user()->id,
        ], 'merchant', $data['body'] ?? null, $request->file('files', []), $request->user());

        return redirect()->route('inbox.show', $c)->with('status', __('أُرسلت الرسالة إلى :name.', ['name' => $party->name]));
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->own($request, $conversation);
        $data = $request->validate(Messaging::rules() + ['close' => ['nullable', 'boolean']], [], Messaging::attributes());
        Messaging::post($c, 'merchant', $data['body'] ?? null, $request->file('files', []), $request->user());
        if ($request->boolean('close')) {
            Messaging::close($c->refresh());
        }
        // من يرد على محادثة بلا مسؤول يصير مسؤولها
        if (! $c->assigned_user_id) {
            $c->forceFill(['assigned_user_id' => $request->user()->id])->save();
        }

        return redirect()->route('inbox.show', $c)->with('status', $request->boolean('close') ? __('أُرسل الرد وأُغلقت المحادثة.') : __('أُرسل الرد.'));
    }

    public function assign(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->own($request, $conversation);
        $staff = Messaging::staff($request->user()->establishment)->pluck('id')->all();
        $data = $request->validate(['user' => ['nullable', 'integer', Rule::in($staff)]]);
        $c->forceFill(['assigned_user_id' => $data['user'] ?? null])->save();

        return back()->with('status', $c->assigned_user_id ? __('أُسندت المحادثة إلى :name.', ['name' => $c->assignee->name]) : __('أُلغي الإسناد.'));
    }

    public function close(Request $request, Conversation $conversation): RedirectResponse
    {
        Messaging::close($this->own($request, $conversation));

        return back()->with('status', __('أُغلقت المحادثة. تُفتح من جديد إذا رد العميل.'));
    }

    public function reopen(Request $request, Conversation $conversation): RedirectResponse
    {
        Messaging::reopen($this->own($request, $conversation));

        return back()->with('status', __('أُعيد فتح المحادثة.'));
    }

    public function file(Request $request, Conversation $conversation, ConversationMessage $message, int $n): StreamedResponse
    {
        $this->own($request, $conversation);

        return self::download($conversation, $message, $n, $request->boolean('download'));
    }

    public function settings(Request $request): RedirectResponse
    {
        $this->allowed($request);
        $est = $request->user()->establishment;
        $data = $request->validate([
            'notify' => ['required', Rule::in(array_keys(Messaging::NOTIFY))],
            'store_button' => ['nullable', 'boolean'],
            'auto_reply' => ['nullable', 'string', 'max:1000'],
        ]);
        $est->update(['settings' => [...($est->settings ?? []), 'messaging' => [
            'notify' => $data['notify'], 'store_button' => $request->boolean('store_button'), 'auto_reply' => trim((string) ($data['auto_reply'] ?? '')) ?: null,
        ]]]);

        return back()->with('status', __('حُفظت إعدادات المراسلة.'));
    }

    public function templateStore(Request $request): RedirectResponse
    {
        $this->allowed($request);
        MessageTemplate::create(['establishment_id' => $request->user()->establishment_id] + $this->templateData($request));

        return back()->with('status', __('أُضيف الرد الجاهز.'));
    }

    public function templateUpdate(Request $request, MessageTemplate $template): RedirectResponse
    {
        $this->allowed($request);
        abort_unless($template->establishment_id === $request->user()->establishment_id, 404);
        $template->update($this->templateData($request));

        return back()->with('status', __('حُفظ الرد الجاهز.'));
    }

    public function templateDestroy(Request $request, MessageTemplate $template): RedirectResponse
    {
        $this->allowed($request);
        abort_unless($template->establishment_id === $request->user()->establishment_id, 404);
        $template->delete();

        return back()->with('status', __('حُذف الرد الجاهز.'));
    }

    /** يعرض مرفقًا: الصور وPDF داخل الصفحة، والتنزيل عند الطلب */
    public static function download(Conversation $c, ConversationMessage $m, int $n, bool $download = false): StreamedResponse
    {
        abort_unless($m->conversation_id === $c->id, 404);
        $f = $m->attachments[$n] ?? null;
        $disk = Storage::disk('local');
        abort_unless($f && $disk->exists($f['path']), 404);
        $type = in_array($f['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp', 'application/pdf'], true) ? $f['mime'] : null;

        return $type && ! $download
            ? $disk->response($f['path'], $f['name'], ['Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff'], 'inline')
            : $disk->download($f['path'], $f['name'], ['Content-Type' => 'application/octet-stream']);
    }

    private function templateData(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:80'], 'body' => ['required', 'string', 'max:2000']], [], ['title' => __('العنوان'), 'body' => __('النص')]);
    }

    /** مثل سجل الصلاحيات (صفحة inbox): البيع أو الإعدادات */
    private function allowed(Request $request): void
    {
        $u = $request->user();
        abort_unless($u->hasPermission('sell') || $u->hasPermission('settings'), 403);
    }

    private function own(Request $request, Conversation $c): Conversation
    {
        $this->allowed($request);
        abort_unless($c->establishment_id === $request->user()->establishment_id && $c->channel === 'customer', 404);

        return $c;
    }

    /** فتح المحادثة يعلّم إشعارها في الجرس مقروءًا */
    private function clearBell(Request $request, Conversation $c): void
    {
        $request->user()->unreadNotifications()->latest()->limit(50)->get()
            ->filter(fn ($n) => in_array($n->data['ref_type'] ?? null, ['conversation', 'support'], true) && (int) ($n->data['ref_id'] ?? 0) === $c->id)
            ->each->markAsRead();
    }

    /** «مراسلة العميل» من صفحة طلب أو عميل: تفتح نافذة المحادثة الجديدة معبأة */
    private function prefill(Request $request): ?array
    {
        $est = $request->user()->establishment_id;
        if ($id = $request->query('order')) {
            $o = OnlineOrder::with('party:id,name,phone')->where('establishment_id', $est)->where('public_id', $id)->first();

            return $o ? ['order' => $o->public_id, 'party' => null, 'label' => __('الطلب #:n — :name', ['n' => $o->number, 'name' => $o->party?->name ?? $o->customer_name]), 'subject' => __('بخصوص طلبك #:n', ['n' => $o->number])] : null;
        }
        if ($id = $request->query('party')) {
            $p = Party::where('establishment_id', $est)->where('public_id', $id)->first();

            return $p ? ['order' => null, 'party' => $p->public_id, 'label' => $p->name.($p->phone ? ' · '.$p->phone : ''), 'subject' => ''] : null;
        }

        return null;
    }
}
