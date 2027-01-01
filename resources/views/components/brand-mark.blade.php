{{-- رمز العلامة: صورة شفافة تُستعمل قناعًا، فيأخذ الرمز لون النص (يتبع الوضعين الفاتح والداكن) --}}
<span {{ $attributes }} role="img" aria-label="{{ \App\Support\Brand::name() }}"><span class="block size-[78%] bg-current" style="-webkit-mask: url('{{ asset('brand/mark.png') }}') center / contain no-repeat; mask: url('{{ asset('brand/mark.png') }}') center / contain no-repeat"></span></span>
