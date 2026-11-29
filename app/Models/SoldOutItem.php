<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** صنف نفد في الفرع حتى نهاية اليوم: لا يُطلب من جديد، وما طُلب قبله يُدفع عاديًا */
class SoldOutItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['until' => 'datetime'];
    }

    /** @return list<int> الأصناف النافدة الآن في الفرع */
    public static function ids(int $branchId): array
    {
        return self::query()->where('branch_id', $branchId)->where('until', '>', now())->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function mark(Branch $branch, int $productId, bool $out, ?User $user = null): void
    {
        if (! $out) {
            self::query()->where(['branch_id' => $branch->id, 'product_id' => $productId])->delete();

            return;
        }
        self::query()->updateOrCreate(['branch_id' => $branch->id, 'product_id' => $productId], [
            'establishment_id' => $branch->establishment_id, 'user_id' => $user?->id,
            'until' => Carbon::now(config('app.display_timezone'))->endOfDay()->tz(config('app.timezone')),
        ]);
    }
}
