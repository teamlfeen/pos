<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CustomField extends Model
{
    protected $guarded = ['id'];

    public const ENTITIES = ['product' => 'الأصناف', 'customer' => 'العملاء', 'supplier' => 'الموردين'];

    public const TYPES = ['text' => 'نص', 'number' => 'رقم', 'date' => 'تاريخ', 'select' => 'قائمة اختيار', 'checkbox' => 'نعم / لا'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'show_in_list' => 'boolean', 'is_active' => 'boolean'];
    }

    /** الحقول المفعّلة لكيان، بالترتيب (مخزنة للطلب الواحد) */
    public static function for(int $establishmentId, string $entity): Collection
    {
        static $cache = [];
        $key = $establishmentId.':'.$entity;
        if (app()->runningUnitTests()) {
            unset($cache[$key]);
        }

        return $cache[$key] ??= self::where('establishment_id', $establishmentId)->where('entity', $entity)->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
    }

    /** قواعد التحقق للحقول: custom.<id> */
    public static function rules(\Illuminate\Support\Collection $fields): array
    {
        return $fields->mapWithKeys(fn (self $f) => ['custom.'.$f->id => [
            $f->is_required && $f->type !== 'checkbox' ? 'required' : 'nullable',
            ...match ($f->type) {
                'number' => ['numeric', 'between:-999999999,999999999'],
                'date' => ['date'],
                'select' => ['string', Rule::in($f->options ?? [])],
                'checkbox' => ['boolean'],
                default => ['string', 'max:255'],
            },
        ]])->all();
    }

    public static function messages(\Illuminate\Support\Collection $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $out['custom.'.$f->id.'.required'] = 'الحقل «'.$f->label.'» مطلوب.';
            foreach (['numeric', 'between', 'date', 'in', 'max', 'boolean', 'string'] as $rule) {
                $out['custom.'.$f->id.'.'.$rule] = 'قيمة «'.$f->label.'» غير صحيحة.';
            }
        }

        return $out;
    }

    /**
     * القيم بعد الحفظ: حقول النافذة تتحدث (الفاضي يمسح)، وقيم الحقول الموقوفة أو لكيان ثاني (عميل ومورد بنفس الوقت) تبقى.
     */
    public static function merge(\Illuminate\Support\Collection $fields, ?array $input, ?array $current): ?array
    {
        $values = $current ?? [];
        foreach ($fields as $f) {
            $v = $input[$f->id] ?? null;
            $v = match ($f->type) {
                'checkbox' => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? true : null,
                'number' => $v === null || $v === '' ? null : $v + 0,
                default => is_string($v) && trim($v) !== '' ? trim($v) : null,
            };
            if ($v === null) {
                unset($values[$f->id]);
            } else {
                $values[$f->id] = $v;
            }
        }

        return $values ?: null;
    }

    /** قيم النافذة: custom[<id>] */
    public static function formValues(\Illuminate\Support\Collection $fields, ?array $values): array
    {
        return $fields->mapWithKeys(fn (self $f) => ['custom['.$f->id.']' => $values[$f->id] ?? null])->all();
    }

    /** القيمة للعرض */
    public function display(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($this->type) {
            'checkbox' => $value ? 'نعم' : null,
            'number' => rtrim(rtrim(number_format((float) $value, 3), '0'), '.'),
            'date' => rescue(fn () => Carbon::parse($value)->format('Y-m-d'), (string) $value, false),
            default => (string) $value,
        };
    }

    /** [التسمية => القيمة] للحقول اللي لها قيمة */
    public static function shown(\Illuminate\Support\Collection $fields, ?array $values, bool $listOnly = false): array
    {
        return $fields->when($listOnly, fn ($c) => $c->where('show_in_list', true))
            ->mapWithKeys(fn (self $f) => [$f->label => $f->display($values[$f->id] ?? null)])->filter(fn ($v) => $v !== null)->all();
    }

    /**
     * الحقول اللي تنفلتر بها القائمة (قائمة اختيار، نعم/لا) مع عدد كل قيمة من $base — يصير تقرير سريع مثل «العملاء حسب عرفنا من».
     */
    public static function filters(int $establishmentId, string $entity, Builder $base): \Illuminate\Support\Collection
    {
        return self::for($establishmentId, $entity)->whereIn('type', ['select', 'checkbox'])->values()->each(function (self $f) use ($base) {
            $counts = (clone $base)->reorder()->selectRaw('json_extract(custom_fields, ?) as v, count(*) as c', [self::path($f->id)])->groupBy('v')->pluck('c', 'v');
            $f->setAttribute('counts', $f->type === 'checkbox'
                ? ['1' => (int) ($counts['1'] ?? 0), '0' => (int) $counts->except('1')->sum()]
                : collect($f->options ?? [])->mapWithKeys(fn ($o) => [$o => (int) ($counts[$o] ?? 0)])->put('', (int) ($counts[''] ?? 0))->all());
        });
    }

    /** فلتر cf[<id>]=قيمة (للحقل نعم/لا: 1 أو 0، وللقائمة «_none» = بدون قيمة) */
    public static function applyFilters(Builder $query, \Illuminate\Support\Collection $fields, mixed $input): Builder
    {
        foreach ($fields as $f) {
            $v = is_array($input) ? ($input[$f->id] ?? null) : null;
            if (! is_string($v) || $v === '') {
                continue;
            }
            $path = self::path($f->id);
            match (true) {
                $f->type === 'checkbox' && $v === '1' => $query->whereRaw('json_extract(custom_fields, ?) = 1', [$path]),
                $f->type === 'checkbox' => $query->whereRaw('COALESCE(json_extract(custom_fields, ?), 0) = 0', [$path]),
                $v === '_none' => $query->whereRaw('json_extract(custom_fields, ?) IS NULL', [$path]),
                default => $query->whereRaw('json_extract(custom_fields, ?) = ?', [$path, $v]),
            };
        }

        return $query;
    }

    /** الفلاتر المختارة فعلًا (للروابط والتصدير) */
    public static function selected(mixed $input): array
    {
        return is_array($input) ? array_filter($input, fn ($v, $k) => is_numeric($k) && is_string($v) && $v !== '', ARRAY_FILTER_USE_BOTH) : [];
    }

    private static function path(int $id): string
    {
        return '$."'.$id.'"';
    }
}
