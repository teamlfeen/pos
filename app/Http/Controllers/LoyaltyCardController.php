<?php

namespace App\Http\Controllers;

use App\Jobs\RefreshLoyaltyCards;
use App\Models\Party;
use App\Services\Loyalty;
use App\Support\CustomTheme;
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
            // هوية فرع للبطاقة (TAS-2971): اسمه وشعاره في المعاينة، والفروع ذات الهوية للاختيار
            'store' => ($bb = \App\Support\BranchBrand::cardBranch($est, $design)) ? \App\Support\BranchBrand::name($bb, $est, 'ar') : ($est->brand_name ?: $est->name),
            'logo' => CardDesign::dataUri($design['logo']) ?? CardDesign::dataUri($bb ? \App\Support\BranchBrand::logoPath($bb) : ($est->settings['invoice']['logo'] ?? null)),
            'storeLogo' => CardDesign::dataUri($bb ? \App\Support\BranchBrand::logoPath($bb) : ($est->settings['invoice']['logo'] ?? null)),
            'brandBranches' => \App\Support\BranchBrand::enabled($est) ? $est->branches()->get()->each->setRelation('establishment', $est)->filter(fn ($b) => \App\Support\BranchBrand::active($b))->values() : collect(),
            // رسم النشاط لختم «بحسب النشاط» (TAS-3944)
            'stampArt' => ['svg' => \App\Wallet\StampArt::svg($art = str_starts_with($design['stamp_shape'], 'art:') ? substr($design['stamp_shape'], 4) : \App\Wallet\StampArt::forEstablishment($est, $design['branch'])), 'box' => \App\Wallet\StampArt::logoBox($art),
                // المقهى: الكوب الواقعي بالشعار المحفوظ كما يرسمه الخادم (TAS-3949)، المكتسب وغير المكتسب
                'real' => $art === 'cup' ? \App\Wallet\RealCup::preview(\App\Wallet\Images::onDark($est, $design['logo'] ?: ($bb ? \App\Support\BranchBrand::logoPath($bb) : null))[0] ?? null) : null],
            'stripImage' => CardDesign::dataUri($design['strip_image']),
            // التصميم الحر (TAS-3946): صورتا الختم، وبطاقة الموظف، وتبويب Poster فقط إن كان مفعّلًا
            'stampOn' => CardDesign::dataUri($design['stamp_on']),
            'stampOff' => CardDesign::dataUri($design['stamp_off']),
            'staff' => $staff = CardDesign::staff($est),
            'staffLogo' => CardDesign::dataUri($staff['logo']),
            'staffColors' => CardDesign::staffColors($est, ['follow' => false] + $staff),
            'posterOn' => \App\Wallet\ApplePass::posterOn(),
            'bgImage' => CardDesign::dataUri($design['bg_image']),
            'enabled' => Loyalty::enabled($est),
            'sample' => [
                'name' => $party?->name ?? __('محمد العتيبي'), 'code' => $party?->code ?? 'C-00042', 'points' => $points,
                'value' => round($points * $loyalty['point_value'], 2),
                'tier' => ($party ? Loyalty::tierFor($party, $est)['name'] ?? null : null) ?? (Loyalty::tiers($est)[0]['name'] ?? __('ذهبي')),
                'balance' => $party ? round(max(0, -(float) $party->balance), 2) : 35.0,
                // آخر طلب ورصيد بطاقات الهدية للعميل نفسه (TAS-3364)، وإلا مثال
                'order' => ($party ? \App\Wallet\CustomerHub::orderText(\App\Wallet\CustomerHub::lastOrder($party)) : null) ?? __('قيد التجهيز').' · '.\App\Wallet\CustomerHub::isolate('#1024'),
                'cards' => ($party ? round((float) \App\Wallet\CustomerHub::cards($party)->sum('balance'), 2) : 0.0) ?: 150.0,
                // الكاش باك (TAS-3373): لا يظهر في المعاينة ما لم يفعّله المتجر
                'cashback' => \App\Services\Cashback::enabled($est) ? (($party ? round((float) $party->cashback_balance, 2) : 0.0) ?: 12.5) : null,
                // بطاقة الزيارات (TAS-3407): تظهر حين للمتجر بطاقة زيارات فعّالة
                // أختام أول بطاقة أختام فعّالة (TAS-3805): أختام العميل نفسه، وإلا مثال بختمين
                'stamps' => ($party ? \App\Services\CustomerGoals::stampCard($party) : null) ?? (($g = collect(\App\Services\CustomerGoals::active($est))->first(fn ($g) => $g['metric'] !== 'spend' && $g['amount'] <= 30))
                    ? ['have' => min(2, (int) $g['amount'] - 1), 'of' => (int) $g['amount'], 'name' => $g['name'], 'reward' => \App\Services\CustomerGoals::rewardLabel($g)] : null),
                'visits' => collect(\App\Services\CustomerGoals::active($est))->contains('metric', 'visits') ? (($party ? \App\Services\CustomerGoals::visitsText($party) : null) ?? __(':n من :of', ['n' => 3, 'of' => 10])) : null,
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
            'title_color' => $hex,
            'bg_style' => ['nullable', Rule::in(array_keys(CardDesign::BACKGROUNDS))],
            'bg2' => $hex,
            'bg_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:6144'],
            'remove_bg' => ['nullable', 'boolean'],
            'strip' => ['required', Rule::in(array_keys(CardDesign::STRIPS))],
            'strip_text' => ['nullable', 'string', 'max:40'],
            'stamp' => ['nullable', Rule::in(array_keys(\App\Wallet\Stamps::SHAPES))],
            'logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            // التصميم الحر (TAS-3946): صورتا الختم، والشعار بلا خلفية، وبطاقة الموظف
            'stamp_on_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'stamp_off_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_stamp_off' => ['nullable', 'boolean'],
            'logo_plate' => ['nullable', 'boolean'],
            'staff_follow' => ['nullable', 'boolean'],
            'staff_template' => ['nullable', Rule::in(array_keys(CardDesign::TEMPLATES))],
            'staff_bg' => $hex, 'staff_fg' => $hex, 'staff_label' => $hex,
            'staff_logo_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'remove_staff_logo' => ['nullable', 'boolean'],
            'staff_logo_plate' => ['nullable', 'boolean'],
            'strip_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:6144'],
            'remove_logo' => ['nullable', 'boolean'],
            'logo_place' => ['nullable', Rule::in(array_keys(CardDesign::LOGO_PLACES))],
            'logo_size' => ['nullable', Rule::in(array_keys(CardDesign::LOGO_SIZES))],
            'brand' => ['nullable', 'boolean'],
            'brand_text' => ['nullable', 'string', 'max:40'],
            'branch' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('establishment_id', $request->user()->establishment_id)],
            'font' => ['nullable', Rule::in(array_keys(CustomTheme::FONTS))],
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(array_keys(CardDesign::FIELDS))],
            'order' => ['nullable', 'array'],
            'order.*' => [Rule::in(array_keys(CardDesign::FIELDS))],
            'places' => ['nullable', 'array'],
            'places.*' => [Rule::in(array_keys(CardDesign::PLACES))],
            'labels' => ['nullable', 'array'],
            'labels.*.ar' => ['nullable', 'string', 'max:24'],
            'labels.*.en' => ['nullable', 'string', 'max:24'],
            'barcode' => ['nullable', Rule::in(array_keys(CardDesign::BARCODES))],
            'barcode_text' => ['nullable', Rule::in(array_keys(CardDesign::BARCODE_TEXTS))],
            'barcode_custom' => ['nullable', 'string', 'max:40', 'required_if:barcode_text,custom'],
            'contacts' => ['nullable', 'array'],
            'contacts.website' => ['nullable', 'string', 'max:120', 'regex:~^(https?://)?[^\s/$.?#][^\s]*\.[^\s]{2,}$~i'],
            'contacts.phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s-]{6,20}$/'],
            'contacts.whatsapp' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s-]{6,20}$/'],
            'contacts.email' => ['nullable', 'email', 'max:120'],
            'contacts.instagram' => ['nullable', 'string', 'max:120'],
            'contacts.x' => ['nullable', 'string', 'max:120'],
            'contacts.tiktok' => ['nullable', 'string', 'max:120'],
            'contacts.snapchat' => ['nullable', 'string', 'max:120'],
            'contacts.address' => ['nullable', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:40'],
            'footer' => ['nullable', 'string', 'max:160'],
        ], [], [
            'template' => __('القالب'), 'bg' => __('لون الخلفية'), 'fg' => __('لون النص'), 'label' => __('لون التسميات'), 'title_color' => __('لون العنوان'),
            'bg_style' => __('الخلفية'), 'bg2' => __('اللون الثاني للتدرج'), 'bg_file' => __('صورة الخلفية'),
            'strip' => __('الشريط'), 'strip_text' => __('النص على الشريط'), 'stamp_on_file' => __('صورة الختم المكتمل'), 'stamp_off_file' => __('صورة الختم غير المكتمل'),
            'staff_template' => __('قالب بطاقة الموظف'), 'staff_bg' => __('لون الخلفية'), 'staff_fg' => __('لون النص'), 'staff_label' => __('لون التسميات'), 'staff_logo_file' => __('شعار بطاقة الموظف'), 'logo_file' => __('شعار البطاقة'), 'strip_file' => __('صورة الشريط'),
            'logo_place' => __('مكان الشعار'), 'logo_size' => __('حجم الشعار'), 'brand_text' => __('اسم العلامة'), 'font' => __('الخط'),
            'fields' => __('الحقول الظاهرة'), 'places.*' => __('مكان الحقل'), 'labels.*.ar' => __('التسمية بالعربية'), 'labels.*.en' => __('التسمية بالإنجليزية'),
            'barcode' => __('الرمز'), 'barcode_text' => __('النص تحت الرمز'), 'barcode_custom' => __('النص تحت الرمز'),
            'contacts.website' => __('الموقع الإلكتروني'), 'contacts.phone' => __('الهاتف'), 'contacts.whatsapp' => __('واتساب'), 'contacts.email' => __('البريد الإلكتروني'),
            'contacts.address' => __('العنوان'), 'title' => __('عنوان البطاقة'), 'footer' => __('نص التذييل'),
        ]);
        $est = $request->user()->establishment;
        $old = CardDesign::for($est);
        // الحقول الظاهرة بترتيب التاجر في القائمة
        $order = array_values(array_unique([...($data['order'] ?? []), ...array_keys(CardDesign::FIELDS)]));
        $fields = array_values(array_intersect($order, $data['fields'] ?? []));
        $new = ['template' => $data['template'], 'bg' => $data['bg'] ?? null, 'fg' => $data['fg'] ?? null, 'label' => $data['label'] ?? null,
            'title_color' => $data['title_color'] ?? null, 'bg_style' => $data['bg_style'] ?? 'solid', 'bg2' => $data['bg2'] ?? null,
            'strip' => $data['strip'], 'strip_text' => $data['strip_text'] ?? null, 'stamp' => $data['stamp'] ?? $old['stamp'], 'fields' => $fields, 'fields_v' => CardDesign::FIELDS_VERSION, 'title' => $data['title'] ?? null, 'footer' => $data['footer'] ?? null,
            'logo_place' => $data['logo_place'] ?? 'end', 'logo_size' => $data['logo_size'] ?? 'md',
            'brand' => $request->has('brand') ? $request->boolean('brand') : $old['brand'], 'brand_text' => $data['brand_text'] ?? null, 'branch' => $data['branch'] ?? null, 'font' => $data['font'] ?? 'cairo',
            'places' => $data['places'] ?? [], 'labels' => $data['labels'] ?? [],
            'barcode' => $data['barcode'] ?? 'qr', 'barcode_text' => $data['barcode_text'] ?? 'code', 'barcode_custom' => $data['barcode_custom'] ?? null,
            'contacts' => $data['contacts'] ?? [],
            'links' => $request->has('links_set') ? $request->boolean('links') : $old['links'], 'notify' => $request->has('links_set') ? $request->boolean('notify') : $old['notify'],
            'offer' => $request->has('links_set') ? $request->boolean('offer') : $old['offer'],
            'logo' => $request->boolean('remove_logo') ? null : $old['logo'], 'strip_image' => $old['strip_image'],
            'bg_image' => $request->boolean('remove_bg') ? null : $old['bg_image'],
            'stamp_on' => $old['stamp_on'], 'stamp_off' => $request->boolean('remove_stamp_off') ? null : $old['stamp_off'],
            'logo_plate' => $request->has('logo_plate') ? $request->boolean('logo_plate') : $old['logo_plate']];
        foreach (['stamp_on', 'stamp_off'] as $k) {
            if ($request->hasFile($k.'_file')) {
                $new[$k] = CardDesign::storeImage($est, $request->file($k.'_file'), 'stamp') ?? $new[$k];
            }
        }
        if ($request->hasFile('logo_file')) {
            $new['logo'] = CardDesign::storeImage($est, $request->file('logo_file'), 'logo') ?? $new['logo'];
        }
        if ($request->hasFile('strip_file')) {
            $new['strip_image'] = CardDesign::storeImage($est, $request->file('strip_file'), 'strip') ?? $new['strip_image'];
        }
        if ($request->hasFile('bg_file')) {
            $new['bg_image'] = CardDesign::storeImage($est, $request->file('bg_file'), 'bg') ?? $new['bg_image'];
        }
        if ($new['strip'] === 'image' && ! $new['strip_image']) {
            return back()->withInput()->withErrors(['strip_file' => __('ارفع صورة الشريط أو اختر نوعًا آخر.')]);
        }
        if ($new['bg_style'] === 'image' && ! $new['bg_image']) {
            return back()->withInput()->withErrors(['bg_file' => __('ارفع صورة الخلفية أو اختر نوعًا آخر.')]);
        }
        if ($new['stamp'] === 'image' && ! $new['stamp_on']) {
            return back()->withInput()->withErrors(['stamp_on_file' => __('ارفع صورة الختم المكتمل أو اختر شكلًا آخر.')]);
        }
        // بطاقة الموظف: تتبع تصميم بطاقة العميل، أو قالب وألوان وشعار مستقلة (TAS-3946)
        $oldStaff = CardDesign::staff($est);
        $staff = $request->has('staff_follow') ? [
            'follow' => $request->boolean('staff_follow'), 'template' => $data['staff_template'] ?? $oldStaff['template'],
            'bg' => $data['staff_bg'] ?? null, 'fg' => $data['staff_fg'] ?? null, 'label' => $data['staff_label'] ?? null,
            'logo' => $request->boolean('remove_staff_logo') ? null : $oldStaff['logo'],
            'logo_plate' => $request->has('staff_logo_plate') ? $request->boolean('staff_logo_plate') : $oldStaff['logo_plate'],
        ] : $oldStaff;
        if ($request->hasFile('staff_logo_file')) {
            $staff['logo'] = CardDesign::storeImage($est, $request->file('staff_logo_file'), 'logo') ?? $staff['logo'];
        }
        // الصورة المستبدلة أو المحذوفة لا تبقى في التخزين
        foreach (['logo', 'strip_image', 'bg_image', 'stamp_on', 'stamp_off'] as $k) {
            if ($old[$k] && $old[$k] !== $new[$k]) {
                Storage::disk('local')->delete($old[$k]);
            }
        }
        if ($oldStaff['logo'] && $oldStaff['logo'] !== $staff['logo']) {
            Storage::disk('local')->delete($oldStaff['logo']);
        }
        $design = CardDesign::normalize($new);
        $loyalty = $est->settings['loyalty'] ?? [];
        $loyalty['card'] = $design;
        $loyalty['staff_card'] = CardDesign::normalizeStaff($staff);
        $est->update(['settings' => array_merge($est->settings ?? [], ['loyalty' => $loyalty])]);
        // البطاقات المضافة إلى المحافظ تتحدث بالتصميم الجديد، وبطاقات الهدية والخصم بألوانه
        RefreshLoyaltyCards::dispatch($est->id, null)->afterCommit();

        $back = redirect()->route('loyalty.card')->with('status', __('حُفظ تصميم البطاقة، وستتحدث بطاقات العملاء في محافظهم خلال دقائق.'));

        return ($w = CardDesign::warnings($design)) ? $back->with('warning', implode(' ', $w)) : $back;
    }
}
