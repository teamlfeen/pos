<?php

namespace App\Services;

use App\Mailbox\MailService;
use App\Models\DigitalCode;
use App\Models\DigitalCodeLog;
use App\Models\DigitalDelivery;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MailAccount;
use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * المنتجات الرقمية (TAS-2775).
 * - رموز وقسائم: الرصيد = الرموز المتاحة غير المنتهية. الصرف يقفل سطر الصنف (lockForUpdate) ثم يأخذ الأقدم انتهاءً،
 *   والعمود digital_deliveries.digital_code_id فريد فلا يُسلَّم رمز مرتين حتى تحت التزامن.
 * - ملف: تسليم واحد لكل وحدة بحد تحميل ومدة، والتحميل برابط موقّع مؤقت.
 * - ترخيص: مفتاح يُولَّد من القالب (X حرف، 9 رقم، والباقي كما هو).
 * البيع من نقطة البيع يسلّم داخل معاملة الفاتورة، وطلب المتجر يُسلَّم عند تأكيد الدفع (الرموز «محجوزة» حتى الفوترة).
 */
class DigitalGoods
{
    public const KINDS = ['codes' => 'رموز وقسائم (بطاقات شحن، اشتراكات)', 'file' => 'ملف للتحميل', 'license' => 'ترخيص يُولَّد عند البيع'];

    public const DEFAULTS = ['max_downloads' => 5, 'link_days' => 7, 'low_at' => 5, 'pattern' => 'XXXX-XXXX-XXXX-XXXX'];

    public const DISK = 'local';

    /**
     * طريقة توصيل المنتج الرقمي للعميل بعد الدفع (TAS-3561). صفحة الطلب و«مشترياتي الرقمية» دائمًا، ومعها:
     * البريد (يُرسل آليًا من بريد المتجر المربوط)، أو واتساب (يرسله الموظف من صفحة الطلب)، أو كلاهما.
     * إعداد الصنف digital.send، والفارغ يتبع إعداد المنشأة settings.digital_send (والافتراضي البريد).
     */
    public const SENDS = ['email' => 'البريد الإلكتروني', 'whatsapp' => 'واتساب', 'both' => 'البريد الإلكتروني وواتساب', 'page' => 'صفحة الطلب فقط'];

    public const DEFAULT_SEND = 'email';

    /** جاهزية المنتج (BUG-5113): جاهز يُسلَّم فور الدفع، أو يجهّزه المتجر بعد الطلب (ملف يُعدّ للعميل) ثم يسلّمه */
    public const PREPS = ['ready' => 'جاهز: يُسلَّم فور تأكيد الدفع', 'prepare' => 'يُجهَّز بعد الطلب: يسلّمه المتجر بعد التنفيذ'];

    /** ضبطه التاجر «يُجهَّز بعد الطلب» (ما يُعرض للعميل) */
    public static function prepares(?Product $p): bool
    {
        return (bool) $p?->isDigital() && ($p->digital['prep'] ?? null) === 'prepare';
    }

    /** يُسلَّم فور الدفع: جاهز في إعداده، وملفه مرفوع إن كان ملفًا */
    public static function readyProduct(?Product $p): bool
    {
        return $p?->isDigital() && ! self::prepares($p) && ($p->digital_kind !== 'file' || filled($p->digital['file'] ?? null));
    }

    /** بند جاهز للتسليم الفوري: منتجه جاهز، ولم يكتب العميل في نموذجه شيئًا ولم يرفق ملفًا (يعني عملًا يُطلب من المتجر) */
    public static function readyItem(OnlineOrderItem $i): bool
    {
        return self::readyProduct($i->product) && ! collect($i->form['fields'] ?? [])->contains(fn ($f) => filled($f['value'] ?? null) || ! empty($f['files']));
    }

    /** الطلب كله يُسلَّم فور الدفع بلا تجهيز: كل بنوده جاهزة، ولا ملاحظة من العميل */
    public static function instant(OnlineOrder $order): bool
    {
        return $order->fulfilment === 'digital' && blank($order->notes) && $order->items->isNotEmpty() && $order->items->every(fn (OnlineOrderItem $i) => self::readyItem($i));
    }

    /** طريقة التوصيل الافتراضية للمنشأة */
    public static function storeSend(?Establishment $est): string
    {
        $v = $est?->settings['digital_send'] ?? null;

        return isset(self::SENDS[$v]) ? $v : self::DEFAULT_SEND;
    }

