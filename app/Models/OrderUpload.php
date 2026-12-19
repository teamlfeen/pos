<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * مرفق يرفعه العميل في نموذج طلب منتج (TAS-2924): ملف خاص على القرص المحلي، ومالكه جلسة العميل أو حسابه
 * حتى يُربط بالطلب عند إرساله. لا رابط عامًا له: الإدارة تفتحه برابط موقّع مؤقت (url)، وغير المربوط يُحذف بعد يومين.
 */
class OrderUpload extends Model
{
    use Prunable;

    protected $guarded = ['id'];

    public const KEEP_DAYS = 2;

    public static function newToken(): string
    {
        return Str::random(32);
    }

    /** مالك الرفع: حساب العميل إن دخل، وإلا مفتاح ثابت في جلسته (يبقى بعد الدخول) */
    public static function owners(?Party $customer): array
    {
        $session = session('order_upload_owner') ?: tap('s:'.Str::random(30), fn ($k) => session(['order_upload_owner' => $k]));

        return array_values(array_filter([$customer ? 'p:'.$customer->id : null, $session]));
    }

    /**
     * المرفقات غير المربوطة التي يملكها هذا العميل في المتجر: [token => {name, size}]
     *
     * @param  list<string>  $tokens
     */
    public static function allowed(OnlineStore $store, ?Party $customer, array $tokens): array
    {
        if (! $tokens) {
            return [];
        }

        return self::where('online_store_id', $store->id)->whereNull('online_order_id')->whereIn('owner', self::owners($customer))->whereIn('token', $tokens)
            ->get(['token', 'name', 'size'])->keyBy('token')->map(fn ($u) => ['name' => $u->name, 'size' => (int) $u->size])->all();
    }

    public function url(int $minutes = 30): string
    {
        return URL::temporarySignedRoute('online-orders.file', now()->addMinutes($minutes), ['token' => $this->token]);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function prunable(): Builder
    {
        return static::whereNull('online_order_id')->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    protected function pruning(): void
    {
        Storage::disk('local')->delete($this->path);
    }
}
