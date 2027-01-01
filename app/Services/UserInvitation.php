<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\UserInvitation as InvitationMail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * دعوة المستخدم الجديد: يُنشأ بلا كلمة مرور معروفة، ويصله بريد برابط (صالح 7 أيام) يعيّن منه كلمة مروره.
 * ويُعاد الرابط للمدير لينسخه ويرسله بطريقة أخرى إن لم يصل البريد.
 */
class UserInvitation
{
    /** @param array<string, mixed> $attributes */
    public static function create(array $attributes): User
    {
        $user = new User;
        $user->forceFill([...$attributes, 'password' => Str::random(48), 'password_set_at' => null])->save();

        return $user;
    }

    /** يرسل الدعوة (أو رابط تعيين كلمة مرور جديدة لمن فعّل حسابه) ويعيد الرابط */
    public static function send(User $user, ?User $by = null): string
    {
        $token = Password::broker('invites')->createToken($user);
        $url = route('invite.show', ['token' => $token, 'email' => $user->email]);
        $user->forceFill(['invited_at' => now()])->save();
        try {
            $user->notify(new InvitationMail($url, $by?->name, $user->establishment?->displayBrand()));
        } catch (\Throwable $e) {
            report($e); // الرابط يبقى متاحًا للمدير لينسخه
        }

        return $url;
    }
}
