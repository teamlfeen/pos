<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * شجرة التصنيفات (TAS-2798) بجدول إغلاق category_closure: صف لكل (سلف، فرع، المسافة بينهما)، ومنها صف التصنيف مع نفسه.
 * التصنيف وكل ما تحته = استعلام واحد على المفتاح (ancestor_id)، والأسلاف = استعلام واحد على (descendant_id)، مهما كان العمق.
 * Category يستدعيها من أحداثه، فكل إنشاء أو نقل (من الشاشة أو الاستيراد أو السيدر) يحدّث الشجرة.
 */
class CategoryTree
{
    /** ذاكرة الأسلاف لهذا الطلب: [تصنيف => [ذاته، أبوه، …، الجذر]] */
    private static array $ancestors = [];

    /** معرّفات التصنيف وكل فروعه، استعلامًا فرعيًا يوضع في whereIn بلا جلب */
    public static function subtree(int $categoryId): Builder
    {
        return DB::table('category_closure')->select('descendant_id')->where('ancestor_id', $categoryId);
    }

    /** معرّفات أسلاف التصنيف مع ذاته (الأقرب أولًا) */
    public static function ancestorIds(?int $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        return self::$ancestors[$categoryId] ??= DB::table('category_closure')->where('descendant_id', $categoryId)
            ->orderBy('depth')->pluck('ancestor_id')->map(fn ($id) => (int) $id)->all();
    }

    /** أسلاف عدة تصنيفات باستعلام واحد: [تصنيف => [ذاته، …، الجذر]] */
    public static function ancestorsOf(array $categoryIds): array
    {
        $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $categoryIds))), array_keys(self::$ancestors)));
        if ($ids) {
            DB::table('category_closure')->whereIn('descendant_id', $ids)->orderBy('descendant_id')->orderBy('depth')->get(['ancestor_id', 'descendant_id'])
                ->groupBy('descendant_id')->each(function ($g, $id) {
                    self::$ancestors[(int) $id] = $g->pluck('ancestor_id')->map(fn ($a) => (int) $a)->all();
                });
        }

        return array_intersect_key(self::$ancestors, array_flip(array_map('intval', $categoryIds)));
    }

    /** مسار التنقل: من الجذر إلى التصنيف */
    public static function breadcrumb(Category $category): Collection
    {
        return Category::query()->join('category_closure as cc', 'cc.ancestor_id', '=', 'categories.id')
            ->where('cc.descendant_id', $category->id)->orderByDesc('cc.depth')->get(['categories.*']);
    }

    /**
     * تصنيفات المنشأة مرتبة شجريًا (الأب ثم فروعه بالترتيب ثم الاسم) باستعلام واحد،
     * ولكل تصنيف depth وpath_label (مثل «أغذية › ألبان › أجبان») لقوائم الاختيار.
     */
    public static function flat(int $establishmentId, ?Collection $categories = null): Collection
    {
        $all = $categories ?? Category::where('establishment_id', $establishmentId)->orderBy('sort')->orderBy('name')->get();
        $byParent = $all->groupBy(fn (Category $c) => (int) $c->parent_id);
        $ids = $all->pluck('id')->flip();
        $out = collect();
        $walk = function (int $parent, array $trail) use (&$walk, $byParent, $out) {
            foreach ($byParent->get($parent, []) as $c) {
                $c->setAttribute('path_label', implode(' › ', [...$trail, $c->label()]));
                $c->setAttribute('child_count', count($byParent->get($c->id, [])));
                $out->push($c);
                $walk($c->id, [...$trail, $c->label()]);
            }
        };
        // الجذور، ثم أي تصنيف أبوه خارج القائمة (احتياطًا) كأنه جذر
        $walk(0, []);
        foreach ($all as $c) {
            if ($c->parent_id && ! $ids->has($c->parent_id) && ! $out->contains('id', $c->id)) {
                $byParent->put(-$c->id, collect([$c]));
                $walk(-$c->id, []);
            }
        }

        return $out;
    }

    /** يُستدعى بعد إنشاء التصنيف: صف مع ذاته، وصف لكل سلف لأبيه */
    public static function attach(Category $category): void
    {
        $rows = [['ancestor_id' => $category->id, 'descendant_id' => $category->id, 'depth' => 0]];
        if ($category->parent_id) {
            foreach (DB::table('category_closure')->where('descendant_id', $category->parent_id)->get(['ancestor_id', 'depth']) as $a) {
                $rows[] = ['ancestor_id' => $a->ancestor_id, 'descendant_id' => $category->id, 'depth' => $a->depth + 1];
            }
        }
        DB::table('category_closure')->insert($rows);
        self::$ancestors = [];
    }

    /** الأب المقترح مسموح؟ لا يكون التصنيف نفسه ولا أحد فروعه، ومن المنشأة نفسها */
    public static function assertParent(Category $category, ?int $parentId): void
    {
        if (! $parentId) {
            return;
        }
        $parent = Category::find($parentId);
        if (! $parent || $parent->establishment_id !== $category->establishment_id) {
            throw ValidationException::withMessages(['parent_id' => __('التصنيف الأب غير موجود.')]);
        }
        if ($category->exists && ($parentId === $category->id || self::subtree($category->id)->where('descendant_id', $parentId)->exists())) {
            throw ValidationException::withMessages(['parent_id' => __('لا يكون التصنيف أبًا لنفسه أو لأحد فروعه.')]);
        }
    }

    /**
     * نقل التصنيف بفروعه تحت أب جديد (أو إلى الجذر): تُحذف روابط الفرع بأسلافه القدامى،
     * وتُضاف روابطه بأسلاف الأب الجديد باستعلام INSERT … SELECT واحد، ويُحدَّث العمق. داخل معاملة.
     */
    public static function move(Category $category, ?int $parentId): void
    {
        DB::transaction(function () use ($category, $parentId) {
            $sub = self::subtree($category->id)->pluck('descendant_id')->all();
            foreach (array_chunk($sub, 1000) as $chunk) {
                DB::table('category_closure')->whereIn('descendant_id', $chunk)->whereNotIn('ancestor_id', $sub)->delete();
            }
            $newDepth = 0;
            if ($parentId) {
                DB::table('category_closure')->insertUsing(['ancestor_id', 'descendant_id', 'depth'],
                    DB::table('category_closure as p')->crossJoin('category_closure as s')
                        ->where('p.descendant_id', $parentId)->where('s.ancestor_id', $category->id)
                        ->selectRaw('p.ancestor_id, s.descendant_id, p.depth + s.depth + 1'));
                $newDepth = (int) DB::table('categories')->where('id', $parentId)->value('depth') + 1;
            }
            if ($delta = $newDepth - (int) $category->getOriginal('depth')) {
                foreach (array_chunk($sub, 1000) as $chunk) {
                    DB::table('categories')->whereIn('id', $chunk)->update(['depth' => DB::raw('depth + ('.$delta.')')]);
                }
            }
            $category->setRawAttributes(['depth' => $newDepth] + $category->getAttributes(), true);
        });
        self::$ancestors = [];
    }
}
