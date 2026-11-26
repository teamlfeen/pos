<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** تحويل مباشر بين موقعين: يخرج من المصدر ويدخل الوجهة في نفس العملية */
class StockTransferService
{
    public function __construct(private readonly StockService $stock) {}

    public function transfer(array $data, User $user): StockTransfer
    {
        $estId = $user->establishment_id;
        $scope = fn ($q) => $q->where('establishment_id', $estId);
        $from = Location::whereHas('branch', $scope)->findOrFail($data['from_location_id']);
        $to = Location::whereHas('branch', $scope)->findOrFail($data['to_location_id']);
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to_location_id' => 'اختر موقعاً مختلفاً.']);
        }
        $items = array_values(array_filter($data['items'] ?? [], fn ($i) => (float) ($i['quantity'] ?? 0) > 0));
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'أضف صنفاً واحداً على الأقل.']);
        }
        $products = Product::where('establishment_id', $estId)->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($estId, $from, $to, $items, $products, $user) {
            $transfer = StockTransfer::create([
                'establishment_id' => $estId,
                'number' => DocumentNumber::next($estId, null, 'transfer'),
                'from_location_id' => $from->id,
                'to_location_id' => $to->id,
                'status' => 'received',
                'items' => $items,
                'created_by' => $user->id,
                'received_by' => $user->id,
                'received_at' => now(),
            ]);
            foreach ($items as $i) {
                $product = $products[$i['product_id']] ?? throw ValidationException::withMessages(['items' => 'صنف غير موجود.']);
                $this->stock->move($from->id, $product, -(float) $i['quantity'], 'transfer_out', $transfer, $user);
                $this->stock->move($to->id, $product, (float) $i['quantity'], 'transfer_in', $transfer, $user);
            }

            return $transfer;
        });
    }
}
