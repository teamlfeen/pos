@props(['id', 'label', 'action', 'wide' => false])
{{-- نافذة إضافة/تعديل: openForm('id') للإضافة، openForm('id', {...}, url) للتعديل --}}
<dialog id="{{ $id }}" data-label="{{ $label }}" class="m-auto w-full {{ $wide ? 'max-w-2xl' : 'max-w-lg' }} rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
    <form method="POST" action="{{ $action }}" data-store-action="{{ $action }}" class="space-y-4 p-6">
        @csrf
        <input type="hidden" name="_method" value="POST">
        <div class="flex items-center justify-between">
            <h3 data-title class="text-lg font-bold">إضافة {{ $label }}</h3>
            <button type="button" class="text-slate-400 hover:text-slate-900 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="إغلاق">✕</button>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">{{ $slot }}</div>
        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
            <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button>
            <button class="btn btn-primary">حفظ</button>
        </div>
    </form>
</dialog>
