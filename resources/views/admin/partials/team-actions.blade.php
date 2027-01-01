{{-- أزرار مستخدم في «الفريق والصلاحيات» (TAS-3177): الجدول على الشاشات الواسعة والقائمة على الجوال --}}
@if ($canManage && ($a->is($me) || ! $a->role || $me->role?->covers($a->role)))
    <div class="flex flex-wrap justify-end gap-1">
        <button type="button" class="btn btn-ghost text-xs" onclick="openForm('dlg-admin', {{ json_encode(['name' => $a->name, 'email' => $a->email, 'phone' => $a->phone, 'job_title' => $a->job_title, 'department_id' => (string) $a->department_id, 'role_id' => (string) $a->role_id], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) }}, '{{ route('admin.team.admins.update', $a->id) }}')">{{ __('تعديل') }}</button>
        @if ($a->is_active && $a->isInvited())
            <form method="POST" action="{{ route('admin.team.admins.invite', $a->id) }}">@csrf<button class="btn btn-ghost text-xs">{{ __('إعادة الدعوة') }}</button></form>
        @endif
        @unless ($a->is($me))
            <form method="POST" action="{{ route('admin.team.admins.toggle', $a->id) }}" @if ($a->is_active) onsubmit="return confirm(__('إيقاف الحساب يخرجه من اللوحة فورًا، وتعود تذاكره المفتوحة بلا مسؤول. متابعة؟'))" @endif>@csrf
                <button class="btn btn-ghost text-xs">{{ $a->is_active ? __('إيقاف') : __('تفعيل') }}</button>
            </form>
        @endunless
    </div>
@endif
