<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InboxController;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\PlatformAdmin;
use App\Services\Messaging;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        // النوع (TAS-3767): التذاكر أو المحادثات الفورية من صندوق الدعم، والمتأخرة عن مهلتها
        $kind = isset(Conversation::KINDS[$k = (string) $request->query('kind')]) ? $k : null;
        $base = fn () => Conversation::where('channel', 'support')->when($kind, fn ($w) => $w->where('kind', $kind));
        $q = trim((string) $request->query('q'));
        $assigned = (string) $request->query('assigned');

        return view('admin.support.index', [
            'tab' => $tab,
            'kind' => $kind,
            'overdue' => Conversation::where('channel', 'support')->where('status', 'open')->where('last_sender', 'merchant')->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'counts' => collect(self::TABS)->map(fn ($l, $k) => $scope($base(), $k)->count()),
            'tickets' => $scope($base(), $tab)
                ->when(isset(Conversation::CATEGORIES[$request->query('category')]), fn ($w) => $w->where('category', $request->query('category')))
                ->when(isset(Conversation::PRIORITIES[$request->query('priority')]), fn ($w) => $w->where('priority', $request->query('priority')))
                ->when($request->boolean('overdue'), fn ($w) => $w->where('last_sender', 'merchant')->whereNotNull('due_at')->where('due_at', '<', now()))
                ->when($assigned === 'me', fn ($w) => $w->where('assigned_admin_id', auth('platform')->id()))
                ->when($assigned === 'none', fn ($w) => $w->whereNull('assigned_admin_id'))
                ->when(ctype_digit($assigned), fn ($w) => $w->where('assigned_admin_id', (int) $assigned))
                ->when($q !== '', fn ($w) => $w->where(fn ($w) => $w->where('subject', 'like', "%{$q}%")->orWhereHas('establishment', fn ($e) => $e->where('name', 'like', "%{$q}%"))))
                ->with('establishment:id,name', 'creator:id,name', 'latestMessage', 'platformAssignee:id,name')
                // العاجل أولًا ثم الأقدم انتظارًا
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy($tab === 'closed' ? 'closed_at' : 'last_message_at', $tab === 'closed' ? 'desc' : 'asc')
                ->paginate(25)->withQueryString(),
            'agents' => self::agents(),
        ]);
    }

    public function show(Conversation $conversation): View
    {
        $c = $this->support($conversation);
        Messaging::markRead($c, 'other');

        return view('admin.support.show', [
            'c' => $c->load('establishment', 'creator:id,name,email,phone', 'messages.user:id,name', 'messages.admin:id,name'),
            'agents' => self::agents(),
            'others' => Conversation::where('channel', 'support')->where('establishment_id', $c->establishment_id)->whereKeyNot($c->id)->latest('last_message_at')->limit(5)->get(),
        ]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $c = $this->support($conversation);
        $data = $request->validate(Messaging::rules() + ['close' => ['nullable', 'boolean']], [], Messaging::attributes());
        Messaging::post($c, 'platform', $data['body'] ?? null, $request->file('files', []), admin: auth('platform')->user());
        // أول من يرد على تذكرة بلا مسؤول يصير مسؤولها
        $c->assigned_admin_id || $c->forceFill(['assigned_admin_id' => auth('platform')->id()])->save();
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
            'assigned_admin_id' => ['nullable', Rule::in(self::agents()->pluck('id')->all())],
            'due_at' => ['nullable', 'date'],
        ], [], ['assigned_admin_id' => __('المسؤول'), 'due_at' => __('مهلة الرد')]);
        $data['status'] === 'closed' && $c->isOpen() ? Messaging::close($c) : ($data['status'] === 'open' && ! $c->isOpen() ? Messaging::reopen($c) : null);
        // مهلة الرد بتوقيت الرياض، وتغيير الأولوية بلا مهلة مكتوبة يحسبها من جديد
        $due = ! empty($data['due_at']) ? \Illuminate\Support\Carbon::parse($data['due_at'], config('app.display_timezone', 'Asia/Riyadh'))->timezone(config('app.timezone'))
            : ($data['priority'] !== $c->priority ? Conversation::dueFor($data['priority']) : $c->due_at);
        $c->update(['priority' => $data['priority'], 'category' => $data['category'], 'assigned_admin_id' => $data['assigned_admin_id'] ?? null, 'due_at' => $due]);

        return back()->with('status', __('حُفظت التذكرة.'));
    }

    /** آخر رسالة في التذكرة: صفحتها تسأل كل بضع ثوانٍ فتظهر رسالة التاجر الجديدة دون تحديث يدوي (TAS-3767) */
    public function poll(Conversation $conversation): \Illuminate\Http\JsonResponse
    {
        $c = $this->support($conversation);

        return response()->json(['last' => (int) $c->messages()->max('id')])->header('Cache-Control', 'no-store');
    }

    public function file(Request $request, Conversation $conversation, ConversationMessage $message, int $n): StreamedResponse
    {
        return InboxController::download($this->support($conversation), $message, $n, $request->boolean('download'));
    }

    /** من يُسند إليه: المشرفون النشطون الذين يديرون التذاكر، مرتبون حسب القسم */
    public static function agents(): Collection
    {
        return PlatformAdmin::query()->where('is_active', true)->with('role', 'department:id,name,sort')->orderBy('name')->get()
            ->filter(fn ($a) => $a->allows('support', 'manage'))
            ->sortBy(fn ($a) => [$a->department?->sort ?? 999, $a->name])->values();
    }

    private function support(Conversation $c): Conversation
    {
        abort_unless($c->channel === 'support', 404);

        return $c;
    }
}
