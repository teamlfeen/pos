<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use App\Support\UserPrefs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** تفضيلات الواجهة للمستخدم (تنحفظ على حسابه فتظهر على أي جهاز) */
class UserPreferenceController extends Controller
{
    /** الأعمدة المخفية في جدول قائمة: {table, hidden: [عناوين الأعمدة]} — القائمة الفاضية ترجع الافتراضي */
    public function columns(Request $request): Response
    {
        $data = $request->validate(['table' => ['required', 'alpha_dash', 'max:40'], 'hidden' => ['nullable', 'array', 'max:40'], 'hidden.*' => ['string', 'max:80']]);
        $user = $request->user();
        $prefs = $user->ui_prefs ?? [];
        $hidden = array_values(array_unique($data['hidden'] ?? []));
        if ($hidden || $request->boolean('custom')) { // custom: اختيار يخالف الافتراضي حتى لو أظهر كل الأعمدة
            $prefs['cols'][$data['table']] = $hidden;
        } else {
            unset($prefs['cols'][$data['table']]);
        }
        $user->forceFill(['ui_prefs' => $prefs ?: null])->save();

        return response()->noContent();
    }

    /** صفحة التفضيلات (TAS-2768) */
    public function show(Request $request): \Illuminate\View\View
    {
        $u = $request->user();

        return view('preferences', [
            'p' => UserPrefs::get($u),
            'homes' => UserPrefs::homes($u),
            'locales' => Locales::for($u),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate($this->rules($u, true) + ['locale' => ['required', Rule::in(Locales::for($u))]]);
        $data['bell_hide'] = array_values(array_unique($data['bell_hide'] ?? [])); // لا شيء محدد = لا إخفاء
        UserPrefs::save($u, $this->cast($data));
        $request->session()->put('locale', $data['locale']);
        $u->forceFill(['ui_prefs' => ['locale' => $data['locale']] + ($u->ui_prefs ?? [])])->save();
        app()->setLocale($data['locale']);

        return back()->with('status', __('حُفظت التفضيلات.'));
    }

    /** حفظ سريع من أزرار الرأس (الوضع الفاتح/الداكن، وطيّ القائمة) بلا إعادة تحميل */
    public function patch(Request $request): Response
    {
        $u = $request->user();
        $data = $request->validate(array_intersect_key($this->rules($u, false), array_flip(['theme', 'nav_collapsed', 'help_fab'])));
        abort_if($data === [], 422);
        UserPrefs::save($u, $this->cast($data));

        return response()->noContent();
    }

    private function rules(\App\Models\User $u, bool $full): array
    {
        $req = $full ? 'required' : 'sometimes';
        $rules = [];
        foreach (UserPrefs::CHOICES as $k => $vals) {
            $rules[$k] = [$k === 'order_tone' ? 'sometimes' : $req, Rule::in($vals)]; // جديد (TAS-3945): لا يظهر لمن لا قناة طلبات له
        }
        foreach (UserPrefs::BOOLS as $k) {
            $rules[$k] = [in_array($k, ['help_fab', 'order_alarm'], true) ? 'sometimes' : $req, 'boolean']; // جديد (TAS-3634): صفحة تفضيلات مفتوحة قبله تُحفظ بدونه
        }

        return $rules + [
            'home' => [$req, Rule::in(array_keys(UserPrefs::homes($u)))],
            'bell_hide' => ['nullable', 'array'],
            'bell_hide.*' => [Rule::in(array_keys(UserPrefs::BELL_GROUPS))],
        ];
    }

    private function cast(array $data): array
    {
        foreach (UserPrefs::BOOLS as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = (bool) $data[$k];
            }
        }

        return $data;
    }

    /** لغة الواجهة (عربي/إنجليزي): تُحفظ في الجلسة، وعلى حساب المستخدم إن كان مسجلًا */
    public function locale(Request $request): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(Locales::for($request->user()))]])['locale'];
        $request->session()->put('locale', $locale);
        if ($user = $request->user()) {
            $user->forceFill(['ui_prefs' => ['locale' => $locale] + ($user->ui_prefs ?? [])])->save();
        }

        return back();
    }

    /** شعار المنشأة (المرفوع في بيانات المنشأة) لأيقونة التبويب والقائمة الجانبية */
    public function brandLogo(\App\Models\Establishment $establishment): \Symfony\Component\HttpFoundation\Response
    {
        $path = $establishment->settings['invoice']['logo'] ?? null;
        // ?b=<فرع>: شعار هوية الفرع (TAS-2971)، و&dark=1 نسخته الداكنة، وإلا شعار المنشأة
        if ($b = request()->query('b')) {
            $branch = \App\Models\Branch::query()->where(['establishment_id' => $establishment->id, 'public_id' => (string) $b])->first();
            $path = $branch ? \App\Support\BranchBrand::logoPath($branch->setRelation('establishment', $establishment), request()->boolean('dark')) : $path;
        }
        abort_unless($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        // ?theme=mono: نسخة أسود على شفاف لملصقات الباركود (LabelTemplates::monoLogo)
        if (request()->query('theme') === 'mono') {
            $png = \App\Support\LabelTemplates::monoLogo($path);
            abort_unless($png, 404);

            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
        }

        // ?theme=fill: الشعار مقصوصًا بلا خلفية لصور الأقسام (Establishment::logoFill)
        if (request()->query('theme') === 'fill') {
            $fill = \App\Models\Establishment::logoFillPng($path);
            abort_unless($fill, 404);

            return response($fill['png'], 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
        }

        // ?theme=light|dark: أيقونة التبويب المناسبة لوضع المتصفح (تُبنى مرة لكل شعار وتُحفظ)
        $theme = request()->query('theme');
        if (in_array($theme, ['light', 'dark'], true)) {
            $png = \Illuminate\Support\Facades\Cache::rememberForever('tab-icon:'.\App\Models\Establishment::TAB_ICON_VERSION.':'.md5($path).':'.$theme, fn () => base64_encode(
                (string) \App\Support\LogoBackground::tabIcon(\Illuminate\Support\Facades\Storage::disk('local')->get($path), $theme === 'dark')));
            abort_if($png === '', 404);

            return response(base64_decode($png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
        }

        // الرابط فيه بصمة الملف (?v=)، فتغيير الشعار رابط جديد: تخزين سنة في المتصفح وCloudflare
        return response(\Illuminate\Support\Facades\Storage::disk('local')->get($path), 200, [
            'Content-Type' => str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
