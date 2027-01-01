<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\StockTurnover;
use App\Support\Alerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** دوران المخزون (TAS-3968): السرعة وABC/XYZ وأيام التغطية وحد الطلب الديناميكي، وطلب السريعة التي بلغت حدها بضغطة */
class StockTurnoverController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canAny(['stock', 'purchase']), 403);
        $est = $request->user()->establishment;
        $s = StockTurnover::settings($est);
        $all = StockTurnover::rows($est, $this->locations($request)->pluck('id'), $s);
        $f = $this->filters($request);

        return view('stock-turnover', [
            'all' => $all, 'rows' => $this->apply($all, $f), 'f' => $f, 'settings' => $s,
            'locations' => Location::with('branch:id,name')->whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('branch_id')->get(['id', 'name', 'branch_id']),
        ]);
    }

    /** يكتب حد الطلب الديناميكي للأصناف الظاهرة بالفلتر الحالي */
    public function levels(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('stock'), 403);
        $rows = $this->apply(StockTurnover::rows($request->user()->establishment, $this->locations($request)->pluck('id')), $this->filters($request));
        $n = StockTurnover::applyLevels($rows);
        Alerts::forget($request->user());

        return back()->with('status', $n ? trans_choice('{1} ضُبط حد الطلب لصنف واحد حسب سرعة بيعه ومدة توريده.|{2} ضُبط حد الطلب لصنفين حسب سرعة بيعهما ومدة توريدهما.|[3,10] ضُبط حد الطلب لـ :count أصناف حسب سرعة بيعها ومدة توريدها.|[11,*] ضُبط حد الطلب لـ :count صنفًا حسب سرعة بيعها ومدة توريدها.', $n, ['count' => $n]) : __('حدود الطلب مضبوطة مسبقًا، ولا يوجد تغيير.'));
    }

    /** مسودة أمر شراء لكل مورد بالأصناف السريعة التي بلغت حدها */
    public function order(Request $request): RedirectResponse
    {
        $rows = StockTurnover::rows($request->user()->establishment, $this->locations($request)->pluck('id'));
        $out = StockTurnover::orderFast($request->user(), $rows);
        $n = $out['orders']->count();

        return redirect()->route($n === 1 ? 'purchase-orders.show' : 'purchase-orders.index', $n === 1 ? $out['orders']->first() : [])
            ->with('status', trans_choice('{1} أُنشئت مسودة أمر شراء للأصناف السريعة التي بلغت حدها. راجعها ثم أرسلها للمورد.|{2} أُنشئت مسودتا أمر شراء للأصناف السريعة التي بلغت حدها. راجعهما ثم أرسلهما للموردين.|[3,10] أُنشئت :count مسودات أوامر شراء للأصناف السريعة التي بلغت حدها.|[11,*] أُنشئت :count مسودة أمر شراء للأصناف السريعة التي بلغت حدها.', $n, ['count' => $n]));
    }

    public function settings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canAny(['stock', 'purchase']), 403);
        $rules = collect(StockTurnover::LIMITS)->map(fn ($l) => ['required', 'integer', 'min:'.$l[0], 'max:'.$l[1]])->all();
        $data = $request->validate($rules + [
            'service' => ['required', 'integer', 'in:'.implode(',', array_keys(StockTurnover::SERVICE))],
            'auto_levels' => ['nullable', 'boolean'],
            'slow_days' => ['required', 'integer', 'min:15', 'max:365', 'gt:fast_days'],
        ], ['slow_days.gt' => __('مدة «بطيء» يجب أن تكون أطول من مدة «سريع».')]);
        StockTurnover::saveSettings($request->user()->establishment, $data + ['auto_levels' => $request->boolean('auto_levels')]);

        return back()->with('status', __('حُفظت إعدادات دوران المخزون.'));
    }

    /** مواقع المستخدم، أو موقع واحد منها من الفلتر */
    private function locations(Request $request): Collection
    {
        $mine = Location::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->get(['id']);
        $pick = $request->integer('location');

        return $pick ? $mine->where('id', $pick)->values() : $mine;
    }

    private function filters(Request $request): array
    {
        $pick = fn ($k, array $allowed) => in_array($v = (string) $request->input($k), $allowed, true) ? $v : '';

        return [
            'speed' => $pick('speed', array_merge(array_keys(StockTurnover::SPEEDS), ['order', 'expiring'])),
            'abc' => $pick('abc', array_keys(StockTurnover::ABC)), 'xyz' => $pick('xyz', array_keys(StockTurnover::XYZ)),
            'kind' => $pick('kind', ['item', 'material']), 'location' => $request->integer('location') ?: null, 'q' => trim((string) $request->input('q')),
        ];
    }

    private function apply(Collection $rows, array $f): Collection
    {
        return $rows->filter(fn ($r) => match ($f['speed']) {
            '' => true, 'order' => $r['below'], 'expiring' => $r['expiring'], default => $r['speed'] === $f['speed'],
        })
            ->when($f['abc'], fn ($c, $v) => $c->where('abc', $v))->when($f['xyz'], fn ($c, $v) => $c->where('xyz', $v))
            ->when($f['kind'], fn ($c, $v) => $c->where('material', $v === 'material'))
            ->when($f['q'] !== '', fn ($c) => $c->filter(fn ($r) => mb_stripos($r['name'], $f['q']) !== false || mb_stripos((string) $r['sku'], $f['q']) !== false))
            ->values();
    }
}
