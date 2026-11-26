<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'لوحة التحكم' }} — {{ config('app.name') }}</title>
    <script>
        // قبل الرسم عشان ما يومض الوضع الفاتح
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
@php
    $u = auth()->user();
    $nav = array_values(array_filter([
        ['dashboard', 'الرئيسية', 'M3 12l9-9 9 9M5 10v10h14V10', true],
        ['pos', 'نقطة البيع', 'M3 3h18v4H3zM5 7v13h14V7M9 11h6', $u->can('sell')],
        ['invoices.index', 'الفواتير والمرتجعات', 'M7 3h10l2 2v16l-3-2-2 2-2-2-2 2-2-2-3 2V5z', $u->can('sell') || $u->can('reports')],
        ['invoice-requests.index', 'طلبات الفواتير', 'M8 10h8M8 14h5M5 4h14v16H5z', $u->can('request-invoice')],
        ['sessions.index', 'الورديات', 'M12 8v4l3 2M12 21a9 9 0 110-18 9 9 0 010 18z', $u->can('manage-cash')],
        ['cash.index', 'حركة الصندوق', 'M12 4v16m-6-6l6 6 6-6', $u->can('manage-cash')],
        ['purchases.index', 'المشتريات', 'M3 3h2l2 12h11l2-8H6M9 20a1 1 0 100-2 1 1 0 000 2zm9 0a1 1 0 100-2 1 1 0 000 2z', $u->can('purchase')],
        ['products', 'الأصناف والمخزون', 'M20 7l-8-4-8 4m16 0v10l-8 4m8-14l-8 4m0 10L4 17V7m8 14V11', true],
        ['transfers.index', 'تحويل المخزون', 'M7 7h13l-3-3M17 17H4l3 3', $u->can('stock')],
        ['parties', 'العملاء والموردين', 'M17 20h5v-2a4 4 0 00-5-3.9M9 20H2v-2a4 4 0 015-3.9M12 12a4 4 0 100-8 4 4 0 000 8z', true],
        ['registers', 'الصناديق وأجهزة الشبكة', 'M3 7h18v10H3zM7 11h4M15 15h2', $u->can('settings')],
        ['users.index', 'المستخدمين والأدوار', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21v-1a6 6 0 0112 0v1M19 8v6M22 11h-6', $u->can('users')],
        ['structure', 'المنشأة والفروع', 'M4 21V5a2 2 0 012-2h8l6 6v12M9 21v-6h6v6', $u->can('settings')],
    ], fn ($i) => $i[3]));
@endphp
<div class="flex min-h-screen">
    <aside class="sticky top-0 hidden h-screen w-64 shrink-0 flex-col border-e border-slate-200 bg-white p-4 lg:flex dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-6 flex items-center gap-3 px-2">
            <div class="grid size-10 place-items-center rounded-xl bg-brand-600 text-lg font-bold text-on-brand">س</div>
            <div>
                <div class="font-bold">{{ config('app.name') }}</div>
                <div class="text-xs text-slate-500">{{ auth()->user()->establishment?->name }}</div>
            </div>
        </div>
        <nav class="flex-1 space-y-1">
            @foreach ($nav as [$route, $label, $icon])
                <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($route, str_replace('.index', '.*', $route))])>
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
            <div class="px-2 font-medium">{{ auth()->user()->name }}</div>
            <div class="px-2 text-xs text-slate-500">{{ auth()->user()->roleName() }}</div>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white/80 px-6 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/80">
            <h1 class="text-lg font-bold">{{ $title ?? 'لوحة التحكم' }}</h1>
            <div class="flex items-center gap-2">
                <button type="button" onclick="toggleTheme()" class="btn btn-ghost" title="الوضع الفاتح/الداكن">
                    <svg class="size-5 dark:hidden" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></svg>
                    <svg class="hidden size-5 dark:block" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.9 4.9l1.4 1.4m11.4 11.4l1.4 1.4M2 12h2m16 0h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                    <span class="dark:hidden">داكن</span><span class="hidden dark:inline">فاتح</span>
                </button>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-ghost">خروج</button></form>
            </div>
        </header>
        <nav class="flex gap-1 overflow-x-auto border-b border-slate-200 bg-white px-3 py-2 lg:hidden dark:border-slate-800 dark:bg-slate-900">
            @foreach ($nav as [$route, $label])
                <a href="{{ route($route) }}" @class(['nav-link shrink-0', 'active' => request()->routeIs($route, str_replace('.index', '.*', $route))])>{{ $label }}</a>
            @endforeach
        </nav>

        <main class="mx-auto w-full max-w-7xl flex-1 p-6">
            @if (session('status'))
                <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</div>
            @endif
            @if ($errors->any() && ! ($inlineErrors ?? false))
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>
<script>
    // تعبئة نافذة الإضافة/التعديل
    function openForm(id, values = null, action = null) {
        const dialog = document.getElementById(id), form = dialog.querySelector('form');
        form.reset();
        form.action = action || form.dataset.storeAction;
        form.elements._method.value = values ? 'PUT' : 'POST';
        for (const [name, value] of Object.entries(values || {})) {
            let el = form.elements[name];
            if (el instanceof RadioNodeList) el = [...el].find(e => e.type === 'checkbox') || el[0];
            if (!el) continue;
            if (el.type === 'checkbox') el.checked = !!value; else el.value = value ?? '';
        }
        dialog.querySelector('[data-title]').textContent = (values ? 'تعديل ' : 'إضافة ') + dialog.dataset.label;
        form.querySelectorAll('[data-on-open]').forEach(el => el.dispatchEvent(new Event('change')));
        dialog.showModal();
    }
</script>
</body>
</html>
