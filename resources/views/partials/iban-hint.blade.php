{{-- تلميح البنك تحت كل حقل آيبان (TAS-3357): شعار البنك واسمه فور اكتمال آيبان سعودي صحيح، والبنك بلا شعار بأول حرف كمكوّن x-bank.
     الحقول: name="iban" وname="landlord_iban" وما عليه data-iban-input. الحقل data-iban-input (حساب التسوية) صارم: يرفض الآيبان غير الصحيح،
     وغيره يقبل الآيبان الأجنبي فيكتفي بالتلميح. يُعاد الفحص عند الكتابة وعند فتح نافذة مُلئت قيمها (openForm) --}}
@once
<script>
    (() => {
        const banks = @json(collect(\App\Support\Banks::LIST)->keys()->mapWithKeys(fn ($c) => [$c => ['n' => $n = __(\App\Support\Banks::get($c)['name']), 'logo' => \App\Support\Banks::get($c)['logo'], 'i' => \App\Support\Banks::initial($n)]]));
        const BAD = @js(__('الآيبان غير صحيح: يبدأ بـ SA ويليه 22 رقمًا، وتحقّق من الأرقام.'));
        const valid = v => {
            if (!/^SA\d{22}$/.test(v)) return false;
            const d = (v.slice(4) + v.slice(0, 4)).replace(/[A-Z]/g, c => c.charCodeAt(0) - 55);
            let r = 0; for (let i = 0; i < d.length; i += 7) r = Number(String(r) + d.slice(i, i + 7)) % 97;
            return r === 1;
        };
        const outFor = input => {
            let out = input.parentElement.querySelector('[data-iban-bank]');
            if (!out) {
                out = document.createElement('p');
                out.className = 'mt-1 text-xs text-slate-500'; out.dataset.ibanBank = ''; out.setAttribute('aria-live', 'polite');
                input.after(out);
            }
            if (out.dataset.hint === undefined) out.dataset.hint = out.textContent;
            return out;
        };
        const check = input => {
            const out = outFor(input), strict = input.hasAttribute('data-iban-input'), hint = out.dataset.hint;
            const v = input.value.replace(/[\s-]+/g, '').toUpperCase();
            const ok = valid(v), bank = ok ? banks[v.slice(4, 6)] : null, bad = /^SA/.test(v) && v.length >= 24 && !ok;
            if (strict) input.setCustomValidity(bad ? BAD : '');
            out.replaceChildren();
            out.classList.add('flex', 'items-center', 'gap-2');
            if (bank) {
                const box = document.createElement('span');
                box.setAttribute('aria-hidden', 'true');
                if (bank.logo) {
                    const img = document.createElement('img');
                    box.className = 'inline-flex h-5 w-9 shrink-0 items-center justify-center overflow-hidden rounded border border-slate-200 bg-white p-0.5 dark:border-slate-700';
                    img.src = bank.logo; img.alt = ''; img.className = 'max-h-full max-w-full object-contain';
                    box.append(img);
                } else {
                    box.className = 'inline-flex h-5 w-9 shrink-0 items-center justify-center rounded border border-slate-200 bg-slate-100 text-[11px] font-bold text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300';
                    box.textContent = bank.i;
                }
                out.append(box);
            }
            const text = bank ? @js(__('البنك: :bank')).replace(':bank', bank.n) : ok ? @js(__('آيبان صحيح')) : bad ? BAD : hint;
            if (text) out.append(document.createTextNode(text));
            out.hidden = !text;
        };
        const SEL = 'input[name="iban"]:not([type=hidden]), input[name="landlord_iban"], [data-iban-input]';
        document.addEventListener('input', e => e.target.matches?.(SEL) && check(e.target));
        document.addEventListener('change', e => e.target.matches?.(SEL) && check(e.target));
        // القيم التي تملؤها النوافذ عند التعديل لا تطلق input: يُعاد الفحص بعد فتح أي نافذة
        const all = () => document.querySelectorAll(SEL).forEach(i => i.value && check(i));
        document.addEventListener('click', () => setTimeout(all, 80), true);
        addEventListener('DOMContentLoaded', all);
    })();
</script>
@endonce
