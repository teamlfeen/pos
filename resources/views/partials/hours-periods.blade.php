{{-- فترات الدوام (حقول القالب بلا أسماء، وsync() يسمّيها) في اليوم (صباحية ومسائية…): $name اسم الحقل (periods أو hours[periods])، و$periods [{from, to}]، و$sync = في نافذة form-dialog (تُملأ من _periods) --}}
@php
    $id = $id ?? 'hp';
    $row = fn ($i, $p) => '<div class="flex items-end gap-2" data-period>'
        .'<div class="min-w-0 flex-1"><label class="label" for="'.$id.'-'.$i.'-from">'.e(__('من')).'</label><input id="'.$id.'-'.$i.'-from" data-k="from" '.($i === null ? '' : 'name="'.$name.'['.$i.']['.'from]" ').'type="time" class="input" dir="ltr" required value="'.e($p['from'] ?? '').'"></div>'
        .'<div class="min-w-0 flex-1"><label class="label" for="'.$id.'-'.$i.'-to">'.e(__('إلى')).'</label><input id="'.$id.'-'.$i.'-to" data-k="to" '.($i === null ? '' : 'name="'.$name.'['.$i.']['.'to]" ').'type="time" class="input" dir="ltr" required value="'.e($p['to'] ?? '').'"></div>'
        .'<button type="button" class="btn btn-ghost mb-0.5 shrink-0 !px-2.5" data-periods-remove aria-label="'.e(__('حذف الفترة')).'" title="'.e(__('حذف الفترة')).'">✕</button>'
        .'</div>';
@endphp
<div class="space-y-2 sm:col-span-2" data-periods data-name="{{ $name }}" data-id="{{ $id }}" data-max="{{ \App\Services\BranchMenu::MAX_PERIODS }}">
    <div data-periods-rows class="space-y-2">
        @foreach (array_values($periods) as $i => $p){!! $row($i, $p) !!}@endforeach
    </div>
    <template data-periods-tpl>{!! $row(null, []) !!}</template>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" class="btn btn-ghost !px-2.5 !py-1 text-xs" data-periods-add>+ {{ __('إضافة فترة') }}</button>
        <span class="text-xs text-slate-500">{{ __('مثل فترة صباحية وفترة مسائية. حتى :n فترات في اليوم.', ['n' => \App\Services\BranchMenu::MAX_PERIODS]) }}</span>
    </div>
    @if ($sync ?? false)<input type="hidden" name="_periods" data-periods-src data-on-open>@endif
</div>
@once
<script>
    // فترات الدوام: إضافة وحذف وترقيم الحقول، ومزامنة _periods (JSON) لتعبئة النافذة وإعادتها بعد خطأ التحقق
    (() => {
        const rows = (box) => [...box.querySelector('[data-periods-rows]').children];
        const sync = (box) => {
            // منتقي الوقت (datepicker.js) يضيف بعد كل حقل حقلًا ظاهرًا ‎<id>-dp‎ وتشير إليه التسمية
            rows(box).forEach((r, i) => r.querySelectorAll('input[data-k]').forEach((inp) => {
                inp.name = `${box.dataset.name}[${i}][${inp.dataset.k}]`;
                inp.id = `${box.dataset.id}-${i}-${inp.dataset.k}`;
                if (inp._dpProxy) inp._dpProxy.id = `${inp.id}-dp`;
                inp.previousElementSibling.htmlFor = inp._dpProxy ? `${inp.id}-dp` : inp.id;
            }));
            const n = rows(box).length;
            box.querySelector('[data-periods-add]').hidden = n >= +box.dataset.max;
            rows(box).forEach((r) => r.querySelector('[data-periods-remove]').hidden = n < 2);
            const src = box.querySelector('[data-periods-src]');
            if (src) src.value = JSON.stringify(rows(box).map((r) => ({ from: r.querySelector('[data-k=from]').value, to: r.querySelector('[data-k=to]').value })));
        };
        const add = (box, p = {}) => {
            const row = box.querySelector('[data-periods-tpl]').content.firstElementChild.cloneNode(true);
            row.querySelector('[data-k=from]').value = p.from || '';
            row.querySelector('[data-k=to]').value = p.to || '';
            box.querySelector('[data-periods-rows]').append(row);
        };
        document.addEventListener('click', (e) => {
            const a = e.target.closest('[data-periods-add]'), r = e.target.closest('[data-periods-remove]');
            const box = (a || r)?.closest('[data-periods]');
            if (!box) return;
            if (a) { add(box); sync(box); rows(box).at(-1).querySelector('input').focus(); }
            if (r && rows(box).length > 1) { r.closest('[data-period]').remove(); sync(box); }
        });
        const edited = (e) => { const box = e.target.closest?.('[data-period]')?.closest('[data-periods]'); if (box) sync(box); };
        document.addEventListener('input', edited);
        document.addEventListener('change', edited);
        // openForm يطلق change على [data-on-open] بلا bubbles، فالمستمع على الحقل نفسه
        const load = (e) => {
            const box = e.target.closest('[data-periods]');
            let list = [];
            try { list = JSON.parse(e.target.value || '[]'); } catch {}
            box.querySelector('[data-periods-rows]').replaceChildren();
            (list.length ? list : [{}]).forEach((p) => add(box, p));
            sync(box);
        };
        addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-periods]').forEach(sync);
            document.querySelectorAll('[data-periods-src]').forEach((src) => src.addEventListener('change', load));
        });
    })();
</script>
@endonce
