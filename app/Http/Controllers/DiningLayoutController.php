<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DiningFloor;
use App\Models\DiningSection;
use App\Models\DiningTable;
use App\Models\RestaurantOrder;
use App\Services\DiningLayout;
use App\Services\Seating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * صفحة الطاولات (TAS-3616): طوابق الفرع وأقسامها وطاولاتها، والإنشاء الجماعي. لفروع فيها صالة فقط
 * (نشاط مطعم غير سحابي)، والمطبخ السحابي بلا طاولات.
 */
class DiningLayoutController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = DiningLayout::branches($user->establishment_id)->whereIn('id', $user->branchIds())
            ->with(['activity:id,mode', 'diningFloors.sections', 'diningTables' => fn ($q) => $q->with('openOrder:id,public_id,dining_table_id,number,total,created_at')->withCount('openOrders')->orderBy('sort')->orderBy('id')])
            ->orderBy('name')->get();
        $branch = $branches->firstWhere('id', $request->integer('branch')) ?? $branches->first();
        // فرع فيه طاولات بلا مكان (لم يمر بالترحيل، مثل نسخة قديمة): تُجمع في القسم الافتراضي
        if ($branch && $branch->diningTables->whereNull('dining_section_id')->isNotEmpty()) {
            $section = DiningLayout::ensure($branch);
            DiningTable::query()->where('branch_id', $branch->id)->whereNull('dining_section_id')->update(DiningLayout::placeAttrs($section));
            $branch->load('diningFloors.sections', 'diningTables');
        }
        $floors = $branch?->diningFloors ?? collect();
        $floor = $floors->firstWhere('public_id', $request->query('floor')) ?? $floors->first();

        return view('restaurant.tables', ['branches' => $branches, 'branch' => $branch, 'floors' => $floors, 'floor' => $floor]);
    }

    public function storeFloor(Request $request): RedirectResponse
    {
        $data = $this->floorData($request, true);
        $branch = $this->branch($request, (int) $data['branch_id']);
        $floor = DiningFloor::create(['establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'is_active' => true,
            'sort' => $data['sort'] ?? (int) DiningFloor::query()->where('branch_id', $branch->id)->max('sort') + 1] + collect($data)->only('name', 'name_en')->all());

        return $this->back($floor->branch_id, $floor, __('أُضيف الطابق «:name». أضف إليه قسمًا ثم الطاولات.', ['name' => $floor->name]));
    }

    public function updateFloor(Request $request, DiningFloor $floor): RedirectResponse
    {
        $this->branch($request, $floor->branch_id);
        $data = $this->floorData($request, false);
        $floor->update(collect($data)->only('name', 'name_en', 'sort')->all() + ['is_active' => $request->boolean('is_active', true)]);

        return $this->back($floor->branch_id, $floor, __('حُفظ الطابق.'));
    }

    public function destroyFloor(Request $request, DiningFloor $floor): RedirectResponse
    {
        $this->branch($request, $floor->branch_id);
        if ($floor->tables()->exists()) {
            return back()->with('error', __('في الطابق طاولات. انقلها إلى طابق آخر أو احذفها أولًا، أو أوقف الطابق.'));
        }
        $floor->delete();

        return $this->back($floor->branch_id, null, __('حُذف الطابق.'));
    }

    public function storeSection(Request $request): RedirectResponse
    {
        $data = $this->sectionData($request);
        $floor = $this->floor($request, (int) $data['dining_floor_id']);
        $section = DiningSection::create(['establishment_id' => $floor->establishment_id, 'branch_id' => $floor->branch_id, 'is_active' => true,
            'sort' => $data['sort'] ?? (int) DiningSection::query()->where('dining_floor_id', $floor->id)->max('sort') + 1]
            + collect($data)->only('dining_floor_id', 'name', 'name_en', 'kind')->all());

        return $this->back($floor->branch_id, $floor, __('أُضيف القسم «:name».', ['name' => $section->name]));
    }

    public function updateSection(Request $request, DiningSection $section): RedirectResponse
    {
        $this->branch($request, $section->branch_id);
        $data = $this->sectionData($request);
        $floor = $this->floor($request, (int) $data['dining_floor_id']);
        abort_unless($floor->branch_id === $section->branch_id, 404);
        $section->update(collect($data)->only('dining_floor_id', 'name', 'name_en', 'kind', 'sort')->all() + ['is_active' => $request->boolean('is_active', true)]);
        // القسم نُقل إلى طابق آخر: طاولاته معه
        DiningTable::query()->where('dining_section_id', $section->id)->update(['dining_floor_id' => $floor->id]);

        return $this->back($section->branch_id, $floor, __('حُفظ القسم.'));
    }

    public function destroySection(Request $request, DiningSection $section): RedirectResponse
    {
        $this->branch($request, $section->branch_id);
        if ($section->tables()->exists()) {
            return back()->with('error', __('في القسم طاولات. انقلها إلى قسم آخر أو احذفها أولًا، أو أوقف القسم.'));
        }
        $section->delete();

        return $this->back($section->branch_id, $section->floor, __('حُذف القسم.'));
    }

    public function storeTable(Request $request): RedirectResponse
    {
        $data = $this->tableData($request);
        $section = $this->section($request, (int) $data['dining_section_id']);
        if (DiningTable::query()->where(['branch_id' => $section->branch_id, 'name' => $data['name']])->exists()) {
            throw ValidationException::withMessages(['name' => __('يوجد في الفرع طاولة بالاسم «:name».', ['name' => $data['name']])]);
        }
        DiningTable::create(DiningLayout::placeAttrs($section) + ['sort' => (int) DiningTable::query()->where('branch_id', $section->branch_id)->max('sort') + 1]
            + $this->tableAttrs($data));

        return $this->back($section->branch_id, $section->floor, __('أُضيفت الطاولة.'));
    }

    public function updateTable(Request $request, DiningTable $table): RedirectResponse
    {
        $this->branch($request, $table->branch_id);
        $data = $this->tableData($request);
        $section = $this->section($request, (int) $data['dining_section_id']);
        abort_unless($section->branch_id === $table->branch_id, 404);
        if (DiningTable::query()->where(['branch_id' => $table->branch_id, 'name' => $data['name']])->whereKeyNot($table->id)->exists()) {
            throw ValidationException::withMessages(['name' => __('يوجد في الفرع طاولة بالاسم «:name».', ['name' => $data['name']])]);
        }
        $table->update(DiningLayout::placeAttrs($section) + $this->tableAttrs($data) + collect($data)->only('sort')->all() + ['is_active' => $request->boolean('is_active', true)]);

        return $this->back($table->branch_id, $section->floor, __('حُفظت الطاولة.'));
    }

    public function destroyTable(Request $request, DiningTable $table): RedirectResponse
    {
        $this->branch($request, $table->branch_id);
        if ($table->openOrder()->exists()) {
            return back()->with('error', __('على الطاولة طلب مفتوح. ادفعه أو انقله أولًا.'));
        }
        RestaurantOrder::query()->where('dining_table_id', $table->id)->exists() ? $table->update(['is_active' => false]) : $table->delete();

        return back()->with('status', __('حُذفت الطاولة.'));
    }

    /** «أضف 10 طاولات من T11 إلى T20 في الطابق الأول، قسم العائلات، بسعة 4» */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dining_section_id' => ['required', 'integer'],
            'prefix' => ['nullable', 'string', 'max:40'],
            'from' => ['required', 'integer', 'min:0', 'max:9999'],
            'to' => ['required', 'integer', 'min:0', 'max:9999', 'gte:from', fn ($a, $v, $fail) => (int) $v - (int) $request->input('from') >= 200 && $fail(__('الحد 200 طاولة في المرة الواحدة.'))],
        ] + $this->capacityRules(), [], $this->names() + ['prefix' => __('البادئة'), 'from' => __('من رقم'), 'to' => __('إلى رقم')]);
        $section = $this->section($request, (int) $data['dining_section_id']);
        [$made, $skipped] = DiningLayout::bulk($section, (string) ($data['prefix'] ?? ''), (int) $data['from'], (int) $data['to'], $this->tableAttrs($data));
        $msg = __('أُضيفت :n طاولة إلى «:section».', ['n' => $made, 'section' => $section->name]);
        if ($skipped) {
            $msg .= ' '.__('وتُخطّيت :n موجودة بالاسم نفسه: :names.', ['n' => count($skipped), 'names' => implode('، ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? '…' : '')]);
        }

        return $this->back($section->branch_id, $section->floor, $msg, $made ? 'status' : 'warning');
    }

    private function back(int $branchId, ?DiningFloor $floor, string $msg, string $key = 'status'): RedirectResponse
    {
        return redirect()->route('restaurant.tables.index', array_filter(['branch' => $branchId, 'floor' => $floor?->public_id]))->with($key, $msg);
    }

    private function floorData(Request $request, bool $new): array
    {
        return $request->validate([
            'branch_id' => [$new ? 'required' : 'nullable', 'integer'],
            'name' => ['required', 'string', 'max:60'], 'name_en' => ['nullable', 'string', 'max:60'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [], ['name' => __('اسم الطابق'), 'name_en' => __('الاسم بالإنجليزية')]);
    }

    private function sectionData(Request $request): array
    {
        return $request->validate([
            'dining_floor_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:60'], 'name_en' => ['nullable', 'string', 'max:60'],
            'kind' => ['required', Rule::in(array_keys(DiningLayout::KINDS))],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [], ['dining_floor_id' => __('الطابق'), 'name' => __('اسم القسم'), 'name_en' => __('الاسم بالإنجليزية'), 'kind' => __('النوع')]);
    }

    private function tableData(Request $request): array
    {
        return $request->validate([
            'dining_section_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:50'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ] + $this->capacityRules(), [], $this->names() + ['name' => __('اسم الطاولة')]);
    }

    private function capacityRules(): array
    {
        return [
            'min_seats' => ['nullable', 'integer', 'min:1', 'max:100', 'lte:seats'],
            'seats' => ['nullable', 'required_unless:open_seating,1', 'integer', 'min:1', 'max:100'], // سعة المنطقة بلا ترقيم اختيارية (TAS-3937)
            'open_seating' => ['nullable', 'boolean'],
            'kind' => ['nullable', Rule::in(array_keys(DiningLayout::KINDS))],
            'shape' => ['nullable', Rule::in(array_keys(DiningLayout::SHAPES))],
            'unit_type' => ['nullable', Rule::in(array_keys(Seating::TYPES))], // طاولة أو جلسة أو غرفة (TAS-3703)
        ];
    }

    private function names(): array
    {
        return ['dining_section_id' => __('القسم'), 'min_seats' => __('أقل عدد'), 'seats' => __('أكثر عدد'), 'open_seating' => __('منطقة جلوس بلا ترقيم'), 'kind' => __('النوع'), 'shape' => __('الشكل'), 'unit_type' => __('طريقة الجلوس')];
    }

    /** النوع الفارغ = يُورث من القسم، والمنطقة بلا ترقيم بلا سعة = 0 (بلا حد) */
    private function tableAttrs(array $data): array
    {
        $open = ! empty($data['open_seating']);

        return collect($data)->only('name')->all() + ['seats' => (int) ($data['seats'] ?? 0), 'open_seating' => $open, 'unit_type' => $data['unit_type'] ?? 'table',
            'min_seats' => $open ? null : ($data['min_seats'] ?? null), 'kind' => $data['kind'] ?? null, 'shape' => $open ? null : ($data['shape'] ?? null)];
    }

    private function branch(Request $request, int $id): Branch
    {
        abort_unless($request->user()->can('settings'), 403);

        $branch = Branch::with('establishment', 'activity')->where('establishment_id', $request->user()->establishment_id)->whereIn('id', $request->user()->branchIds())->findOrFail($id);
        // الفرع السحابي أو غير المطعم بلا صالة فلا طاولات
        abort_unless(DiningLayout::hasDining($branch), 404);

        return $branch;
    }

    private function floor(Request $request, int $id): DiningFloor
    {
        $floor = DiningFloor::query()->where('establishment_id', $request->user()->establishment_id)->findOrFail($id);
        $this->branch($request, $floor->branch_id);

        return $floor;
    }

    private function section(Request $request, int $id): DiningSection
    {
        $section = DiningSection::with('floor')->where('establishment_id', $request->user()->establishment_id)->findOrFail($id);
        $this->branch($request, $section->branch_id);

        return $section;
    }
}
