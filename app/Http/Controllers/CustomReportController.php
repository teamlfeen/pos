<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Party;
use App\Models\ReportDefinition;
use App\Models\User;
use App\Platform\PosControls;
use App\Reports\Custom\CustomReport;
use App\Reports\Custom\Sources;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** التقارير المخصصة (TAS-3128): تُنشأ من نافذة «+ تقرير» في /reports، وتُعرض وتُصدَّر بمسار التقارير الأساسية نفسه */
class CustomReportController extends Controller
{
    /** بيانات النافذة وقسم «تقاريري» في صفحة التقارير */
    public static function indexData(User $user): array
    {
        $estId = $user->establishment_id;
        $can = fn ($perm) => $user->can($perm);
        $branchIds = $user->branchIds();

        return [
            'mine' => ReportDefinition::where('establishment_id', $estId)->with('user:id,name')->orderBy('name')->get()->filter(fn ($d) => $d->visibleTo($user))->values(),
            'catalog' => Sources::catalog($can),
            // تقارير نقطة البيع (الكاشير والصندوق) لا تُعرض بدايةً لمنشأة بلا محل (TAS-3922)
            'presets' => collect(Sources::PRESETS)->filter(fn ($p, $key) => isset(Sources::catalog($can)[$p['source']]) && collect(ReportController::REPORTS)->contains(fn ($c) => $c::key() === $key
                && (! in_array($c, ReportController::POS_REPORTS, true) || PosControls::sellsPos($user->establishment))))
                ->map(fn ($p, $key) => $p + ['title' => collect(ReportController::REPORTS)->first(fn ($c) => $c::key() === $key)::title()])->all(),
            'filterOptions' => [
                'branch' => Branch::whereIn('id', $branchIds)->orderBy('name')->pluck('name', 'id'),
                'category' => Category::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id'),
                'cashier' => User::where('establishment_id', $estId)->orderBy('name')->pluck('name', 'id'),
                'party' => Party::where('establishment_id', $estId)->orderBy('name')->limit(500)->pluck('name', 'id'),
            ],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('reports'), 403);
        $def = ReportDefinition::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id, 'user_id' => $request->user()->id]);

        return redirect()->route('reports.custom.show', $def)->with('status', __('أُضيف التقرير «:name».', ['name' => $def->name]));
    }

    public function update(Request $request, ReportDefinition $report): RedirectResponse
    {
        abort_unless($report->editableBy($request->user()), 403);
        $report->update($this->validated($request));

        return redirect()->route('reports.custom.show', $report)->with('status', __('حُفظ التقرير.'));
    }

    public function destroy(Request $request, ReportDefinition $report): RedirectResponse
    {
        abort_unless($report->editableBy($request->user()), 403);
        $report->delete();

        return redirect()->route('reports.index')->with('status', __('حُذف التقرير «:name».', ['name' => $report->name]));
    }

    public function show(Request $request, ReportDefinition $report, ReportController $reports): View
    {
        abort_unless($report->visibleTo($request->user()), 404);

        return $reports->display($request, new CustomReport($report));
    }

    public function export(Request $request, ReportDefinition $report, string $format, ReportController $reports): Response
    {
        abort_unless($report->visibleTo($request->user()), 404);

        return $reports->download($request, new CustomReport($report), $format);
    }

    private function validated(Request $request): array
    {
        $user = $request->user();
        $estId = $user->establishment_id;
        $sources = array_keys(Sources::catalog(fn ($p) => $user->can($p)));
        $request->merge(['emails' => collect(preg_split('/[\s,،;]+/u', (string) $request->input('emails')))->filter()->unique()->values()->all()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'source' => ['required', Rule::in($sources)],
            'cols' => ['required', 'array', 'min:1', 'max:15'],
            'cols.*' => ['required', 'string', 'max:40', 'distinct'],
            'grouped' => ['nullable', 'boolean'],
            'filters.branch' => ['nullable', 'integer', Rule::in($user->branchIds()->all())],
            'filters.category' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('establishment_id', $estId)],
            'filters.cashier' => ['nullable', 'integer', Rule::exists('users', 'id')->where('establishment_id', $estId)],
            'filters.party' => ['nullable', 'integer', Rule::exists('parties', 'id')->where('establishment_id', $estId)],
            'sort_column' => ['nullable', 'string', 'max:40'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.CustomReport::MAX_ROWS],
            'chart' => ['nullable', Rule::in(array_keys(ReportDefinition::CHARTS))],
            'visibility' => ['required', 'in:all,me'],
            'schedule' => ['nullable', Rule::in(array_keys(ReportDefinition::SCHEDULES))],
            'emails' => ['array', 'max:5', Rule::requiredIf(fn () => $request->filled('schedule'))],
            'emails.*' => ['email:filter', 'max:120'],
            'based_on' => ['nullable', Rule::in(array_keys(Sources::PRESETS))],
        ], [
            'cols.required' => __('اختر عمودًا واحدًا على الأقل.'),
            'emails.required' => __('اكتب بريدًا واحدًا على الأقل لإرسال التقرير.'),
        ], ['name' => __('اسم التقرير'), 'source' => __('مصدر البيانات'), 'cols' => __('الأعمدة'), 'emails' => __('البريد'), 'emails.*' => __('البريد')]);

        $src = Sources::get($data['source']);
        foreach ($data['cols'] as $i => $token) {
            if (! CustomReport::parse($src, $token)) {
                throw ValidationException::withMessages(["cols.$i" => __('عمود غير متاح في هذا المصدر.')]);
            }
        }
        if (! empty($data['sort_column']) && ! in_array($data['sort_column'], $data['cols'], true)) {
            throw ValidationException::withMessages(['sort_column' => __('الترتيب يكون بأحد الأعمدة المختارة.')]);
        }
        $filters = collect($data['filters'] ?? [])->only($src['filters'])->filter()->map(fn ($v) => (int) $v)->all();

        return [
            'name' => $data['name'], 'description' => $data['description'] ?? null, 'source' => $data['source'],
            'config' => [
                'columns' => array_values($data['cols']), 'grouped' => $request->boolean('grouped'), 'filters' => $filters,
                'sort' => empty($data['sort_column']) ? null : ['column' => $data['sort_column'], 'dir' => $data['sort_dir'] ?? 'desc'],
                'limit' => $data['limit'] ?? null, 'chart' => $data['chart'] ?? null,
            ],
            'visibility' => $data['visibility'], 'schedule' => $data['schedule'] ?? null,
            'emails' => ! empty($data['schedule']) ? $data['emails'] : null, 'based_on' => $data['based_on'] ?? null,
        ];
    }
}
