{{-- نسخة نموذج الطلب في سطر الطلب (TAS-2924): الحقول والخدمات الإضافية وإعدادات التنفيذ، والمرفقات بروابط موقّعة للإدارة فقط ($uploads) --}}
@php $formRows = \App\Services\OrderForms::rows($form, app()->getLocale() === 'en'); @endphp
@if ($formRows)
    <dl class="mt-1.5 space-y-1 rounded-lg border border-slate-200 px-2 py-1.5 text-xs dark:border-slate-700" data-item-form>
        @foreach ($formRows as $r)
            <div class="flex flex-wrap gap-x-1.5"><dt class="text-slate-500">{{ $r['label'] }}:</dt>
                <dd class="min-w-0 whitespace-pre-line break-words font-medium">@if ($r['value'] !== null){{ $r['value'] }}@endif
                    @foreach ($r['files'] as $f)
                        @php $up = isset($uploads) ? ($uploads[$f['token']] ?? null) : null; @endphp
                        @if ($up)<a data-preview data-preview-title="{{ $f['name'] }}" href="{{ $up->url() }}" target="_blank" rel="noopener" class="me-2 inline-flex items-center gap-1 underline underline-offset-2" data-order-file>📎 <bdi dir="ltr">{{ $f['name'] }}</bdi></a>@else<span class="me-2 inline-flex items-center gap-1">📎 <bdi dir="ltr">{{ $f['name'] }}</bdi></span>@endif
                    @endforeach
                </dd>
            </div>
        @endforeach
    </dl>
@endif
