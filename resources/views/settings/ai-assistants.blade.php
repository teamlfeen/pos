@php
    use App\Mcp\Changes;
    use App\Mcp\Scopes;
    use App\Models\McpChange;
    // المساعدات الذكية (TAS-2839): رابط MCP وخطوات Claude وChatGPT، والروابط وصلاحياتها، والتعديلات المعلّقة وسجلها
    $box = 'rounded-xl border border-slate-200 p-4 dark:border-slate-800';
    $tone = ['applied' => 'badge-good', 'pending' => 'badge-warn', 'undone' => '', 'rejected' => 'badge-bad'];
@endphp
<x-layouts.app :title="__('المساعدات الذكية')">
    <x-slot:subtitle>{{ __('اربط Claude أو ChatGPT بمنشأتك ليصمم متجرك ويسجل منتجاتك ويرتبها ويقرأ ملخص مبيعاتك، بالصلاحيات التي تختارها، مع مراجعة كل تعديل قبل نشره.') }}</x-slot:subtitle>

    <section class="{{ $box }} space-y-4" aria-labelledby="mcp-connect">
        <h2 id="mcp-connect" class="text-lg font-bold">{{ __('رابط الربط') }}</h2>
        <div class="flex flex-wrap items-center gap-2">
            <code class="min-w-0 flex-1 break-all rounded-lg bg-slate-100 px-3 py-2 text-sm dark:bg-slate-900" dir="ltr" data-mcp-url>{{ $url }}</code>
            <button type="button" class="btn btn-ghost" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent.trim()).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <h3 class="mb-2 font-semibold">Claude</h3>
                <ol class="list-decimal space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{{ __('افتح Claude (claude.ai أو التطبيق) ثم الإعدادات ← الموصلات (Connectors).') }}</li>
                    <li>{{ __('اضغط «إضافة موصل مخصص» (Add custom connector)، واكتب اسمًا، والصق الرابط أعلاه.') }}</li>
                    <li>{{ __('اضغط «اتصال» (Connect)، فتفتح صفحة الدخول هنا: سجّل الدخول، واختر الصلاحيات، ثم «السماح».') }}</li>
                    <li>{{ __('في المحادثة فعّل الموصل من زر الأدوات، واطلب مثلًا: «صمم رئيسية متجري لموسم الشتاء».') }}</li>
                </ol>
            </div>
            <div>
                <h3 class="mb-2 font-semibold">ChatGPT</h3>
                <ol class="list-decimal space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{{ __('افتح ChatGPT ثم الإعدادات ← التطبيقات والموصلات (Apps & Connectors) ← الإعدادات المتقدمة، وفعّل «وضع المطوّر» (Developer mode).') }}</li>
                    <li>{{ __('اضغط «إنشاء» (Create)، واكتب اسمًا، والصق الرابط أعلاه، واختر المصادقة OAuth.') }}</li>
                    <li>{{ __('سجّل الدخول هنا واختر الصلاحيات ثم «السماح».') }}</li>
                    <li>{{ __('في محادثة جديدة اختر الموصل من زر «+» واطلب ما تريد.') }}</li>
                </ol>
            </div>
        </div>
    </section>

    @if ($pending->isNotEmpty())
        <section class="{{ $box }} mt-6" aria-labelledby="mcp-pending">
            <h2 id="mcp-pending" class="mb-3 text-lg font-bold">{{ __('بانتظار موافقتك') }} <span class="tab-count">{{ $pending->count() }}</span></h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($pending as $c)
                    <li class="flex flex-wrap items-center gap-2 py-3" data-mcp-change="{{ $c->public_id }}">
                        <div class="min-w-0 flex-1"><div class="font-medium"><bdi>{{ $c->summary }}</bdi></div><div class="text-xs text-slate-500">{{ $c->grant?->client?->name }} · {{ __(Changes::TYPES[$c->target_type] ?? $c->target_type) }} · <bdi dir="ltr">{{ $c->created_at->format('Y-m-d H:i') }}</bdi></div></div>
                        @if ($preview = Changes::previewUrl($c))<a href="{{ $preview }}" target="_blank" rel="noopener" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('معاينة') }}</a>@endif
                        <form method="POST" action="{{ route('ai-assistants.changes', $c) }}" class="flex gap-2">@csrf<button name="action" value="approve" class="btn btn-primary !px-3 !py-1 text-sm">{{ __('اعتماد ونشر') }}</button><button name="action" value="reject" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('رفض') }}</button></form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="{{ $box }} mt-6" aria-labelledby="mcp-grants">
        <h2 id="mcp-grants" class="mb-3 text-lg font-bold">{{ __('المساعدات المربوطة') }}</h2>
        <div class="space-y-4">
            @forelse ($grants as $g)
                <form method="POST" action="{{ route('ai-assistants.update', $g) }}" class="rounded-lg border border-slate-200 p-3 dark:border-slate-800" data-mcp-grant="{{ $g->public_id }}">
                    @csrf @method('PUT')
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <b class="min-w-0 flex-1">{{ $g->client->name }}</b>
                        <span class="text-xs text-slate-500">{{ __('ربطه :name', ['name' => $g->user?->name]) }} · {{ $g->last_used_at ? __('آخر استخدام :t', ['t' => $g->last_used_at->diffForHumans()]) : __('لم يُستخدم بعد') }}</span>
                    </div>
                    <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                        @foreach (Scopes::ALL as $key => [$label, $hint])
                            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="scopes[]" value="{{ $key }}" class="mt-1" @checked($g->allows($key))><span>{{ __($label) }} <span class="block text-xs text-slate-500">{{ __($hint) }}</span></span></label>
                        @endforeach
                    </div>
                    <p class="mt-2 text-xs text-slate-500">{{ __(':n أداة متاحة بهذه الصلاحيات. بعد تعديلها حدّث قائمة الأدوات في المساعد: في ChatGPT من الإعدادات ← التطبيقات والموصلات ← الموصل ← «تحديث»، وفي Claude أعد الاتصال بالموصل.', ['n' => count((new \App\Mcp\Tools($g))->available())]) }}</p>
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="hidden" name="needs_approval" value="0"><input type="checkbox" name="needs_approval" value="1" @checked($g->needs_approval)> {{ __('أراجع التعديلات قبل نشرها') }}</label>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button class="btn btn-primary !px-3 !py-1 text-sm">{{ __('حفظ الصلاحيات') }}</button>
                        <button type="submit" form="revoke-{{ $g->public_id }}" class="btn btn-ghost !px-3 !py-1 text-sm text-rose-600" onclick="return confirm(@js(__('إلغاء الربط؟ سيتوقف المساعد عن الوصول إلى منشأتك فورًا.')))">{{ __('إلغاء الربط') }}</button>
                    </div>
                </form>
                <form id="revoke-{{ $g->public_id }}" method="POST" action="{{ route('ai-assistants.destroy', $g) }}" hidden>@csrf @method('DELETE')</form>
            @empty
                <p class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('لا يوجد مساعد مربوط بعد. اتبع الخطوات أعلاه.') }}</p>
            @endforelse
        </div>
    </section>

    <section class="{{ $box }} mt-6" aria-labelledby="mcp-history">
        <h2 id="mcp-history" class="mb-3 text-lg font-bold">{{ __('سجل التعديلات') }}</h2>
        @if ($history->isEmpty())
            <p class="text-sm text-slate-500">{{ __('لم يعدّل المساعد شيئًا بعد.') }}</p>
        @else
            <div class="overflow-x-auto"><table class="table" data-cols="off">
                <thead><tr><th>{{ __('التعديل') }}</th><th>{{ __('المساعد') }}</th><th>{{ __('الوقت') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($history as $c)
                        <tr>
                            <td><bdi>{{ $c->summary }}</bdi><div class="text-xs text-slate-500">{{ __(Changes::TYPES[$c->target_type] ?? $c->target_type) }}</div></td>
                            <td class="text-sm">{{ $c->grant?->client?->name ?? '—' }}</td>
                            <td class="text-sm"><bdi dir="ltr">{{ $c->created_at->format('Y-m-d H:i') }}</bdi></td>
                            <td><span @class(['badge', $tone[$c->status] ?? ''])>{{ __(McpChange::STATUSES[$c->status]) }}</span></td>
                            <td>@if ($c->status === 'applied' && ! in_array($c->target_type, Changes::LOG_ONLY, true))<form method="POST" action="{{ route('ai-assistants.changes', $c) }}">@csrf<button name="action" value="undo" class="btn btn-ghost !px-3 !py-1 text-sm">{{ __('تراجع') }}</button></form>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</x-layouts.app>
