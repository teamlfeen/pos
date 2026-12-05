{{-- معايير التحليل وقيمها المرجعية (TAS-2982): لكل معيار وحدته ونوعه (رقم أو نص)، وصفوف مدى بالجنس والعمر (من/إلى بالسنوات)
     والحد الأدنى والأعلى أو نص مرجعي مثل «سلبي». يُختار للمريض أدق صف: جنسه ثم أضيق فئة عمرية --}}
@php
    $rows = $test->params->isEmpty() ? collect([null]) : $test->params;
@endphp
<x-layouts.app :title="__('معايير :name', ['name' => $test->displayName()])">
    <x-slot:actions>
        <a href="{{ route('lab.catalog.index') }}" class="btn btn-ghost">{{ __('دليل الفحوص') }}</a>
    </x-slot:actions>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">{{ __('اترك الجنس «الكل» والعمر فارغًا للمدى العام. أضف صفوفًا للرجال والنساء أو للأطفال (مثل: من 0 إلى 18) فيُطبق الأدق على كل مريض. العمر «إلى» غير مشمول.') }}</p>

    <form method="POST" action="{{ route('lab.catalog.params', $test) }}" class="space-y-4" id="params-form">@csrf @method('PUT')
        <div class="space-y-4" data-params>
            @foreach ($rows as $i => $p)
                @include('lab._param', ['i' => $i, 'p' => $p])
            @endforeach
        </div>
        <template id="tpl-param">@include('lab._param', ['i' => '__I__', 'p' => null])</template>
        <template id="tpl-range">@include('lab._range', ['i' => '__I__', 'j' => '__J__', 'r' => null])</template>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-ghost" onclick="labAddParam()">+ {{ __('معيار') }}</button>
            <button class="btn btn-primary">{{ __('حفظ المعايير') }}</button>
        </div>
    </form>

    <script>
        let labSeq = 1000;
        function labAddParam() {
            const html = document.getElementById('tpl-param').innerHTML.replaceAll('__I__', ++labSeq);
            document.querySelector('[data-params]').insertAdjacentHTML('beforeend', html);
        }
        function labAddRange(btn) {
            const box = btn.closest('[data-param]'), i = box.dataset.param;
            const html = document.getElementById('tpl-range').innerHTML.replaceAll('__I__', i).replaceAll('__J__', ++labSeq);
            box.querySelector('[data-ranges]').insertAdjacentHTML('beforeend', html);
        }
    </script>
</x-layouts.app>
