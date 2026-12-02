<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AddonPrice;
use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** أسعار الإضافات: صفر = ضمن الاشتراك، وسعر شهري أو سنوي = إضافة مدفوعة يشترك فيها المتجر ويدفعها إلكترونيًا */
class AddonPriceController extends Controller
{
    public function index(): View
    {
        return view('admin.addons', ['addons' => Addons::catalog(), 'prices' => AddonPrice::query()->get()->keyBy('addon_key')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'prices.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ], [], ['prices.*.monthly' => __('السعر الشهري'), 'prices.*.yearly' => __('السعر السنوي')]);
        foreach ($data['prices'] ?? [] as $key => $p) {
            if (! isset(Addons::catalog()[$key])) {
                continue;
            }
            AddonPrice::query()->updateOrCreate(['addon_key' => $key], ['price_monthly' => (float) ($p['monthly'] ?? 0), 'price_yearly' => (float) ($p['yearly'] ?? 0)]);
        }

        \Illuminate\Support\Once::flush(); // Addons::prices محفوظة لهذا الطلب

        return back()->with('status', __('حُفظت أسعار الإضافات.'));
    }
}
