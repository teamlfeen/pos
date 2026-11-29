<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Models\Location;
use App\Services\DataImporter;
use App\Services\EmployeeImport;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** استيراد الأصناف والعملاء والموردين: رفع ← ربط الأعمدة ← معاينة ← تنفيذ، مع سجل لكل ملف */
class DataImportController extends Controller
{
    private function types(Request $request): array
    {
        return array_keys(array_filter(DataImport::PERMISSIONS, fn ($perm) => $request->user()->can($perm)));
    }

    private function authorizeImport(Request $request, DataImport $import): void
    {
        abort_unless($import->establishment_id === $request->user()->establishment_id && in_array($import->type, $this->types($request), true), 404);
    }

    public function index(Request $request): View
    {
        $types = $this->types($request);
        abort_if(! $types, 403);

        return view('imports.index', [
            'types' => $types,
            'active' => in_array($request->query('type'), $types, true) ? $request->query('type') : $types[0],
            'imports' => DataImport::with('user:id,public_id,name')->where('establishment_id', $request->user()->establishment_id)->whereIn('type', $types)
                ->latest('id')->select(['id', 'public_id', 'number', 'type', 'file_name', 'status', 'mode', 'user_id', 'total_rows', 'created_count', 'updated_count', 'skipped_count', 'created_at', 'completed_at'])
                ->paginate(15)->withQueryString(),
        ]);
    }

