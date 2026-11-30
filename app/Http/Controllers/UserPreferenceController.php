<?php

namespace App\Http\Controllers;

use App\Support\Locales;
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
        abort_unless($path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        // ?theme=mono: نسخة أسود على شفاف لملصقات الباركود (LabelTemplates::monoLogo)
        if (request()->query('theme') === 'mono') {
            $png = \App\Support\LabelTemplates::monoLogo($path);
            abort_unless($png, 404);

            return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
        }

        // ?theme=light|dark: أيقونة التبويب المناسبة لوضع المتصفح (تُبنى مرة لكل شعار وتُحفظ)
        $theme = request()->query('theme');
        if (in_array($theme, ['light', 'dark'], true)) {
            $png = \Illuminate\Support\Facades\Cache::rememberForever('tab-icon:'.md5($path).':'.$theme, fn () => base64_encode(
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
