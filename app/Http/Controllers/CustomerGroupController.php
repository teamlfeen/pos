<?php

namespace App\Http\Controllers;

use App\Models\CustomerGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** مجموعات العملاء (جملة، شركات، موظفين…): كل مجموعة لها قائمة أسعار افتراضية */
class CustomerGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $g = CustomerGroup::create($this->validated($request) + ['establishment_id' => $request->user()->establishment_id]);

        return redirect()->route('price-lists.index', ['tab' => 'groups'])->with('status', __('تمت إضافة المجموعة «:name».', ['name' => $g->name]));
    }

    public function update(Request $request, CustomerGroup $group): RedirectResponse
    {
        abort_unless($group->establishment_id === $request->user()->establishment_id, 404);
        $group->update($this->validated($request, $group));

        return back()->with('status', __('تم تحديث المجموعة «:name».', ['name' => $group->name]));
    }

    public function destroy(Request $request, CustomerGroup $group): RedirectResponse
    {
        abort_unless($group->establishment_id === $request->user()->establishment_id, 404);
        $n = $group->parties()->count();
        $group->delete(); // العملاء يبقون بدون مجموعة (nullOnDelete)

        return back()->with('status', ($n ? __('تم حذف المجموعة «:name» وفك ربط :count عميل.', ['name' => $group->name, 'count' => $n]) : __('تم حذف المجموعة «:name».', ['name' => $group->name])));
    }

    private function validated(Request $request, ?CustomerGroup $group = null): array
    {
        $estId = $request->user()->establishment_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('customer_groups')->where('establishment_id', $estId)->ignore($group?->id)],
            'price_list_id' => ['nullable', 'integer', Rule::exists('price_lists', 'id')->where('establishment_id', $estId)],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['name.unique' => __('توجد مجموعة بنفس الاسم.')]);
    }
}
