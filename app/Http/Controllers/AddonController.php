<?php

namespace App\Http\Controllers;

use App\Support\Addons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** قسم الإضافات: المنشأة تفعّل ما تحتاجه من المزايا، والقائمة الجانبية تُظهر المفعّل فقط */
class AddonController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment;

        return view('addons', [
            'addons' => Addons::ALL,
            'enabled' => Addons::enabled($est),
            'canEdit' => $request->user()->can('settings'),
            'q' => (string) $request->query('q', ''),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        abort_unless(isset(Addons::ALL[$key]), 404);
        $on = $request->boolean('on');
        $est = $request->user()->establishment;
        $list = Addons::enabled($est);
        $list = $on ? array_values(array_unique([...$list, $key])) : array_values(array_diff($list, [$key]));
        $est->update(['addons' => $list]);
        $name = __(Addons::ALL[$key][0]);

        return back()->with('status', $on ? __('فُعّلت «:name» وظهرت شاشاتها في القائمة.', ['name' => $name]) : __('أُوقفت «:name» وأُخفيت شاشاتها. بياناتها محفوظة وتعود عند التفعيل.', ['name' => $name]));
    }
}
