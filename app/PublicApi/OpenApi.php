<?php

namespace App\PublicApi;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/**
 * توثيق OpenAPI 3.1 للواجهة البرمجية العامة (TAS-3371، المرحلة 6)، يُولَّد من المسارات نفسها: الطريقة والمسار والنطاق (public.scope)
 * وIdempotency-Key (public.idempotent) ومعاملات المسار، فلا يتأخر عن الكود. والوصف والمجموعة من الخريطة أدناه (مسار بلا وصف يفشل اختباره).
 */
class OpenApi
{
    /** المجموعة => [التسمية، الوصف] */
    public const TAGS = [
        'account' => ['الحساب', 'المنشأة صاحبة المفتاح ونطاقاته.'],
        'catalog' => ['المنتجات', 'المنتجات والتصنيفات.'],
        'inventory' => ['المخزون', 'الفروع والمواقع والصناديق والأرصدة.'],
        'customers' => ['العملاء', 'العملاء ومحفظتهم ونقاطهم.'],
        'sales' => ['الفواتير', 'فواتير البيع ووسائل الدفع.'],
        'orders' => ['الطلبات', 'الطلبات الإلكترونية من القنوات الخارجية.'],
        'bookings' => ['الحجوزات', 'خدمات الحجز والمواعيد.'],
        'work_orders' => ['أوامر العمل', 'الصيانة والورش والخياطة.'],
        'shipments' => ['الشحنات', 'لشركات الشحن والتوصيل.'],
        'restaurant' => ['المطعم', 'الطاولات وطلبات المطعم وتذاكر المطبخ.'],
        'webhooks' => ['Webhooks', 'نقاط الاستقبال وسجل الأحداث.'],
    ];

