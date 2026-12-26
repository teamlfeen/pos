<?php

namespace App\Http\Controllers;

use App\Models\OrderUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** مرفقات نماذج الطلب (TAS-2924): برابط موقّع مؤقت ولموظف المنشأة نفسها فقط، والصور تُعرض والباقي يُنزَّل */
class OrderFileController extends Controller
{
    public function show(Request $request, string $token): StreamedResponse
    {
        $up = OrderUpload::where('token', $token)->firstOrFail();
        abort_unless($up->establishment_id === $request->user()->establishment_id, 404);
        abort_unless(Storage::disk('local')->exists($up->path), 404);
        $safe = $up->isImage() && in_array($up->mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);

        return Storage::disk('local')->response($up->path, $up->name, [
            'Content-Type' => $safe ? $up->mime : 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ], $safe ? 'inline' : 'attachment');
    }
}
