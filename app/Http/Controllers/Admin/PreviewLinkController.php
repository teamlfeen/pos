<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PreviewLink;
use App\Platform\PreviewLinks;
use App\Support\ActivityCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** روابط المعاينة (TAS-3176): حساب تجريبي جاهز لنشاط مختار برابط دخول مباشر بمدة يحددها الأدمن */
class PreviewLinkController extends Controller
{
    public function index(): View
    {
        return view('admin.preview-links', [
            'links' => PreviewLink::query()->with('establishment:id,name', 'admin:id,name', 'marketer')->latest('id')->paginate(30),
            'profiles' => PreviewLinks::profiles(),
        ]);
    }

    public function store(Request $request, PreviewLinks $previews): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(PreviewLinks::profiles()))],
            'attachments' => ['present', 'array', 'min:1'], 'attachments.*' => [Rule::in(array_keys(PreviewLink::ATTACHMENTS))],
            'note' => ['nullable', 'string', 'max:200'],
        ] + self::durationRules(), ['attachments.present' => $pick = __('اختر ما يُرفق بالحساب: متجرًا أو منيو أو الاثنين.'), 'attachments.min' => $pick]);
        $link = $previews->create($data['kind'], $data['attachments'], self::expiry($data), $request->user('platform'), $data['note'] ?? null);

        return back()->with('status', __('أُنشئ رابط معاينة لنشاط «:kind».', ['kind' => __(ActivityCatalog::kinds()[$link->kind] ?? $link->kind)]));
    }

    /** تمديد أو تغيير المدة، والإيقاف والتشغيل */
    public function update(Request $request, PreviewLink $link): RedirectResponse
    {
        if ($request->has('active')) {
            $link->update(['disabled_at' => $request->boolean('active') ? null : now()]);

            return back()->with('status', $link->disabled_at ? __('أُوقف الرابط #:id.', ['id' => $link->id]) : __('شُغّل الرابط #:id.', ['id' => $link->id]));
        }
        $link->update(['expires_at' => self::expiry($request->validate(self::durationRules()), $link->expires_at->isFuture() ? $link->expires_at : null)]);

        return back()->with('status', __('صار الرابط #:id صالحًا حتى :date.', ['id' => $link->id, 'date' => $link->expires_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]));
    }

    private static function durationRules(): array
    {
        return ['duration' => ['required', Rule::in([...array_keys(PreviewLink::DURATIONS), 'date'])], 'until' => ['required_if:duration,date', 'nullable', 'date', 'after:today', 'before:+2 years']];
    }

    /** المدة الجاهزة تُضاف إلى نهاية المدة الحالية عند التمديد (وإلا من الآن)، والتاريخ ينتهي بنهاية يومه بتوقيت العرض */
    private static function expiry(array $data, ?Carbon $from = null): Carbon
    {
        if ($data['duration'] === 'date') {
            return Carbon::parse($data['until'], config('app.display_timezone'))->endOfDay()->setTimezone(config('app.timezone'));
        }

        return ($from ?? now())->copy()->addDays(PreviewLink::DURATIONS[$data['duration']][1]);
    }
}
