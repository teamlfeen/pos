@php($med = \App\Support\Brand::onMed())
<x-signup-shell step="method" :req="$req" :heading="$med ? __('كيف تجهّز منشأتك؟') : __('كيف تجهّز متجرك؟')" :subheading="__('اختر الطريقة الأسهل لك، وتستطيع تعديل كل شيء لاحقًا من الإعدادات.')">
    <form method="POST" action="{{ route('signup.method.save') }}" class="grid gap-5" novalidate>
        @csrf
        <div class="grid gap-3">
            @foreach ([
                'manual' => ['الإعداد اليدوي', $med ? 'تختار نوع المنشأة بنفسك، ثم تضيف العيادات والأطباء والخدمات.' : 'تختار نوع النشاط وطريقة البيع بنفسك، ثم تضيف أصنافك.', 'M4 6h16M4 12h10M4 18h7'],
                'ai' => ['الإعداد بالذكاء الاصطناعي', $med ? 'تصف منشأتك بجملة، فنقترح النوع والإعداد المناسب، ثم يكمل مساعدك الذكي العيادات والخدمات والإعدادات معك.' : 'تصف نشاطك بجملة، فنقترح النوع والإعداد المناسب، ثم يكمل مساعدك الذكي الأصناف والإعدادات معك.', 'M12 3l1.8 4.6L18 9l-4.2 1.4L12 15l-1.8-4.6L6 9l4.2-1.4zM19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z'],
            ] as $value => [$name, $desc, $icon])
                <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 p-4 has-[:checked]:border-slate-900 has-[:checked]:ring-1 has-[:checked]:ring-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:ring-white">
                    <input type="radio" name="method" value="{{ $value }}" class="mt-1" @checked(old('method', $req->setup_method) === $value)>
                    <svg class="mt-0.5 size-7 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    <span class="min-w-0"><span class="block font-bold">{{ __($name) }}</span><span class="mt-1 block text-sm text-slate-500">{{ __($desc) }}</span></span>
                </label>
            @endforeach
            @error('method')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary w-full py-3">{{ __('متابعة') }}</button>
    </form>
</x-signup-shell>
