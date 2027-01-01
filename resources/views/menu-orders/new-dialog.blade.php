{{-- «طلب جديد» في الطلبات (TAS-3924): على طاولة أو بالهاتف (استلام، وسفري، وتوصيل)، والأصناف بالبحث والباركود وملاحظة المطبخ لكل سطر.
     يُحفظ طلبَ مطعم ويصل المطبخ كطلب نقطة البيع، والإجمالي بتسعير البيع على الخادم.
     العميل حقل واحد كنقطة البيع (TAS-3932): البحث أثناء الكتابة بالاسم أو الجوال، وإضافة عميل جديد بجواله من الحقل نفسه --}}
@php $mf = $form; $mOld = ['items' => old('items', [])]; @endphp
<x-form-dialog id="menu-order" :label="__('طلب')" :title="__('طلب جديد')" :action="route('menu-orders.store')" size="max-w-5xl" :submit="__('إرسال إلى المطبخ')"
    :hint="__('طلب على طاولة أو بالهاتف. يصل المطبخ مباشرة، ويُحصَّل عند التسليم أو بعد الأكل.')">
    <div class="grid gap-5 sm:col-span-2 lg:grid-cols-5" data-mn>
        <div class="min-w-0 space-y-3 lg:col-span-3">
            <div class="fd-sec">{{ __('الأصناف') }}</div>
            {{-- زر الكاميرا يضيفه productFinder.attach داخل غلاف الحقل، فلا data-cam-scan هنا (كان الزر يظهر خارج الحقل) --}}
            <input id="mn-search" class="input" placeholder="{{ __('اسم الصنف أو الرمز أو الباركود ثم Enter') }}" autocomplete="off">
            <div class="overflow-x-auto">
                <table class="table min-w-[30rem] text-sm">
                    <thead><tr><th>{{ __('الصنف') }}</th><th class="w-20">{{ __('الكمية') }}</th><th>{{ __('ملاحظة للمطبخ') }}</th><th class="w-20 text-end">{{ __('السعر') }}</th><th class="w-8"></th></tr></thead>
                    <tbody id="mn-lines"></tbody>
                </table>
            </div>
            <p id="mn-empty" class="py-6 text-center text-sm text-slate-500">{{ __('ابحث عن صنف أو امسح الباركود لإضافته.') }}</p>
            <div class="flex items-center justify-between rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60"><span class="font-bold">{{ __('الإجمالي التقريبي') }}</span><b class="text-lg tabular-nums" id="mn-total">0.00</b></div>
            <p class="text-xs text-slate-500">{{ __('يُحسب الإجمالي النهائي بأسعار الفرع والعروض عند الحفظ.') }}</p>
        </div>

        <div class="min-w-0 space-y-3 lg:col-span-2">
            <div class="fd-sec">{{ __('نوع الطلب') }}</div>
            @if (count($mf['branches']) > 1)
                <div><label class="label" for="mn-branch">{{ __('الفرع') }}</label><select id="mn-branch" name="branch_id" class="input">@foreach ($mf['branches'] as $b)<option value="{{ $b['id'] }}" @selected(old('branch_id') == $b['id'])>{{ $b['name'] }}</option>@endforeach</select></div>
            @else
                <input type="hidden" id="mn-branch" name="branch_id" value="{{ $mf['branches'][0]['id'] }}">
            @endif
            <div class="grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('نوع الطلب') }}" id="mn-services"></div>
            <div><label class="label" for="mn-party">{{ __('العميل') }}</label>
                <select id="mn-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('بلا عميل') }}</option>@foreach ($mf['parties'] as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected(old('party_id') == $p->id)>{{ $p->name }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500" data-mn-party-hint hidden>{{ __('للاستلام والتوصيل: اختر العميل أو أضفه بجواله من الحقل.') }}</p></div>
            <div class="grid gap-3 sm:grid-cols-2" data-mn-dine>
                <div data-mn-tables><label class="label" for="mn-table">{{ __('الطاولة') }}</label><select id="mn-table" name="table_id" class="input"></select></div>
                <div><label class="label" for="mn-guests">{{ __('عدد الأشخاص') }}</label><input id="mn-guests" name="guests" type="number" min="1" max="500" inputmode="numeric" dir="ltr" class="input" value="{{ old('guests') }}"></div>
            </div>
            <div data-mn-delivery hidden class="grid gap-3 sm:grid-cols-3">
                <div class="sm:col-span-2"><label class="label" for="mn-address">{{ __('عنوان التوصيل') }}</label><input id="mn-address" name="address" maxlength="300" class="input" value="{{ old('address') }}"></div>
                <div><label class="label" for="mn-fee">{{ __('رسوم التوصيل') }}</label><input id="mn-fee" name="delivery_fee" type="number" min="0" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ old('delivery_fee') }}"></div>
            </div>
            <div data-mn-contact hidden><label class="label" for="mn-time">{{ __('وقت الاستلام أو التوصيل') }}</label><input id="mn-time" name="time" maxlength="40" class="input" placeholder="{{ __('مثل: بعد 30 دقيقة') }}" value="{{ old('time') }}"></div>
            <div><label class="label" for="mn-notes">{{ __('ملاحظات الطلب') }}</label><input id="mn-notes" name="notes" maxlength="500" class="input" value="{{ old('notes') }}"></div>
        </div>
    </div>
