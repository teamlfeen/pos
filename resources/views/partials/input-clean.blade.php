{{-- حذف الحروف الخفية من حقول البريد في الصفحات العامة التي لا تحمّل app.js (resources/js/input-clean.js) --}}
<script>{!! file_get_contents(resource_path('js/input-clean.js')) !!}</script>
