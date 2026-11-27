@php $canEdit = auth()->user()->can('stock'); @endphp
<x-layouts.app title="استدعاء المنتجات" subtitle="لما يطلع عيب مصنعي أو خطر سلامة في صنف: حدّد الدفعات أو الأرقام التسلسلية، والنظام يطلع العملاء اللي اشتروه، ويوقف بيعه، ويتابع التواصل معهم لين المعالجة.">
    <x-slot:actions>@if ($canEdit)<button type="button" class="btn btn-primary" onclick='openForm("dlg-recall", {reason: "defect", action: "replace", block_sales: 1, message: @json($defaultMessage)})'>+ استدعاء</button>@endif</x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat label="استدعاءات مفتوحة" :value="$counts['open']" :tone="$counts['open'] ? 'warn' : null" />
        <x-stat label="عملاء بانتظار التواصل" :value="$pending" :tone="$pending ? 'bad' : 'good'" />
        <x-stat label="استدعاءات مغلقة" :value="$counts['closed']" />
    </div>

    <div class="mb-4 flex flex-wrap gap-1">
        @foreach (['' => ['الكل', $counts['all']], 'open' => ['مفتوح', $counts['open']], 'closed' => ['مغلق', $counts['closed']]] as $k => [$label, $n])
            <a href="{{ route('recalls.index', array_filter(['status' => $k])) }}" @class(['btn !py-1.5', 'btn-primary' => (string) $status === $k, 'btn-ghost' => (string) $status !== $k])>{{ $label }} <span class="text-xs tabular-nums opacity-70">{{ $n }}</span></a>
        @endforeach
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>الاستدعاء</th><th>الصنف</th><th>السبب / الإجراء</th><th>النطاق</th><th class="text-center">العملاء</th><th>التقدم</th><th class="text-center">الحالة</th></tr></thead>
            <tbody>
            @forelse ($recalls as $r)
                @php $pct = $r->contacts_count ? round($r->done_count / $r->contacts_count * 100) : 0; @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('recalls.show', $r) }}" class="font-semibold text-brand-600 hover:underline" dir="ltr">{{ $r->number }}</a><div class="text-xs text-slate-500">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</div></td>
                    <td class="min-w-40"><div class="font-medium">{{ $r->product?->name }}</div><div class="text-xs text-slate-500" dir="ltr">#{{ $r->product?->sku }}</div></td>
                    <td class="min-w-36 text-sm">{{ \App\Models\ProductRecall::REASONS[$r->reason] ?? $r->reason }}<div class="text-xs text-slate-500">{{ \App\Models\ProductRecall::ACTIONS[$r->action] ?? '' }}@if ($r->agent) · {{ $r->agent->name }}@endif</div></td>
                    <td class="min-w-44 text-xs text-slate-500">{{ $r->scopeLine() }}</td>
                    <td class="text-center tabular-nums">{{ $r->contacts_count }}@if ($r->pending_count)<div class="text-xs text-amber-700 dark:text-amber-400">{{ $r->pending_count }} بانتظار</div>@endif</td>
                    <td class="min-w-32"><div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div></div><div class="mt-1 text-xs tabular-nums text-slate-500">{{ $r->done_count }}/{{ $r->contacts_count }} تمت معالجتهم</div></td>
                    <td class="text-center"><span @class(['badge whitespace-nowrap', 'badge-warn' => $r->isOpen(), 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $r->isOpen()])>{{ $r->isOpen() ? 'مفتوح' : 'مغلق' }}</span>@if ($r->isOpen() && $r->block_sales)<div class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">البيع موقوف</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">لا توجد استدعاءات.@if ($canEdit) أنشئ استدعاء لما يبلّغك المورد أو الوكيل بعيب في صنف.@endif</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($recalls->hasPages())<div class="p-4">{{ $recalls->links() }}</div>@endif
    </div>

    @if ($canEdit)
        <x-form-dialog id="dlg-recall" label="استدعاء" :action="route('recalls.store')" wide>
            <div class="sm:col-span-2"><label class="label" for="rc-product">الصنف المستدعى</label>
                <select id="rc-product" name="product_id" class="input" required data-picker="product" data-picker-add="0"><option value="">اختر الصنف…</option>@foreach ($products as $p)<option value="{{ $p->id }}" data-agent="{{ $p->warranty_agent_id }}" data-batches="{{ (int) $p->track_batches }}" data-serials="{{ (int) $p->track_serials }}">{{ $p->name }}{{ $p->sku ? ' — '.$p->sku : '' }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">يشمل كل متغيرات الصنف.</p></div>
            <div><label class="label">السبب</label><select name="reason" class="input">@foreach (\App\Models\ProductRecall::REASONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div><label class="label">الإجراء للعميل</label><select name="action" class="input">@foreach (\App\Models\ProductRecall::ACTIONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">وصف العيب</label><textarea name="description" rows="2" class="input" placeholder="مثال: ارتفاع حرارة البطارية أثناء الشحن"></textarea></div>
            <div><label class="label">أرقام الدفعات (اختياري)</label><input name="batches" class="input" dir="ltr" placeholder="L2410-1, L2410-4"><p class="mt-1 text-xs text-slate-500">فاضي = كل الدفعات.</p></div>
            <div><label class="label">الوكيل / المورد المسؤول</label><select name="warranty_agent_id" class="input"><option value="">—</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">أرقام تسلسلية / IMEI (اختياري)</label><textarea name="serials" rows="2" class="input" dir="ltr" placeholder="كل رقم في سطر أو بينها فاصلة"></textarea></div>
            <div><label class="label">مبيع من تاريخ</label><input type="date" name="sold_from" class="input"></div>
            <div><label class="label">إلى تاريخ</label><input type="date" name="sold_to" class="input"></div>
            <div class="sm:col-span-2"><label class="label">رسالة العميل</label><textarea name="message" rows="4" class="input"></textarea><p class="mt-1 text-xs text-slate-500">المتغيرات: {name} {product} {invoice} {action} {store}</p></div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="block_sales" value="0"><input type="checkbox" name="block_sales" value="1" checked> إيقاف بيع الصنف لين يتقفل الاستدعاء</label>
        </x-form-dialog>
        <script>
            // الوكيل الافتراضي = وكيل ضمان الصنف
            document.getElementById('rc-product')?.addEventListener('change', e => {
                const o = e.target.selectedOptions[0], a = e.target.form.elements.warranty_agent_id;
                if (o?.dataset.agent && a && !a.value) a.value = o.dataset.agent;
            });
        </script>
    @endif
</x-layouts.app>
