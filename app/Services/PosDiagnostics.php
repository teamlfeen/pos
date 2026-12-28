<?php

namespace App\Services;

use App\Http\Controllers\CustomerScreenController;
use App\Models\CashRegister;
use App\Models\KitchenStation;
use App\Models\PaymentTerminal;
use App\Models\Printer;
use App\Models\User;
use App\Payments\Terminals\TerminalManager;
use Illuminate\Support\Facades\DB;

/**
 * فحص «الأجهزة والربط» لصندوق في تطبيق الموظف (TAS-3715): ما يعرفه الخادم عن الصندوق ووارديته، وأجهزة الشبكة،
 * وطباعة المطبخ وأقسامه، وشاشات العميل المربوطة. لكل عنصر حالة (ok | warn | error | off) وسبب بجملة واضحة وحل،
 * ورابط صفحة الإعداد في الموقع لمن يملك صلاحية الإعدادات. ما على الجهاز نفسه (الطابعة، والمزامنة، والشاشة الثانية) يفحصه التطبيق.
 */
class PosDiagnostics
{
    /** وردية مفتوحة أطول من هذا تُنبَّه (نُسي إغلاقها) */
    public const LONG_SHIFT_HOURS = 16;

    /** شاشة عميل لم تقرأ حالتها خلال هذه الدقائق تُعد غير متصلة (تقرأ كل ثوانٍ، و«آخر ظهور» يُحدَّث مرة في الدقيقة) */
    public const SCREEN_ONLINE_MINUTES = 3;

    /** تذكرة في طابور طابعة القسم أقدم من هذا ولم تُطبع: لا جهاز في الفرع يطبع الطابور */
    public const STUCK_MINUTES = 2; // نص التنبيه يقول «أكثر من دقيقتين»: غيّره معه

