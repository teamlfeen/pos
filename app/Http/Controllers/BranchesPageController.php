<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Establishment;
use App\Services\BranchesPage;
use App\Support\GoogleMaps;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * صفحة الفروع العامة (TAS-3204): ‎/b/{slug} لكل الفروع، و‎/b/{slug}/{branch} لفرع واحد برمز QR.
 * لا تُفتح إلا وهي مفعّلة ولها اسم ظاهر، والتاجر المسجّل يراها قبل التفعيل للمعاينة.
 */
class BranchesPageController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $est = $this->establishment($request, $slug);
        $branches = BranchesPage::branches($est);
        $s = BranchesPage::settings($est);
        $title = (string) BranchesPage::title($est);
        $logo = $est->logoUrl();
        $url = BranchesPage::url($est);
        $branches = array_map(fn ($b) => $b + ['url' => ($b['point'] ?? false) ? null : BranchesPage::branchUrl($est, $b['public_id'])], $branches); // نقطة الاستلام بلا صفحة تفاصيل

        return view('branches-page.show', [
            'est' => $est, 'settings' => $s, 'title' => $title, 'logo' => $logo, 'url' => $url,
            'branches' => $branches, 'mapsKey' => GoogleMaps::key(), 'store' => BranchesPage::store($est),
            'preview' => ! BranchesPage::enabled($est),
            'jsonLd' => BranchesPage::jsonLd($title, $logo, $branches, $url, array_filter([...array_values($s['social']), $s['website']])),
        ]);
    }

    public function branch(Request $request, string $slug, string $branch): View
    {
        $est = $this->establishment($request, $slug);
        $s = BranchesPage::settings($est);
        $b = collect(BranchesPage::branches($est))->first(fn ($b) => $b['public_id'] === $branch && ! ($b['point'] ?? false)) ?? abort(404);
        $title = (string) BranchesPage::title($est);
        $logo = $est->logoUrl();
        $b['url'] = BranchesPage::branchUrl($est, $b['public_id']);

        return view('branches-page.branch', [
            'est' => $est, 'settings' => $s, 'title' => $title, 'logo' => $logo, 'url' => BranchesPage::url($est),
            'b' => $b, 'store' => BranchesPage::store($est), 'preview' => ! BranchesPage::enabled($est),
            'jsonLd' => BranchesPage::jsonLd($title, $logo, [$b], BranchesPage::url($est), array_filter([...array_values($s['social']), $s['website']])),
        ]);
    }

    /** رمز QR للصفحة أو لفرع منها (SVG للطباعة)، و‎?download=1 ينزّله ملفًا */
    /** ملصق للطباعة (TAS-3217): الشعار والاسم ورمز QR الصفحة، يُعلّق في المحل فيصل العميل إلى الفروع بالجوال */
    public function poster(Request $request, string $slug): View
    {
        $est = $this->establishment($request, $slug);

        return view('branches-page.poster', [
            'est' => $est, 'title' => (string) BranchesPage::title($est), 'logo' => $est->logoUrl(), 'url' => BranchesPage::url($est),
            'qr' => BranchesPage::qr(BranchesPage::url($est)),
            'preview' => ! BranchesPage::enabled($est),
        ]);
    }

    public function qr(Request $request, string $slug, ?string $branch = null): Response
    {
        $est = $this->establishment($request, $slug);
        $url = BranchesPage::url($est);
        $name = $est->branches_slug;
        if ($branch !== null) {
            $b = Branch::query()->where('establishment_id', $est->id)->where('public_id', $branch)->where('is_active', true)->firstOrFail();
            $url = BranchesPage::branchUrl($est, $b);
            $name .= '-'.$b->public_id;
        }
        $res = response(BranchesPage::qr($url), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']);

        return $request->boolean('download') ? $res->header('Content-Disposition', 'attachment; filename="'.$name.'-qr.svg"') : $res;
    }

    /** المنشأة صاحبة الرابط: الصفحة المفعّلة، أو معاينة لموظف المنشأة نفسها قبل تفعيلها */
    private function establishment(Request $request, string $slug): Establishment
    {
        $est = BranchesPage::find($slug) ?? abort(404);
        // المعاينة قبل النشر: موظف المنشأة نفسها، أو رابط المعاينة الموقّع
        $staff = ($request->user() && (int) $request->user()->establishment_id === (int) $est->id) || $request->hasValidSignature();
        // المنشأة الموقوفة من المنصة لا تُعرض صفحتها
        abort_if($est->subscription?->status === 'suspended', 404);
        abort_unless((BranchesPage::enabled($est) && filled(BranchesPage::title($est))) || $staff, 404);

        return $est;
    }
}
