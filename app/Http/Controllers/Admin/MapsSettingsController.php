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
            'located' => Branch::where('is_active', true)->whereNotNull('lat')->count(),
            'missing' => Branch::where('is_active', true)->whereNull('lat')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        if ($request->boolean('remove')) {
            PlatformSetting::put('maps', null);

            return back()->with('status', 'أُزيل مفتاح الخرائط، وعادت المتاجر إلى روابط الاتجاهات.');
        }
        $data = $request->validate(['key' => ['required', 'string', 'regex:/^[A-Za-z0-9_\-]{20,100}$/']], ['key.regex' => 'المفتاح حروف إنجليزية وأرقام فقط، ويبدأ عادةً بـ AIza.'], ['key' => 'مفتاح Google Maps']);
        PlatformSetting::put('maps', ['key' => Crypt::encryptString(trim($data['key']))]);

        return back()->with('status', 'حُفظ مفتاح الخرائط، وصارت خريطة الفروع تظهر في المتاجر.');
    }

    /** يحدد مواقع الفروع التي ليس لها إحداثيات (الروابط المختصرة والعنوان الوطني) في الطابور */
    public function locate(): RedirectResponse
    {
        $ids = Branch::where('is_active', true)->whereNull('lat')->where(fn ($q) => $q->whereNotNull('map_url')->orWhereNotNull('address'))->pluck('id');
        $ids->each(fn ($id) => LocateBranch::dispatch($id));

        return back()->with('status', 'بدأ تحديد مواقع '.$ids->count().' فرعًا. حدّث الصفحة بعد دقيقة.');
    }
}
