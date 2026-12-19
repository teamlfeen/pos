<?php

namespace App\Http\Controllers;

use App\Models\LabOrder;
use App\Services\Lab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * صفحة نتيجة المريض (TAS-2982): رابط سري لكل طلب، ويُطلب آخر 4 أرقام من جوال المريض قبل عرضها مرة في كل جلسة.
 * تظهر النتائج المعتمدة فقط، مع تقرير PDF ومرفقات الأشعة ورابط PACS.
 */
class LabResultController extends Controller
{
    private function order(string $token): LabOrder
    {
        $order = LabOrder::with('establishment', 'branch')->where('token', $token)->first();
        abort_unless($order && Lab::linkOpen($order), 404);

        return $order;
    }

    private function verified(Request $request, LabOrder $order): bool
    {
        return Lab::verify($order, null) || $request->session()->get('lab_ok.'.$order->id) === true;
    }

    public function show(Request $request, string $token): View
    {
        $order = $this->order($token);
        if (! $this->verified($request, $order)) {
            return view('lab.public', ['order' => $order, 'locked' => true]);
        }
        $order->viewed_at ?? $order->forceFill(['viewed_at' => now()])->saveQuietly();
        $order->load('items.results', 'items.approver:id,name');

        return view('lab.public', ['order' => $order, 'locked' => false]);
    }

    public function unlock(Request $request, string $token): RedirectResponse
    {
        $order = $this->order($token);
        $digits = (string) $request->validate(['digits' => ['required', 'string', 'max:8']])['digits'];
        if (! Lab::verify($order, $digits)) {
            return back()->withErrors(['digits' => __('الأرقام غير صحيحة.')]);
        }
        $request->session()->put('lab_ok.'.$order->id, true);

        return redirect()->route('lab-result.show', $token);
    }

    public function pdf(Request $request, string $token): Response
    {
        $order = $this->order($token);
        abort_unless($this->verified($request, $order), 403);

        return response(Lab::pdf($order), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->number.'.pdf"']);
    }

    public function file(Request $request, string $token, int $item, int $index): Response
    {
        $order = $this->order($token);
        abort_unless($this->verified($request, $order), 403);
        $line = $order->items()->whereKey($item)->where('status', 'approved')->firstOrFail();

        return LabController::serve($line, $index);
    }
}
