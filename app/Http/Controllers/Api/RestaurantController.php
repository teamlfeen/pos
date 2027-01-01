<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\RestaurantController as PosRestaurantController;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Services\Modifiers;
use App\Services\RestaurantOrders;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * وضع النادل في التطبيق: خريطة الطاولات والطلبات المفتوحة، وفتح طلب طاولة أو تعديله وإرساله للمطبخ (الفرق فقط)، وإلغاؤه.
 * الطلب نفسه الذي تفتحه نقطة البيع من «الطاولات»، والدفع يبقى على الصندوق. النادل لا يحدد السعر ولا الخصم: الإجمالي تقديري بسعر الفرع.
 */
class RestaurantController extends PosRestaurantController
{
    /** طلب النادل: في الإرسال اليدوي والطباعة الواحدة ينتظر أن يرسله الكاشير (TAS-2969) */
    protected bool $cashier = false;

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('sell'), 403);
        $register = $this->register($request, $request->integer('register_id'));
        if (! RestaurantOrders::on($register)) {
            return response()->json(['data' => ['enabled' => false, 'tables' => [], 'orders' => []]]);
        }
        $request->merge(['register' => $register->id]);

        return response()->json(['data' => ['enabled' => true] + $this->orders($request)->getData(true)]);
    }

    public function show(Request $request, RestaurantOrder $order): JsonResponse
    {
        abort_unless($request->user()->can('sell') && $order->establishment_id === $request->user()->establishment_id && $request->user()->canAccessBranch($order->branch_id), 404);
        $order->load('diningTable:id,public_id,name,open_seating', 'user:id,public_id,name', 'party:id,public_id,name');

        return response()->json(['order' => self::payload($order)]);
    }

    protected function validated(Request $request): array
    {
        $data = parent::validated($request);
        $register = $this->register($request, (int) $data['cash_register_id']);
        abort_unless(RestaurantOrders::on($register), 422, __('وضع المطعم غير مفعّل في فرع هذا الصندوق.'));
        $products = Product::with('units', 'branchPrices', 'modifierGroups')->where('establishment_id', $register->branch->establishment_id)
            ->whereIn('id', array_column($data['items'], 'product_id'))->get()->keyBy('id');
        $total = 0;
        foreach ($data['items'] as $k => $l) {
            unset($data['items'][$k]['price'], $data['items'][$k]['discount']);
            $p = $products[(int) $l['product_id']] ?? null;
            if ($p) {
                $unit = ! empty($l['unit_id']) ? $p->units->firstWhere('id', (int) $l['unit_id']) : null;
                $mods = Modifiers::resolve($p, array_key_exists('modifiers', $l) ? (array) ($l['modifiers'] ?? []) : null);
                $total += (float) $l['quantity'] * ($p->salePrice($unit, (int) $register->branch_id) + Modifiers::extra($mods));
            }
        }
        $data['total'] = round($total, 2);

        return $data;
    }
}
