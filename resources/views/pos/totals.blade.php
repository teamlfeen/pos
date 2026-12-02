                {{-- ملخص الفاتورة: في التجزئة تحت العميل، وفي المطعم مثبت مع الأزرار أسفل لوحة الطلب (TAS-2968) --}}
                <div class="mt-3 space-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    {{-- خصم على إجمالي الفاتورة (نسبة أو مبلغ): يتوزع على البنود بنسبة قيمتها عند الإصدار --}}
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="discBtn" class="inline-flex items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white" onclick="POS.discount()" title="Alt+D">{{ __('+ خصم على الفاتورة') }}</button>
                        <span class="flex items-center gap-1.5"><span id="tDisc" class="hidden font-semibold tabular-nums text-emerald-700 dark:text-emerald-400"></span><button type="button" id="discX" class="hidden text-xs text-slate-400 hover:text-rose-600" onclick="POS.discountClear()" aria-label="{{ __('إزالة خصم الفاتورة') }}" title="{{ __('إزالة الخصم') }}">✕</button></span>
                    </div>
                    @if ($promoCodes ?? false)
                    {{-- كود خصم لعرض ترويجي لا يُطبَّق تلقائيًا: يُتحقق منه على الخادم ويُرسل مع البيع --}}
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="codeBtn" class="inline-flex items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white" onclick="POS.promoCode()">{{ __('+ كود خصم') }}</button>
                        <span id="codeTag" class="hidden min-w-0 items-center gap-1.5 text-xs"><span class="truncate text-slate-500" id="codeName"></span><b id="codeVal" class="rounded border border-dashed border-slate-400 px-1.5 py-0.5 font-mono tracking-wider dark:border-slate-500" dir="ltr"></b><button type="button" class="text-slate-400 hover:text-rose-600" onclick="POS.promoCodeClear()" aria-label="{{ __('إزالة كود الخصم') }}" title="{{ __('إزالة الكود') }}">✕</button></span>
                    </div>
                    @endif
                    @if ($tourist ?? null)
                    {{-- وضع السائح: فاتورة بلا ضريبة على السلع غير المستثناة، باسمه وجوازه --}}
                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="tourBtn" class="inline-flex items-center gap-1.5 font-medium text-slate-600 underline-offset-4 hover:text-slate-900 hover:underline dark:text-slate-300 dark:hover:text-white" onclick="POS.tourist()">{{ __('+ سائح (بلا ضريبة)') }}</button>
                        <span id="tourTag" class="hidden min-w-0 items-center gap-1.5 text-xs"><span class="truncate text-slate-500" id="tourName"></span><b id="tourPass" class="rounded border border-dashed border-slate-400 px-1.5 py-0.5 font-mono tracking-wider dark:border-slate-500" dir="ltr"></b><button type="button" class="text-slate-400 hover:text-rose-600" onclick="POS.touristClear()" aria-label="{{ __('إلغاء وضع السائح') }}" title="{{ __('إلغاء وضع السائح') }}">✕</button></span>
                    </div>
                    <p id="tourNote" class="hidden text-xs text-slate-500"></p>
                    @endif
                    {{-- مع الخصم حسب الأصول: الإجمالي قبل الخصم، ثم الخصم، ثم الإجمالي بعده (قبل الضريبة)، ثم الضريبة، ثم الإجمالي --}}
                    <div id="tBaseRow" class="hidden justify-between"><span>{{ __('الإجمالي قبل الخصم') }}</span><span class="whitespace-nowrap"><span id="tBase" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    <div id="tDiscRow" class="hidden justify-between text-emerald-700 dark:text-emerald-400"><span>{{ __('الخصم') }}</span><span class="whitespace-nowrap"><span id="tDiscAll" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    @if ($restaurant)
                    {{-- المطعم: ما قبل الضريبة والضريبة في سطر واحد صغير ليبقى الطلب ظاهرًا --}}
                    <div @class(['flex justify-between gap-2 text-xs text-slate-500', 'hidden' => $taxFree ?? false])><span><span id="tNetLbl">{{ __('قبل الضريبة') }}</span> <span id="tNet" class="tabular-nums">0.00</span></span><span>{{ __('الضريبة') }} <span id="tVat" class="tabular-nums">0.00</span></span></div>
                    @else
                    <div @class(['flex justify-between', 'hidden' => $taxFree ?? false])><span id="tNetLbl">{{ __('قبل الضريبة') }}</span><span class="whitespace-nowrap"><span id="tNet" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    <div @class(['flex justify-between', 'hidden' => $taxFree ?? false])><span>{{ __('الضريبة') }}</span><span class="whitespace-nowrap"><span id="tVat" class="tabular-nums">0.00</span> <x-sar class="text-[0.85em] opacity-70" /></span></div>
                    @endif
                    <div class="flex justify-between text-2xl font-bold"><span>{{ __('الإجمالي') }}</span><span class="whitespace-nowrap"><span id="tTotal" class="tabular-nums">0.00</span> <x-sar class="text-[0.8em]" /></span></div>
                </div>
