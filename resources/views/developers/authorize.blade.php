{{-- موافقة المالك على ربط تطبيق خارجي بمنشأته (TAS-3371، المرحلة 5): النطاقات المطلوبة، والسماح أو الرفض --}}
<x-auth-shell :title="__('ربط تطبيق')" :heading="__('السماح لـ «:name» بالوصول إلى منشأتك', ['name' => $app->name])" :subheading="__('المنشأة: :est. يستطيع التطبيق ما يلي فقط، ويمكنك إلغاء الربط في أي وقت من الإعدادات ← الواجهة البرمجية ← التطبيقات.', ['est' => $est->displayName()])">
    <form method="POST" action="{{ route('oauth-apps.approve') }}" class="space-y-4">
        @csrf
        @foreach ($params as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @if ($app->description)<p class="text-sm text-slate-500">{{ $app->description }}</p>@endif
        <ul class="space-y-2" data-scopes>
            @foreach ($scopes as $s)
                <li class="flex items-start gap-2 text-sm"><span aria-hidden="true">•</span>
                    <span><span class="block font-medium">{{ __($labels[$s][0]) }}</span><span class="text-xs text-slate-500">{{ __($labels[$s][1]) }}</span></span></li>
            @endforeach
        </ul>
        <p class="text-xs text-slate-500">@if ($app->website){{ __('موقع التطبيق:') }} <a class="underline" href="{{ $app->website }}" target="_blank" rel="noopener" dir="ltr">{{ parse_url($app->website, PHP_URL_HOST) }}</a> · @endif
            {{ __('بعد الموافقة تعود إلى:') }} <span dir="ltr">{{ parse_url($params['redirect_uri'], PHP_URL_HOST) }}</span></p>
        <div class="flex gap-2">
            <button type="submit" name="decision" value="approve" class="btn btn-primary flex-1">{{ __('السماح') }}</button>
            <button type="submit" name="decision" value="deny" class="btn btn-ghost" formnovalidate>{{ __('رفض') }}</button>
        </div>
    </form>
</x-auth-shell>
