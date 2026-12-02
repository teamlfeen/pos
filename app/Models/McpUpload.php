<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * رابط رفع مؤقت للمساعد الذكي (TAS-2913): ChatGPT وClaude لا يمرّران ملفات المحادثة إلى أدوات MCP، فيُنشئ المساعد رابطًا
 * يفتحه المستخدم ويرفع منه ملفاته، ثم تقرؤها أدوات الرفع بـ upload (ref). الرفع خلال ساعة، والملفات تُستعمل خلال يوم ثم تُحذف.
 */
class McpUpload extends Model
{
    public const LINK_MINUTES = 60;

    public const KEEP_HOURS = 24;

    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    public const FILE_EXT = ['pdf', 'zip', 'rar', '7z', 'epub', 'mp3', 'mp4', 'm4a', 'png', 'jpg', 'jpeg', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'psd', 'ai', 'svg'];

    public const IMAGE_KB = 8 * 1024;

    public const FILE_KB = 50 * 1024;

    /** الغرض ← [التسمية، الامتدادات، الحد بالكيلوبايت] */
    public const PURPOSES = [
        'logo' => ['شعار المتجر', self::IMAGE_EXT, self::IMAGE_KB],
        'banner' => ['بنرات المتجر', self::IMAGE_EXT, self::IMAGE_KB],
        'product_images' => ['صور المنتجات', self::IMAGE_EXT, self::IMAGE_KB],
        'category_image' => ['صورة التصنيف', self::IMAGE_EXT, self::IMAGE_KB],
        'digital_files' => ['ملفات المنتجات الرقمية', self::FILE_EXT, self::FILE_KB],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['files' => 'array', 'apply' => 'array', 'applied' => 'array', 'expires_at' => 'datetime', 'max_files' => 'integer'];
    }

    public static function open(McpGrant $grant, string $purpose, ?string $note, int $maxFiles): self
    {
        return self::create([
            'ref' => strtolower((string) Str::ulid()), 'token' => Str::random(48), 'mcp_grant_id' => $grant->id, 'establishment_id' => $grant->establishment_id,
            'purpose' => $purpose, 'note' => $note ? mb_substr($note, 0, 300) : null, 'max_files' => max(1, min(10, $maxFiles)),
            'files' => [], 'expires_at' => now()->addMinutes(self::LINK_MINUTES),
        ]);
    }

    /**
     * رفع أنشأته أداة لم يصلها ملف: يُطبَّق كل ملف جديد بالأداة نفسها ومعاملاتها (الشعار، البنر، صور المنتج، الملف الرقمي)،
     * ويُحفظ الناتج ليقرأه المساعد بـ get_upload_status. يعيد آخر نتيجة [ok، status|error].
     *
     * @param  list<int>  $new  أرقام الملفات الجديدة (من 1)
     */
    public function applyNow(array $new): ?array
    {
        $grant = $this->grant;
        if (! $this->apply || ! $new || ! $grant || $grant->revoked_at) {
            return null;
        }
        $tools = new \App\Mcp\Tools($grant);
        $tool = $this->apply['tool'];
        $calls = $tool === 'upload_product_images'
            ? [$this->apply['args'] + ['images' => array_map(fn ($i) => ['upload' => $this->ref, 'upload_file' => (string) $i], $new)]]
            : array_map(fn ($i) => $this->apply['args'] + ['upload' => $this->ref, 'upload_file' => (string) $i], array_slice($new, 0, 1));
        $applied = $this->applied ?? [];
        $last = null;
        foreach ($calls as $args) {
            [$data, $isError] = $tools->call($tool, $args);
            $last = ['ok' => ! $isError, 'status' => $data['status'] ?? null, 'error' => $isError ? ($data['error'] ?? __('تعذّر التطبيق.')) : null, 'at' => now()->toIso8601String(), 'result' => $data];
            $applied[] = $last;
        }
        $this->update(['applied' => $applied]);

        return $last;
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function url(): string
    {
        return route('mcp-upload.show', $this->token);
    }

    public function extensions(): array
    {
        return self::PURPOSES[$this->purpose][1];
    }

    public function maxKb(): int
    {
        return self::PURPOSES[$this->purpose][2];
    }

    public function canUpload(): bool
    {
        return $this->expires_at->isFuture() && count($this->files ?? []) < $this->max_files;
    }

    /** الملفات صالحة للاستعمال يومًا من إنشاء الرابط */
    public function usable(): bool
    {
        return $this->created_at->copy()->addHours(self::KEEP_HOURS)->isFuture();
    }

    public function status(): string
    {
        return match (true) {
            ! $this->usable() => 'expired',
            count($this->files ?? []) > 0 => 'received',
            $this->expires_at->isPast() => 'expired',
            default => 'waiting',
        };
    }

    /** الملف رقم n (يبدأ من 1) أو باسمه، والافتراضي الأول */
    public function file(int|string|null $which): ?array
    {
        $files = array_values($this->files ?? []);
        if ($which === null || $which === '') {
            return $files[0] ?? null;
        }
        if (is_numeric($which)) {
            return $files[(int) $which - 1] ?? null;
        }

        return collect($files)->firstWhere('name', (string) $which);
    }

    public function bytes(array $file): string
    {
        return Storage::disk('local')->get($file['path']) ?? '';
    }

    public function dir(): string
    {
        return 'mcp-uploads/'.$this->establishment_id.'/'.$this->ref;
    }

    protected static function booted(): void
    {
        static::deleting(fn (self $u) => Storage::disk('local')->deleteDirectory($u->dir()));
    }

    /** تنظيف يومي: الروابط التي انتهى يوم استعمالها */
    public static function prune(): int
    {
        $n = 0;
        self::where('created_at', '<', now()->subHours(self::KEEP_HOURS))->each(function (self $u) use (&$n) { $u->delete(); $n++; });

        return $n;
    }
}
