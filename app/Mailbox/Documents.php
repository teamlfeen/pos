<?php

namespace App\Mailbox;

use App\Http\Controllers\PartyController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationController;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Support\InvoicePdf;
use App\Support\StoreDomain;
use Illuminate\Database\Eloquent\Model;

/**
 * المستندات التي تُرسل بالبريد: مسودة الرسالة (المستلم والعنوان والنص من قالب المنشأة) ومرفق PDF
 * يُولَّد عند الإرسال، فيصل المستند بحالته الأخيرة حتى لو أُعيدت المحاولة لاحقًا.
 */
class Documents
{
    /** القوالب الافتراضية، والمنشأة تعدّلها من إعدادات البريد (settings.mail_templates) */
    public const TEMPLATES = [
        'invoice' => [
            'label' => 'الفاتورة للعميل',
            'subject' => 'فاتورة {number} من {establishment}',
            'body' => "السلام عليكم {name}،\n\nنشكر لكم تعاملكم معنا. تجدون مرفقًا الفاتورة رقم {number} بتاريخ {date} بمبلغ {total}.\nويمكنكم عرضها وتحميلها في أي وقت من الرابط:\n{link}\n\nمع خالص التحية،\n{establishment}",
        ],
        'quotation' => [
            'label' => 'عرض السعر أو أمر البيع للعميل',
            'subject' => '{title} {number} من {establishment}',
            'body' => "السلام عليكم {name}،\n\nتجدون مرفقًا {title} رقم {number} بمبلغ {total}{valid_until}.\nويمكنكم مراجعته والموافقة عليه من الرابط:\n{link}\n\nيسعدنا الرد على أي استفسار.\nمع خالص التحية،\n{establishment}",
        ],
        'purchase_order' => [
            'label' => 'أمر الشراء للمورد',
            'subject' => 'أمر شراء {number} من {establishment}',
            'body' => "السلام عليكم {name}،\n\nتجدون مرفقًا أمر الشراء رقم {number} بمبلغ {total}{expected_on}.\nنرجو تأكيد استلام الأمر وموعد التوريد بالرد على هذه الرسالة.\nرابط الأمر:\n{link}\n\nمع خالص التحية،\n{establishment}",
        ],
        'statement' => [
            'label' => 'كشف الحساب للعميل أو المورد',
            'subject' => 'كشف حساب {name} لدى {establishment}',
            'body' => "السلام عليكم {name}،\n\nتجدون مرفقًا كشف حسابكم حتى {date}، والرصيد {balance}.\nويعرض الرابط التالي الكشف محدَّثًا دائمًا:\n{link}\n\nمع خالص التحية،\n{establishment}",
        ],
    ];

    public const PLACEHOLDERS = [
        '{name}' => 'اسم العميل أو المورد',
        '{number}' => 'رقم المستند',
        '{title}' => 'نوع المستند (عرض سعر أو أمر بيع)',
        '{date}' => 'التاريخ',
        '{total}' => 'المبلغ مع العملة',
        '{balance}' => 'رصيد كشف الحساب',
        '{valid_until}' => 'صلاحية العرض',
        '{expected_on}' => 'موعد التسليم المطلوب',
        '{link}' => 'الرابط العام للمستند',
        '{establishment}' => 'اسم المنشأة',
        '{branch}' => 'اسم الفرع',
    ];

    /** @return array{subject: string, body: string} */
    public static function template(Establishment $est, string $kind): array
    {
        $custom = $est->settings['mail_templates'][$kind] ?? [];
        $default = self::TEMPLATES[$kind];

        return ['subject' => ($custom['subject'] ?? '') ?: __($default['subject']), 'body' => ($custom['body'] ?? '') ?: __($default['body'])];
    }

    public static function kindOf(Model $doc): string
    {
        return match (true) {
            $doc instanceof Invoice => 'invoice',
            $doc instanceof Quotation => 'quotation',
            $doc instanceof PurchaseOrder => 'purchase_order',
            $doc instanceof Party => 'statement',
        };
    }

    /**
     * مسودة الرسالة لمستند.
     *
     * @return array{kind: string, to: list<string>, subject: string, body: string, party: ?Party, branch_id: ?int, attachment: array{type: string, id: int, name: string}, document: ?Model}
     */
    public static function draft(Model $doc, bool $prepare = false): array
    {
        $kind = self::kindOf($doc);
        [$party, $est, $branch, $values, $file] = match ($kind) {
            'invoice' => self::invoice($doc),
            'quotation' => self::quotation($doc),
            'purchase_order' => self::purchaseOrder($doc),
            'statement' => self::statement($doc, $prepare),
        };
        $values += ['{establishment}' => $est->brand_name ?: $est->name, '{branch}' => $branch?->name ?? '', '{name}' => $party?->name ?? ''];
        $tpl = self::template($est, $kind);

        return [
            'kind' => $kind,
            'to' => array_values(array_filter([$party?->email])),
            'subject' => strtr($tpl['subject'], $values),
            'body' => strtr($tpl['body'], $values),
            'party' => $party,
            'branch_id' => $branch?->id,
            'attachment' => ['type' => $kind, 'id' => $doc->getKey(), 'name' => $file.'.pdf'],
            'document' => $kind === 'statement' ? null : $doc,
            'values' => $values,
        ];
    }

