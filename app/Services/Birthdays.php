<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\Party;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** أعياد ميلاد العملاء الأفراد: القادمة خلال أيام، ورسالة التهنئة بالواتساب (نص قابل للتعديل من الإعدادات) */
class Birthdays
{
    public const DEFAULT_MESSAGE = 'كل عام وأنت بخير يا {name} 🎉 فريق {store} يهنئك بعيد ميلادك، وننتظر زيارتك.';

    /** @return Collection<int, array{party: Party, date: Carbon, days: int, age: ?int, greeted: bool}> مرتبة بالأقرب */
    public static function upcoming(int $establishmentId, int $days = 7): Collection
    {
        $today = now(config('app.display_timezone'))->startOfDay();

        return Party::where('establishment_id', $establishmentId)->where('is_customer', true)->where('kind', 'individual')->whereNotNull('birth_date')
            ->get(['id', 'public_id', 'code', 'name', 'phone', 'birth_date', 'birthday_greeted_on', 'establishment_id'])
            ->map(function (Party $p) use ($today) {
                $b = Carbon::parse($p->birth_date);
                // 29 فبراير في سنة عادية = 28 فبراير
                $next = Carbon::create($today->year, $b->month, min($b->day, Carbon::create($today->year, $b->month)->daysInMonth), 0, 0, 0, $today->tz);
                if ($next->lt($today)) {
                    $next = Carbon::create($today->year + 1, $b->month, min($b->day, Carbon::create($today->year + 1, $b->month)->daysInMonth), 0, 0, 0, $today->tz);
                }

                return [
                    'party' => $p, 'date' => $next, 'days' => (int) $today->diffInDays($next),
                    'age' => $b->year > 1900 ? $next->year - $b->year : null,
                    'greeted' => $p->birthday_greeted_on && Carbon::parse($p->birthday_greeted_on)->gte($next->copy()->subDays(7)),
                ];
            })
            ->filter(fn ($r) => $r['days'] <= $days)->sortBy('days')->values();
    }

    public static function template(Establishment $est): string
    {
        return trim((string) ($est->settings['birthday_message'] ?? '')) ?: self::DEFAULT_MESSAGE;
    }

    public static function message(Establishment $est, Party $p): string
    {
        $gift = Loyalty::enabled($est) ? Loyalty::settings($est)['birthday_points'] : 0;

        return strtr(self::template($est), ['{points}' => $gift ? number_format($gift) : '', '{name}' => trim(explode(' ', trim($p->name))[0]) ?: $p->name, '{full_name}' => $p->name, '{store}' => $est->displayBrand()]);
    }

    public static function whatsappUrl(Establishment $est, Party $p): ?string
    {
        $phone = preg_replace('/\D/', '', (string) $p->phone);
        if (! preg_match('/^05\d{8}$/', $phone)) {
            return null;
        }

        return 'https://wa.me/966'.substr($phone, 1).'?text='.rawurlencode(self::message($est, $p));
    }
}
