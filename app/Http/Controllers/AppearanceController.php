<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Payments\LfeenPayments\Merchants;
use App\Support\CustomTheme;
use App\Support\StoreDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * تخصيص مظهر المنشأة (TAS-2724، TAS-2732): رموز الألوان للفاتح والداكن، والقوالب الجاهزة، والتصدير والاستيراد بـ JSON، والخط، وCSS متقدم منقّى.
 * ولكل واجهة عميل مفعّلة (المتجر الإلكتروني والمنيو، TAS-2731) تبويب: مثل لوحة التحكم، أو الافتراضي، أو مظهر خاص (?surface=).
 */
class AppearanceController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $surface = $this->surface($request);
        $mode = CustomTheme::mode($est, $surface);
        // تبويب واجهة غير مخصصة يبدأ من قالب لوحة التحكم، فيعدّل التاجر عليه
        $theme = $mode === 'custom' ? CustomTheme::settingsFor($est, $surface) : ['css' => ''] + CustomTheme::settings($est);

        return view('settings.appearance', [
            'theme' => $theme,
            'resolved' => ['light' => CustomTheme::resolve($theme['light'], 'light'), 'dark' => CustomTheme::resolve($theme['dark'], 'dark')],
            'customized' => $surface === 'main' ? ! empty($est->settings['theme']) : $mode !== 'same',
            'surface' => $surface, 'surfaceMode' => $mode,
            'surfaces' => CustomTheme::surfaces($est), 'openUrl' => $this->openUrl($est, $surface),
            // معاينة المتجر تعكس طريقة التنقل بين الأقسام من «تصميم المتجر» (TAS-2756)
            'storeMenu' => $surface === 'store' ? (OnlineStore::query()->where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->first()?->designed()['catrow']['menu'] ?? 'button') : null,
            'dashboardTheme' => CustomTheme::settings($est), 'defaultTheme' => CustomTheme::clean([]),
            'logoSuggestions' => CustomTheme::logoSuggestions($est, $theme),
        ]);
    }

    /** رابط الصفحة العامة للواجهة لمعاينتها بعد الحفظ */
    private function openUrl($est, string $surface): ?string
    {
        if ($surface === 'store') {
            return OnlineStore::query()->where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->first()?->url();
        }
        if ($surface === 'menu') {
            $token = Branch::query()->where('establishment_id', $est->id)->where('is_active', true)->whereNotNull('menu_token')
                ->whereHas('activity', fn ($q) => $q->where('mode', 'restaurant')->where('is_active', true))->orderBy('id')->first()?->menuKey();

            return $token ? StoreDomain::route('branch.menu', $token, true, $est) : null;
        }

        return null;
    }

    public function update(Request $request): RedirectResponse
    {
        $surface = $this->surface($request);
        if ($surface !== 'main') {
            $mode = $request->validate(['mode' => ['required', Rule::in(CustomTheme::SURFACE_MODES)]])['mode'];
            if ($mode !== 'custom') {
                return $this->saveSurface($request, $surface, $mode === 'default' ? 'default' : null, __('حُفظ تخصيص المظهر.'));
            }
        }
        $color = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $rules = $names = [];
        foreach (['light' => __('الفاتح'), 'dark' => __('الداكن')] as $mode => $modeLabel) {
            foreach (CustomTheme::tokenLabels() as $key => [$label]) {
                $rules["$mode.$key"] = in_array($key, CustomTheme::REQUIRED, true) ? ['required', ...array_slice($color, 1)] : $color;
                $names["$mode.$key"] = "$label ($modeLabel)";
            }
        }
        $data = $request->validate($rules + [
            'font' => ['required', Rule::in(array_keys(CustomTheme::FONTS))],
            'css' => ['nullable', 'string', 'max:'.CustomTheme::MAX_CSS, function ($attr, $value, $fail) {
                foreach (CustomTheme::violations((string) $value) as $e) {
                    $fail($e);
                }
            }],
        ], [], $names + ['font' => __('الخط'), 'css' => __('CSS المتقدم')]);

        return $this->save($request, CustomTheme::clean($data + ['css' => '']), __('حُفظ تخصيص المظهر.'), $surface);
    }

    /** المعاينة الحية: الرموز الفعلية وCSS الرموز وتحذيرات التباين للقيم الحالية في النموذج (بلا حفظ) */
    public function preview(Request $request): JsonResponse
    {
        return response()->json(CustomTheme::preview($request->only('light', 'dark', 'font')));
    }

    /** تنزيل القالب المحفوظ ملف JSON موثّقًا */
    public function export(Request $request): Response
    {
        $est = $request->user()->establishment;
        $surface = $this->surface($request);
        $name = $est->displayBrand();
        $json = json_encode(CustomTheme::export(CustomTheme::settingsFor($est, $surface), $name), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file = 'theme-'.(Str::slug($name) ?: 'store').($surface === 'main' ? '' : '-'.$surface).'.json';

        return response($json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$file.'"']);
    }

    /** استيراد قالب من ملف أو نص ملصوق، بتحقق صارم، ثم الحفظ */
    public function import(Request $request): RedirectResponse
    {
        $surface = $this->surface($request);
        $request->validate([
            'file' => ['nullable', 'file', 'max:64', 'required_without:json'],
            'json' => ['nullable', 'string', 'max:65536', 'required_without:file'],
        ], ['required_without' => __('اختر ملف القالب أو الصق نصه.')], ['file' => __('ملف القالب'), 'json' => __('نص القالب')]);

        [$theme, $errors] = CustomTheme::import($request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : (string) $request->input('json'));
        if ($errors) {
            return back()->withInput($request->only('json'))->withErrors(['import' => $errors]);
        }

        return $this->save($request, $theme, __('استُورد القالب وحُفظ.'), $surface);
    }

    /** لوحة التحكم: حذف التخصيص كله. واجهة العميل: تعود «مثل لوحة التحكم» */
    public function reset(Request $request): RedirectResponse
    {
        $surface = $this->surface($request);
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        unset($settings[CustomTheme::key($surface)]);
        $est->update(['settings' => $settings]);
        $this->pushBranding($est);

        return to_route('appearance.index', $this->tab($surface))->with('status', $surface === 'main' ? __('أُعيد المظهر الافتراضي.') : __('صار مظهرها مثل لوحة التحكم.'));
    }

    /** لون زر الدفع في ورقة لفين من مظهر المتجر (TAS-3193): يُرسل بعد الرد إن تغيّر، وللمسجّلة لدى لفين فقط */
    private function pushBranding(Establishment $est): void
    {
        defer(fn () => app(Merchants::class)->syncBranding($est->fresh()));
    }

    /** الواجهة المطلوبة (?surface= أو حقل surface)، و404 لواجهة إضافتها غير مفعّلة */
    private function surface(Request $request): string
    {
        $surface = (string) $request->input('surface', $request->query('surface', 'main'));
        abort_unless(in_array($surface, CustomTheme::surfaces($request->user()->establishment), true), 404);

        return $surface;
    }

    private function tab(string $surface): array
    {
        return $surface === 'main' ? [] : ['surface' => $surface];
    }

    /** مظهر واجهة عميل: null = مثل لوحة التحكم، و'default' = الافتراضي، أو قالب خاص */
    private function saveSurface(Request $request, string $surface, array|string|null $value, string $message): RedirectResponse
    {
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        if ($value === null) {
            unset($settings[CustomTheme::key($surface)]);
        } else {
            $settings[CustomTheme::key($surface)] = $value;
        }
        $est->update(['settings' => $settings]);
        $this->pushBranding($est);

        return to_route('appearance.index', $this->tab($surface))->with('status', $message);
    }

    private function save(Request $request, array $theme, string $message, string $surface = 'main'): RedirectResponse
    {
        $theme['css'] = str_replace("\r\n", "\n", trim($theme['css']));
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        // المطابق للافتراضي بالكامل لا يُحفظ، فلا يُحقن شيء (وفي واجهة العميل يُحفظ «الافتراضي» صراحة لئلا يرث لوحة التحكم)
        if (CustomTheme::isDefault($theme) && $surface === 'main') {
            unset($settings['theme']);
        } elseif (CustomTheme::isDefault($theme)) {
            $settings[CustomTheme::key($surface)] = 'default';
        } else {
            $settings[CustomTheme::key($surface)] = $theme;
        }
        $est->update(['settings' => $settings]);
        $this->pushBranding($est);

        $back = to_route('appearance.index', $this->tab($surface))->with('status', $message);
        $weak = CustomTheme::warnings($theme);

        return $weak ? $back->with('warning', __('بعض الألوان ضعيفة التباين وقد تصعب قراءتها:').' '.implode(' ', $weak)) : $back;
    }
}
