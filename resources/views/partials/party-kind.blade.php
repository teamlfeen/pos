{{-- نوع الطرف (فرد/شركة) كأزرار مقسّمة: الشركة تفتح تاب الضريبة والعنوان الوطني --}}
<div class="sm:col-span-2">
    <span class="label">النوع</span>
    <div class="grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="النوع">
        <label class="pk-seg"><input type="radio" name="kind" value="individual" class="sr-only" @checked($default === 'individual')><span>فرد</span></label>
        <label class="pk-seg"><input type="radio" name="kind" value="company" class="sr-only" @checked($default === 'company')><span>شركة / مؤسسة</span></label>
    </div>
</div>
