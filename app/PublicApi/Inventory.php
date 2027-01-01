<?php

namespace App\PublicApi;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * الفروع والمواقع والصناديق والمخزون في الواجهة البرمجية العامة (TAS-3371، المرحلة 2).
 * الرصيد لكل صنف في كل موقع (stock_levels)، والتعديل حركة «تعديل يدوي» كما في الجرد من صفحة الصنف.
 */
class Inventory
{
    public function __construct(private Establishment $est) {}

    public function branches()
    {
        return Branch::query()->where('branches.establishment_id', $this->est->id);
    }

    public function locations()
    {
        return Location::query()->whereIn('locations.branch_id', $this->branches()->select('id'));
    }

    public function registers()
    {
        return CashRegister::query()->whereIn('cash_registers.branch_id', $this->branches()->select('id'));
    }

    public function branch(Branch $b): array
    {
        return ['id' => $b->public_id, 'object' => 'branch', 'code' => $b->code, 'name' => $b->name, 'name_en' => $b->name_en,
            'address' => $b->address, 'phone' => $b->phone, 'active' => (bool) $b->is_active];
    }

    public function location(Location $l): array
    {
        $l->loadMissing('branch:id,public_id');

        return ['id' => $l->public_id, 'object' => 'location', 'branch' => $l->branch?->public_id, 'code' => $l->code, 'name' => $l->name,
            'type' => $l->type, 'sellable' => (bool) $l->is_sellable, 'active' => (bool) $l->is_active];
    }

    public function register(CashRegister $r): array
    {
        $r->loadMissing('branch:id,public_id', 'openSession');

        return ['id' => $r->public_id, 'object' => 'register', 'branch' => $r->branch?->public_id, 'name' => $r->name,
            'active' => (bool) $r->is_active, 'session_open' => (bool) $r->openSession];
    }

    public function findLocation(string $id, string $param = 'location'): Location
    {
        return $this->locations()->where('public_id', $id)->first()
            ?? throw new ApiError(404, 'invalid_request_error', 'resource_missing', __('الموقع غير موجود.'), $param);
    }

    public function findRegister(string $id, string $param = 'register'): CashRegister
    {
        return $this->registers()->where('public_id', $id)->first()
            ?? throw new ApiError(404, 'invalid_request_error', 'resource_missing', __('الصندوق غير موجود.'), $param);
    }

    /** رصيد الصنف في كل مواقع المنشأة (أو في موقع واحد) */
    public function stock(Product $p, ?Location $only = null): array
    {
        $levels = DB::table('stock_levels')->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->where('stock_levels.product_id', $p->id)->whereIn('locations.branch_id', $this->branches()->select('id'))
            ->when($only, fn ($q) => $q->where('locations.id', $only->id))
            ->orderBy('locations.id')->get(['locations.public_id', 'stock_levels.quantity', 'stock_levels.reorder_level', 'stock_levels.updated_at']);

        return ['object' => 'stock', 'product' => $p->public_id, 'sku' => $p->sku, 'stocked' => $p->isStocked(),
            'quantity' => (float) $levels->sum('quantity'),
            'levels' => $levels->map(fn ($l) => ['location' => $l->public_id, 'quantity' => (float) $l->quantity, 'reorder_level' => (float) $l->reorder_level,
                'updated_at' => $l->updated_at ? Carbon::parse($l->updated_at)->toIso8601ZuluString() : null])->values()->all()];
    }

    /**
     * تعديل رصيد صنف في موقع: quantity = الكمية الفعلية (جرد)، أو change = فرق موجب أو سالب. reorder_level اختياري.
     * الصنف الخدمي والأب ذو المتغيرات لا رصيد لهما.
     */
    public function adjust(array $in, Catalog $catalog, User $actor): array
    {
        $d = Validator::make($in, [
            'product' => ['required', 'string', 'max:40'], 'location' => ['required', 'string', 'max:40'],
            'quantity' => ['required_without:change', 'prohibits:change', 'numeric', 'min:0', 'max:10000000'],
            'change' => ['required_without:quantity', 'numeric', 'not_in:0', 'min:-10000000', 'max:10000000'],
            'reorder_level' => ['sometimes', 'numeric', 'min:0', 'max:10000000'], 'note' => ['nullable', 'string', 'max:255'],
        ])->validate();
        $p = $catalog->findProduct($d['product']);
        if ($p->has_variants || ! $p->isStocked()) {
            throw new ApiError(422, 'invalid_request_error', 'product_not_stocked', $p->has_variants
                ? __('الرصيد على المتغيرات: عدّل رصيد كل متغير.') : __('الصنف خدمة بلا رصيد مخزون.'), 'product');
        }
        $loc = $this->findLocation($d['location']);

        DB::transaction(function () use ($d, $p, $loc, $actor) {
            $current = (float) DB::table('stock_levels')->where(['location_id' => $loc->id, 'product_id' => $p->id])->lockForUpdate()->value('quantity');
            $delta = isset($d['quantity']) ? (float) $d['quantity'] - $current : (float) $d['change'];
            if ($current + $delta < -0.0001) {
                throw new ApiError(422, 'invalid_request_error', 'insufficient_stock', __('الرصيد :available فقط، فلا يُخصم :change.', ['available' => $current, 'change' => abs($delta)]), 'change');
            }
            app(StockService::class)->move($loc->id, $p, $delta, 'adjustment', null, $actor, null, true);
            if (isset($d['reorder_level'])) {
                DB::table('stock_levels')->updateOrInsert(['location_id' => $loc->id, 'product_id' => $p->id], ['reorder_level' => $d['reorder_level'], 'updated_at' => now()]);
            }
        });

        return $this->stock($p->fresh(), $loc);
    }
}
