{{-- موافقة التاجر على ربط مساعد ذكي (TAS-2839): الصلاحيات وموافقة التعديلات قبل نشرها --}}
<x-auth-shell :title="__('ربط مساعد ذكي')" :heading="__('السماح لـ «:name» بالوصول إلى منشأتك', ['name' => $client->name])" :subheading="__('المنشأة: :est. اختر ما يستطيع المساعد قراءته وتعديله، ويمكنك تغيير ذلك أو إلغاء الربط في أي وقت من الإعدادات ← المساعدات الذكية.', ['est' => $est->name])">
    <form method="POST" action="{{ route('mcp.oauth.approve') }}" class="space-y-4">
        @csrf
        @foreach ($params as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <input type="hidden" name="response_type" value="code">
        <fieldset class="space-y-2">
            <legend class="label">{{ __('ماذا يستطيع المساعد أن يفعل؟') }}</legend>
            @foreach (\App\Mcp\Access::TEMPLATES as $key => [$label, $hint])
                <label class="fd-check"><input type="radio" name="template" value="{{ $key }}" @checked(old('template', 'read_only') === $key)><span><span class="block font-medium">{{ __($label) }}</span><span class="text-xs text-slate-500">{{ __($hint) }}</span></span></label>
            @endforeach
            @error('template')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500">{{ __('بيانات العملاء والرقم الموحد والآيبان والهويات مقفلة، ولا تُفتح إلا من الإعدادات ← المساعدات الذكية. وتستطيع ضبط كل قسم وحده هناك.') }}</p>
        </fieldset>
        <label class="fd-check"><input type="hidden" name="needs_approval" value="0"><input type="checkbox" name="needs_approval" value="1" @checked(old('needs_approval', true))><span><span class="block font-medium">{{ __('أراجع التعديلات قبل نشرها') }}</span><span class="text-xs text-slate-500">{{ __('تُحفظ تعديلات المساعد بانتظار موافقتك مع رابط معاينة، ولا يراها العملاء قبل اعتمادها.') }}</span></span></label>
        <p class="text-xs text-slate-500">{{ __('كل تعديل يُسجَّل في سجل التغييرات ويمكن التراجع عنه. لا يصل المساعد إلى المبيعات والعملاء والحسابات إلا بالصلاحيات التي تختارها هنا.') }}</p>
        <div class="flex gap-2">
            <button type="submit" name="decision" value="approve" class="btn btn-primary flex-1">{{ __('السماح') }}</button>
            <button type="submit" name="decision" value="deny" class="btn btn-ghost" formnovalidate>{{ __('رفض') }}</button>
        </div>
    </form>
</x-auth-shell>
