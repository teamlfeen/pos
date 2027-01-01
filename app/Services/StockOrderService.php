<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockOrder;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** أوامر المخزون اليدوية. كل حركة تمر على StockService وتُربط بالأمر */
class StockOrderService
{
    public function __construct(private readonly StockService $stock) {}

    public function create(string $type, array $data, User $user): StockOrder
    {
        if (! isset(StockOrder::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => __('نوع الأمر غير معروف.')]);
        }
        $estId = $user->establishment_id;
        $location = Location::whereIn('branch_id', $user->branchIds())->findOrFail($data['location_id']);
        $items = array_values(array_filter($data['items'] ?? [], fn ($i) => ! empty($i['product_id']) && (float) ($i['quantity'] ?? 0) > 0));
        if (! $items) {
            throw ValidationException::withMessages(['items' => __('أضف صنفًا واحدًا على الأقل.')]);
        }
        $products = Product::with('components')->where('establishment_id', $estId)
            ->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        foreach ($items as $i) {
            $p = $products[$i['product_id']] ?? throw ValidationException::withMessages(['items' => __('صنف غير موجود.')]);
            if (! $p->isStocked()) {
                throw ValidationException::withMessages(['items' => __('«:name» خدمة بدون مخزون.', ['name' => $p->name])]);
            }
            if ($type === 'production' && $p->components->isEmpty()) {
                throw ValidationException::withMessages(['items' => __('«:name» ليس له مكونات. عرّف مكوناته من شاشة الأصناف.', ['name' => $p->name])]);
            }
        }
        if ($type === 'waste' && ! isset(StockOrder::WASTE_REASONS[$data['reason'] ?? ''])) {
            throw ValidationException::withMessages(['reason' => __('اختر سبب الإتلاف.')]);
        }

        return DB::transaction(function () use ($type, $data, $user, $estId, $location, $items, $products) {
            $order = StockOrder::create([
                'establishment_id' => $estId,
                'location_id' => $location->id,
                'number' => DocumentNumber::next($estId, null, 'stock_'.$type),
                'type' => $type,
                'reason' => $type === 'waste' ? $data['reason'] : null,
                'items' => [],
                'notes' => $data['notes'] ?? null,
                'user_id' => $user->id,
            ]);
            $lines = [];
            $total = 0;
            foreach ($items as $i) {
                $product = $products[$i['product_id']];
                $qty = (float) $i['quantity'];
                // بالوحدة الكاملة للمُحضَّر المقسَّم (TAS-4024): كيكتان = 16 قطعة في الرصيد، والتكلفة المكتوبة للكيكة تُقسم على القطع
                if ($batch = ($i['unit'] ?? null) === 'batch' && $product->portions) {
                    $qty *= $product->portions;
                    if (isset($i['unit_cost']) && $i['unit_cost'] !== '') {
                        $i['unit_cost'] = (float) $i['unit_cost'] / $product->portions;
                    }
                }
                $line = ['product_id' => $product->id, 'name' => $product->name, 'quantity' => $qty];
                if ($batch) {
                    $line['batch'] = ['quantity' => (float) $i['quantity'], 'unit' => $product->batch_unit, 'portion' => Product::unitLabel($product->unit)];
                }

                if ($type === 'fill') {
                    $cost = isset($i['unit_cost']) && $i['unit_cost'] !== '' ? (float) $i['unit_cost'] : (float) $product->cost;
                    $this->stock->move($location->id, $product, $qty, 'manual_fill', $order, $user, $cost);
                    $this->stock->updateAverageCost($product, $qty, $cost);
                } elseif ($type === 'waste') {
                    $cost = (float) $product->cost;
                    $this->stock->move($location->id, $product, -$qty, 'waste', $order, $user, $cost);
                } else {
                    // الإنتاج: يخصم المكونات بالنسبة، وتكلفة المنتج = مجموع تكلفة المكونات
                    $cost = 0;
                    $line['components'] = [];
                    foreach ($product->components as $c) {
                        // الكمية بلا تقريب من الوصفة الكاملة: 16 قطعة من كيكة وصفتها 1 كجم دقيق لكل 8 = 2 كجم بالضبط
                        $per = $product->perUnit($c);
                        $need = round($qty * $per, 4);
                        $this->stock->move($location->id, $c, -$need, 'production_use', $order, $user);
                        $cost += (float) $c->cost * $per;
                        $line['components'][] = ['product_id' => $c->id, 'name' => $c->name, 'quantity' => $need];
                    }
                    $this->stock->move($location->id, $product, $qty, 'production', $order, $user, $cost);
                    $this->stock->updateAverageCost($product, $qty, $cost);
                }
                $line['unit_cost'] = round($cost, 4);
                $lines[] = $line;
                $total += $qty * $cost;
            }
            $order->update(['items' => $lines, 'total_cost' => round($total, 2)]);

            return $order;
        });
    }
}
