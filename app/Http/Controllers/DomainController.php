<?php

namespace App\Http\Controllers;

use App\Models\EstablishmentDomain;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * صفحة «النطاقات» في الإعدادات (TAS-2769): نطاق لكل غرض (الأساسي، والمتجر الإلكتروني، والمنيو الإلكتروني — TAS-2730)،
 * وحالة DNS وشهادة الأمان، وخطوات الربط، والرابط الفعلي لكل غرض، وتحويل روابط المنصة إلى النطاق الخاص.
 * العرض لمن يملك صلاحية الإعدادات، والتعديل لمالك المنشأة.
 */
class DomainController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment->load('domains');

        return view('settings.domains', ['est' => $est, 'isOwner' => $request->user()->isOwner()]);
    }

    /** ربط نطاق لغرض أو تغييره: يُحفظ ويُتحقق من إشارته فورًا، ويُفعَّل حين يشير إلى الخادم */
    public function save(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $est = $request->user()->establishment;
        $domain = StoreDomain::normalize($request->input('custom_domain'));
        $request->merge(['custom_domain' => $domain]);
        $purpose = (string) $request->input('purpose', 'main');
        $request->merge(['purpose' => $purpose]);
        $current = $est->domains()->where('purpose', $purpose)->first();
        $request->validate([
            'purpose' => ['required', Rule::in(array_keys(EstablishmentDomain::purposesFor($est)))],
            'custom_domain' => ['required', 'string', 'max:190', Rule::unique('establishment_domains', 'domain')->ignore($current?->id)],
        ], [
            'custom_domain.unique' => __('هذا النطاق مربوط بمتجر آخر أو بغرض آخر.'),
        ], ['purpose' => __('الغرض')]);
        if ($reason = StoreDomain::invalidReason($domain)) {
            return back()->withErrors(['custom_domain' => $reason])->withInput();
        }
        if (! $current) {
            $current = $est->domains()->create(['purpose' => $purpose, 'domain' => $domain]);
        } elseif ($domain !== $current->domain) {
            $current->forceFill(['domain' => $domain, 'verified_at' => null, 'checked_at' => null, 'error' => null, 'ssl_ok_at' => null, 'ssl_error' => null])->save();
        }

        return $this->check($current);
    }

    /**
     * الحالة الآن لتحديث صفحة النطاقات حيًّا: النطاق غير المكتمل يُعاد فحصه (مرة كل 20 ثانية على الأكثر).
     */
    public function status(Request $request, EstablishmentDomain $domain): JsonResponse
    {
        $this->own($request, $domain);
        if ($domain->pending() && (! $domain->checked_at || $domain->checked_at->lt(now()->subSeconds(20)))) {
            $domain->refreshStatus();
        }
        [$text, $tone] = $domain->state();

        return response()->json(['state' => $text, 'tone' => $tone, 'pending' => $domain->pending(), 'verified' => (bool) $domain->verified_at, 'ssl' => (bool) $domain->ssl_ok_at,
            'checked' => $domain->checked_at?->diffForHumans()]);
    }

    public function verify(Request $request, EstablishmentDomain $domain): RedirectResponse
    {
        $this->own($request, $domain);

        return $this->check($domain);
    }

    /** تحويل روابط المتجر أو المنيو على نطاق المنصة إلى هذا النطاق (301)، للمتجر والمنيو فقط */
    public function redirect(Request $request, EstablishmentDomain $domain): RedirectResponse
    {
        $this->own($request, $domain);
        abort_if($domain->purpose === 'main', 404);
        $on = $request->boolean('redirect');
        if ($on && ! $domain->verified_at) {
            return $this->back($domain)->with('warning', __('فعّل النطاق أولًا (سجل DNS)، ثم اختر التحويل إليه.'));
        }
        $domain->update(['redirect' => $on]);

        return $this->back($domain)->with('status', $on
            ? __('صارت روابط «:purpose» على نطاق المنصة تُحوَّل إلى :domain.', ['purpose' => $domain->label(), 'domain' => $domain->domain])
            : __('أُوقف التحويل: تعمل روابط «:purpose» على نطاق المنصة وعلى :domain معًا.', ['purpose' => $domain->label(), 'domain' => $domain->domain]));
    }

    public function destroy(Request $request, EstablishmentDomain $domain): RedirectResponse
    {
        $this->own($request, $domain);
        $domain->delete();

        return redirect(route('domains.index'))->with('status', __('أُزيل النطاق :domain، وصارت روابطه بالنطاق الأساسي أو بنطاق المنصة.', ['domain' => $domain->domain]));
    }

    private function own(Request $request, EstablishmentDomain $domain): void
    {
        abort_unless($request->user()->isOwner() && $domain->establishment_id === $request->user()->establishment_id, 403);
    }

    private function back(EstablishmentDomain $d): RedirectResponse
    {
        return redirect(route('domains.index').'#domain-'.$d->purpose);
    }

    /** فحص DNS ثم شهادة الأمان. النطاق المفعّل يبقى مفعّلًا إن تعذّر التحقق مرة (انقطاع DNS مؤقت)، ويُسجَّل الخطأ للعرض */
    private function check(EstablishmentDomain $d): RedirectResponse
    {
        $result = $d->refreshStatus();
        $ssl = ['ok' => $result['ssl']];

        if (! $result['ok']) {
            return $this->back($d)->with('warning', $result['error']);
        }

        return $this->back($d)->with('status', $ssl['ok']
            ? __('النطاق :domain يشير إلى خادمنا، وشهادة الأمان سارية.', ['domain' => $d->domain])
            : __('النطاق :domain يشير إلى خادمنا وصار مفعّلًا. تصدر شهادة الأمان (HTTPS) تلقائيًا عند أول زيارة، ثم أعد التحقق.', ['domain' => $d->domain]));
    }
}