    /** يولّد ملف المرفق عند الإرسال @return array{name: string, content: string}|null */
    public static function render(array $spec): ?array
    {
        $pdf = match ($spec['type'] ?? null) {
            'invoice' => ($m = Invoice::find($spec['id'])) ? InvoicePdf::render($m, 'a4') : null,
            'quotation' => ($m = Quotation::find($spec['id'])) ? self::html('quotations.a4', QuotationController::docData($m, true), $spec['name']) : null,
            'purchase_order' => ($m = PurchaseOrder::find($spec['id'])) ? self::html('purchase-orders.a4', PurchaseOrderController::docData($m, true), $spec['name']) : null,
            'statement' => ($m = Party::with('establishment')->find($spec['id'])) ? self::html('parties.public-statement', ['forPdf' => true] + PartyController::statementData($m), $spec['name']) : null,
            default => null,
        };

        return $pdf === null ? null : ['name' => $spec['name'], 'content' => $pdf];
    }

    private static function html(string $view, array $data, string $title): string
    {
        return InvoicePdf::fromHtml(view($view, $data)->render(), pathinfo($title, PATHINFO_FILENAME));
    }

    private static function money(float $amount, Establishment $est): string
    {
        return number_format($amount, 2).' '.($est->currency === 'SAR' || ! $est->currency ? __('ريال') : $est->currency);
    }

    private static function invoice(Invoice $i): array
    {
        $i->loadMissing('party', 'branch.establishment');
        $est = $i->branch->establishment;

        return [$i->party, $est, $i->branch, [
            '{number}' => $i->number,
            '{date}' => $i->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d') ?? '',
            '{total}' => self::money((float) $i->total, $est),
            '{link}' => $i->public_token ? StoreDomain::route('invoices.public', $i->public_token) : '',
        ], $i->number];
    }

    private static function quotation(Quotation $q): array
    {
        $q->loadMissing('party', 'branch', 'establishment');
        $est = $q->establishment;

        return [$q->party, $est, $q->branch, [
            '{number}' => $q->displayNumber(),
            '{title}' => $q->order_number ? __('أمر البيع') : __('عرض السعر'),
            '{date}' => $q->issued_on?->toDateString() ?? '',
            '{total}' => self::money((float) $q->total, $est),
            '{valid_until}' => ! $q->order_number && $q->valid_until ? __('، وهو صالح حتى :date', ['date' => $q->valid_until->toDateString()]) : '',
            '{link}' => $q->public_token ? StoreDomain::route('quotations.public', $q->public_token) : '',
        ], $q->displayNumber()];
    }

    private static function purchaseOrder(PurchaseOrder $po): array
    {
        $po->loadMissing('supplier', 'branch.establishment');
        $est = $po->branch->establishment;

        return [$po->supplier, $est, $po->branch, [
            '{number}' => $po->number,
            '{date}' => $po->order_date?->toDateString() ?? '',
            '{total}' => self::money((float) $po->total, $est),
            '{expected_on}' => $po->expected_on ? __('، والتسليم المطلوب في :date', ['date' => $po->expected_on->toDateString()]) : '',
            '{link}' => $po->public_token ? StoreDomain::route('purchase-orders.public', $po->public_token) : '',
        ], $po->number];
    }

    /** الرابط العام يُنشأ عند الإرسال فقط ($prepare)، وفي المعاينة يبقى المتغير {link} ليُستبدل حينها */
    private static function statement(Party $p, bool $prepare): array
    {
        $p->loadMissing('establishment');
        if (! $p->statement_token && $prepare) {
            $p->issueStatementToken();
        }
        $est = $p->establishment;

        return [$p, $est, null, [
            '{date}' => now()->timezone(config('app.display_timezone'))->format('Y-m-d'),
            '{balance}' => self::money(abs((float) $p->balance), $est).match ((float) $p->balance <=> 0) { 1 => ' '.__('(مدين)'), -1 => ' '.__('(دائن)'), 0 => '' },
            '{link}' => $p->statement_token ? StoreDomain::route('parties.public-statement', $p->statement_token) : '{link}',
            '{number}' => $p->code,
        ], 'statement-'.$p->code];
    }
}
