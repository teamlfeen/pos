<?php

namespace App\Http\Controllers\PublicApi;

use App\PublicApi\Cursor;
use App\PublicApi\Inventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** الفروع والمواقع والصناديق والمخزون (TAS-3371، المرحلة 2) */
class InventoryController extends Controller
{
    private function inventory(Request $request): Inventory
    {
        return new Inventory($this->est($request));
    }

    public function branches(Request $request): JsonResponse
    {
        $inv = $this->inventory($request);

        return $this->json(Cursor::page($inv->branches(), $request, fn ($b) => $inv->branch($b)));
    }

    public function locations(Request $request): JsonResponse
    {
        $inv = $this->inventory($request);
        $f = Validator::make($request->query(), ['branch' => ['nullable', 'string', 'max:40']])->validate();
        $q = $inv->locations()->when(filled($f['branch'] ?? null), fn ($q) => $q->whereIn('locations.branch_id', $inv->branches()->where('public_id', $f['branch'])->select('id')));

        return $this->json(Cursor::page($q, $request, fn ($l) => $inv->location($l)));
    }

    public function registers(Request $request): JsonResponse
    {
        $inv = $this->inventory($request);

        return $this->json(Cursor::page($inv->registers(), $request, fn ($r) => $inv->register($r)));
    }

    /** أرصدة الأصناف المخزنية: ?location= لموقع واحد، و?updated_since= لما تغيّر رصيده بعد وقت (للمزامنة) */
    public function index(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), ['location' => ['nullable', 'string', 'max:40'], 'product' => ['nullable', 'string', 'max:40'], 'updated_since' => ['nullable', 'date']])->validate();
        $inv = $this->inventory($request);
        $cat = $this->catalog($request);
        $loc = filled($f['location'] ?? null) ? $inv->findLocation($f['location']) : null;
        $q = $cat->products()->where('products.type', 'stock')->where('products.has_variants', false)
            ->when(filled($f['product'] ?? null), fn ($q) => $q->where('products.public_id', $f['product']))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->whereIn('products.id', DB::table('stock_levels')
                ->where('updated_at', '>=', Carbon::parse($f['updated_since'])->tz(config('app.timezone')))->when($loc, fn ($s) => $s->where('location_id', $loc->id))->select('product_id')));

        return $this->json(Cursor::page($q, $request, fn ($p) => $inv->stock($p, $loc)));
    }

    public function show(Request $request, string $product): JsonResponse
    {
        return $this->json($this->inventory($request)->stock($this->catalog($request)->findProduct($product)));
    }

    public function adjust(Request $request): JsonResponse
    {
        return $this->json($this->inventory($request)->adjust($this->input($request), $this->catalog($request), $this->actor($request)), 201);
    }
}
