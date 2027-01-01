<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Invoice;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\RestaurantOrder;
use App\Support\OrderLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة، من نقطة البيع والمطبخ وصفحة الطلب، وإعدادها في «أقسام المطبخ» */
class OrderLabelController extends Controller
{
    public function order(Request $request, RestaurantOrder $order): View
    {
        $u = $request->user();
        abort_unless(($u->can('sell') || $u->can('kitchen')) && $order->establishment_id === $u->establishment_id && $u->canAccessBranch($order->branch_id), 404);
        $station = $request->query('station');
        $station = $station === 'main' ? 'main' : (ctype_digit((string) $station) ? (int) $station : null);

        // ملصقات إرسال واحد (?seq=): الإضافة اللاحقة من نقطة البيع بأرقامها الأخيرة
        if (ctype_digit((string) $request->query('seq'))) {
            return $this->page($request, OrderLabels::forTickets($order, $order->tickets()->where('seq', (int) $request->query('seq'))->get()));
        }

        return $this->page($request, OrderLabels::forOrder($order, $station));
    }

    public function ticket(Request $request, KitchenTicket $ticket): View
    {
        $u = $request->user();
        abort_unless(($u->can('sell') || $u->can('kitchen')) && $ticket->establishment_id === $u->establishment_id && $u->canAccessBranch($ticket->branch_id), 404);

        return $this->page($request, OrderLabels::forTicket($ticket->load('order')));
    }

    public function invoice(Request $request, Invoice $invoice): View
    {
        $u = $request->user();
        abort_unless($invoice->establishment_id === $u->establishment_id && $u->canAccessBranch($invoice->branch_id), 404);

        return $this->page($request, OrderLabels::forInvoice($invoice));
    }

    public function online(Request $request, OnlineOrder $order): View
    {
        $u = $request->user();
        abort_unless($u->can('sell') && $order->establishment_id === $u->establishment_id && $u->canAccessBranch($order->branch_id), 403);

        return $this->page($request, OrderLabels::forOnline($order));
    }

    /** معاينة الإعدادات: طلب نموذجي بثلاثة أكواب وعلبة */
    public function preview(Request $request): View
    {
        return $this->page($request, OrderLabels::sample($request->user()->establishment), true);
    }

    public function update(Request $request): RedirectResponse
    {
        $est = $request->user()->establishment;
        $data = $request->validate([
            'on' => ['nullable', 'boolean'], 'size' => ['required', Rule::in(array_keys(OrderLabels::SIZES))],
            'pos_auto' => ['nullable', 'boolean'], 'kitchen_auto' => ['nullable', 'boolean'], 'seal' => ['nullable', 'boolean'], 'logo' => ['nullable', 'boolean'],
            'packaging' => ['nullable', 'array'], 'packaging.*' => ['nullable', Rule::in(array_keys(OrderLabels::PACKS))],
        ]);
        $est->update(['settings' => array_merge($est->settings ?? [], ['order_labels' => [
            'on' => (bool) ($data['on'] ?? false), 'size' => $data['size'], 'pos_auto' => (bool) ($data['pos_auto'] ?? false),
            'kitchen_auto' => (bool) ($data['kitchen_auto'] ?? false), 'seal' => (bool) ($data['seal'] ?? false), 'logo' => (bool) ($data['logo'] ?? false),
        ]])]);
        foreach ($data['packaging'] ?? [] as $id => $pack) {
            Category::query()->where('establishment_id', $est->id)->whereKey((int) $id)->update(['packaging' => $pack ?: null]);
        }
        OrderLabels::forget();

        return back()->with('status', __('حُفظت إعدادات ملصقات الطلب.'));
    }

    private function page(Request $request, array $data, bool $preview = false): View
    {
        $size = $request->query('size');

        return view('restaurant.labels', array_merge($data, ['preview' => $preview, 'size' => isset(OrderLabels::SIZES[$size]) ? $size : $data['size']]));
    }
}