    public function template(Request $request, string $type, string $format): Response|StreamedResponse
    {
        abort_unless(in_array($type, $this->types($request), true) && in_array($format, ['xlsx', 'csv'], true), 404);
        [$head, $rows] = DataImporter::template($type, $request->user()->establishment_id);
        $name = 'import-'.$type.'-template.'.$format;
        if ($format === 'xlsx') {
            return response(Spreadsheet::xlsx($head, $rows, DataImport::TYPES[$type]), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$name.'"',
            ]);
        }

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ([$head, ...$rows] as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, DataImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in($this->types($request))],
            'file' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv,txt'],
        ], ['file.required' => __('اختر الملف.'), 'file.extensions' => __('ارفع ملف Excel (xlsx) أو CSV.'), 'file.max' => __('الملف أكبر من 10 ميغابايت.')]);
        try {
            $import = $importer->upload($request->user(), $data['type'], $request->file('file'));
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        return redirect()->route('imports.show', $import);
    }

    public function show(Request $request, DataImport $import, DataImporter $importer): View
    {
        $this->authorizeImport($request, $import);
        $rows = $import->status === 'completed' ? $import->results : $importer->analyze($import);
        $counts = DataImporter::counts($rows);
        $filter = in_array($request->query('show'), array_keys(DataImporter::ACTIONS), true) ? $request->query('show') : null;
        $warned = collect($rows)->filter(fn ($r) => ! empty($r['warnings']))->count();
        $list = collect($rows)->when($filter, fn ($c) => $c->where('action', $filter))
            ->when($request->query('show') === 'warnings', fn ($c) => $c->filter(fn ($r) => ! empty($r['warnings'])))->values();

        return view('imports.show', [
            'import' => $import,
            'fields' => DataImporter::fields($import->type, $import->establishment_id),
            'defaultable' => DataImporter::defaultable($import->type, $import->establishment_id),
            'missing' => $importer->missingRequired($import),
            'counts' => $counts, 'warned' => $warned,
            'list' => $list->take(300), 'listTotal' => $list->count(), 'show' => $request->query('show'),
            'samples' => collect($import->headers)->keys()->mapWithKeys(fn ($i) => [$i => collect($import->rows)->pluck($i)->filter(fn ($v) => $v !== '')->take(2)->implode(' · ')]),
            'locations' => $import->type === 'products' ? Location::with('branch')->whereIn('branch_id', $request->user()->branchIds())->orderBy('branch_id')->get() : collect(),
            'groups' => $import->type === 'products' ? DataImporter::locationGroups($import->headers) : [],
            'notices' => $import->status === 'draft' ? $importer->notices($import) : [],
            'unknown' => $import->status === 'draft' ? $importer->unknownValues($import) : [],
        ]);
    }

    /** حفظ ربط الأعمدة والخيارات وإعادة المعاينة */
    public function update(Request $request, DataImport $import): RedirectResponse
    {
        $this->authorizeImport($request, $import);
        abort_if($import->status !== 'draft', 422);
        $fields = array_keys(DataImporter::fields($import->type, $import->establishment_id));
        $data = $request->validate([
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', Rule::in([...$fields, DataImporter::NOTE])],
            'mode' => ['required', Rule::in(array_keys(DataImport::MODES))],
            'location_id' => ['nullable', Rule::in($locationIds = Location::whereIn('branch_id', $request->user()->branchIds())->pluck('id')->all())],
            'group_locations' => ['nullable', 'array'],
            'group_locations.*' => ['nullable', Rule::in($locationIds)],
            'defaults' => ['nullable', 'array'],
            'defaults.*' => ['nullable', 'string', 'max:150'],
            'values' => ['nullable', 'array'],
            'values.*' => ['nullable', 'array'],
            'values.*.*.raw' => ['required', 'string', 'max:500'],
            'values.*.*.to' => ['nullable', 'string', 'max:20'],
        ]);
        $allowed = DataImporter::defaultable($import->type, $import->establishment_id);
        $defaults = collect($data['defaults'] ?? [])->only(array_keys($allowed))->map(fn ($v) => trim((string) $v))->filter(fn ($v, $k) => $v !== '' && ($allowed[$k] === null || array_key_exists($v, $allowed[$k])))->all();
        $mapping = [];
        foreach ($data['mapping'] ?? [] as $col => $field) {
            if ($field && is_numeric($col) && (int) $col < count($import->headers)) {
                if ($field !== DataImporter::NOTE && in_array($field, $mapping, true)) {
                    return back()->withErrors(['mapping' => __('الحقل «:field» مربوط بأكثر من عمود.', ['field' => DataImporter::fields($import->type, $import->establishment_id)[$field][0]])]);
                }
                $mapping[(int) $col] = $field;
            }
        }
        $groups = array_keys(DataImporter::locationGroups($import->headers));
        $groupLocations = collect($groups)->mapWithKeys(fn ($k) => [$k => isset($data['group_locations'][$k]) ? (int) $data['group_locations'][$k] : null])->all();
        // ربط القيم المجهولة: [الحقل => [مفتاح القيمة => قيمة النظام]]، والفارغ يأخذ القيمة البديلة
        $values = [];
        foreach ($data['values'] ?? [] as $field => $list) {
            foreach ($list as $v) {
                if (($v['to'] ?? '') !== '') {
                    $values[$field][EmployeeImport::valueKey($v['raw'])] = $v['to'];
                }
            }
        }
        $import->update(['mode' => $data['mode'], 'options' => ['mapping' => $mapping, 'location_id' => $data['location_id'] ?? null, 'defaults' => $defaults, 'values' => $values] + ($groups ? ['locations' => $groupLocations] : [])]);

        return redirect()->route('imports.show', $import)->with('status', __('تم تحديث المعاينة.'));
    }

    public function run(Request $request, DataImport $import, DataImporter $importer): RedirectResponse
    {
        $this->authorizeImport($request, $import);
        $import = $importer->run($import, $request->user());

        return redirect()->route('imports.show', $import)->with('status', __('تم الاستيراد: :created جديد، :updated تحديث، :skipped لم يُضف.', ['created' => $import->created_count, 'updated' => $import->updated_count, 'skipped' => $import->skipped_count]));
    }

    public function destroy(Request $request, DataImport $import): RedirectResponse
    {
        $this->authorizeImport($request, $import);
        abort_if($import->status !== 'draft', 422, __('الاستيراد المنفّذ يبقى في السجل.'));
        $import->delete();

        return redirect()->route('imports.index', ['type' => $import->type])->with('status', __('تم إلغاء الملف.'));
    }

    /** الصفوف اللي ما انضافت مع السبب — تتعدل وترجع تنرفع */
    public function errors(Request $request, DataImport $import, DataImporter $importer): StreamedResponse
    {
        $this->authorizeImport($request, $import);
        $rows = collect($import->status === 'completed' ? $import->results : $importer->analyze($import))->whereIn('action', ['error', 'skip'])->keyBy('row');

        return response()->streamDownload(function () use ($import, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [...$import->headers, __('سبب عدم الاستيراد')]);
            foreach ($import->rows as $i => $cells) {
                if ($r = $rows->get($i + 2)) {
                    fputcsv($out, [...$cells, implode(' ', $r['messages'])]);
                }
            }
            fclose($out);
        }, $import->number.'-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
