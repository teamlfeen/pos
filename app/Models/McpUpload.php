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
        'digital_files' => ['ملفات المنتجات الرقمية', self::FILE_EXT, self::FILE_KB],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['files' => 'array', 'expires_at' => 'datetime', 'max_files' => 'integer'];
    }

    public static function open(McpGrant $grant, string $purpose, ?string $note, int $maxFiles): self
    {
        return self::create([
            'ref' => strtolower((string) Str::ulid()), 'token' => Str::random(48), 'mcp_grant_id' => $grant->id, 'establishment_id' => $grant->establishment_id,
            'purpose' => $purpose, 'note' => $note ? mb_substr($note, 0, 300) : null, 'max_files' => max(1, min(10, $maxFiles)),
            'files' => [], 'expires_at' => now()->addMinutes(self::LINK_MINUTES),
        ]);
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
