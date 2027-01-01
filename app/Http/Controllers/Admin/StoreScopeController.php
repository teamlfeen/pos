<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\StoreScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** حفظ نطاق المتاجر (الإنتاج أو التجربة أو الكل) في جهاز المشرف، ثم العودة إلى الصفحة نفسها (TAS-3877) */
class StoreScopeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in(array_keys(StoreScope::OPTIONS))]]);

        return back()->withCookie(cookie()->forever(StoreScope::COOKIE, $data['scope']))
            ->with('status', __('تعرض اللوحة الآن: :s', ['s' => __(StoreScope::label($data['scope']))]));
    }
}
