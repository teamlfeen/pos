@props(['cols' => 1, 'icon' => null, 'hint' => null, 'filtered' => null, 'clear' => null, 'compact' => false])
{{-- صف الحالة الفارغة داخل جدول: <x-empty-row :cols="5">لا توجد أصناف.</x-empty-row> (والإجراء في <x-slot:action>) --}}
<tr class="empty-row"><td colspan="{{ $cols }}">
    <x-empty :icon="$icon" :hint="$hint" :filtered="$filtered" :clear="$clear" :compact="$compact" :actions="$action ?? null" {{ $attributes }}>{{ $slot }}</x-empty>
</td></tr>
