{{-- شكل التصنيف (TAS-2914): الصورة ثم الأيقونة ثم الحرف الأول --}}
@props(['category', 'icon' => 'size-5', 'img' => null])
@if ($category->image_path)<img src="{{ $img ?? $category->imageUrl() }}" alt="" class="size-full object-cover" loading="lazy">@elseif ($category->icon){{ $category->iconSvg($icon) }}@else{{ mb_substr($category->label(), 0, 1) }}@endif
