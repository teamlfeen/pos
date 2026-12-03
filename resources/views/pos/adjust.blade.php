{{-- تعديلات الفاتورة: تحت الإجمالي في التجزئة (#91) وفي نافذة الدفع للمطعم (TAS-3001): خصم الفاتورة (Alt+D)، وكود الخصم، والسائح، وقائمة الأسعار.
     صف لكل تعديل: الزر في البداية وقيمته في النهاية، وتغيير أي منها يعيد حساب المطلوب في النافذة --}}
@php $adjRow = 'flex min-h-10 items-center justify-between gap-2 px-3 py-1.5'; $adjBtn = 'inline-flex items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white'; @endphp
<section id="qAdj" class="divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700" aria-label="{{ __('تعديلات الفاتورة') }}">
    {{-- الخصم زر واحد (طلب حسن 03/12 #66): نسبة أو مبلغ على إجمالي الفاتورة يتوزع على البنود بنسبة قيمتها، أو كود خصم لعرض ترويجي من النافذة نفسها --}}
    <div class="{{ $adjRow }} flex-wrap">
        <button type="button" id="discBtn" class="{{ $adjBtn }}" onclick="POS.discount()" title="Alt+D">{{ __('+ خصم') }}</button>
        <span class="flex min-w-0 flex-wrap items-center justify-end gap-1.5">
            <span id="tDisc" class="hidden font-semibold tabular-nums text-emerald-700 dark:text-emerald-400"></span><button type="button" id="discX" class="hidden text-xs text-slate-400 hover:text-rose-600" onclick="POS.discountClear()" aria-label="{{ __('إزالة خصم الفاتورة') }}" title="{{ __('إزالة الخصم') }}">✕</button>
            @if ($promoCodes ?? false)
            {{-- كود خصم لعرض ترويجي لا يُطبَّق تلقائيًا: يُتحقق منه على الخادم ويُرسل مع البيع --}}
            <span id="codeTag" class="hidden min-w-0 items-center gap-1.5 text-xs"><span class="truncate text-slate-500" id="codeName"></span><b id="codeVal" class="rounded border border-dashed border-slate-400 px-1.5 py-0.5 font-mono tracking-wider dark:border-slate-500" dir="ltr"></b><button type="button" class="text-slate-400 hover:text-rose-600" onclick="POS.promoCodeClear()" aria-label="{{ __('إزالة كود الخصم') }}" title="{{ __('إزالة الكود') }}">✕</button></span>
            @endif
            <kbd class="kbd max-sm:hidden">Alt+D</kbd>
        </span>
    </div>
    @if ($tourist ?? null)
    {{-- وضع السائح: فاتورة بلا ضريبة على السلع غير المستثناة، باسمه وجوازه --}}
    <div class="px-3 py-1.5">
        <div class="flex min-h-7 items-center justify-between gap-2">
            <button type="button" id="tourBtn" class="{{ $adjBtn }}" onclick="POS.tourist()">{{ __('+ سائح (بلا ضريبة)') }}</button>
            <span id="tourTag" class="hidden min-w-0 items-center gap-1.5 text-xs"><span class="truncate text-slate-500" id="tourName"></span><b id="tourPass" class="rounded border border-dashed border-slate-400 px-1.5 py-0.5 font-mono tracking-wider dark:border-slate-500" dir="ltr"></b><button type="button" class="text-slate-400 hover:text-rose-600" onclick="POS.touristClear()" aria-label="{{ __('إلغاء وضع السائح') }}" title="{{ __('إلغاء وضع السائح') }}">✕</button></span>
        </div>
        <p id="tourNote" class="hidden pb-1 text-xs text-slate-500"></p>
    </div>
    @endif
    @if ($priceLists->isNotEmpty())
    {{-- الأسعار تتبع العميل (قائمته أو قائمة مجموعته) تلقائيًا؛ ومن له صلاحية قوائم الأسعار يغيّرها لهذه الفاتورة --}}
    <div class="{{ $adjRow }}">
        <label for="plSel" class="shrink-0 font-medium text-slate-600 dark:text-slate-300">{{ __('قائمة الأسعار') }}</label>
        <select id="plSel" class="input w-auto min-w-0 max-w-[60%] !py-1 text-sm" @disabled(! $canPriceList)>
            <option value="">{{ __('أسعار حسب العميل') }}</option>
            @foreach ($priceLists as $pl)<option value="{{ $pl['id'] }}">{{ $pl['name'] }}</option>@endforeach
        </select>
    </div>
    @endif
</section>
