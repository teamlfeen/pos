<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshLoyaltyCards;
use App\Models\Party;
use App\Services\Loyalty;
use App\Wallet\CardDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** تصميم بطاقة العميل (الولاء) في المحفظة وصفحتها العامة، مع معاينة حية لـ Apple وGoogle والصفحة (TAS-2874) */
class LoyaltyCardController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('settings'), 403);
        $est = $request->user()->establishment;
        $design = CardDesign::for($est);
        $loyalty = Loyalty::settings($est);
        // المعاينة ببيانات أعلى عميل نقاطًا، وإلا ببيانات مثال
        $party = Party::where('establishment_id', $est->id)->where('is_customer', true)->orderByDesc('loyalty_points')->orderBy('id')->first();
        $points = $party ? (int) $party->loyalty_points : 1250;

        return view('loyalty-card', [
            'design' => $design,
            'palettes' => CardDesign::palettes($est),
            'colors' => CardDesign::colors($est, $design),
            'store' => $est->brand_name ?: $est->name,
            'logo' => CardDesign::dataUri($design['logo']) ?? CardDesign::dataUri($est->settings['invoice']['logo'] ?? null),
            'storeLogo' => CardDesign::dataUri($est->settings['invoice']['logo'] ?? null),
            'stripImage' => CardDesign::dataUri($design['strip_image']),
            'enabled' => Loyalty::enabled($est),
            'sample' => [
                'name' => $party?->name ?? __('محمد العتيبي'), 'code' => $party?->code ?? 'C-00042', 'points' => $points,
                'value' => round($points * $loyalty['point_value'], 2),
                'tier' => ($party ? Loyalty::tierFor($party, $est)['name'] ?? null : null) ?? (Loyalty::tiers($est)[0]['name'] ?? __('ذهبي')),
                'balance' => $party ? round(max(0, -(float) $party->balance), 2) : 35.0,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        $hex = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'template' => ['required', Rule::in(array_keys(CardDesign::TEMPLATES))],
            'bg' => [...$hex, 'required_if:template,custom'],
            'fg' => $hex,
            'label' => $hex,
            'strip' => ['required', Rule::in(array_keys(CardDesign::STRIPS))],
            'logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'strip_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:6144'],
            'remove_logo' => ['nullable', 'boolean'],
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(array_keys(CardDesign::FIELDS))],
            'title' => ['nullable', 'string', 'max:40'],
            'footer' => ['nullable', 'string', 'max:160'],
        ], [], [
            'template' => __('القالب'), 'bg' => __('لون الخلفية'), 'fg' => __('لون النص'), 'label' => __('لون التسميات'),
            'strip' => __('الشريط'), 'logo_file' => __('شعار البطاقة'), 'strip_file' => __('صورة الشريط'),
            'fields' => __('الحقول الظاهرة'), 'title' => __('عنوان البطاقة'), 'footer' => __('نص التذييل'),
        ]);
        $est = $request->user()->establishment;
        $old = CardDesign::for($est);
        $new = ['template' => $data['template'], 'bg' => $data['bg'] ?? null, 'fg' => $data['fg'] ?? null, 'label' => $data['label'] ?? null,
            'strip' => $data['strip'], 'fields' => $data['fields'] ?? [], 'title' => $data['title'] ?? null, 'footer' => $data['footer'] ?? null,
            'logo' => $request->boolean('remove_logo') ? null : $old['logo'], 'strip_image' => $old['strip_image']];
        if ($request->hasFile('logo_file')) {
            $new['logo'] = CardDesign::storeImage($est, $request->file('logo_file'), 'logo') ?? $new['logo'];
        }
        if ($request->hasFile('strip_file')) {
            $new['strip_image'] = CardDesign::storeImage($est, $request->file('strip_file'), 'strip') ?? $new['strip_image'];
        }
        if ($new['strip'] === 'image' && ! $new['strip_image']) {
            return back()->withInput()->withErrors(['strip_file' => __('ارفع صورة الشريط أو اختر نوعًا آخر.')]);
        }
        // الصورة المستبدلة أو المحذوفة لا تبقى في التخزين
        foreach (['logo', 'strip_image'] as $k) {
            if ($old[$k] && $old[$k] !== $new[$k]) {
                Storage::disk('local')->delete($old[$k]);
            }
        }
        $design = CardDesign::normalize($new);
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['card'] = $design;
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
        // البطاقات المضافة إلى المحافظ تتحدث بالتصميم الجديد
        RefreshLoyaltyCards::dispatch($est->id)->afterCommit();

        $back = redirect()->route('loyalty.card')->with('status', __('حُفظ تصميم البطاقة، وستتحدث بطاقات العملاء في محافظهم خلال دقائق.'));

        return ($w = CardDesign::warnings($design)) ? $back->with('warning', implode(' ', $w)) : $back;
    }
}
