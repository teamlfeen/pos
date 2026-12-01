# ربط المساعدات الذكية عبر MCP (TAS-2839)

خادم [Model Context Protocol](https://modelcontextprotocol.io) يتيح لـ Claude وChatGPT وأي عميل MCP أن يقرأ متجر المنشأة ومنتجاتها ويعدّلها بالصلاحيات التي يختارها التاجر.

## الرابط والنقل

- الرابط: `https://<النطاق>/mcp` — نقل Streamable HTTP بلا جلسات: `POST /mcp` برسالة JSON-RPC 2.0 أو دفعة منها، والرد JSON مباشرة (بلا SSE). `GET /mcp` يعيد 405.
- الإصدارات: `2025-06-18` و`2025-03-26` و`2024-11-05` (يُعاد إصدار العميل إن كان مدعومًا).
- الطرق: `initialize`، `ping`، `tools/list`، `tools/call`، و`resources/list` و`prompts/list` (فارغتان). الإشعارات تُرد بـ 202 بلا جسم.
- بلا رمز أو برمز غير صالح: 401 مع `WWW-Authenticate: Bearer resource_metadata="…/.well-known/oauth-protected-resource"`.

## المصادقة (OAuth 2.1)

| المسار | الوظيفة |
|---|---|
| `GET /.well-known/oauth-protected-resource` (و`/mcp`) | بيانات المورد (RFC 9728) |
| `GET /.well-known/oauth-authorization-server` (و`openid-configuration`) | بيانات الخادم (RFC 8414) |
| `POST /oauth/register` | تسجيل العميل التلقائي (RFC 7591): `{client_name, redirect_uris}` — https فقط (أو http://localhost) |
| `GET /oauth/authorize` | صفحة الموافقة (تحتاج دخولًا بصلاحية `settings`): يختار التاجر الصلاحيات و«أراجع التعديلات قبل نشرها» |
| `POST /oauth/token` | `authorization_code` مع `code_verifier` (PKCE S256 إلزامي)، و`refresh_token` (يدوَّر مع كل تجديد) |
| `POST /oauth/revoke` | إلغاء رمز |

- العملاء عامّون بلا سر (`token_endpoint_auth_method=none`). رابط الرجوع يطابق المسجَّل حرفيًا، والخطأ قبل التحقق منه صفحة لا تحويل.
- رمز الدخول ساعة، ورمز التجديد 60 يومًا، ويُحفظ بصمته فقط (`mcp_tokens.token_hash`). الرمز مرة واحدة ويعيش 10 دقائق (Cache).
- ربط واحد لكل (عميل، مستخدم): الموافقة الجديدة تحدّث صلاحياته. يتوقف الربط إن فقد المستخدم صلاحية الإعدادات أو انتقل لمنشأة أخرى.

## الصلاحيات (`App\Mcp\Scopes`)

| الصلاحية | ما تتيحه |
|---|---|
| `store.read` | قراءة المتجر وتصميمه وصفحاته وألوانه |
| `store.design` | تعديل التصميم والصفحات وألوان الهوية |
| `products.read` | قراءة المنتجات والتصنيفات |
| `products.write` | إضافة المنتجات والتصنيفات وتعديلها |
| `products.order` | ترتيب التصنيفات والأصناف المميزة |
| `dashboard.read` | ملخص المبيعات والطلبات والأكثر مبيعًا |

`tools/list` يعرض المسموح فقط، واستدعاء غيره يعيد `isError`. يغيّر التاجر الصلاحيات أو يلغي الربط من **الإعدادات ← المساعدات الذكية** (`/settings/ai-assistants`)، ويسري ذلك فورًا.

## الأدوات (`App\Mcp\Tools`)

القراءة: `list_stores`، `get_store_design` (device: general|desktop|mobile)، `list_pages`، `list_categories`، `list_products` (search، category، page)، `get_product`، `dashboard_summary` (today|week|month)، `list_changes`.

الكتابة:
- `update_store_design` — مفاتيح `Tools::DESIGN_KEYS` فقط (الأقسام، الإعلانات، الشريط العلوي، القوائم، صفحة المنتج، الأيقونات، الشريط السفلي، التذييل، إتمام الطلب). البنرات والصور والنوافذ تُرفع من لوحة التحكم. مفاتيح الجهاز تُحفظ في `design.devices[device]`. الروابط داخلية أو http(s)/tel/mailto فقط. يُجرَّب التصميم بـ `OnlineStore::designed()` قبل الحفظ، و`dry_run` يعيد النتيجة دون حفظ.
- `set_brand_colors` — الأساسي والثانوي (#RRGGBB) للوضع الفاتح أو الداكن أو كليهما، ويعيد تحذيرات التباين.
- `save_page` — صفحة بأقسام `StorePageBlocks` (المطبّعة بـ `normalize`).
- `save_category`، `save_product` (مخزني أو خدمة؛ الرمز يُولَّد إن لم يُرسل)، `reorder_categories`، `set_featured_products`.
- `undo_change`.

## سجل التعديلات والموافقة (`App\Mcp\Changes`)

- كل كتابة سجل في `mcp_changes`: الهدف (`store_design`، `theme`، `page`، `product`، `category`، `categories_order`) ولقطتا «قبل» و«بعد».
- الربط بلا موافقة: يُنشر فورًا (`applied`). وبموافقة: `pending` مع `preview_url` موقّع لساعتين (`store.mcp-preview`: الرئيسية بالتصميم المعلّق، أو الصفحة قبل إنشائها). التعديل التالي على الهدف نفسه يبني على المعلّق.
- التاجر يعتمد أو يرفض من صفحة الإعدادات. التراجع (من الصفحة أو `undo_change`) يعيد «قبل» بشرط ألا يكون الهدف تغيّر بعده. المنتج الجديد الذي بيع لا يُحذف عند التراجع بل يُوقف.

## التجربة محليًا

```bash
# تسجيل عميل ثم فتح رابط الموافقة في المتصفح (بعد الدخول)
curl -s -XPOST localhost:8090/oauth/register -H 'content-type: application/json' \
  -d '{"client_name":"test","redirect_uris":["http://localhost:9999/cb"]}'
# بعد تبادل الرمز:
curl -s -XPOST localhost:8090/mcp -H "authorization: Bearer $TOKEN" -H 'content-type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

الاختبارات: `tests/Feature/McpServerTest.php`.