    /** اسم المسار (بلا public-api.) => [المجموعة، الوصف] */
    public const OPERATIONS = [
        'me' => ['account', 'المنشأة والمفتاح'],
        'products.index' => ['catalog', 'قائمة المنتجات'], 'products.show' => ['catalog', 'منتج'], 'products.store' => ['catalog', 'إضافة منتج'],
        'products.update' => ['catalog', 'تعديل منتج'],
        'categories.index' => ['catalog', 'قائمة التصنيفات'], 'categories.show' => ['catalog', 'تصنيف'], 'categories.store' => ['catalog', 'إضافة تصنيف'],
        'categories.update' => ['catalog', 'تعديل تصنيف'], 'categories.destroy' => ['catalog', 'حذف تصنيف فارغ'],
        'branches.index' => ['inventory', 'الفروع'], 'locations.index' => ['inventory', 'المواقع'], 'registers.index' => ['inventory', 'الصناديق'],
        'stock.index' => ['inventory', 'أرصدة الأصناف'], 'stock.show' => ['inventory', 'رصيد صنف في كل موقع'], 'stock.adjust' => ['inventory', 'تعديل رصيد'],
        'customers.index' => ['customers', 'قائمة العملاء'], 'customers.show' => ['customers', 'عميل ومحفظته'], 'customers.store' => ['customers', 'إضافة عميل'],
        'customers.update' => ['customers', 'تعديل عميل'], 'customers.points' => ['customers', 'إضافة نقاط أو خصمها'],
        'invoices.index' => ['sales', 'قائمة الفواتير'], 'invoices.show' => ['sales', 'فاتورة'], 'invoices.store' => ['sales', 'إصدار فاتورة'],
        'payment-methods' => ['sales', 'وسائل الدفع وأجهزة الشبكة'],
        'orders.index' => ['orders', 'قائمة الطلبات'], 'orders.show' => ['orders', 'طلب'], 'orders.store' => ['orders', 'إدخال طلب من قناة خارجية'],
        'orders.cancel' => ['orders', 'إلغاء طلب'],
        'booking-services.index' => ['bookings', 'خدمات الحجز'], 'booking-services.show' => ['bookings', 'خدمة حجز'],
        'booking-services.availability' => ['bookings', 'الأوقات المتاحة في يوم'], 'bookings.index' => ['bookings', 'قائمة الحجوزات'],
        'bookings.show' => ['bookings', 'حجز'], 'bookings.store' => ['bookings', 'حجز موعد'], 'bookings.cancel' => ['bookings', 'إلغاء حجز'],
        'bookings.reschedule' => ['bookings', 'إعادة جدولة حجز'], 'bookings.status' => ['bookings', 'تغيير حالة حجز'],
        'work-orders.index' => ['work_orders', 'قائمة أوامر العمل'], 'work-orders.show' => ['work_orders', 'أمر عمل'], 'work-orders.store' => ['work_orders', 'فتح أمر عمل'],
        'work-orders.update' => ['work_orders', 'تعديل أمر عمل'], 'work-orders.status' => ['work_orders', 'تغيير حالة أمر عمل'],
        'shipment-types.index' => ['shipments', 'أنواع الشحن'], 'service-points.index' => ['shipments', 'نقاط الخدمة'], 'shipping-rates' => ['shipments', 'تسعير شحنة'],
        'shipments.index' => ['shipments', 'قائمة الشحنات'], 'shipments.show' => ['shipments', 'شحنة وسجل حالاتها'], 'shipments.store' => ['shipments', 'إنشاء شحنة'],
        'shipments.status' => ['shipments', 'تغيير حالة شحنة'],
        'dining-tables.index' => ['restaurant', 'الطاولات وإشغالها'], 'restaurant-orders.index' => ['restaurant', 'طلبات المطعم'],
        'restaurant-orders.show' => ['restaurant', 'طلب مطعم'], 'kitchen-tickets.index' => ['restaurant', 'تذاكر المطبخ'],
        'kitchen-tickets.advance' => ['restaurant', 'تقديم تذكرة مطبخ'],
        'webhooks.index' => ['webhooks', 'نقاط الاستقبال'], 'webhooks.show' => ['webhooks', 'نقطة استقبال'], 'webhooks.store' => ['webhooks', 'إضافة نقطة استقبال'],
        'webhooks.update' => ['webhooks', 'تعديل نقطة استقبال'], 'webhooks.destroy' => ['webhooks', 'حذف نقطة استقبال'],
        'events.index' => ['webhooks', 'سجل الأحداث'], 'events.show' => ['webhooks', 'حدث'],
    ];

