<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Conversation;
use App\Models\PlatformAdmin;
use App\Services\Complaints;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** الشكاوى من البوابة العامة في لوحة المنصة (TAS-3766): القائمة بفلاترها، والرد والملاحظة الداخلية، والحالة والأولوية والإسناد والمهلة */
class ComplaintController extends Controller
{
    /** التبويب => [الاسم، الحالات] */
    public const TABS = ['active' => ['المفتوحة', ['new', 'open', 'waiting']], 'new' => ['الجديدة', ['new']], 'waiting' => ['بانتظار مقدّمها', ['waiting']], 'done' => ['المحلولة والمغلقة', ['resolved', 'closed']]];

    public function __construct(private Complaints $complaints) {}

    public function index(Request $request): View
    {
        $tab = isset(self::TABS[$request->query('tab')]) ? $request->query('tab') : 'active';
        $base = Complaint::query()->whereNotNull('verified_at');
        $q = (clone $base)->whereIn('status', self::TABS[$tab][1])->with(['store:id,name', 'assignee:id,name'])
            ->when($request->query('type'), fn ($q, $v) => $q->where('type', $v))
            ->when($request->query('priority'), fn ($q, $v) => $q->where('priority', $v))
            ->when($request->query('role'), fn ($q, $v) => $q->where('role', $v))
            ->when($request->query('assigned'), fn ($q, $v) => match ($v) {
                'me' => $q->where('assigned_admin_id', auth('platform')->id()),
                'none' => $q->whereNull('assigned_admin_id'),
                default => $q->where('assigned_admin_id', (int) $v),
            })
            ->when($request->boolean('overdue'), fn ($q) => $q->whereIn('status', ['new', 'open'])->where('due_at', '<', now()))
            ->when(trim((string) $request->query('q')), function ($q, $v) {
                $q->where(fn ($w) => $w->where('reference', strtoupper($v))->orWhere('subject', 'like', '%'.$v.'%')->orWhere('store_text', 'like', '%'.$v.'%')
                    ->orWhereHas('store', fn ($s) => $s->where('name', 'like', '%'.$v.'%')));
            });
        // العاجل أولًا، ثم الأقرب مهلة
        $complaints = $q->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")->orderBy('due_at')->paginate(30)->withQueryString();

        return view('admin.complaints.index', [
            'complaints' => $complaints, 'tab' => $tab, 'agents' => self::agents(),
            'counts' => collect(self::TABS)->map(fn ($t) => (clone $base)->whereIn('status', $t[1])->count()),
            'overdue' => (clone $base)->whereIn('status', ['new', 'open'])->where('due_at', '<', now())->count(),
            'rating' => (clone $base)->whereNotNull('rating')->avg('rating'),
        ]);
    }

    public function show(Complaint $complaint): View
    {
        abort_unless($complaint->verified_at, 404);
        $complaint->load(['messages.admin:id,name', 'store', 'establishment', 'assignee']);
        $others = Complaint::query()->whereNotNull('verified_at')->whereKeyNot($complaint->id)
            ->where(fn ($q) => $q->where('contact', $complaint->contact)->when($complaint->online_store_id, fn ($w) => $w->orWhere('online_store_id', $complaint->online_store_id)))
            ->latest('id')->limit(8)->get();

        return view('admin.complaints.show', ['c' => $complaint, 'agents' => self::agents(), 'others' => $others]);
    }

    public function reply(Request $request, Complaint $complaint): RedirectResponse
    {
        abort_unless($complaint->verified_at, 404);
        $data = $request->validate(['body' => ['required_without:files', 'nullable', 'string', 'max:5000'], 'files' => Complaints::FILE_RULES, 'files.*' => Complaints::FILE_ITEM]);
        $internal = $request->boolean('internal');
        $this->complaints->answer($complaint, auth('platform')->user(), $data['body'] ?? null, $request->file('files', []), $internal, $request->boolean('wait'));

        return back()->with('status', $internal ? __('حُفظت الملاحظة الداخلية.') : __('أُرسل الرد إلى مقدّم الشكوى.'));
    }

    public function update(Request $request, Complaint $complaint): RedirectResponse
    {
        abort_unless($complaint->verified_at, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Complaint::STATUSES))],
            'priority' => ['required', Rule::in(array_keys(Conversation::PRIORITIES))],
            'assigned_admin_id' => ['nullable', Rule::in(self::agents()->pluck('id')->all())],
            'due_at' => ['nullable', 'date'],
        ], [], ['assigned_admin_id' => __('المسؤول'), 'due_at' => __('مهلة الرد')]);
        $tz = config('app.display_timezone', 'Asia/Riyadh');
        // المهلة بتوقيت الرياض، ولا تُعد مكتوبة إن بقيت كما عُرضت (فيحسبها تغيير الأولوية من جديد)
        $data['due_at'] = ! empty($data['due_at']) && $data['due_at'] !== $complaint->due_at?->timezone($tz)->format('Y-m-d\TH:i')
            ? Carbon::parse($data['due_at'], $tz)->timezone(config('app.timezone')) : null;
        $data['assigned_admin_id'] ??= null;
        $this->complaints->update($complaint, auth('platform')->user(), $data);

        return back()->with('status', __('حُفظت الشكوى.'));
    }

    public function file(Complaint $complaint, int $message, int $n): StreamedResponse
    {
        $f = Complaints::file($complaint, $message, $n, true) ?? abort(404);

        return Storage::disk('local')->download($f['path'], $f['name']);
    }

    /** من يُسند إليه: المشرفون النشطون الذين يديرون الشكاوى */
    public static function agents(): Collection
    {
        return PlatformAdmin::query()->where('is_active', true)->with('role')->orderBy('name')->get()->filter(fn ($a) => $a->allows('complaints', 'manage'))->values();
    }
}