    public function for(CashRegister $register, User $user): array
    {
        $register->loadMissing('branch.establishment', 'openSession.opener:id,name');
        $settings = $user->can('settings');
        $link = fn (string $path) => $settings ? url($path) : null;

        return [
            'register' => $this->register($register, $user),
            'shift' => $this->shift($register, $user),
            'terminal' => $this->terminals($register, $link('/settings/payment-methods')),
            'kitchen' => $this->kitchen($register, $link('/settings/kitchen-stations')),
            'screen' => $this->screens($register),
            'printers' => Printer::where('establishment_id', $register->branch->establishment_id)->where('is_active', true)
                ->where('connection', 'network')->whereNotNull('host')
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $register->branch_id))->count(),
        ];
    }

    private function item(string $state, string $title, ?string $problem = null, ?string $fix = null, array $extra = []): array
    {
        return ['state' => $state, 'title' => $title, 'problem' => $problem, 'fix' => $fix] + $extra;
    }

    private function register(CashRegister $register, User $user): array
    {
        $name = $register->name.' — '.$register->branch->name;
        if (! $register->is_active) {
            return $this->item('error', $name, __('الصندوق موقوف، فلا يُباع عليه.'), __('فعّله من الإعدادات ← الصناديق، أو اختر صندوقًا آخر.'));
        }
        if (! $user->can('sell')) {
            return $this->item('error', $name, __('حسابك بلا صلاحية البيع.'), __('اطلب من المدير إضافة صلاحية «البيع» إلى دورك.'));
        }

        return $this->item('ok', $name);
    }

    private function shift(CashRegister $register, User $user): array
    {
        $s = $register->openSession;
        if (! $s) {
            return $this->item('error', __('الوردية مغلقة'), __('لا تصدر فواتير على صندوق ورديته مغلقة.'),
                $user->can('open-registers') ? __('افتح الوردية بالعهدة النقدية.') : __('اطلب من المشرف فتح الوردية، فحسابك بلا صلاحية فتح الصناديق.'), ['open' => false]);
        }
        $hours = (int) floor($s->opened_at->diffInMinutes(now()) / 60);
        $title = __('الوردية مفتوحة منذ :time', ['time' => $s->opened_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]);
        $extra = ['open' => true, 'opened_by' => $s->opener?->name, 'hours' => $hours];
        if ($hours >= self::LONG_SHIFT_HOURS) {
            return $this->item('warn', $title, __('الوردية مفتوحة منذ :n ساعة، وربما نُسي إغلاقها.', ['n' => $hours]), __('أغلقها بعدّ النقد ثم افتح وردية جديدة.'), $extra);
        }

        return $this->item('ok', $title, null, null, $extra);
    }

    private function terminals(CashRegister $register, ?string $url): array
    {
        $all = PaymentTerminal::where('branch_id', $register->branch_id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('cash_register_id')->orWhere('cash_register_id', $register->id))->orderBy('name')->get();
        $rows = $all->map(fn (PaymentTerminal $t) => [
            'id' => $t->id, 'name' => $t->name, 'tid' => $t->terminal_id,
            'integrated' => $t->isIntegrated(), 'register' => $t->cash_register_id === $register->id,
            'softpos' => app(TerminalManager::class)->runsOnApp($t) ? $t->driver : null, // نير باي على الجوال (TAS-4030)
            'last_seen' => $t->last_seen_at?->toIso8601String(),
        ])->values()->all();
        $usable = $all->reject(fn (PaymentTerminal $t) => $t->isIntegrated());
        $extra = ['terminals' => $rows, 'url' => $url];

        if ($all->isEmpty()) {
            return $this->item('off', __('لا يوجد جهاز شبكة'), __('لا يظهر زر «شبكة» في الدفع لأن فرع الصندوق بلا جهاز شبكة مفعّل.'),
                __('أضف حساب الشبكة وجهازه من الإعدادات ← طرق الدفع، فيظهر الزر وحده.'), $extra);
        }
        if ($usable->isEmpty()) {
            return $this->item('warn', trans_choice('{1} جهاز شبكة واحد|{2} جهازا شبكة|[3,10] :count أجهزة شبكة|[11,*] :count جهاز شبكة', $all->count(), ['count' => $all->count()]),
                __('أجهزة الفرع مربوطة آليًا، والدفع الآلي عليها يعمل من نقطة البيع في الموقع فقط، فلا يظهر زر «شبكة» هنا.'),
                __('أضف جهازًا يدويًا للفرع من الإعدادات ← طرق الدفع (يُدخل الكاشير المبلغ في الجهاز ويسجّل رقم العملية)، أو ادفع من نقطة البيع في الموقع.'), $extra);
        }

        return $this->item('ok', $usable->pluck('name')->implode('، '), null, null, $extra);
    }

    private function kitchen(CashRegister $register, ?string $url): array
    {
        $branch = $register->branch;
        if (! RestaurantOrders::branchOn($branch)) {
            return $this->item('off', __('لا مطبخ في هذا الفرع'), null, null, ['flow' => null, 'print_at' => null, 'stations' => [], 'url' => $url]);
        }
        $flow = RestaurantOrders::flow($branch);
        $printAt = RestaurantOrders::printAt($branch);
        $stations = KitchenStation::where('establishment_id', $branch->establishment_id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        $printers = Printer::whereIn('id', $stations->pluck('printer_id')->filter())->get()->keyBy('id');
        $stuck = DB::table('print_jobs')->where('branch_id', $branch->id)->where('status', 'queued')->whereNotNull('kitchen_ticket_id')
            ->where('created_at', '<', now()->subMinutes(self::STUCK_MINUTES))->count();

        $rows = [];
        $issues = [];
        foreach ($stations as $s) {
            $receive = in_array($s->receive, ['screen', 'printer', 'both'], true) ? $s->receive : 'screen';
            $printer = $s->printer_id ? $printers->get($s->printer_id) : null;
            $problem = null;
            if ($receive !== 'screen' && ! $printer) {
                $problem = __('القسم يستلم على طابعة ولم تُحدَّد طابعته.');
            } elseif ($receive !== 'screen' && ! $printer->is_active) {
                $problem = __('طابعة القسم موقوفة.');
            } elseif ($receive !== 'screen' && $printer->failing()) {
                $problem = __('آخر طباعة على :printer فشلت: :error', ['printer' => $printer->name, 'error' => $printer->last_error ?: __('لا تستجيب')]);
            }
            if ($problem) {
                $issues[] = $s->name.': '.$problem;
            }
            $rows[] = ['name' => $s->name, 'receive' => $receive, 'printer' => $printer?->name, 'problem' => $problem];
        }

        $extra = ['flow' => $flow, 'print_at' => $printAt, 'stations' => $rows, 'stuck' => $stuck, 'url' => $url];
        $title = match ($printAt) {
            'always' => __('تذاكر المطبخ تُطبع على طابعة هذا الجهاز'),
            'device' => __('تذاكر المطبخ: شاشة المطبخ، وطابعة هذا الجهاز إن فعّلت الطباعة التلقائية'),
            default => __('تذاكر المطبخ تُطبع على طابعات الأقسام'),
        };
        if ($stuck > 0) {
            $issues[] = trans_choice('{1} تذكرة واحدة تنتظر الطباعة منذ أكثر من دقيقتين.|{2} تذكرتان تنتظران الطباعة منذ أكثر من دقيقتين.|[3,10] :count تذاكر تنتظر الطباعة منذ أكثر من دقيقتين.|[11,*] :count تذكرة تنتظر الطباعة منذ أكثر من دقيقتين.', $stuck, ['count' => $stuck]);
        }
        if ($issues) {
            return $this->item('error', $title, implode("\n", $issues),
                __('تأكد أن طابعة القسم مشغّلة وعلى شبكة الفرع، وأن جهاز الطباعة في الفرع (برنامج سطح المكتب أو المتصفح الذي فيه وسيط الطباعة) يعمل، ثم راجع أقسام المطبخ في الإعدادات.'), $extra);
        }

        return $this->item('ok', $title, null, null, $extra);
    }

    private function screens(CashRegister $register): array
    {
        $screens = CustomerScreens::screens($register);
        $rows = $screens->map(fn ($p) => [
            'key' => $p->public_id, 'device' => CustomerScreenController::deviceName($p->device),
            'online' => (bool) $p->last_seen_at?->gt(now()->subMinutes(self::SCREEN_ONLINE_MINUTES)),
            'last_seen' => $p->last_seen_at?->toIso8601String(),
        ])->values()->all();
        $extra = ['screens' => $rows];
        if (! $rows) {
            return $this->item('off', __('لا توجد شاشة عميل مربوطة بهذا الصندوق'), null,
                __('افتح :link على الجهاز الثاني (أو فعّل الشاشة الأمامية في جهاز بشاشتين)، ثم اكتب كود الربط الظاهر عليه هنا.', ['link' => preg_replace('#^https?://#', '', route('screens.code'))]), $extra);
        }
        $offline = collect($rows)->where('online', false)->count();
        $title = trans_choice('{1} شاشة عميل مربوطة|{2} شاشتا عميل مربوطتان|[3,10] :count شاشات عميل مربوطة|[11,*] :count شاشة عميل مربوطة', count($rows), ['count' => count($rows)]);
        if ($offline === count($rows)) {
            return $this->item('error', $title, __('الشاشة المربوطة لا تتصل بالخادم الآن.'), __('شغّل جهاز الشاشة وتأكد من اتصاله بالإنترنت وأن صفحة الشاشة مفتوحة عليه.'), $extra);
        }
        if ($offline > 0) {
            return $this->item('warn', $title, trans_choice('{1} شاشة واحدة لا تتصل الآن.|{2} شاشتان لا تتصلان الآن.|[3,10] :count شاشات لا تتصل الآن.|[11,*] :count شاشة لا تتصل الآن.', $offline, ['count' => $offline]), __('شغّل الشاشة غير المتصلة أو ألغِ ربطها إن لم تعد تستعملها.'), $extra);
        }

        return $this->item('ok', $title, null, null, $extra);
    }
}
