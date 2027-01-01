<?php

namespace App\Http\Controllers;

use App\Mcp\Access;
use App\Mcp\Assistants;
use App\Mcp\Changes;
use App\Mcp\Scopes;
use App\Models\McpCall;
use App\Models\McpChange;
use App\Models\McpGrant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use RuntimeException;

/** الإعدادات ← المساعدات الذكية (TAS-2839): خطوات الربط، والروابط وصلاحياتها، والتعديلات المعلّقة وسجلها */
class AiAssistantController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        $tab = in_array($request->query('tab'), ['access', 'activity', 'history'], true) ? $request->query('tab') : 'access';
        $calls = McpCall::with('grant.client')->where('establishment_id', $est)
            ->when($request->query('grant'), fn ($q, $g) => $q->whereHas('grant', fn ($w) => $w->where('public_id', $g)))
            ->when($request->query('section'), fn ($q, $s) => $q->where('section', $s))
            ->when($request->query('outcome'), fn ($q, $o) => $o === 'refused' ? $q->whereIn('outcome', ['denied', 'locked', 'paused']) : $q->where('outcome', $o))
            ->when($request->query('kind') === 'writes', fn ($q) => $q->where('writes', true))
            ->latest('id')->paginate(50)->withQueryString();

        return view('settings.ai-assistants', [
            'url' => \App\Support\Brand::mcpUrl(), 'tab' => $tab, 'calls' => $calls, 'paused' => (bool) ($request->user()->establishment->settings['mcp']['paused'] ?? false),
            'stats' => ['today' => McpCall::where('establishment_id', $est)->where('created_at', '>=', today())->count(),
                'writes' => McpCall::where('establishment_id', $est)->where('created_at', '>=', today())->where('writes', true)->where('outcome', 'ok')->count(),
                'refused' => McpCall::where('establishment_id', $est)->where('created_at', '>=', now()->subDays(7))->whereIn('outcome', ['denied', 'locked', 'paused'])->count()],
            'grants' => McpGrant::with('client', 'user:id,name')->where('establishment_id', $est)->whereNull('revoked_at')->latest('id')->get(),
            'pending' => McpChange::with('grant.client')->where('establishment_id', $est)->where('status', 'pending')->latest('id')->get(),
            'connections' => Assistants::connections($est),
            'history' => McpChange::with('grant.client', 'grant.user:id,name')->where('establishment_id', $est)->where('status', '!=', 'pending')->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, McpGrant $grant): RedirectResponse
    {
        $this->own($request, $grant);
        if (! $request->has('access')) {
            return $this->updateScopes($request, $grant); // الشكل القديم (قائمة صلاحيات)
        }
        $data = $request->validate(['access' => ['required', 'array'], 'access.*' => [Rule::in(array_keys(Access::MODES))], 'unlocks' => ['array'], 'unlocks.*' => [Rule::in(array_keys(Access::LOCKS))],
            'template' => ['nullable', Rule::in(array_keys(Access::TEMPLATES))]]);
        $modes = Access::clean($data['access']);
        if (! array_filter($modes, fn ($m) => $m !== 'off')) {
            return back()->with('error', __('اختر قسمًا واحدًا على الأقل، أو ألغِ الربط.'));
        }
        // فتح البيانات الحساسة للمالك وحده، وغيره يبقي ما فتحه المالك كما هو
        $unlocks = $request->user()->isOwner() ? Access::cleanUnlocks($data['unlocks'] ?? []) : array_values(array_filter(array_keys(Access::LOCKS), fn ($l) => $grant->unlocked($l)));
        $before = ['access' => $grant->modes(), 'unlocks' => array_values(array_filter(array_keys(Access::LOCKS), fn ($l) => $grant->unlocked($l)))];
        $template = $data['template'] ?? null;
        $grant->setAccess($modes, $unlocks, $template && Access::template($template) === $modes ? $template : null);

        $label = fn ($k) => __(Access::SECTIONS[$k][0]);
        $diff = collect($modes)->filter(fn ($m, $k) => $before['access'][$k] !== $m)->map(fn ($m, $k) => $label($k).': '.__(Access::MODES[$m]))->values();
        $opened = array_diff($unlocks, $before['unlocks']);
        $closed = array_diff($before['unlocks'], $unlocks);
        $what = $diff->merge($opened ? [__('فتح: :list', ['list' => implode(__('، '), array_map(fn ($l) => __(Access::LOCKS[$l][0]), $opened))])] : [])
            ->merge($closed ? [__('أقفل: :list', ['list' => implode(__('، '), array_map(fn ($l) => __(Access::LOCKS[$l][0]), $closed))])] : []);
        if ($what->isNotEmpty()) {
            Changes::log($grant, 'update_access', __(':user غيّر صلاحيات «:name»: :what', ['user' => $request->user()->name, 'name' => $grant->client->name, 'what' => $what->join(' — ')]), $grant->id, 'access', ['access' => $modes, 'unlocks' => $unlocks])
                ->forceFill(['before' => $before, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }

        return back()->with('status', __('حُفظت صلاحيات «:name». حدّث قائمة الأدوات في المساعد لتظهر التغييرات.', ['name' => $grant->client->name]));
    }

    /** إيقاف كل المساعدات فورًا أو إعادة تشغيلها (لا يلغي الروابط) */
    public function pauseAll(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $paused = $request->boolean('paused');
        $settings = $est->settings ?? [];
        $settings['mcp'] = array_merge($settings['mcp'] ?? [], ['paused' => $paused, 'paused_by' => $paused ? $request->user()->id : null, 'paused_at' => $paused ? now()->toIso8601String() : null]);
        $est->forceFill(['settings' => $settings])->save();
        if ($grant = McpGrant::where('establishment_id', $est->id)->whereNull('revoked_at')->latest('id')->first()) {
            Changes::log($grant, $paused ? 'pause_all' : 'resume_all', $paused ? __(':user أوقف كل المساعدات', ['user' => $request->user()->name]) : __(':user أعاد تشغيل المساعدات', ['user' => $request->user()->name]), null, 'access')
                ->forceFill(['decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }

        return back()->with($paused ? 'warning' : 'status', $paused ? __('أُوقفت كل المساعدات الذكية فورًا. لن تنفذ أي أداة حتى تعيد تشغيلها.') : __('عادت المساعدات الذكية للعمل بصلاحياتها.'));
    }

    public function pause(Request $request, McpGrant $grant): RedirectResponse
    {
        $this->own($request, $grant);
        $paused = $request->boolean('paused');
        $grant->forceFill(['paused_at' => $paused ? now() : null])->save();
        Changes::log($grant, $paused ? 'pause' : 'resume', $paused ? __(':user أوقف «:name» مؤقتًا', ['user' => $request->user()->name, 'name' => $grant->client->name]) : __(':user أعاد تشغيل «:name»', ['user' => $request->user()->name, 'name' => $grant->client->name]), $grant->id, 'access')
            ->forceFill(['decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return back()->with($paused ? 'warning' : 'status', $paused ? __('أُوقف «:name» مؤقتًا.', ['name' => $grant->client->name]) : __('عاد «:name» للعمل.', ['name' => $grant->client->name]));
    }

    private function updateScopes(Request $request, McpGrant $grant): RedirectResponse
    {
        $scopes = Scopes::clean((array) $request->input('scopes'));
        if (! $scopes) {
            return back()->with('error', __('اختر صلاحية واحدة على الأقل، أو ألغِ الربط.'));
        }
        $before = ['scopes' => $grant->scopes ?? [], 'needs_approval' => (bool) $grant->needs_approval];
        $grant->forceFill(['scopes' => $scopes, 'needs_approval' => $request->boolean('needs_approval'), 'access' => null, 'unlocks' => null, 'template' => null])->save();
        // سجل المساعد (TAS-2928): ما أضافه التاجر من صلاحيات وما سحبه
        $added = array_diff($scopes, $before['scopes']);
        $removed = array_diff($before['scopes'], $scopes);
        if ($added || $removed || $before['needs_approval'] !== (bool) $grant->needs_approval) {
            $label = fn ($k) => __(Scopes::ALL[$k][0] ?? $k);
            $summary = collect([$added ? __('أضاف: :list', ['list' => implode(__('، '), array_map($label, $added))]) : null,
                $removed ? __('سحب: :list', ['list' => implode(__('، '), array_map($label, $removed))]) : null,
                $before['needs_approval'] !== (bool) $grant->needs_approval ? ($grant->needs_approval ? __('مراجعة التعديلات قبل نشرها') : __('نشر التعديلات مباشرة')) : null])->filter()->join(' — ');
            Changes::log($grant, 'update_access', __(':user غيّر صلاحيات «:name»: :what', ['user' => $request->user()->name, 'name' => $grant->client->name, 'what' => $summary]), $grant->id, 'access', ['scopes' => $scopes, 'needs_approval' => (bool) $grant->needs_approval])
                ->forceFill(['before' => $before, 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }

        return back()->with('status', __('حُفظت صلاحيات «:name». حدّث قائمة الأدوات في المساعد لتظهر التغييرات.', ['name' => $grant->client->name]));
    }

    public function destroy(Request $request, McpGrant $grant): RedirectResponse
    {
        $this->own($request, $grant);
        $grant->revoke();
        Changes::log($grant, 'revoke', __(':user ألغى ربط «:name»', ['user' => $request->user()->name, 'name' => $grant->client->name]), $grant->id, 'access')
            ->forceFill(['decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return back()->with('status', __('أُلغي ربط «:name»، ولم يعد يصل إلى منشأتك.', ['name' => $grant->client->name]));
    }

    /** حالة أزرار الربط (TAS-3061): تستطلعها الصفحة بعد فتح المساعد لتعرض «متصل» حين يوافق التاجر */
    public function status(Request $request): JsonResponse
    {
        return response()->json(Assistants::status($request->user()->establishment_id))->header('Cache-Control', 'no-store');
    }

    /** إلغاء ربط مساعد بكل اتصالاته في المنشأة (من بطاقته في أعلى الصفحة) */
    public function disconnect(Request $request, string $assistant): RedirectResponse
    {
        abort_unless(isset(Assistants::ALL[$assistant]), 404);
        $grants = Assistants::connections($request->user()->establishment_id)[$assistant];
        $name = Assistants::name($assistant);
        foreach ($grants as $grant) {
            $grant->revoke();
            Changes::log($grant, 'revoke', __(':user ألغى ربط «:name»', ['user' => $request->user()->name, 'name' => $grant->client->name]), $grant->id, 'access')
                ->forceFill(['decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }

        return back()->with('status', $grants->isEmpty() ? __(':name غير مربوط بمنشأتك.', ['name' => $name]) : __('أُلغي ربط :name، ولم يعد يصل إلى منشأتك.', ['name' => $name]));
    }

    public function decide(Request $request, McpChange $change): RedirectResponse
    {
        abort_unless($change->establishment_id === $request->user()->establishment_id, 404);
        $action = $request->validate(['action' => ['required', 'in:approve,reject,undo']])['action'];
        try {
            match ($action) {
                'approve' => Changes::approve($change, $request->user()),
                'reject' => Changes::reject($change, $request->user()),
                'undo' => Changes::undo($change, $request->user()),
            };
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', match ($action) {
            'approve' => __('نُشر التعديل.'), 'reject' => __('رُفض التعديل.'), 'undo' => __('تُراجع عن التعديل.')
        });
    }

    private function own(Request $request, McpGrant $grant): void
    {
        abort_unless($grant->establishment_id === $request->user()->establishment_id && ! $grant->revoked_at, 404);
    }
}
