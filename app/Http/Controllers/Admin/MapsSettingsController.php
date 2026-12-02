<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\LocateBranch;
use App\Models\Branch;
use App\Models\PlatformSetting;
use App\Support\GoogleMaps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/** خرائط Google (TAS-2777): مفتاح Maps JavaScript API لخريطة الفروع في المتاجر، مشفّرًا، وتحديد مواقع الفروع الناقصة */
class MapsSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.maps', [
            'hasKey' => GoogleMaps::enabled(),
            'hasNational' => \App\Support\SplAddress::enabled(),
            'located' => Branch::where('is_active', true)->whereNotNull('lat')->count(),
            'missing' => Branch::where('is_active', true)->whereNull('lat')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // مفتاح العنوان الوطني (سُبل) مستقل عن مفتاح Google
        if ($request->has('national_key') || $request->boolean('remove_national')) {
            $data = $request->validate(['national_key' => ['nullable', 'required_unless:remove_national,1', 'string', 'regex:/^[A-Za-z0-9_\-]{16,100}$/']], ['national_key.regex' => __('المفتاح حروف إنجليزية وأرقام فقط.')], ['national_key' => __('مفتاح العنوان الوطني')]);
            PlatformSetting::put('maps', ['national_key' => $request->boolean('remove_national') ? null : Crypt::encryptString(trim($data['national_key']))] + PlatformSetting::get('maps'));

            return back()->with('status', $request->boolean('remove_national') ? __('أُزيل مفتاح العنوان الوطني.') : __('حُفظ مفتاح العنوان الوطني، وصار العنوان المختصر والرقم الإضافي يُعبّآن من موقع العميل.'));
        }
        if ($request->boolean('remove')) {
            PlatformSetting::put('maps', array_filter(['national_key' => PlatformSetting::get('maps')['national_key'] ?? null]) ?: null);

            return back()->with('status', __('أُزيل مفتاح الخرائط، وعادت المتاجر إلى روابط الاتجاهات.'));
        }
        $data = $request->validate(['key' => ['required', 'string', 'regex:/^[A-Za-z0-9_\-]{20,100}$/']], ['key.regex' => __('المفتاح حروف إنجليزية وأرقام فقط، ويبدأ عادةً بـ AIza.')], ['key' => __('مفتاح Google Maps')]);
        PlatformSetting::put('maps', ['key' => Crypt::encryptString(trim($data['key']))] + PlatformSetting::get('maps'));

        return back()->with('status', __('حُفظ مفتاح الخرائط، وصارت خريطة الفروع تظهر في المتاجر.'));
    }

    /** يحدد مواقع الفروع التي ليس لها إحداثيات (الروابط المختصرة والعنوان الوطني) في الطابور */
    public function locate(): RedirectResponse
    {
        $ids = Branch::where('is_active', true)->whereNull('lat')->where(fn ($q) => $q->whereNotNull('map_url')->orWhereNotNull('address'))->pluck('id');
        $ids->each(fn ($id) => LocateBranch::dispatch($id));

        return back()->with('status', __('بدأ تحديد مواقع :n فرعًا. حدّث الصفحة بعد دقيقة.', ['n' => $ids->count()]));
    }
}
