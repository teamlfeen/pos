{{-- بوابة الشكاوى (TAS-3766): تقديم الشكوى بخطوات واضحة، ثم التحقق برمز --}}
@php
    use App\Http\Controllers\ComplaintController as CC;
    use App\Models\Complaint;
    $types = Complaint::TYPES;
@endphp
<x-layouts.help :title="__('تقديم شكوى')" :description="__('قدّم شكواك على متجر أو على نظام لفين، وتابعها برقم مرجعي حتى تُحل.')" :switch="CC::switchUrl('create')" :search="false" :crumbs="[[__('الشكاوى'), null]]">
    <section class="mx-auto max-w-6xl px-4 pt-8">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-extrabold text-slate-950 dark:text-white">{{ __('تقديم شكوى') }}</h1>
                <p class="mt-2 max-w-2xl text-slate-600 dark:text-slate-300">{{ __('نستلم شكواك على أي متجر يعمل بنظام لفين أو على النظام نفسه، ونتابعها مع المتجر حتى تُحل. تصلك الردود برسالة، وتتابعها برقم مرجعي.') }}</p>
            </div>
            <a href="{{ CC::url('track') }}" class="btn btn-ghost shrink-0 !rounded-full border border-slate-300 dark:border-slate-700" data-track-link>{{ __('متابعة شكوى سابقة') }}</a>
        </div>
        <ol class="mt-6 grid grid-cols-3 gap-2 text-xs sm:text-sm" aria-label="{{ __('الخطوات') }}" data-complaint-steps>
            @foreach ([__('تفاصيل الشكوى'), __('التحقق برمز'), __('المتابعة برقم')] as $i => $s)
                <li @class(['flex items-center gap-2 rounded-2xl border px-3 py-2', 'border-slate-950 font-bold dark:border-white' => $i === 0, 'border-slate-200 text-slate-500 dark:border-slate-800' => $i > 0])>
                    <span @class(['grid size-6 shrink-0 place-items-center rounded-full text-xs', 'bg-slate-950 text-white dark:bg-white dark:text-slate-950' => $i === 0, 'bg-slate-100 dark:bg-slate-800' => $i > 0])>{{ $i + 1 }}</span><span class="min-w-0">{{ $s }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="mx-auto grid max-w-6xl items-start gap-6 px-4 pt-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
        <form method="POST" action="{{ CC::url('store') }}" enctype="multipart/form-data" class="space-y-6" data-complaint-form>
            @csrf
            <div class="hidden" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>
            @if ($errors->any())
                <div class="rounded-2xl border border-slate-950 px-4 py-3 text-sm dark:border-white" role="alert" data-complaint-errors>
                    <p class="font-bold">{{ __('راجع الحقول التالية:') }}</p>
                    <ul class="mt-1 list-inside list-disc">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                </div>
            @endif

            <fieldset class="rounded-3xl border border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <legend class="px-2 text-lg font-extrabold">{{ __('من أنت؟') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (Complaint::ROLES as $k => $l)
                        <label class="flex cursor-pointer items-center gap-2 rounded-2xl border border-slate-200 px-4 py-3 has-[:checked]:border-slate-950 has-[:checked]:bg-slate-50 dark:border-slate-800 dark:has-[:checked]:border-white dark:has-[:checked]:bg-slate-900">
                            <input type="radio" name="role" value="{{ $k }}" required @checked(old('role', $role ?? 'customer') === $k)> <span class="font-semibold">{{ __($l) }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="rounded-3xl border border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <legend class="px-2 text-lg font-extrabold">{{ __('نوع الشكوى') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2" data-complaint-types>
                    @foreach ($types as $k => [$l, $d])
                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 p-3 has-[:checked]:border-slate-950 has-[:checked]:bg-slate-50 dark:border-slate-800 dark:has-[:checked]:border-white dark:has-[:checked]:bg-slate-900">
                            <input type="radio" name="type" value="{{ $k }}" required class="mt-1" @checked(old('type') === $k)>
                            <span class="min-w-0"><span class="block font-semibold">{{ __($l) }}</span><span class="block text-xs text-slate-500 dark:text-slate-400">{{ __($d) }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="space-y-4 rounded-3xl border border-slate-200 p-4 sm:p-6 dark:border-slate-800">
                <legend class="px-2 text-lg font-extrabold">{{ __('التفاصيل') }}</legend>
                <div>
                    <label class="label" for="c-store">{{ __('المتجر المعني') }}</label>
                    <input id="c-store" name="store" value="{{ old('store', $store ?? '') }}" maxlength="200" class="input" placeholder="{{ __('رابط المتجر أو اسمه كما يظهر للعملاء') }}">
                    <p class="mt-1 text-xs text-slate-500">{{ __('مطلوب في شكاوى الطلبات والمنتجات وتعامل المتجر والاحتيال. اتركه فارغًا إن كانت الشكوى على نظام لفين.') }}</p>
                </div>
                <div>
                    <label class="label" for="c-subject">{{ __('عنوان الشكوى') }}</label>
                    <input id="c-subject" name="subject" value="{{ old('subject') }}" required minlength="5" maxlength="150" class="input" placeholder="{{ __('مثلًا: لم يصل طلبي منذ أسبوعين') }}">
                </div>
                <div>
                    <label class="label" for="c-body">{{ __('تفاصيل الشكوى') }}</label>
                    <textarea id="c-body" name="body" required minlength="20" maxlength="5000" rows="6" class="input" placeholder="{{ __('ماذا حدث؟ ومتى؟ واذكر رقم الطلب أو الفاتورة إن وُجد، وما الحل الذي تطلبه.') }}">{{ old('body') }}</textarea>
                </div>
                <div>
                    <label class="label" for="c-files">{{ __('المرفقات') }} <span class="text-xs font-normal text-slate-500">({{ __('اختياري') }})</span></label>
                    <input id="c-files" name="files[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
                    <p class="mt-1 text-xs text-slate-500">{{ __('حتى 3 ملفات: صور أو PDF، كل ملف حتى 5 م.ب. مثل الفاتورة أو صورة المنتج أو المحادثة.') }}</p>
                </div>
            </fieldset>

            <fieldset class="space-y-4 rounded-3xl border border-slate-200 p-4 sm:p-6 dark:border-slate-800" data-complaint-contact>
                <legend class="px-2 text-lg font-extrabold">{{ __('بيانات التواصل') }}</legend>
                <div>
                    <label class="label" for="c-name">{{ __('الاسم') }}</label>
                    <input id="c-name" name="name" value="{{ old('name') }}" required maxlength="100" class="input" autocomplete="name">
                </div>
                <div>
                    <span class="label">{{ __('نرسل الرمز والردود إلى') }}</span>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['phone' => __('الجوال'), 'email' => __('البريد الإلكتروني')] as $k => $l)
                            <label class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-200 px-4 py-2 text-sm has-[:checked]:border-slate-950 has-[:checked]:font-bold dark:border-slate-800 dark:has-[:checked]:border-white">
                                <input type="radio" name="channel" value="{{ $k }}" @checked(old('channel', 'phone') === $k) onchange="complaintChannel(this.form)"> {{ $l }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div data-ch="phone"><label class="label" for="c-phone">{{ __('الجوال') }}</label><input id="c-phone" name="phone" value="{{ old('phone') }}" inputmode="numeric" dir="ltr" maxlength="10" class="input" placeholder="05XXXXXXXX" autocomplete="tel"></div>
                <div data-ch="email"><label class="label" for="c-email">{{ __('البريد الإلكتروني') }}</label><input id="c-email" name="email" type="email" value="{{ old('email') }}" dir="ltr" maxlength="150" class="input" autocomplete="email"></div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="agree" value="1" required class="mt-1" @checked(old('agree'))>
                    <span>{{ __('أقر بصحة ما كتبت، وأوافق على مشاركة تفاصيل الشكوى مع المتجر المعني لمعالجتها، وفق') }} <a href="{{ route(app()->getLocale() === 'en' ? 'privacy.en' : 'privacy') }}" class="underline" target="_blank">{{ __('سياسة الخصوصية') }}</a>.</span></label>
            </fieldset>

            <button class="btn btn-primary w-full justify-center !rounded-full !py-3 text-base sm:w-auto sm:!px-10">{{ __('متابعة إلى التحقق') }}</button>
        </form>

        <aside class="space-y-3 lg:sticky lg:top-24">
            <div class="rounded-3xl bg-slate-50 p-5 text-sm dark:bg-slate-900/60">
                <h2 class="font-extrabold">{{ __('ماذا يحدث بعد التقديم؟') }}</h2>
                <ol class="mt-3 space-y-3">
                    @foreach ([__('تصلك رسالة برقم الشكوى ورابط متابعتها.'), __('يراجعها فريق المنصة، ويتواصل مع المتجر إن لزم.'), __('نرد عليك خلال 24 ساعة في الغالب، والشكاوى العاجلة أسرع.'), __('بعد الحل تقيّم المعالجة بخطوة واحدة.')] as $i => $s)
                        <li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-slate-950 text-xs font-bold text-white dark:bg-white dark:text-slate-950">{{ $i + 1 }}</span><span class="text-slate-600 dark:text-slate-300">{{ $s }}</span></li>
                    @endforeach
                </ol>
            </div>
            <div class="rounded-3xl border border-slate-200 p-5 text-sm dark:border-slate-800">
                <h2 class="font-extrabold">{{ __('قبل أن تبدأ') }}</h2>
                <p class="mt-2 text-slate-600 dark:text-slate-300">{{ __('تواصلك مع المتجر أولًا يحل أغلب المشكلات أسرع. ولأسئلة استعمال النظام، ابحث في مركز المساعدة.') }}</p>
                <a href="{{ \App\Support\HelpCenter::url('home') }}" class="mt-3 inline-block font-semibold underline">{{ __('مركز المساعدة') }}</a>
            </div>
        </aside>
    </section>
    <script>
        function complaintChannel(form) {
            const ch = form.querySelector('[name=channel]:checked')?.value || 'phone';
            form.querySelectorAll('[data-ch]').forEach(d => { const on = d.dataset.ch === ch; d.hidden = !on; d.querySelector('input').required = on; });
        }
        complaintChannel(document.querySelector('[data-complaint-form]'));
    </script>
</x-layouts.help>
