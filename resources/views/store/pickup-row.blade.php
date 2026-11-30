{{-- سطر «الاستلام من: <الفرع> · متوفر» وزر «تغيير» (Pickup.bind في store/layout). $split: خانة موافقة العميل على التجهيز من أكثر من فرع --}}
<div id="{{ $id }}" hidden class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900" data-pickup-row>
    <svg class="mt-0.5 h-5 w-5 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l1.5-5h15L21 9M3 9h18M3 9v1a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0V9M5 13v7h14v-7M10 20v-4h4v4"/></svg>
    <div class="min-w-0 flex-1">
        <div class="leading-6"><span class="text-slate-500">الاستلام من:</span> <b data-pk-name></b> <span class="text-slate-400" aria-hidden="true">·</span> <span data-pk-status class="font-semibold"></span></div>
        <div data-pk-note class="mt-1 hidden text-xs leading-5 text-amber-700 dark:text-amber-400"></div>
        @if (! empty($split))
            <label data-pk-split class="mt-2 hidden cursor-pointer items-start gap-2 text-xs leading-5"><input type="checkbox" name="split" value="1" class="mt-0.5"> <span>أوافق على تجهيز طلبي من أكثر من فرع ثم استلامه من هذا الفرع.</span></label>
        @endif
    </div>
    <button type="button" data-pk-change class="shrink-0 self-center rounded-lg px-2.5 py-1 font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">تغيير</button>
</div>
