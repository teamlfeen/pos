<?php

namespace App\Http\Controllers\PublicApi;

use App\PublicApi\Cursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/** المنتجات (TAS-3371): القائمة بالمؤشر والمرشحات، والعرض، والإنشاء، والتعديل الجزئي. الإيقاف بـ active=false بدل الحذف */
class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $f = Validator::make($request->query(), [
            'category' => ['nullable', 'string', 'max:40'], 'search' => ['nullable', 'string', 'max:100'], 'sku' => ['nullable', 'string', 'max:50'],
            'barcode' => ['nullable', 'string', 'max:64'], 'active' => ['nullable', 'in:true,false,1,0'], 'updated_since' => ['nullable', 'date'],
        ])->validate();
        $cat = $this->catalog($request);
        $q = $cat->products()
            ->when(filled($f['category'] ?? null), fn ($q) => $q->inCategory($cat->findCategory($f['category'])->id, false)) // الأساسي أو الإضافي (TAS-3751)
            ->when(filled($f['search'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$f['search'].'%')->orWhere('name_en', 'like', '%'.$f['search'].'%')))
            ->when(filled($f['sku'] ?? null), fn ($q) => $q->where('sku', $f['sku']))
            ->when(filled($f['barcode'] ?? null), fn ($q) => $q->whereHas('barcodes', fn ($b) => $b->where('barcode', $f['barcode'])))
            ->when(isset($f['active']), fn ($q) => $q->where('is_active', in_array($f['active'], ['true', '1'], true)))
            ->when(filled($f['updated_since'] ?? null), fn ($q) => $q->where('updated_at', '>=', Carbon::parse($f['updated_since'])->tz(config('app.timezone'))));

        return $this->json(Cursor::page($q, $request, fn ($p) => $cat->product($p)));
    }

    public function show(Request $request, string $product): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->product($cat->findProduct($product)));
    }

    public function store(Request $request): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->product($cat->saveProduct($request->json()->all() ?: $request->all())), 201);
    }

    public function update(Request $request, string $product): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->product($cat->saveProduct($request->json()->all() ?: $request->all(), $cat->findProduct($product))));
    }
}
