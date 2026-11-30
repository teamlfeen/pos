<?php

namespace App\Http\Controllers;

use App\Support\CustomTheme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** تخصيص مظهر المنشأة (TAS-2724): الألوان والخط للفاتح والداكن، وCSS متقدم منقّى في الخادم */
class AppearanceController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('settings.appearance', ['theme' => CustomTheme::settings($est), 'customized' => ! empty($est->settings['theme'])]);
    }

    public function update(Request $request): RedirectResponse
    {
        $color = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate([
            'light.primary' => $color, 'light.background' => $color,
            'dark.primary' => $color, 'dark.background' => $color,
            'font' => ['required', Rule::in(array_keys(CustomTheme::FONTS))],
            'css' => ['nullable', 'string', 'max:'.CustomTheme::MAX_CSS, function ($attr, $value, $fail) {
                foreach (CustomTheme::violations((string) $value) as $e) {
                    $fail($e);
                }
            }],
        ], [], [
            'light.primary' => __('اللون الأساسي (الفاتح)'), 'light.background' => __('لون الخلفية (الفاتح)'),
            'dark.primary' => __('اللون الأساسي (الداكن)'), 'dark.background' => __('لون الخلفية (الداكن)'),
            'font' => __('الخط'), 'css' => __('CSS المتقدم'),
        ]);

        $theme = ['font' => $data['font'], 'css' => str_replace("\r\n", "\n", trim((string) ($data['css'] ?? '')))];
        foreach (CustomTheme::DEFAULTS as $mode => $colors) {
            foreach ($colors as $key => $default) {
                $theme[$mode][$key] = strtolower($data[$mode][$key]);
            }
        }
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        // المطابق للافتراضي بالكامل لا يُحفظ، فلا يُحقن شيء
        $isDefault = $theme['font'] === 'cairo' && $theme['css'] === '' && array_intersect_key($theme, CustomTheme::DEFAULTS) === CustomTheme::DEFAULTS;
        if ($isDefault) {
            unset($settings['theme']);
        } else {
            $settings['theme'] = $theme;
        }
        $est->update(['settings' => $settings]);

        $weak = collect(['light' => __('الفاتح'), 'dark' => __('الداكن')])
            ->filter(fn ($label, $mode) => CustomTheme::contrast($theme[$mode]['primary'], $theme[$mode]['background']) < 3)->values();
        $back = back()->with('status', __('حُفظ تخصيص المظهر.'));

        return $weak->isEmpty() ? $back : $back->with('warning', __('اللون الأساسي قريب من لون الخلفية في الوضع :modes، فقد تصعب قراءة الأزرار.', ['modes' => $weak->implode(' و')]));
    }

    public function reset(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        unset($settings['theme']);
        $est->update(['settings' => $settings]);

        return back()->with('status', __('أُعيد المظهر الافتراضي.'));
    }
}
