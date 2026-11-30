<?php

namespace App\Http\Controllers;

use App\Support\CustomTheme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** تخصيص مظهر المنشأة (TAS-2724، TAS-2732): رموز الألوان للفاتح والداكن، والقوالب الجاهزة، والتصدير والاستيراد بـ JSON، والخط، وCSS متقدم منقّى */
class AppearanceController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;
        $theme = CustomTheme::settings($est);

        return view('settings.appearance', [
            'theme' => $theme,
            'resolved' => ['light' => CustomTheme::resolve($theme['light'], 'light'), 'dark' => CustomTheme::resolve($theme['dark'], 'dark')],
            'customized' => ! empty($est->settings['theme']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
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

        return $this->save($request, CustomTheme::clean($data + ['css' => '']), __('حُفظ تخصيص المظهر.'));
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
        $name = $est->brand_name ?: $est->name;
        $json = json_encode(CustomTheme::export(CustomTheme::settings($est), $name), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file = 'theme-'.(Str::slug($name) ?: 'store').'.json';

        return response($json, 200, ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$file.'"']);
    }

    /** استيراد قالب من ملف أو نص ملصوق، بتحقق صارم، ثم الحفظ */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['nullable', 'file', 'max:64', 'required_without:json'],
            'json' => ['nullable', 'string', 'max:65536', 'required_without:file'],
        ], ['required_without' => __('اختر ملف القالب أو الصق نصه.')], ['file' => __('ملف القالب'), 'json' => __('نص القالب')]);

        [$theme, $errors] = CustomTheme::import($request->hasFile('file') ? (string) file_get_contents($request->file('file')->getRealPath()) : (string) $request->input('json'));
        if ($errors) {
            return back()->withInput($request->only('json'))->withErrors(['import' => $errors]);
        }

        return $this->save($request, $theme, __('استُورد القالب وحُفظ.'));
    }

    public function reset(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        unset($settings['theme']);
        $est->update(['settings' => $settings]);

        return back()->with('status', __('أُعيد المظهر الافتراضي.'));
    }

    private function save(Request $request, array $theme, string $message): RedirectResponse
    {
        $theme['css'] = str_replace("\r\n", "\n", trim($theme['css']));
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        // المطابق للافتراضي بالكامل لا يُحفظ، فلا يُحقن شيء
        if (CustomTheme::isDefault($theme)) {
            unset($settings['theme']);
        } else {
            $settings['theme'] = $theme;
        }
        $est->update(['settings' => $settings]);

        $back = to_route('appearance.index')->with('status', $message);
        $weak = CustomTheme::warnings($theme);

        return $weak ? $back->with('warning', __('بعض الألوان ضعيفة التباين وقد تصعب قراءتها:').' '.implode(' ', $weak)) : $back;
    }
}