    /** طريقة توصيل الصنف كما اختارها التاجر (أو الموروثة من المنشأة) */
    public static function send(Product $p, ?Establishment $est = null): string
    {
        $v = $p->digital['send'] ?? null;

        return isset(self::SENDS[$v]) ? $v : self::storeSend($est ?? $p->establishment);
    }

    /** بريد المتجر مربوط ومفعّل؟ (بريد المنشأة أو بريد الفرع) */
    public static function mailReady(int $establishmentId, ?int $branchId = null): bool
    {
        return MailAccount::for($establishmentId, $branchId) !== null;
    }

    /**
     * الطرق التي تعمل فعلًا لهذا الصنف (لما يُعرض للعميل ولما يُرسل): page دائمًا، وemail إن كان البريد مربوطًا، وwhatsapp.
     *
     * @return list<string>
     */
    public static function ways(Product $p, ?int $branchId = null, ?bool $mailReady = null, ?Establishment $est = null): array
    {
        $send = self::send($p, $est);
        $ways = ['page'];
        if (in_array($send, ['email', 'both'], true) && ($mailReady ?? self::mailReady($p->establishment_id, $branchId))) {
            $ways[] = 'email';
        }
        if (in_array($send, ['whatsapp', 'both'], true)) {
            $ways[] = 'whatsapp';
        }

        return $ways;
    }

    /** اختار التاجر البريد ولم يربطه بعد؟ (للتنبيه وزر التفعيل) */
    public static function mailMissing(Product $p, ?int $branchId = null): bool
    {
        return in_array(self::send($p), ['email', 'both'], true) && ! self::mailReady($p->establishment_id, $branchId);
    }

