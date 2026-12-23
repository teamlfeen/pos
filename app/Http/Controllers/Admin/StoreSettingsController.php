<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Platform\ActivityAccess;
use App\Services\BranchChannels;
use App\Support\ActivityCatalog;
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
            'access' => ActivityAccess::defaults(),
            'channelsMode' => BranchChannels::platformMode(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['reserve' => ['required', Rule::in(['merchant', ...array_keys(OnlineStore::RESERVE_ON)])]]);
        PlatformSetting::put('online_reserve', $data['reserve'] === 'merchant' ? null : ['lock' => $data['reserve']]);

        return back()->with('status', $data['reserve'] === 'merchant' ? __('يختار كل تاجر وقت حجز الكمية من إعدادات متجره.') : __('ثُبّت وقت حجز الكمية لكل المتاجر وأُخفي الخيار عن التجار.'));
    }

    /** فئات النشاط للمنشأة الجديدة قبل التوثيق (TAS-2972): مفتوحة، أو مقفلة على فئة نشاطها المختار ومعها فئات تختارها المنصة */
    public function activityAccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locked' => ['required', 'boolean'],
            'sectors' => ['array'],
            'sectors.*' => [Rule::in(array_keys(ActivityCatalog::SECTORS))],
            'freeze' => ['sometimes', 'boolean'],
        ]);
        ActivityAccess::saveDefaults((bool) $data['locked'], $data['sectors'] ?? [], isset($data['freeze']) ? (bool) $data['freeze'] : null);

        return redirect()->to(route('admin.store-settings.edit').'#activity-access')->with('status', $data['locked']
            ? __('المنشآت الجديدة تبدأ مقفلة على فئة نشاطها المختار والفئات المحددة، حتى تضبطها المنصة بعد التوثيق.') : __('المنشآت الجديدة تبدأ بكل فئات النشاط مفتوحة.'));
    }

    /**
     * قنوات الفرع لكل المنشآت (TAS-3866): يجمع الفرع المحل والمتجر والمنيو، أو قناة واحدة لكل فرع.
     * يسري على ما يُضاف أو يُعدَّل من قنوات بعده، والمنشأة المثبّت لها غيره من ضوابطها تبقى عليه.
     */
    public function branchChannels(Request $request): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::in(array_keys(BranchChannels::MODES))]]);
        BranchChannels::savePlatformMode($data['mode']);

        return redirect()->to(route('admin.store-settings.edit').'#branch-channels')->with('status', $data['mode'] === 'single'
            ? __('كل فرع جديد أو معدَّل بقناة بيع واحدة، والقناة الأخرى فرع مستقل.') : __('يجمع الفرع أكثر من قناة بيع: محل ومتجر إلكتروني ومنيو إلكتروني.'));
    }
}
