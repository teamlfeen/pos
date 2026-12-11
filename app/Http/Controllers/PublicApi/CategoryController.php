<?php

namespace App\Http\Controllers\PublicApi;

use App\PublicApi\Cursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** التصنيفات (TAS-3371): القائمة والعرض والإنشاء والتعديل، والحذف للتصنيف الفارغ فقط */
class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json(Cursor::page($cat->categories(), $request, fn ($c) => $cat->category($c)));
    }

    public function show(Request $request, string $category): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->category($cat->findCategory($category)));
    }

    public function store(Request $request): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->category($cat->saveCategory($request->json()->all() ?: $request->all())), 201);
    }

    public function update(Request $request, string $category): JsonResponse
    {
        $cat = $this->catalog($request);

        return $this->json($cat->category($cat->saveCategory($request->json()->all() ?: $request->all(), $cat->findCategory($category))));
    }

    public function destroy(Request $request, string $category): JsonResponse
    {
        $cat = $this->catalog($request);
        $c = $cat->findCategory($category);
        $cat->deleteCategory($c);

        return $this->json(['id' => $c->public_id, 'object' => 'category', 'deleted' => true]);
    }
}
