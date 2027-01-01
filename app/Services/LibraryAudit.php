<?php

namespace App\Services;

use App\Models\ProductLibrary;
use App\Models\ProductLibraryItem;
use App\Services\LibraryImport\Normalizer;
use Illuminate\Support\Facades\DB;

/**
 * تدقيق مكتبة المنتجات (TAS-3103): يطبّع أصناف المصادر المفتوحة، ويفحص كل صنف بقاعدة التسمية (ProductLibraryItem::problems)،
 * ويعلّم المكرر (الاسم نفسه في المكتبة نفسها: يبقى الأكمل ويُعلَّم الباقي)، ويحفظ النتيجة في issues/is_valid.
 * البحث بالاسم يعرض is_valid فقط، والبحث بالباركود يجد كل الأصناف.
 */
class LibraryAudit
{
    /** يعيد كتابة أصناف المصدر المفتوح بالقاعدة. @return int عدد ما تغيّر */
    public function normalize(ProductLibrary $library): int
    {
        $changed = 0;
        $library->items()->orderBy('id')->chunkById(500, function ($items) use ($library, &$changed) {
            foreach ($items as $item) {
                $item->setRelation('library', $library);
                $item->fill(Normalizer::normalize($item->only(['barcode', 'name', 'name_en', 'brand', 'brand_en', 'net_amount', 'net_unit', 'pack'])));
                if ($item->isDirty()) {
                    $item->saveQuietly();
                    $changed++;
                }
            }
        });

        return $changed;
    }

    /** يفحص كل أصناف المكتبة ويعلّم المكرر. @return array{total:int, valid:int, issues:array<string,int>} */
    public function audit(ProductLibrary $library): array
    {
        $rows = [];
        $library->items()->orderBy('id')->chunkById(1000, function ($items) use ($library, &$rows) {
            foreach ($items as $item) {
                $item->setRelation('library', $library);
                $issues = $item->problems($library);
                $rows[$item->id] = ['key' => ProductLibraryItem::fold($item->name), 'issues' => $issues,
                    'score' => [! $issues, (bool) ($item->image_path || $item->image_url), (int) $item->adopted, -$item->id], 'old' => [$item->getRawOriginal('issues'), (bool) $item->is_valid]];
            }
        });
        // المكرر: الأفضل في كل مجموعة يبقى (المطابق للقاعدة، ثم بصورة، ثم الأكثر إضافة، ثم الأقدم)
        foreach (collect($rows)->groupBy('key', true)->filter(fn ($g) => $g->count() > 1) as $group) {
            $keep = $group->sortByDesc('score')->keys()->first();
            foreach ($group->keys() as $id) {
                if ($id !== $keep) {
                    $rows[$id]['issues'][] = 'duplicate';
                }
            }
        }
        foreach ($rows as $id => $row) {
            $json = $row['issues'] ? json_encode($row['issues']) : null;
            if ([$json, ! $row['issues']] !== $row['old']) {
                DB::table('product_library_items')->where('id', $id)->update(['issues' => $json, 'is_valid' => ! $row['issues']]);
            }
        }

        return $this->stats($library);
    }

    /** @return array{total:int, valid:int, issues:array<string,int>} */
    public function stats(ProductLibrary $library): array
    {
        $issues = array_fill_keys(array_keys(ProductLibraryItem::ISSUES), 0);
        foreach ($library->items()->whereNotNull('issues')->pluck('issues') as $list) {
            foreach ((array) $list as $k) {
                $issues[$k] = ($issues[$k] ?? 0) + 1;
            }
        }

        return ['total' => $library->items()->count(), 'valid' => $library->items()->where('is_valid', true)->count(), 'issues' => $issues];
    }
}
