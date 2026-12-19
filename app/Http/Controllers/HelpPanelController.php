<?php

namespace App\Http\Controllers;

use App\Support\HelpPanel;
use Illuminate\Http\Request;

/** محتوى لوحة «تحتاج مساعدة؟» (TAS-3634): يُطلب عند فتحها، ويشرح الشاشة التي فُتحت منها (screen = اسم مسارها) */
class HelpPanelController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate(['screen' => ['nullable', 'string', 'max:100']]);
        abort_unless($request->user()->establishment_id, 404);

        return response()->view('partials.help-panel', ['help' => HelpPanel::for($request->user(), $data['screen'] ?? null)])
            ->header('Cache-Control', 'private, no-store');
    }
}
