<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** خدمة أساسية تُباع منفصلة (TAS-3498): نقطة البيع لكل فرع، والمتجر الإلكتروني، والمنيو الإلكتروني */
class CoreService extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'branch_monthly' => 'decimal:2',
            'branch_yearly' => 'decimal:2',
            'branch_discount' => 'boolean',
            'addons' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function label(string $field = 'name'): ?string
    {
        $en = app()->getLocale() !== 'ar' ? $this->{$field.'_en'} : null;

        return filled($en) ? $en : $this->{$field};
    }

    public function price(string $cycle): float
    {
        return (float) $this->{'price_'.$cycle};
    }

    /** سعر الفرع الإضافي للمدة، أو null إن كانت الخدمة لا تُسعّر بالفروع */
    public function branchPrice(string $cycle): ?float
    {
        $v = $this->{'branch_'.$cycle};

        return $v === null ? null : (float) $v;
    }

    public function perBranch(): bool
    {
        return $this->branch_yearly !== null || $this->branch_monthly !== null;
    }

    public const REGISTERS = '{0} بلا صناديق|{1} صندوق واحد|{2} صندوقان|[3,10] :count صناديق|[11,*] :count صندوقًا';

    public const USERS = '{0} بلا مستخدمين|{1} مستخدم واحد|{2} مستخدمان|[3,10] :count مستخدمين|[11,*] :count مستخدمًا';

    /** ما تشمله الخدمة: «صندوقان و5 مستخدمين لكل فرع» */
    public function includesText(): string
    {
        $text = trans_choice(self::REGISTERS, $this->registers_included, ['count' => $this->registers_included]).(app()->isLocale('ar') ? ' و' : ' and ')
            .trans_choice(self::USERS, $this->users_included, ['count' => $this->users_included]);

        return $this->perBranch() ? $text.' '.__('لكل فرع') : $text;
    }

    /** كيف يُحسب السعر بالفروع: لكل فرع، أو لفرع واحد وللإضافي سعره، أو للمنشأة كلها */
    public function priceNote(string $cycle): string
    {
        return match (true) {
            ! $this->perBranch() => __('للمنشأة كلها'),
            $this->branchPrice($cycle) == $this->price($cycle) => __('لكل فرع'),
            default => __('لفرع واحد، وكل فرع إضافي :amount ريال', ['amount' => number_format((float) $this->branchPrice($cycle), fmod((float) $this->branchPrice($cycle), 1) ? 2 : 0)]),
        };
    }
}
