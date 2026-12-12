<?php

namespace App\Http\Controllers;

use App\Models\CustomerMeasurement;
use App\Models\Party;
use App\Models\User;
use App\Support\Tailoring;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** محلات الخياطة: مقاسات العميل المحفوظة (من ملفه أو من أمر التفصيل)، وقوالب القطع */
class TailoringController extends Controller
{
    private function guard(Request $request): User
    {
        $u = $request->user();
        abort_unless($u->can('sell') || $u->can('request-invoice'), 403);

        return $u;
    }

    private function customer(Request $request, Party $party): User
    {
        $u = $this->guard($request);
        abort_unless($party->establishment_id === $u->establishment_id && $party->is_customer, 404);

        return $u;
    }

    private function rules(Request $request): array
    {
        return [
            'template' => ['required', Rule::in(array_keys(Tailoring::templates($request->user()->establishment)))],
            'person' => ['nullable', 'string', 'max:80'],
            'measures' => ['required', 'array', 'max:40'],
            'measures.*' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** القيم الصحيحة فقط، ومقاس بلا قيمة واحدة يُرفض */
    private function row(array $data, User $u): array
    {
        $measures = Tailoring::measures($data['measures']);
        if (! $measures) {
            throw ValidationException::withMessages(['measures' => __('اكتب مقاسًا واحدًا على الأقل بالسنتيمتر.')]);
        }

        return ['person' => trim((string) ($data['person'] ?? '')) ?: null, 'template' => $data['template'],
            'template_label' => Tailoring::templates($u->establishment)[$data['template']]['label'], 'measures' => $measures,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null, 'user_id' => $u->id];
    }

    /** مقاسات العميل لنافذة أمر التفصيل (الأحدث أولًا) */
    public function measurements(Request $request, Party $party): JsonResponse
    {
        $this->customer($request, $party);

        return response()->json(CustomerMeasurement::where('party_id', $party->id)->latest('updated_at')->latest('id')->get()->map->toForm());
    }

    public function store(Request $request, Party $party): RedirectResponse
    {
        $u = $this->customer($request, $party);
        $data = $request->validate($this->rules($request));
        CustomerMeasurement::create($this->row($data, $u) + ['establishment_id' => $u->establishment_id, 'party_id' => $party->id]);

        return back()->with('status', __('حُفظ المقاس في ملف العميل.'));
    }

    public function update(Request $request, CustomerMeasurement $measurement): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($measurement->establishment_id === $u->establishment_id, 404);
        $data = $request->validate($this->rules($request));
        $measurement->update($this->row($data, $u));

        return back()->with('status', __('حُفظ المقاس في ملف العميل.'));
    }

    public function destroy(Request $request, CustomerMeasurement $measurement): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($measurement->establishment_id === $u->establishment_id, 404);
        $measurement->delete();

        return back()->with('status', __('حُذف المقاس.'));
    }

    /** قوالب القطع: لكل قطعة اسم وحقول مقاساتها وخيارات تفصيلها، أو العودة إلى القوالب الافتراضية */
    public function templates(Request $request): RedirectResponse
    {
        $u = $this->guard($request);
        abort_unless($u->can('settings'), 403);
        $data = $request->validate([
            'restore' => ['nullable', 'boolean'],
            'templates' => ['nullable', 'array', 'max:'.Tailoring::LIMITS['templates']],
            'templates.*.key' => ['nullable', 'string', 'max:40'],
            'templates.*.label' => ['nullable', 'string', 'max:60'],
            'templates.*.fields' => ['nullable', 'string', 'max:2000'],
            'templates.*.styles' => ['nullable', 'string', 'max:3000'],
        ]);
        $templates = $request->boolean('restore') ? [] : Tailoring::parseTemplates($data['templates'] ?? []);
        if (! $request->boolean('restore') && ! $templates) {
            return back()->withErrors(['templates' => __('أضف قطعة واحدة على الأقل باسمها ومقاساتها.')]);
        }
        $est = $u->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['tailoring' => array_merge($est->settings['tailoring'] ?? [], ['templates' => $templates ? Tailoring::forStorage($templates) : null])])]);

        return back()->with('status', $templates ? __('حُفظت قوالب القطع.') : __('عادت القوالب الافتراضية.'));
    }
}
