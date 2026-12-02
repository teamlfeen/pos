<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إعدادات المتاجر الإلكترونية على مستوى المنصة (TAS-2879): وقت حجز الكمية، يختاره التاجر أو تثبّته المنصة وتخفيه عنه */
class StoreSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.store-settings', [
            'lock' => OnlineStore::reserveLock(),
            'counts' => OnlineStore::query()->selectRaw('reserve_on, COUNT(*) c')->groupBy('reserve_on')->pluck('c', 'reserve_on'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['reserve' => ['required', Rule::in(['merchant', ...array_keys(OnlineStore::RESERVE_ON)])]]);
        PlatformSetting::put('online_reserve', $data['reserve'] === 'merchant' ? null : ['lock' => $data['reserve']]);

        return back()->with('status', $data['reserve'] === 'merchant' ? __('يختار كل تاجر وقت حجز الكمية من إعدادات متجره.') : __('ثُبّت وقت حجز الكمية لكل المتاجر وأُخفي الخيار عن التجار.'));
    }
}
