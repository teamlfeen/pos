                {{-- ملخص الفاتورة: في التجزئة في اللوحة الجانبية، وفي المطعم مثبت مع الأزرار أسفل لوحة الطلب (TAS-2968) --}}
                <div class="mt-3 space-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    {{-- خصم الفاتورة وكود الخصم والسائح وقائمة الأسعار في نافذة الدفع (pos/adjust، TAS-3001)، وأثرها يظهر هنا في سطري الخصم --}}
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
