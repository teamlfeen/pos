<?php

namespace App\Http\Controllers;

use App\Mcp\Changes;
use App\Mcp\Scopes;
use App\Models\McpChange;
use App\Models\McpGrant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/** الإعدادات ← المساعدات الذكية (TAS-2839): خطوات الربط، والروابط وصلاحياتها، والتعديلات المعلّقة وسجلها */
class AiAssistantController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        return view('settings.ai-assistants', [
            'url' => \App\Support\Brand::mcpUrl(),
            'grants' => McpGrant::with('client', 'user:id,name')->where('establishment_id', $est)->whereNull('revoked_at')->latest('id')->get(),
            'pending' => McpChange::with('grant.client')->where('establishment_id', $est)->where('status', 'pending')->latest('id')->get(),
            'history' => McpChange::with('grant.client', 'grant.user:id,name')->where('establishment_id', $est)->where('status', '!=', 'pending')->latest('id')->limit(50)->get(),
        ]);
    }

    public function update(Request $request, McpGrant $grant): RedirectResponse
    {
        $this->own($request, $grant);
        $scopes = Scopes::clean((array) $request->input('scopes'));
        if (! $scopes) {
            return back()->with('error', __('اختر صلاحية واحدة على الأقل، أو ألغِ الربط.'));
        }
        $before = ['scopes' => $grant->scopes ?? [], 'needs_approval' => (bool) $grant->needs_approval];
        $grant->update(['scopes' => $scopes, 'needs_approval' => $request->boolean('needs_approval')]);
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