    /** إعداد الصنف الرقمي بقيمته الافتراضية */
    public static function setting(Product $p, string $key): mixed
    {
        return $p->digital[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    /** الرموز المتاحة للبيع لكل صنف */
    public static function available(array|int $productIds): array
    {
        $ids = (array) $productIds;
        if (! $ids) {
            return [];
        }

        return DigitalCode::whereIn('product_id', $ids)->where('status', 'available')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', today(config('app.display_timezone'))->toDateString()))
            ->groupBy('product_id')->selectRaw('product_id, COUNT(*) AS n')->pluck('n', 'product_id')->map(fn ($n) => (int) $n)->all() + array_fill_keys($ids, 0);
    }

    /** المتوفر للبيع: الرموز المتاحة، والملف والترخيص بلا حد (null) */
    public static function stockOf(Product $p): ?int
    {
        return $p->digital_kind === 'codes' ? self::available($p->id)[$p->id] : null;
    }

    /**
     * استيراد رموز من نص (سطر لكل رمز، أو CSV أول عمود فيه الرمز). المكرر في الصنف أو في الملف يُتجاوز.
     *
     * @return array{added:int, duplicates:int, invalid:int}
     */
    public function import(Product $p, string $text, ?float $cost, ?string $expiresOn, ?User $user): array
    {
        if ($p->digital_kind !== 'codes') {
            throw ValidationException::withMessages(['codes' => __('هذا الصنف ليس من نوع الرموز والقسائم.')]);
        }
        $rows = collect(preg_split('/\r\n|\r|\n/', $text))
            ->map(fn ($l) => trim(str_getcsv($l)[0] ?? '', " \t\"'"))
            ->filter(fn ($c) => $c !== '');
        if ($rows->count() > 5000) {
            throw ValidationException::withMessages(['codes' => __('الحد 5000 رمز في المرة الواحدة.')]);
        }
        $invalid = $rows->filter(fn ($c) => mb_strlen($c) > 200 || mb_strlen($c) < 4 || in_array(mb_strtolower($c), ['code', 'الرمز', 'رمز', 'pin', 'serial'], true));
        $rows = $rows->diff($invalid);
        $unique = $rows->unique(fn ($c) => DigitalCode::hash($c));
        $existing = DigitalCode::where('product_id', $p->id)->whereIn('code_hash', $unique->map(fn ($c) => DigitalCode::hash($c))->values())->pluck('code_hash')->flip();
        $new = $unique->reject(fn ($c) => isset($existing[DigitalCode::hash($c)]));
        if ($new->isEmpty()) {
            throw ValidationException::withMessages(['codes' => $rows->isEmpty() ? __('لم نجد رموزًا: اكتب رمزًا في كل سطر.') : __('كل الرموز موجودة من قبل.')]);
        }
        $batch = now(config('app.display_timezone'))->format('Ymd-His');
        DB::transaction(function () use ($p, $new, $cost, $expiresOn, $user, $batch) {
            foreach ($new as $c) {
                $code = DigitalCode::create([
                    'establishment_id' => $p->establishment_id, 'product_id' => $p->id, 'code' => $c, 'code_hash' => DigitalCode::hash($c),
                    'hint' => mb_substr($c, -4), 'cost' => $cost ?? 0, 'expires_on' => $expiresOn, 'batch' => $batch,
                ]);
                $this->log($code, 'imported', $user, null, null, __('دفعة :b', ['b' => $batch]));
            }
        });

        return ['added' => $new->count(), 'duplicates' => $rows->count() - $new->count(), 'invalid' => $invalid->count()];
    }

    /** يكفي المتاح للكمية؟ (للسلة والطلب ونقطة البيع قبل الحفظ) */
    public function assertAvailable(array $lines): void
    {
        $need = [];
        foreach ($lines as $l) {
            $p = $l['product'];
            if ($p->isDigital() && $p->digital_kind === 'codes') {
                $need[$p->id] = ($need[$p->id] ?? 0) + $this->units($p, (float) $l['quantity'] * (float) ($l['unit_factor'] ?? 1));
            }
        }
        $avail = self::available(array_keys($need));
        foreach ($need as $id => $qty) {
            if ($qty > $avail[$id]) {
                $name = collect($lines)->first(fn ($l) => $l['product']->id === $id)['product']->label();
                throw ValidationException::withMessages(['items' => __('«:name»: المتوفر :qty رمز فقط.', ['name' => $name, 'qty' => $avail[$id]])]);
            }
        }
    }

    /**
     * تسليم سطر فاتورة (داخل معاملة البيع). سطر طلب إلكتروني سُلِّم عند الدفع ينتقل إلى الفاتورة بلا رمز جديد.
     *
     * @return Collection<int, DigitalDelivery>
     */
    public function deliverItem(Invoice $invoice, InvoiceItem $item, Product $p, ?User $user): Collection
    {
        $qty = $this->units($p, (float) $item->quantity * (float) ($item->unit_factor ?: 1));
        $given = collect();
        if ($invoice->online_order_id) {
            $given = DigitalDelivery::where('online_order_id', $invoice->online_order_id)->where('product_id', $p->id)->whereNull('invoice_id')->whereNull('revoked_at')->orderBy('id')->limit($qty)->get();
            foreach ($given as $d) {
                $d->update(['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id]);
                if ($d->code) {
                    $d->code->update(['status' => 'sold', 'invoice_id' => $invoice->id, 'party_id' => $invoice->party_id]);
                    $this->log($d->code, 'sold', $user, $invoice->id, $invoice->online_order_id);
                }
            }
        }
        $fresh = $this->issue($p, $qty - $given->count(), ['invoice_id' => $invoice->id, 'invoice_item_id' => $item->id, 'party_id' => $invoice->party_id, 'online_order_id' => $invoice->online_order_id], 'sold', $user);
        $all = $given->concat($fresh);
        $cost = $all->sum(fn ($d) => (float) ($d->code?->cost ?? 0));
        if ($cost > 0) {
            // تكلفة الرموز على السطر لتقارير الربح (بالوحدة المبيعة)
            $item->update(['unit_cost' => round($cost / max(1, (float) $item->quantity), 4)]);
        }

        return $all;
    }

    /**
     * طلب المتجر بعد تأكيد الدفع: يُسلَّم كل صنف رقمي (الرموز «محجوزة» للطلب حتى تصدر فاتورته)، ويُرسل البريد.
     * يُستدعى مرة واحدة، والنقص في الرموز يبقى للتاجر (يُسلِّم عند الفوترة).
     */
    public function deliverOrder(OnlineOrder $order, ?User $user = null): Collection
    {
        $order->loadMissing('items.product', 'party');
        $out = collect();
        // ملاحظة العميل تعني طلبًا يُنفَّذ له (BUG-5113): لا يُسلَّم شيء آليًا، ويسلّمه المتجر بعد التجهيز (يصدر مع الفاتورة)
        if (filled($order->notes)) {
            return $out;
        }
        foreach ($order->items as $item) {
            $p = $item->product;
            if (! self::readyItem($item) || DigitalDelivery::where('online_order_item_id', $item->id)->exists()) {
                continue;
            }
            $qty = $this->units($p, (float) $item->quantity * (float) ($item->unit_factor ?: 1));
            try {
                $out = $out->concat($this->issue($p, $qty, ['online_order_id' => $order->id, 'online_order_item_id' => $item->id, 'party_id' => $order->party_id], 'reserved', $user));
            } catch (ValidationException) {
                // نفدت الرموز بعد الطلب: يُسلَّم عند الفوترة بعد الاستيراد
            }
        }
        $this->mailOrder($order, $out);

        return $out;
    }

    /**
     * بريد ما سُلِّم لطلب المتجر، فور الدفع أو مع فاتورة الطلب المجهَّز: لما اختار له التاجر البريد فقط، ومن بريد المتجر المربوط.
     * واختيار العميل عند الطلب (BUG-5113) هو الحكم: البريد إلى ما كتبه، ولا بريد لمن اختار صفحة الطلب أو واتساب،
     * والطلب بلا اختيار (التطبيق) إلى بريد ملفه
     */
    public function mailOrder(OnlineOrder $order, Collection $deliveries): void
    {
        $byMail = $deliveries->filter(fn ($d) => ! $d->emailed_at && in_array('email', self::ways($d->product, $order->branch_id), true));
        $email = $order->digital_send === null ? $order->party?->email : ($order->digital_send === 'email' ? $order->digital_email : null);
        if ($byMail->isNotEmpty() && $email) {
            DB::afterCommit(fn () => rescue(fn () => $this->email($byMail, $email, $order->store?->name ?? $order->establishment?->name, $order->branch_id)));
        }
    }

    /**
     * المرتجع: يُلغى التسليم، والرمز لا يعود إلى المخزون إلا بقرار ($restock) ولم يُفتح. الملف المحمَّل لا يُرتجع،
     * إلا باسترجاع وافق عليه المتجر أو إلغائه للطلب ($force، TAS-3960)
     */
    public function returnItem(InvoiceItem $item, float $quantity, bool $restock, ?User $user, ?Invoice $note = null, bool $force = false): void
    {
        $p = $item->product;
        $qty = $this->units($p, $quantity * (float) ($item->unit_factor ?: 1));
        $rows = DigitalDelivery::with('code')->where('invoice_item_id', $item->id)->whereNull('revoked_at')->lockForUpdate()->orderByDesc('id')->get();
        if (! $force && $p->digital_kind === 'file' && $rows->take($qty)->contains(fn ($d) => $d->downloads > 0)) {
            throw ValidationException::withMessages(['items' => __('«:name» ملف حُمِّل، والمنتج الرقمي لا يُسترد بعد استعماله.', ['name' => $p->label()])]);
        }
        foreach ($rows->take($qty) as $d) {
            $d->update(['revoked_at' => now(), 'revoke_reason' => $note ? __('مرتجع :n', ['n' => $note->number]) : __('مرتجع')]);
            if ($d->code) {
                $back = $restock && ! $d->opened_at;
                $d->code->update($back ? ['status' => 'available', 'invoice_id' => null, 'online_order_id' => null, 'party_id' => null, 'sold_at' => null] : ['status' => 'void']);
                $this->log($d->code, $back ? 'restocked' : 'voided', $user, $note?->id, null, $note ? __('مرتجع :n', ['n' => $note->number]) : null);
                if ($back) {
                    $d->update(['digital_code_id' => null]);
                }
            }
        }
    }

    /** إلغاء طلب إلكتروني بعد تسليمه: الرموز المحجوزة تُلغى (أو تعود إن لم يفتحها العميل) */
    public function cancelOrder(OnlineOrder $order, ?User $user): void
    {
        foreach (DigitalDelivery::with('code')->where('online_order_id', $order->id)->whereNull('invoice_id')->whereNull('revoked_at')->get() as $d) {
            $d->update(['revoked_at' => now(), 'revoke_reason' => __('إلغاء الطلب')]);
            if ($d->code) {
                $back = ! $d->opened_at;
                $d->code->update($back ? ['status' => 'available', 'online_order_id' => null, 'party_id' => null, 'sold_at' => null] : ['status' => 'void']);
                $this->log($d->code, $back ? 'restocked' : 'voided', $user, null, $order->id, __('إلغاء الطلب :n', ['n' => $order->number]));
                if ($back) {
                    $d->update(['digital_code_id' => null]);
                }
            }
        }
    }

    /** إلغاء رمز متاح يدويًا (تالف، أو مكرر عند المورد) */
    public function void(DigitalCode $code, ?User $user, ?string $note = null): void
    {
        if ($code->status !== 'available') {
            throw ValidationException::withMessages(['code' => __('يُلغى الرمز المتاح فقط — المباع يُلغى بالمرتجع.')]);
        }
        $code->update(['status' => 'void']);
        $this->log($code, 'voided', $user, null, null, $note);
    }

    /**
     * إرسال المشتريات بالبريد من بريد المتجر المربوط (TAS-3561)، فتظهر في صندوق بريد التاجر بحالتها.
     * الملف مرفق والرمز في بطاقة يُقرآن وقت الإرسال، فلا يُحفظ الرمز في نص الرسالة المسجّل.
     * بلا بريد مربوط لا يُرسل شيء ($strict يرمي رسالة تطلب ربطه).
     */
    public function email(Collection $deliveries, string $email, ?string $from, ?int $branchId = null, ?User $user = null, bool $strict = false): bool
    {
        $deliveries = $deliveries->filter(fn ($d) => ! $d->isRevoked())->values();
        if ($deliveries->isEmpty() || \App\Platform\Sandbox::on($deliveries->first()->establishment_id)) {
            return false;
        }
        $account = MailAccount::for($deliveries->first()->establishment_id, $branchId);
        if (! $account) {
            if ($strict) {
                throw ValidationException::withMessages(['email' => __('لا يوجد بريد مربوط بالمنشأة. اربطه من الإعدادات ← البريد الإلكتروني ثم أعد الإرسال.')]);
            }

            return false;
        }
        // BUG-5113: الملف مرفق والرمز في بطاقة داخل الرسالة (MailService::deliver ← DigitalMail)، بلا روابط
        app(MailService::class)->queue($account, [
            'kind' => 'digital', 'to' => [$email], 'subject' => __('مشترياتك الرقمية من :store', ['store' => $from]),
            'body' => __('شكرًا لشرائك من :store، وهذه مشترياتك الرقمية.', ['store' => $from]), 'party_id' => $deliveries->first()->party_id,
            'attachments' => $deliveries->map(fn ($d) => ['type' => 'digital', 'id' => $d->id, 'name' => $d->kind === 'file' ? ($d->product->digital['file_name'] ?? $d->product->label()) : $d->product->label()])->all(),
        ], $user, $user === null);
        DigitalDelivery::whereIn('id', $deliveries->pluck('id'))->update(['emailed_at' => now()]);

        return true;
    }

    /** نص الواتساب لتسليمات فاتورة أو طلب */
    public static function whatsappText(Collection $deliveries, string $from): string
    {
        $lines = [__('مشترياتك الرقمية من :store', ['store' => $from])];
        foreach ($deliveries as $d) {
            $lines[] = '• '.$d->product->label().': '.($d->secret() ?? $d->url());
        }
        $lines[] = __('الصفحة: :url', ['url' => $deliveries->first()->url()]);

        return implode("\n", $lines);
    }

    /** رابط واتساب برسالة التسليم (بلا رقم يختار الموظف جهة الاتصال) */
    public static function whatsappUrl(?string $phone, string $text): string
    {
        $phone = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($phone, '05')) {
            $phone = '966'.substr($phone, 1);
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

        /** تسجيل التحميل ورابط الملف الموقّع (10 دقائق) */
    public function download(DigitalDelivery $d): string
    {
        return DB::transaction(function () use ($d) {
            $row = DigitalDelivery::whereKey($d->id)->lockForUpdate()->first();
            if (! $row->canDownload()) {
                throw ValidationException::withMessages(['download' => __('انتهت صلاحية التحميل لهذا الرابط.')]);
            }
            $row->update(['downloads' => $row->downloads + 1, 'opened_at' => $row->opened_at ?? now()]);

            return $row->product->digital['file'] ?? '';
        });
    }

    public static function storeFile(Product $p, \Illuminate\Http\UploadedFile $file): array
    {
        $old = $p->digital['file'] ?? null;
        $path = $file->storeAs('digital/'.$p->establishment_id, $p->id.'-'.Str::lower(Str::random(16)).'.'.($file->getClientOriginalExtension() ?: 'bin'), self::DISK);
        if ($old && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        return ['file' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 120), 'file_size' => $file->getSize()];
    }

    /** حجم الملف للعرض (بلا امتداد intl) */
    public static function size(?int $bytes): string
    {
        $bytes = (int) $bytes;
        foreach (['B', 'KB', 'MB', 'GB'] as $i => $u) {
            if ($bytes < 1024 ** ($i + 1) || $u === 'GB') {
                return round($bytes / 1024 ** $i, $i ? 1 : 0).' '.$u;
            }
        }

        return $bytes.' B';
    }

    /** يولّد مفتاح ترخيص من القالب */
    public static function license(string $pattern): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        return preg_replace_callback('/[X9]/', fn ($m) => $m[0] === '9' ? (string) random_int(0, 9) : $chars[random_int(0, strlen($chars) - 1)], $pattern);
    }

    /**
     * يصدر $qty تسليمًا. الرموز: قفل الصنف ثم الأقدم انتهاءً فالأقدم استيرادًا.
     *
     * @return Collection<int, DigitalDelivery>
     */
    private function issue(Product $p, int $qty, array $ref, string $status, ?User $user): Collection
    {
        if ($qty <= 0) {
            return collect();
        }
        $base = $ref + ['establishment_id' => $p->establishment_id, 'product_id' => $p->id, 'kind' => $p->digital_kind];
        $out = collect();
        if ($p->digital_kind === 'codes') {
            Product::withTemplates()->whereKey($p->id)->lockForUpdate()->first(['id']);
            $codes = DigitalCode::where('product_id', $p->id)->where('status', 'available')
                ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', today(config('app.display_timezone'))->toDateString()))
                ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')->orderBy('expires_on')->orderBy('id')->limit($qty)->lockForUpdate()->get();
            if ($codes->count() < $qty) {
                throw ValidationException::withMessages(['items' => __('«:name»: المتوفر :qty رمز فقط.', ['name' => $p->label(), 'qty' => $codes->count()])]);
            }
            foreach ($codes as $code) {
                // التحديث المشروط يمنع بيع الرمز مرتين حتى لو تجاوز أحدٌ القفل
                $won = DigitalCode::whereKey($code->id)->where('status', 'available')->update(['status' => $status, 'sold_at' => now(), 'invoice_id' => $ref['invoice_id'] ?? null, 'online_order_id' => $ref['online_order_id'] ?? null, 'party_id' => $ref['party_id'] ?? null]);
                if (! $won) {
                    throw ValidationException::withMessages(['items' => __('«:name»: بيع الرمز الآن من جهاز آخر — أعد المحاولة.', ['name' => $p->label()])]);
                }
                $out->push(DigitalDelivery::create($base + ['digital_code_id' => $code->id, 'token' => Str::random(40)])->setRelation('code', $code->refresh())->setRelation('product', $p));
                $this->log($code, $status, $user, $ref['invoice_id'] ?? null, $ref['online_order_id'] ?? null);
            }

            return $out;
        }
        for ($i = 0; $i < $qty; $i++) {
            $out->push(DigitalDelivery::create($base + [
                'token' => Str::random(40),
                'license_key' => $p->digital_kind === 'license' ? self::license((string) self::setting($p, 'pattern')) : null,
                'max_downloads' => $p->digital_kind === 'file' ? ((int) self::setting($p, 'max_downloads') ?: null) : null,
                'expires_at' => $p->digital_kind === 'file' && ($days = (int) self::setting($p, 'link_days')) ? now()->addDays($days) : null,
            ])->setRelation('product', $p));
        }

        return $out;
    }

    /** الوحدات الرقمية عدد صحيح */
    private function units(Product $p, float $qty): int
    {
        if (abs($qty - round($qty)) > 0.0005) {
            throw ValidationException::withMessages(['items' => __('«:name» منتج رقمي: يجب أن تكون الكمية عددًا صحيحًا.', ['name' => $p->label()])]);
        }

        return (int) round($qty);
    }

    private function log(DigitalCode $code, string $action, ?User $user, ?int $invoiceId = null, ?int $orderId = null, ?string $note = null): void
    {
        DigitalCodeLog::create(['digital_code_id' => $code->id, 'action' => $action, 'invoice_id' => $invoiceId, 'online_order_id' => $orderId, 'user_id' => $user?->id, 'note' => $note ? mb_substr($note, 0, 200) : null, 'created_at' => now()]);
    }
}
