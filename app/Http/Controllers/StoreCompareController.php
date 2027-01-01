<?php

namespace App\Http\Controllers;

use App\Models\OnlineStore;
use App\Services\CategoryTree;
use App\Services\StoreCompare;
use App\Support\Vehicles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إعداد مقارنة المنتجات و«شوهدت مؤخرًا» لكل متجر (TAS-2936) */
class StoreCompareController extends Controller
{
    public function edit(Request $request, OnlineStore $store): View
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $cats = CategoryTree::flat($store->establishment_id);
        // عدد المنتجات في كل قسم مع فروعه (الأب بلا متغيراته)، ليعرف التاجر ما يشمله اختياره
        $direct = DB::table('products')->where('establishment_id', $store->establishment_id)->whereNull('parent_id')->whereNotNull('category_id')
            ->groupBy('category_id')->selectRaw('category_id, COUNT(*) as n')->pluck('n', 'category_id');
        $counts = [];
        foreach ($cats as $c) {
            foreach (CategoryTree::ancestorIds($c->id) as $a) {
                $counts[$a] = ($counts[$a] ?? 0) + (int) ($direct[$c->id] ?? 0);
            }
        }
        $est = $store->establishment;

        return view('online-store-compare', [
            'store' => $store, 'set' => StoreCompare::settings($store), 'cats' => $cats, 'counts' => $counts,
            'vehicles' => Vehicles::on($est),
            'vehFields' => Vehicles::on($est) ? collect(Vehicles::fields($est))->filter(fn ($f) => $f['compare'] && ! $f['hidden'])->map(fn ($f) => Vehicles::label($f))->values() : collect(),
        ]);
    }

    public function update(Request $request, OnlineStore $store): RedirectResponse
    {
        abort_if($store->establishment_id !== $request->user()->establishment_id, 404);
        $d = $request->validate([
            'cats' => ['nullable', 'array', 'max:200'], 'cats.*' => ['string', 'max:40'],
            'fields' => ['nullable', 'array'], 'fields.*' => ['nullable', 'boolean'],
            'recent_count' => ['nullable', Rule::in(StoreCompare::RECENT_COUNTS)],
        ]);
        $set = StoreCompare::clean($store, [
            'on' => $request->boolean('on'), 'cats' => $d['cats'] ?? [], 'diff' => $request->boolean('diff'), 'recent' => $request->boolean('recent'),
            'recent_count' => $d['recent_count'] ?? null,
            'fields' => collect(StoreCompare::FIELDS)->map(fn ($_, $k) => (bool) ($d['fields'][$k] ?? false))->all(),
        ]);
        if ($set['on'] && ! $set['cats']) {
            return back()->withInput()->with('error', __('اختر قسمًا واحدًا على الأقل لتفعيل المقارنة.'));
        }
        $store->update(['compare_settings' => $set]);

        return redirect()->route('online-stores.compare', $store)->with('status', __('تم حفظ إعدادات المقارنة.'));
    }
}
