<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طابعة في المنشأة (TAS-2886). browser = طابعة الجهاز الافتراضية من المتصفح، local = طابعة باسمها على الجهاز عبر وسيط الطباعة،
 * network = طابعة حرارية على الشبكة (ESC/POS على host:port) يطبع عليها وسيط الطباعة في أي جهاز من الفرع،
 * device = طابعة حرارية موصولة بالجهاز (كيبل أو بلوتوث) يطبع عليها المتصفح نفسه بلا نافذة ولا برنامج (TAS-3377)، بعد ربطها مرة في كل جهاز.
 */
class Printer extends Model
{
    use HasPublicId;

    public const CONNECTIONS = ['device' => 'موصولة بهذا الجهاز (بلا برامج)', 'browser' => 'طابعة الجهاز (من المتصفح)', 'local' => 'طابعة على الجهاز باسمها', 'network' => 'طابعة شبكة (IP)'];

    /** ورق الطابعة الموصولة بالجهاز: حرارية فقط (أوامر ESC/POS) */
    public const DEVICE_PAPERS = ['thermal80', 'thermal58'];

    public const PAPERS = ['thermal80' => 'حراري 80 ملم', 'thermal58' => 'حراري 58 ملم', 'a4' => 'A4', 'label' => 'ملصقات'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'port' => 'integer', 'last_ok_at' => 'datetime', 'last_error_at' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** طابعات المستخدم: طابعات المنشأة العامة وطابعات فروعه */
    public function scopeForUser(Builder $q, User $user): Builder
    {
        return $q->where('establishment_id', $user->establishment_id)
            ->where(fn ($w) => $w->whereNull('branch_id')->orWhereIn('branch_id', $user->branchIds()));
    }

    /** نوع الاتصال: العمود connection (داخل النموذج ‎$this->connection هو اسم اتصال قاعدة البيانات في Eloquent لا العمود) */
    public function connectionType(): string
    {
        return (string) $this->getAttribute('connection');
    }

    /** تحتاج وسيط الطباعة على الجهاز (QZ Tray) */
    public function needsAgent(): bool
    {
        return in_array($this->connectionType(), ['local', 'network'], true);
    }

    /** تُطبع من الطابور (تذاكر المطبخ وإعادة الطباعة): يأخذها الجهاز الذي فيه الوسيط أو المربوطة به */
    public function queues(): bool
    {
        return $this->connectionType() !== 'browser';
    }

    /** متعطلة: آخر محاولة فشلت بعد آخر نجاح */
    public function failing(): bool
    {
        return $this->last_error_at && (! $this->last_ok_at || $this->last_error_at->gt($this->last_ok_at));
    }

    /** مقاس الطباعة لروابط المستندات: a4 أو 80 أو 58 */
    public function format(): string
    {
        return ['a4' => 'a4', 'thermal58' => '58'][$this->paper] ?? '80';
    }

    /** ما يحتاجه السكربت للطباعة عليها */
    public function client(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'connection' => $this->connectionType(), 'device' => $this->device_name,
            'host' => $this->host, 'port' => $this->port ?: 9100, 'paper' => $this->paper, 'format' => $this->format()];
    }
}