    /** @return list<array{name: string, method: string, path: string, scope: ?string, idempotent: bool, tag: ?string, summary: ?string, params: list<string>}> */
    public static function operations(): array
    {
        $ops = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'public-api.')) {
                continue;
            }
            $key = substr($name, strlen('public-api.'));
            $mw = $route->gatherMiddleware();
            $scope = collect($mw)->first(fn ($m) => is_string($m) && str_starts_with($m, 'public.scope:'));
            $path = '/'.ltrim(substr($route->uri(), strlen('api/public/v1')), '/');
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $ops[] = ['name' => $key, 'method' => strtolower($method), 'path' => $path === '/' ? '/' : rtrim($path, '/'),
                    'scope' => $scope ? substr($scope, strlen('public.scope:')) : null, 'idempotent' => in_array('public.idempotent', $mw, true),
                    'tag' => self::OPERATIONS[$key][0] ?? null, 'summary' => self::OPERATIONS[$key][1] ?? null, 'params' => $route->parameterNames()];
            }
        }
        usort($ops, fn ($a, $b) => [array_search($a['tag'], array_keys(self::TAGS)), $a['path'], $a['method']] <=> [array_search($b['tag'], array_keys(self::TAGS)), $b['path'], $b['method']]);

        return $ops;
    }

    public static function spec(): array
    {
        $error = ['$ref' => '#/components/responses/Error'];
        $paths = [];
        foreach (self::operations() as $op) {
            $params = array_map(fn ($p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $op['params']);
            if ($op['idempotent'] && $op['method'] === 'post') {
                $params[] = ['$ref' => '#/components/parameters/IdempotencyKey'];
            }
            if (str_ends_with($op['name'], '.index')) {
                $params[] = ['$ref' => '#/components/parameters/Limit'];
                $params[] = ['$ref' => '#/components/parameters/StartingAfter'];
            }
            $o = ['operationId' => str_replace(['.', '-'], '_', $op['name']).($op['method'] === 'get' ? '' : '_'.$op['method']),
                'summary' => __($op['summary'] ?? $op['name']), 'tags' => [$op['tag'] ?? 'account'],
                'parameters' => $params,
                'responses' => [($op['name'] === 'categories.destroy' || $op['name'] === 'webhooks.destroy' ? '200' : (str_ends_with($op['name'], '.store') ? '201' : '200')) => ['$ref' => '#/components/responses/Object'],
                    '400' => $error, '401' => $error, '403' => $error, '404' => $error, '409' => $error, '422' => $error, '429' => $error]];
            if ($op['scope']) {
                $o['security'] = [['apiKey' => []], ['oauth' => [$op['scope']]]];
                $o['x-scope'] = $op['scope'];
            }
            if (in_array($op['method'], ['post', 'patch'], true)) {
                $o['requestBody'] = ['required' => ! str_ends_with($op['name'], '.cancel') && $op['name'] !== 'kitchen-tickets.advance',
                    'content' => ['application/json' => ['schema' => ['type' => 'object', 'additionalProperties' => true]]]];
            }
            $paths[$op['path']][$op['method']] = $o;
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'LFEEN System Public API', 'version' => 'v1', 'description' => __('الواجهة البرمجية العامة لنظام لفين: مفاتيح المنشأة أو OAuth للتطبيقات، وأخطاء موحدة، وترقيم بالمؤشر، ومفتاح Idempotency-Key لكل إنشاء.')],
            'servers' => [['url' => url('/api/public/v1'), 'description' => __('الإنتاج (lf_live_) وبيئة التجربة (lf_test_) بالرابط نفسه')]],
            'tags' => collect(self::TAGS)->map(fn ($t, $k) => ['name' => $k, 'x-displayName' => __($t[0]), 'description' => __($t[1])])->values()->all(),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'lf_live_… / lf_test_…'],
                    'oauth' => ['type' => 'oauth2', 'flows' => ['authorizationCode' => ['authorizationUrl' => route('oauth-apps.authorize'), 'tokenUrl' => route('oauth-apps.token'),
                        'refreshUrl' => route('oauth-apps.token'), 'scopes' => collect(Scopes::ALL)->map(fn ($s) => __($s[0]))->all()]]],
                ],
                'parameters' => [
                    'IdempotencyKey' => ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'maxLength' => 100],
                        'description' => __('مفتاح فريد لكل عملية إنشاء: تكرار الطلب به خلال 24 ساعة يعيد الرد نفسه دون تكرار العملية.')],
                    'Limit' => ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25]],
                    'StartingAfter' => ['name' => 'starting_after', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'next_cursor'],
                ],
                'responses' => [
                    'Object' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['object'],
                        'properties' => ['object' => ['type' => 'string'], 'id' => ['type' => 'string']], 'additionalProperties' => true]]]],
                    'Error' => ['description' => __('خطأ موحد'), 'headers' => ['X-Request-Id' => ['schema' => ['type' => 'string']]],
                        'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
                ],
                'schemas' => [
                    'Error' => ['type' => 'object', 'required' => ['error'], 'properties' => ['error' => ['type' => 'object', 'required' => ['type', 'code', 'message', 'request_id'], 'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['invalid_request_error', 'authentication_error', 'permission_error', 'rate_limit_error', 'idempotency_error', 'api_error']],
                        'code' => ['type' => 'string'], 'message' => ['type' => 'string'], 'param' => ['type' => ['string', 'null']], 'request_id' => ['type' => 'string'],
                    ]]]],
                ],
            ],
        ];
    }
}
