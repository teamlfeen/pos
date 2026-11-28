<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** الإعدادات ← الحقول الإضافية: يعرّف المالك حقول للأصناف والعملاء والموردين تظهر في نوافذها */
class CustomFieldController extends Controller
{
    public function index(Request $request): View
    {
        $estId = $request->user()->establishment_id;
        $entity = array_key_exists($request->query('entity'), CustomField::ENTITIES) ? $request->query('entity') : 'product';
        $fields = CustomField::where('establishment_id', $estId)->where('entity', $entity)->orderBy('sort')->orderBy('id')->get();
        $table = $entity === 'product' ? 'products' : 'parties';
        // عدد السجلات اللي فيها قيمة لكل حقل
        $used = $fields->mapWithKeys(fn ($f) => [$f->id => DB::table($table)->where('establishment_id', $estId)->whereNotNull('custom_fields')
            ->whereRaw('json_extract(custom_fields, ?) IS NOT NULL', ['$."'.$f->id.'"'])->count()]);

        return view('custom-fields', [
            'entity' => $entity,
            'fields' => $fields,
            'used' => $used,
            'counts' => CustomField::where('establishment_id', $estId)->selectRaw('entity, COUNT(*) n')->groupBy('entity')->pluck('n', 'entity'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $estId = $request->user()->establishment_id;
        $data = $this->validated($request);
        if (CustomField::where('establishment_id', $estId)->where('entity', $data['entity'])->count() >= 20) {
            throw ValidationException::withMessages(['label' => __('الحد الأقصى 20 حقلًا لكل قسم.')]);
        }
        $data['sort'] = (int) CustomField::where('establishment_id', $estId)->where('entity', $data['entity'])->max('sort') + 1;
        CustomField::create($data + ['establishment_id' => $estId]);

        return redirect()->route('custom-fields.index', ['entity' => $data['entity']])->with('status', __('تمت إضافة الحقل «:label».', ['label' => $data['label']]));
    }

    public function update(Request $request, CustomField $customField): RedirectResponse
    {
        abort_unless($customField->establishment_id === $request->user()->establishment_id, 404);
        $data = $this->validated($request, $customField);
        unset($data['entity']); // القسم ثابت بعد الإنشاء
        $customField->update($data);

        return redirect()->route('custom-fields.index', ['entity' => $customField->entity])->with('status', __('تم تحديث الحقل «:label».', ['label' => $customField->label]));
    }

    /** تحريك الحقل لفوق/تحت في ترتيب النافذة */
    public function move(Request $request, CustomField $customField): RedirectResponse
    {
        abort_unless($customField->establishment_id === $request->user()->establishment_id, 404);
        $list = CustomField::where('establishment_id', $customField->establishment_id)->where('entity', $customField->entity)->orderBy('sort')->orderBy('id')->get()->values();
        $i = $list->search(fn ($f) => $f->id === $customField->id);
        $j = $request->input('dir') === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $list->count()) {
            $ids = $list->pluck('id')->all();
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $n => $id) {
                CustomField::whereKey($id)->update(['sort' => $n + 1]);
            }
        }

        return back();
    }

    /** حذف الحقل (القيم المحفوظة تنمسح من السجلات) */
    public function destroy(Request $request, CustomField $customField): RedirectResponse
    {
        abort_unless($customField->establishment_id === $request->user()->establishment_id, 404);
        $table = $customField->entity === 'product' ? 'products' : 'parties';
        $path = '$."'.$customField->id.'"';
        DB::transaction(function () use ($customField, $table, $path) {
            DB::table($table)->where('establishment_id', $customField->establishment_id)->whereNotNull('custom_fields')
                ->update(['custom_fields' => DB::raw(DB::connection()->getDriverName() === 'mysql'
                    ? "IF(JSON_LENGTH(JSON_REMOVE(custom_fields, '{$path}')) = 0, NULL, JSON_REMOVE(custom_fields, '{$path}'))"
                    : "NULLIF(json_remove(custom_fields, '{$path}'), '{}')")]);
            $customField->delete();
        });

        return back()->with('status', __('تم حذف الحقل «:label».', ['label' => $customField->label]));
    }

    private function validated(Request $request, ?CustomField $field = null): array
    {
        $options = collect(preg_split('/[\r\n،,]+/u', (string) $request->input('options_text')))->map(fn ($o) => trim($o))->filter()->unique()->values();
        $request->merge(['options' => $options->all()]);
        $data = $request->validate([
            'entity' => [$field ? 'nullable' : 'required', Rule::in(array_keys(CustomField::ENTITIES))],
            'label' => ['required', 'string', 'max:60', Rule::unique('custom_fields')->where('establishment_id', $request->user()->establishment_id)
                ->where('entity', $field?->entity ?? $request->input('entity'))->ignore($field?->id)],
            'type' => ['required', Rule::in(array_keys(CustomField::TYPES))],
            'options' => ['array', 'max:50', 'required_if:type,select'],
            'options.*' => ['string', 'max:60'],
            'is_required' => ['boolean'],
            'show_in_list' => ['boolean'],
            'is_active' => ['boolean'],
        ], ['label.unique' => __('يوجد حقل بنفس الاسم.'), 'options.required_if' => __('اكتب خيارات القائمة (كل خيار في سطر).')]);
        if ($field && $field->type !== $data['type'] && $this->hasValues($field)) {
            throw ValidationException::withMessages(['type' => __('الحقل يحتوي على قيم محفوظة — لا يمكن تغيير نوعه. أنشئ حقلًا جديدًا.')]);
        }
        $data['options'] = $data['type'] === 'select' ? $data['options'] : null;
        foreach (['is_required', 'show_in_list', 'is_active'] as $b) {
            $data[$b] = $request->boolean($b);
        }

        return $data;
    }

    private function hasValues(CustomField $f): bool
    {
        return DB::table($f->entity === 'product' ? 'products' : 'parties')->where('establishment_id', $f->establishment_id)
            ->whereRaw('json_extract(custom_fields, ?) IS NOT NULL', ['$."'.$f->id.'"'])->exists();
    }
}
