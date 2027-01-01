<?php

namespace App\PublicApi;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * الترقيم بالمؤشر (TAS-3371): الأحدث أولًا، و?limit=1..100 (افتراضي 25) و?starting_after=<id> لما بعد عنصر.
 * الرد ‎{"object": "list", "data": [...], "has_more", "next_cursor"}‎، فلا تتغير الصفحات بإضافة عناصر جديدة.
 */
class Cursor
{
    public static function page(Builder $query, Request $request, callable $present): array
    {
        $in = Validator::make($request->query(), ['limit' => ['nullable', 'integer', 'min:1', 'max:100'], 'starting_after' => ['nullable', 'string', 'max:40']])->validate();
        $limit = (int) ($in['limit'] ?? 25);
        $key = $query->getModel()->qualifyColumn('id');
        if (filled($in['starting_after'] ?? null)) {
            $after = (clone $query)->where($query->getModel()->qualifyColumn('public_id'), $in['starting_after'])->value($key)
                ?? throw new ApiError(400, 'invalid_request_error', 'invalid_cursor', __('المؤشر starting_after لا يطابق عنصرًا في هذه القائمة.'), 'starting_after');
            $query->where($key, '<', $after);
        }
        $rows = $query->reorder()->orderByDesc($key)->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return ['object' => 'list', 'data' => $rows->map($present)->values()->all(), 'has_more' => $more, 'next_cursor' => $more ? $rows->last()->public_id : null];
    }
}
