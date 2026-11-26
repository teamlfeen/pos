<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __invoke(Request $request): View
    {
        $est = $request->user()->establishment;
        $search = trim((string) $request->query('q'));

        $products = Product::with(['category', 'barcodes', 'locations.branch'])
            ->where('establishment_id', $est->id)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', $search)
                ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', $search))))
            ->orderBy('name')
            ->paginate(20)->withQueryString();

        return view('products', [
            'products' => $products,
            'locations' => $est->locations()->with('branch')->orderBy('branch_id')->get(),
            'search' => $search,
        ]);
    }
}
