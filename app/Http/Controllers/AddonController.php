<?php

namespace App\Http\Controllers;

use App\Models\PaymentCard;
use App\Platform\AddonLedger;
use App\Payments\Billing;
use App\Support\ActivityCatalog;
use App\Support\AddonFit;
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
            'addons' => Addons::forEstablishment($est),
            'enabled' => Addons::enabled($est),
            // المناسبة لأنشطة المنشأة والمفعّلة فقط، وما لا يخصها لا يظهر (TAS-2951، طلب حسن 05/12)
            'split' => AddonFit::split($est),
            'kinds' => collect(AddonFit::kindsOf($est))->map(fn ($k) => __(ActivityCatalog::kinds()[$k] ?? $k))->all(),
            'canEdit' => $request->user()->can('settings'),
            'q' => (string) $request->query('q', ''),
            'est' => $est,
            'isOwner' => $request->user()->isOwner(),
            'methods' => app(Billing::class)->methods(),
            'hasCard' => PaymentCard::query()->where('establishment_id', $est->id)->exists(),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->can('settings'), 403);
        abort_unless(isset(Addons::ALL[$key]), 404);
        $on = $request->boolean('on');
        $est = $request->user()->establishment;
        if ($on && ! \App\Support\AddonPolicy::offered($est, $key)) {
            return back()->with('error', __('«:name» غير متاحة لمنشأتك الآن.', ['name' => __(Addons::ALL[$key][0])]));
        }
        if ($on && ! AddonFit::allowed($est, $key)) {
            return back()->with('error', __('«:name» لا تخص أنشطة منشأتك. أضف النشاط المناسب لها أولًا.', ['name' => __(Addons::ALL[$key][0])]));
        }
        if ($on && Addons::isPaid($key) && ! Addons::subscribed($est, $key)) {
            return back()->with('error', __('«:name» إضافة مدفوعة: اشترك فيها أولًا.', ['name' => __(Addons::ALL[$key][0])]));
        }
        $list = Addons::enabled($est);
        $list = $on ? array_values(array_unique([...$list, $key])) : array_values(array_diff($list, [$key]));
        $est->update(['addons' => $list]);
        $on ? AddonLedger::activated($est, $key, $request->user()) : AddonLedger::deactivated($est, $key, $request->user());
        $name = __(Addons::ALL[$key][0]);

        return back()->with('status', $on ? __('فُعّلت «:name» وظهرت شاشاتها في القائمة.', ['name' => $name]) : __('أُوقفت «:name» وأُخفيت شاشاتها. بياناتها محفوظة وتعود عند التفعيل.', ['name' => $name]));
    }

    /** تجربة مجانية لإضافة مدفوعة (TAS-2882): مرة واحدة لكل منشأة، يبدؤها المالك */
    public function trial(Request $request, string $key): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(isset(Addons::catalog()[$key]), 404);
        $est = $request->user()->establishment;
        if (! AddonFit::allowed($est, $key) || ! Addons::canTrial($est, $key)) {
            return back()->with('error', __('التجربة المجانية غير متاحة لهذه الإضافة.'));
        }
        $sub = AddonLedger::startTrial($est, $key, $request->user());

        return back()->with('status', __('بدأت تجربة «:name» المجانية حتى :date.', ['name' => __(Addons::name($key)), 'date' => $sub->ends_at->timezone(config('app.display_timezone'))->format('Y-m-d')]));
    }
}
