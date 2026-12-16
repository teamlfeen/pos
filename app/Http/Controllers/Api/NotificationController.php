<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\NotificationText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** إشعارات الموظف (نتيجة طلباته) — التطبيق يسحب العدد كل نصف دقيقة ويعرض القائمة */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = $user->notifications()->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map(fn (DatabaseNotification $n) => $this->payload($n))->values(),
            'unread_count' => $user->unreadNotifications()->count(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** خفيف للسحب الدوري: العدد + أحدث غير مقروء (يعرضه التطبيق كتنبيه داخلي) */
    public function count(Request $request): JsonResponse
    {
        $user = $request->user();
        $latest = $user->unreadNotifications()->first();

        return response()->json(['unread_count' => $user->unreadNotifications()->count(), 'latest' => $latest ? $this->payload($latest) : null]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->json(['unread_count' => $request->user()->unreadNotifications()->count()]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }

    /** مسار التطبيق بالمعرّف العام، والإشعار يحفظ الرقم الداخلي */
    private static function refKey(?string $type, $id): ?string
    {
        $model = match ($type) {
            'invoice_request' => \App\Models\InvoiceRequest::class,
            'purchase_request' => \App\Models\PurchaseRequest::class,
            'transfer_request' => \App\Models\TransferRequest::class,
            default => null,
        };

        return $model && $id ? $model::query()->whereKey($id)->value('public_id') : null;
    }

    private function payload(DatabaseNotification $n): array
    {
        return [
            'id' => $n->id, 'kind' => $n->data['kind'] ?? null, 'title' => NotificationText::get($n, 'title'), 'body' => NotificationText::get($n, 'body'),
            'tone' => $n->data['tone'] ?? 'info', 'ref_type' => $n->data['ref_type'] ?? null, 'ref_id' => $n->data['ref_id'] ?? null,
            'ref_key' => self::refKey($n->data['ref_type'] ?? null, $n->data['ref_id'] ?? null),
            'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String(),
        ];
    }
}