</x-form-dialog>

<script>
    (() => {
        const F = @json($mf), OLD = @json($mOld), oldService = @json(old('service')), oldTable = @json(old('table_id'));
        const dlg = document.getElementById('menu-order'), form = dlg.querySelector('form'), body = document.getElementById('mn-lines');
        const $ = (s) => dlg.querySelector(s), esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const money = (v) => (+v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const branch = () => F.branches.find((b) => b.id == $('#mn-branch').value) || F.branches[0];

        function addRow(p, v = {}) {
            const tr = document.createElement('tr');
            tr.dataset.price = p.price;
            tr.innerHTML = `<td><div class="font-semibold">${esc(p.name)}</div><input type="hidden" data-f="product_id" value="${p.id}"></td>
                <td><input class="input !py-1" type="number" min="0.001" step="any" inputmode="decimal" dir="ltr" data-f="quantity" required></td>
                <td><input class="input !py-1" maxlength="200" data-f="note" placeholder="${esc(__('بدون بصل، حار…'))}"></td>
                <td class="text-end tabular-nums" data-total></td>
                <td><button type="button" class="text-slate-400 hover:text-rose-600" data-del aria-label="${esc(__('حذف'))}">✕</button></td>`;
            tr.querySelector('[data-f="quantity"]').value = v.quantity ?? 1;
            tr.querySelector('[data-f="note"]').value = v.note ?? '';
            tr.querySelector('[data-del]').onclick = () => { tr.remove(); renumber(); };
            body.append(tr);
            renumber();
        }
        function renumber() {
            let total = 0;
            [...body.children].forEach((tr, i) => {
                tr.querySelectorAll('[data-f]').forEach((el) => el.name = `items[${i}][${el.dataset.f}]`);
                const line = (+tr.dataset.price || 0) * (+tr.querySelector('[data-f="quantity"]').value || 0);
                tr.querySelector('[data-total]').textContent = money(line);
                total += line;
            });
            $('#mn-total').textContent = money(total + (form.service?.value === 'delivery' ? (+$('#mn-fee').value || 0) : 0));
            $('#mn-empty').hidden = body.children.length > 0;
        }
        const pick = (p) => {
            const same = [...body.children].find((tr) => +tr.querySelector('[data-f="product_id"]').value === p.id && !tr.querySelector('[data-f="note"]').value);
            if (same) { const q = same.querySelector('[data-f="quantity"]'); q.value = +q.value + 1; renumber(); } else addRow(p);
        };

        // أنواع الطلب وطاولات الفرع المختار (الطاولة المشغولة تظهر معطّلة)
        function services() {
            const b = branch(), cur = form.service?.value || oldService;
            $('#mn-services').innerHTML = b.services.map((s) => `<label class="pk-seg"><input type="radio" name="service" value="${s.key}" class="sr-only"><span>${esc(s.name)}</span></label>`).join('');
            const pickS = b.services.some((s) => s.key === cur) ? cur : b.services[0]?.key;
            // defaultChecked أيضًا: النافذة تُفرَّغ (reset) عند فتحها، فيبقى النوع مختارًا ولا يُرسل الطلب بلا نوع
            if (pickS) { const r = form.querySelector(`input[name=service][value="${pickS}"]`); r.checked = r.defaultChecked = true; }
            $('#mn-table').innerHTML = `<option value="">— ${esc(__('بدون طاولة'))} —</option>` + b.tables.map((t) => `<option value="${t.id}" ${t.busy ? 'disabled' : ''}>${esc(t.name)}${t.busy ? ' · ' + esc(__('مشغولة')) : ''}</option>`).join('');
            if (oldTable) $('#mn-table').value = oldTable;
            $('[data-mn-tables]').hidden = !b.tables.length;
            sync();
        }
        function sync() {
            const s = form.service?.value, contact = s === 'pickup' || s === 'delivery';
            $('[data-mn-dine]').hidden = s !== 'dine_in';
            $('[data-mn-contact]').hidden = !(contact || s === 'takeaway');
            $('[data-mn-delivery]').hidden = s !== 'delivery';
            $('#mn-address').required = s === 'delivery' && !$('#mn-party').value;
            // الاستلام والتوصيل يحتاجان عميلًا بجواله، فالحقل إجباري لهما (الـselect تحت زر الاختيار يحمل required ورسالة المتصفح)
            $('#mn-party').required = contact;
            $('[data-mn-party-hint]').hidden = !contact || !!$('#mn-party').value;
            renumber();
        }

        dlg.addEventListener('input', (e) => { if (e.target.closest('#mn-lines') || e.target.id === 'mn-fee') renumber(); });
        dlg.addEventListener('change', (e) => { if (e.target.id === 'mn-branch') services(); else if (e.target.name === 'service' || e.target.id === 'mn-party') sync(); });
        addEventListener('DOMContentLoaded', () => {
            productFinder.attach(document.getElementById('mn-search'), { items: F.products, onPick: pick, add: false });
            OLD.items.forEach((v) => { const p = F.products.find((x) => x.id === +v.product_id); if (p) addRow(p, v); });
            services();
        });
    })();
</script>
