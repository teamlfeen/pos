{{-- الواجهة البرمجية ← التطبيقات (TAS-3371، المرحلة 5): التطبيقات المتصلة بالمنشأة بـ OAuth، وتطبيقات المطوّر نفسه --}}
<x-layouts.app :title="__('الواجهة البرمجية')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-app", {scopes: ["products:read"]})'>+ {{ __('تطبيق') }}</button>
    </x-slot:actions>
    @include('developers._nav')

    @if (session('app_secret'))
        <div class="card mb-4 space-y-1 text-sm">
            <div class="font-bold">{{ __('سر التطبيق «:name»', ['name' => session('app_secret')['name']]) }}</div>
            <div class="text-slate-500">{{ __('انسخه الآن واحفظه في خادم التطبيق، فلن يظهر مرة أخرى. لا تضعه في تطبيق جوال أو صفحة ويب يراها الزوار.') }}</div>
            <div class="text-xs text-slate-500">client_id: <code class="select-all" dir="ltr">{{ session('app_secret')['client_id'] }}</code></div>
            <code class="block select-all break-all rounded-lg border border-slate-200 p-2 dark:border-slate-700" dir="ltr" data-app-secret>{{ session('app_secret')['value'] }}</code>
        </div>
    @endif

    <h2 class="mb-2 font-bold">{{ __('التطبيقات المتصلة') }}</h2>
    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('التطبيق') }}</th><th>{{ __('نطاقات الوصول') }}</th><th>{{ __('وافق عليه') }}</th><th>{{ __('آخر استعمال') }}</th><th>{{ __('آخر 24 ساعة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($connections as $c)
                        <tr>
                            <td class="min-w-48"><div class="font-semibold">{{ $c->app?->name ?? $c->name }}</div>
                                @if ($c->app?->description)<div class="text-xs text-slate-500">{{ $c->app->description }}</div>@endif
                                @if ($c->app?->website)<a class="text-xs underline" href="{{ $c->app->website }}" target="_blank" rel="noopener" dir="ltr">{{ parse_url($c->app->website, PHP_URL_HOST) }}</a>@endif</td>
                            <td class="min-w-40 text-xs">@foreach ($c->scopes ?? [] as $s)<span class="badge mb-1" dir="ltr">{{ $s }}</span> @endforeach</td>
                            <td class="whitespace-nowrap text-sm">{{ $c->creator?->name ?? '—' }}<div class="text-xs text-slate-500">{{ $c->created_at->diffForHumans() }}</div></td>
                            <td class="whitespace-nowrap text-sm">{{ $c->last_used_at?->diffForHumans() ?? __('لم يُستعمل') }}</td>
                            <td class="whitespace-nowrap tabular-nums">@if ($n = (int) ($stats[$c->id] ?? 0))<a class="underline" href="{{ route('developers.requests', ['key' => $c->public_id]) }}">{{ $n }}</a>@else 0 @endif</td>
                            <td class="whitespace-nowrap text-end">
                                <form method="POST" action="{{ route('developers.connections.revoke', $c) }}" class="inline" onsubmit="return confirm(@js(__('إلغاء الربط يوقف وصول التطبيق إلى بيانات المنشأة فورًا. متابعة؟')))">@csrf<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('إلغاء الربط') }}</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">{{ __('لا تطبيقات متصلة. حين توافق على ربط تطبيق خارجي بمنشأتك يظهر هنا بنطاقاته، وتستطيع إلغاءه في أي وقت.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <h2 class="mb-2 mt-6 font-bold">{{ __('تطبيقاتي') }}</h2>
    <p class="mb-2 text-sm text-slate-500">{{ __('سجّل تطبيقك هنا إن كنت تطوّر خدمة يربطها التجار بمتاجرهم في نظام لفين. يطلب تطبيقك الموافقة من كل تاجر، فيصل إلى بيانات منشأته بالنطاقات التي يوافق عليها.') }}</p>
    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('التطبيق') }}</th><th>client_id</th><th>{{ __('نطاقات الوصول') }}</th><th>{{ __('المنشآت المتصلة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($apps as $a)
                        <tr>
                            <td class="min-w-48"><div class="font-semibold">{{ $a->name }}</div>
                                @foreach ($a->redirect_uris as $u)<div class="text-xs text-slate-500" dir="ltr">{{ $u }}</div>@endforeach</td>
                            <td class="whitespace-nowrap text-xs"><code class="select-all" dir="ltr">{{ $a->client_id }}</code><div class="text-slate-500" dir="ltr">{{ $a->secret_hint }}</div></td>
                            <td class="min-w-40 text-xs">@foreach ($a->scopes as $s)<span class="badge mb-1" dir="ltr">{{ $s }}</span> @endforeach</td>
                            <td class="tabular-nums">{{ $a->connections_count }}</td>
                            <td class="whitespace-nowrap text-end">
                                <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-app", {{ json_encode(["name" => $a->name, "description" => $a->description, "website" => $a->website, "redirect_uris" => implode("\n", $a->redirect_uris), "scopes" => $a->scopes]) }}, @json(route("developers.apps.update", $a)))'>{{ __('تعديل') }}</button>
                                <form method="POST" action="{{ route('developers.apps.secret', $a) }}" class="inline" onsubmit="return confirm(@js(__('يتوقف السر الحالي فورًا، فضع الجديد في خادم التطبيق مباشرة. متابعة؟')))">@csrf<button class="btn btn-ghost !py-1.5">{{ __('سر جديد') }}</button></form>
                                <form method="POST" action="{{ route('developers.apps.destroy', $a) }}" class="inline" onsubmit="return confirm(@js(__('حذف التطبيق يلغي ربطه بكل المنشآت. متابعة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-sm text-slate-500">{{ __('لم تسجّل تطبيقًا بعد.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4 space-y-2 text-sm">
        <div class="font-bold">{{ __('خطوات الربط') }}</div>
        <ol class="list-inside list-decimal space-y-1 text-slate-500">
            <li>{{ __('وجّه التاجر إلى صفحة الموافقة برابط الرجوع المسجّل والنطاقات وقيمة state، ويُفضّل استعمال PKCE:') }}</li>
        </ol>
        <code class="block overflow-x-auto whitespace-pre rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700" dir="ltr">{{ $authorizeUrl }}?client_id=lf_app_…&amp;redirect_uri=https://app.example.com/callback
  &amp;scope=products:read orders:write&amp;state=…&amp;code_challenge=…&amp;code_challenge_method=S256</code>
        <ol start="2" class="list-inside list-decimal space-y-1 text-slate-500">
            <li>{{ __('يعود التاجر إلى رابطك ومعه code صالح 10 دقائق لمرة واحدة. استبدله من خادمك برمز وصول صالح ساعة ورمز تجديد:') }}</li>
        </ol>
        <code class="block overflow-x-auto whitespace-pre rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700" dir="ltr">curl {{ $tokenUrl }} -u lf_app_…:lf_sec_… \
  -d grant_type=authorization_code -d code=… -d redirect_uri=… -d code_verifier=…</code>
        <ol start="3" class="list-inside list-decimal space-y-1 text-slate-500">
            <li>{{ __('أرسل رمز الوصول lf_oat_ في الترويسة Authorization كالمفتاح تمامًا، وجدّده بـ grant_type=refresh_token قبل انتهائه.') }}</li>
        </ol>
    </div>

    <x-form-dialog id="dlg-app" :label="__('تطبيق')" :action="route('developers.apps.store')">
        <div class="sm:col-span-2"><label class="label" for="app-name">{{ __('اسم التطبيق') }}</label>
            <input id="app-name" name="name" class="input" required maxlength="100" placeholder="{{ __('يظهر للتاجر في صفحة الموافقة') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="app-desc">{{ __('الوصف') }}</label>
            <input id="app-desc" name="description" class="input" maxlength="300" placeholder="{{ __('مثل: يزامن الطلبات مع نظام التوصيل') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="app-web">{{ __('الموقع') }}</label>
            <input id="app-web" name="website" type="url" class="input" dir="ltr" maxlength="255" placeholder="https://"></div>
        <div class="sm:col-span-2"><label class="label" for="app-uris">{{ __('روابط الرجوع') }}</label>
            <textarea id="app-uris" name="redirect_uris" class="input" rows="2" dir="ltr" required placeholder="https://app.example.com/oauth/callback"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('رابط في كل سطر، ويُطابق حرفيًا عند الموافقة. http://localhost مقبول للتجربة.') }}</p></div>
        <fieldset class="grid gap-2 sm:col-span-2 sm:grid-cols-2"><legend class="label">{{ __('النطاقات التي يطلبها التطبيق') }}</legend>
            @foreach ($scopes as $s => [$label, $desc])
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="scopes[]" value="{{ $s }}" class="mt-1">
                    <span><span class="font-semibold">{{ __($label) }}</span> <span class="text-xs text-slate-500" dir="ltr">{{ $s }}</span><span class="block text-xs text-slate-500">{{ __($desc) }}</span></span></label>
            @endforeach
        </fieldset>
    </x-form-dialog>
</x-layouts.app>
