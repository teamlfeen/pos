<?php

namespace App\Models;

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
}
