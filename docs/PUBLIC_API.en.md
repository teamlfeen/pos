# LFEEN System Public API — Public API v1

The API for integrating external systems (online stores, accounting, delivery apps, and partner systems). It is separate from the staff app API (`/api/v1`, in docs/API.md), and its contract is stable within v1: additions never break existing behavior, and any breaking change ships in a new version.

- Base URL: `https://<platform-domain>/api/public/v1`
- Format: JSON, UTF-8 encoded. Send `Content-Type: application/json` with every request that has a body.

## Authentication

Create a key in **Settings → API** (requires the Settings permission), then choose its scopes and rate limit. You can optionally restrict it to specific IP addresses and set an expiry date. The key is shown **only once**; we store only its fingerprint.

```
Authorization: Bearer lf_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

- Give each connected system its own key, with only the scopes it needs.
- **Rotate**: creates a new key with the same settings. The old key stops working immediately, or after an hour, a day, or a week, so you can swap it in your system without downtime.
- **Revoke**: disables the key immediately.
- Never embed the key in a mobile app or a web page visible to visitors; use it from your server only.

## Scopes

| Scope | Allows |
|---|---|
| `products:read` | Read products and categories |
| `products:write` | Create and update products and categories, and delete empty categories (includes read) |
| `inventory:read` | Branches, locations, registers, and stock levels |
| `inventory:write` | Adjust an item's stock at a location (count or difference) |
| `customers:read` | Customers and their wallet with the business (points and balances) |
| `customers:write` | Create and update customers, and add or deduct points |
| `sales:read` | Invoices, their returns, and payment methods |
| `sales:write` | Issue a sales invoice from a register |
| `orders:read` | Online orders (online store, Zid, Salla, and the API) |
| `orders:write` | Create an order from an external sales channel and cancel it |
| `bookings:read` | Booking services, their providers, available times, and appointments |
| `bookings:write` | Book, reschedule, change the status of, and cancel appointments |
| `work_orders:read` | Work orders with their statuses and parts |
| `work_orders:write` | Open, update, and move work orders between statuses |
| `shipments:read` | Shipment types, service points, rates, and shipments |
| `shipments:write` | Create shipments and move them between statuses |
| `restaurant:read` | Tables, restaurant orders, and kitchen tickets |
| `restaurant:write` | Move a kitchen ticket between its statuses |
| `webhooks:read` | Webhook endpoints and the event log |
| `webhooks:write` | Add, update, disable, and delete webhook endpoints |

A request without the required scope is rejected with `403 insufficient_scope`, and the error includes `required_scope`.

## Headers

| Header | Direction | Meaning |
|---|---|---|
| `X-Request-Id` | Response | The request ID. Find it in the Request log, and include it when contacting support |
| `X-RateLimit-Limit` / `-Remaining` / `-Reset` | Response | The key's per-minute limit, the remaining requests, and the reset time (Unix) |
| `Retry-After` | Response | In seconds, sent with 429 |
| `Idempotency-Key` | Request | Required on every POST (see below) |
| `Idempotent-Replayed: true` | Response | The response is replayed from an earlier request with the same key |
| `X-Locale` or `Accept-Language` | Request | Language of error messages: `ar` (default) or `en` |

## Rate limits

Each key has a per-minute limit (60, 120, 300, or 600; the default is 120). When you exceed it, you get `429 rate_limited` with `Retry-After`.

## Errors

Every error has the same shape:

```json
{
  "error": {
    "type": "invalid_request_error",
    "code": "validation_failed",
    "message": "The price field is required.",
    "param": "price",
    "errors": { "price": ["The price field is required."] },
    "request_id": "req_8dQ2…"
  }
}
```

| Status | type | code |
|---|---|---|
| 400 | `invalid_request_error` | `idempotency_key_required`, `invalid_cursor` |
| 401 | `authentication_error` | `invalid_api_key` (missing, wrong, revoked, or expired) |
| 402 | `permission_error` | `subscription_inactive` |
| 403 | `permission_error` | `insufficient_scope`, `ip_not_allowed` |
| 404 | `invalid_request_error` | `resource_missing` |
| 409 | `idempotency_error` | `idempotency_key_reused`, `idempotency_in_progress` |
| 409 | `invalid_request_error` | `category_in_use` |
| 422 | `invalid_request_error` | `validation_failed`, `category_missing` |
| 429 | `rate_limit_error` | `rate_limited` |
| 500 | `api_error` | `internal_error` |

## Idempotency-Key

Send a unique value (for example a UUID, up to 255 characters) with every `POST`. If the connection drops, retry the request with the same value: the operation is not repeated, and you get the original response back with `Idempotent-Replayed: true`.

- Results are stored for 24 hours per API key.
- The same value with a different body or path → `409 idempotency_key_reused`.
- While the first request is still running → `409 idempotency_in_progress`.
- Server errors (5xx) are not stored, so you can retry with the same value.

## Lists and pagination

Lists use cursor pagination, newest first:

```
GET /products?limit=50&starting_after=<last item id>
```

```json
{ "object": "list", "data": [ … ], "has_more": true, "next_cursor": "k3j…" }
```

- `limit` ranges from 1 to 100 (default 25).
- Pass `next_cursor` as `starting_after` to get the next page, until `has_more` is false.

## Conventions

- `id` values are strings (20 characters); do not rely on their ordering.
- Amounts are strings with two decimal places (`"18.50"`) in the business's currency (`currency`).
- Dates are ISO 8601 in UTC (`2026-12-11T09:30:00Z`).
- `PATCH` is a partial update: only the fields you send are changed.

## Resources

### Account

`GET /me` — the business that owns the key, and the key itself (its scopes, rate limit, and expiry). Start here to check your integration.

```json
{ "object": "account", "id": "…", "name": "Rose Store", "currency": "SAR", "vat_number": "300…", "timezone": "Asia/Riyadh",
  "activities": ["retail"], "key": { "id": "…", "name": "Accounting system", "mode": "live", "scopes": ["products:read"], "rate_limit": 120, "expires_at": null } }
```

### Products

| Method | Path | Scope |
|---|---|---|
| GET | `/products` | `products:read` |
| GET | `/products/{id}` | `products:read` |
| POST | `/products` | `products:write` |
| PATCH | `/products/{id}` | `products:write` |

List filters: `category`, `search` (name), `sku`, `barcode`, `active` (true/false), `updated_since` (a date; for incremental sync).

The object:

```json
{
  "id": "a1b2…", "object": "product", "sku": "P00042", "name": "Specialty coffee", "name_en": "Specialty coffee",
  "description": null, "description_en": null, "type": "stock", "unit": "pcs",
  "price": "18.50", "cost": "9.00", "currency": "SAR", "weight": 0.25, "hs_code": "090121", "origin_country": "SA", "category": "c9d8…", "parent": null, "has_variants": false,
  "barcodes": [ { "barcode": "6281000000017", "quantity": 1 }, { "barcode": "6281000000024", "quantity": 12 } ],
  "active": true, "sellable": true, "purchasable": true, "image_url": null,
  "created_at": "2026-12-11T09:30:00Z", "updated_at": "2026-12-11T09:30:00Z"
}
```

Create and update fields: `name` (required on create), `name_en`, `description`, `description_en`, `sku` (generated if omitted), `type` (`stock` or `service`, on create only), `unit`, `price` (required on create), `cost`, `category` (a category ID or null), `barcodes` (an array of strings, or `{barcode, quantity}` for cartons; replaces all barcodes), `active`, `sellable`, `purchasable`, `weight` (in kilograms, 0.001 to 1000), `hs_code` (HS customs code, 6 to 12 digits; spaces and dots are removed) and `origin_country` (country of origin, ISO 3166-1 alpha-2). null clears the value (TAS-3759).

- Products cannot be deleted because they have stock movements and invoices: deactivate them with `"active": false`.
- Updates to a variant parent (`has_variants`) are copied to its variants, and each variant has a `parent`.

```bash
curl -X POST https://<domain>/api/public/v1/products \
  -H "Authorization: Bearer $LFEEN_KEY" -H "Content-Type: application/json" \
  -H "Idempotency-Key: 5f0c2c9e-6a1d-4c51-9a55-0b7f0a3e2d11" \
  -d '{"name": "Specialty coffee", "price": 18.5, "barcodes": ["6281000000017"]}'
```

### Categories

| Method | Path | Scope |
|---|---|---|
| GET | `/categories` | `products:read` |
| GET | `/categories/{id}` | `products:read` |
| POST | `/categories` | `products:write` |
| PATCH | `/categories/{id}` | `products:write` |
| DELETE | `/categories/{id}` | `products:write` |

The object: `id`, `object` = `category`, `name`, `name_en`, `parent`, `sort`, `icon`, `image_url`, `created_at`, `updated_at`.
Fields: `name` (unique within the business), `name_en`, `parent`, `sort`. A category cannot be its own parent or the parent of one of its descendants. Only an empty category can be deleted (no subcategories, products, or price rules); otherwise you get `409 category_in_use`.

### Branches, locations, and registers

| Method | Path | Scope |
|---|---|---|
| GET | `/branches` | `inventory:read` |
| GET | `/locations` (`?branch=`) | `inventory:read` |
| GET | `/registers` | `inventory:read` |

- Branch: `id`, `code`, `name`, `name_en`, `address`, `phone`, `active`.
- Location (showroom or warehouse): `id`, `branch`, `code`, `name`, `type`, `sellable`, `active`.
- Register: `id`, `branch`, `name`, `active`, `session_open` (invoices are issued from a register with an open shift).

### Inventory

| Method | Path | Scope |
|---|---|---|
| GET | `/stock` | `inventory:read` |
| GET | `/stock/{product}` | `inventory:read` |
| POST | `/stock/adjustments` | `inventory:write` |

List filters: `location`, `product`, `updated_since` (items whose stock changed after a given time, for sync). The list covers stocked items, excluding variant parents.

```json
{ "object": "stock", "product": "a1b2…", "sku": "P00042", "stocked": true, "quantity": 37,
  "levels": [ { "location": "l9k8…", "quantity": 25, "reorder_level": 5, "updated_at": "2026-12-11T10:00:00Z" } ] }
```

Adjustment: `product` and `location`, then `quantity` (the actual quantity after a count) **or** `change` (a positive or negative difference), with an optional `reorder_level`. It is recorded as a "manual adjustment" movement under the name of the key's creator. Deducting more than the available stock returns `422 insufficient_stock`; services and variant parents return `422 product_not_stocked`.

### Customers

| Method | Path | Scope |
|---|---|---|
| GET | `/customers` | `customers:read` |
| GET | `/customers/{id}` | `customers:read` |
| POST | `/customers` | `customers:write` |
| PATCH | `/customers/{id}` | `customers:write` |
| POST | `/customers/{id}/points` | `customers:write` |

List filters: `phone` (any format; normalized), `email`, `search` (name or code), `updated_since`.

The object: `id`, `code`, `kind` (`individual` or `company`), `name`, `phone` (05xxxxxxxx), `email`, `gender`, `birth_date`, `vat_number`, `cr_number`, `group`, `credit_limit`, `balance` (positive = owed by the customer, negative = owed to the customer), `loyalty_points` (null if loyalty is not enabled), `notes`. Retrieve, create, and update responses also include `wallet`:

```json
"wallet": { "points": 300, "points_value": "15.00", "gift_card_balance": "50.00", "voucher_balance": "0.00", "credit": "0.00" }
```

- Phone numbers are unique within the business: a duplicate returns `409 phone_taken`, and the message includes the existing customer's ID, so search with `?phone=` before creating.
- Points: `{"points": 300, "note": "Compensation"}` (negative to deduct, up to the balance); the response returns `wallet`. Without a loyalty program you get `409 loyalty_disabled`.
- Customers cannot be deleted because they have invoices and ledger entries.

### Invoices

| Method | Path | Scope |
|---|---|---|
| GET | `/invoices` | `sales:read` |
| GET | `/invoices/{id}` | `sales:read` |
| GET | `/payment-methods` | `sales:read` |
| POST | `/invoices` | `sales:write` |

List filters: `customer`, `branch`, `kind` (`sale`, or `credit_note` for returns), `created_since`, `created_until`.

The object: `id`, `number`, `type` (`simplified` or `standard`), `kind`, `status`, `payment_status`, `branch`, `register`, `customer`, `original_invoice` (for returns), `order` (the online order), `subtotal`, `discount`, `vat`, `total`, `paid`, `currency`, `items[]` (`product`, `name`, `quantity`, `unit_price` before tax, `discount`, `vat_rate`, `vat`, `total`), `payments[]` (`method`, `amount`, `reference`, `terminal`, `account`), `notes`, `url` (the public invoice link with the ZATCA QR code), `issued_at`.

Issuing goes through the same sales engine as the point of sale: prices, customer price lists, promotions, and tax; stock deduction from the register's location; ledger entries; submission to ZATCA; and loyalty points.

```bash
curl -X POST https://<domain>/api/public/v1/invoices \
  -H "Authorization: Bearer $LFEEN_KEY" -H "Content-Type: application/json" -H "Idempotency-Key: inv-2026-0001" \
  -d '{"register": "r1…", "customer": "c1…",
       "items": [ {"product": "a1b2…", "quantity": 2} ],
       "payments": [ {"method": "cash", "amount": 100} ]}'
```

- `register` is required and must have an open shift (otherwise `422` on `cash_register_id`). Sales are recorded under the name of the key's creator.
- Line: `product`, `quantity`, plus optional `price` (following the business's tax-inclusive or tax-exclusive pricing setting) and `discount` (an amount).
- Payments (`GET /payment-methods` lists what is available): `cash` (any overpayment is returned as change), `card` with a `terminal` from the register's branch, `transfer` with `account` and `reference`, and `credit` (pay later) with a `customer` and within their credit limit, with an optional `due_date`.
- Returns are issued from the point of sale and appear here with `kind=credit_note`.

### Online orders

| Method | Path | Scope |
|---|---|---|
| GET | `/orders` | `orders:read` |
| GET | `/orders/{id}` | `orders:read` |
| POST | `/orders` | `orders:write` |
| POST | `/orders/{id}/cancel` | `orders:write` |

List filters: `status`, `source` (`store` for the LFEEN online store, `zid`, `salla`, and `api`), `external_id`, `updated_since`.

An order from an external sales channel (your store or app) enters **Online orders** with status `new` and reserves the quantity. The branch then accepts it, prepares it, and issues its invoice just like Zid and Salla orders. Track its status with `GET /orders/{id}` (`new` → `accepted` → `ready` → `out_for_delivery` → `completed`, or `cancelled`).

```json
{ "external_id": "SHOP-1001", "external_number": "1001", "customer_name": "Khalid", "customer_phone": "0559876543",
  "fulfilment": "delivery", "address": "Riyadh, Al Nakheel District", "delivery_fee": 15, "paid": true,
  "items": [ { "product": "a1b2…", "quantity": 1, "price": 50 } ] }
```

- `external_id` is unique: a duplicate returns `409 order_exists`. The customer is matched by phone number, or created.
- `price` includes tax, as paid by the customer (if omitted, the item's price is used); `delivery_fee` includes tax; `store` is optional (defaults to the first store).
- Cancel with `{"reason": "…"}`, only for API orders that have not been invoiced yet; otherwise you get `409 order_not_cancellable`.

### Bookings

| Method | Path | Scope |
|---|---|---|
| GET | `/booking-services` | `bookings:read` |
| GET | `/booking-services/{id}` | `bookings:read` |
| GET | `/booking-services/{id}/availability?date=YYYY-MM-DD` | `bookings:read` |
| GET | `/bookings` | `bookings:read` |
| GET | `/bookings/{id}` | `bookings:read` |
| POST | `/bookings` | `bookings:write` |
| POST | `/bookings/{id}/reschedule` | `bookings:write` |
| POST | `/bookings/{id}/status` | `bookings:write` |
| POST | `/bookings/{id}/cancel` | `bookings:write` |

A service includes its duration, price, modes (`in_person`, `remote`), and providers. `availability` returns the available start times for each provider in the business's time zone (`timezone`), and accepts the filters `provider`, `branch`, and `mode`.

```json
{ "service": "k2…", "provider": "p7…", "date": "2026-12-14", "time": "10:00", "mode": "in_person",
  "customer_name": "Khalid Al-Otaibi", "customer_phone": "0551234567", "note": "First visit" }
```

- Without `provider`, the first provider available at that time is chosen (add `branch` for a specific branch). Identify the customer with `customer` by ID, or by name and phone, in which case the booking is linked to an existing customer with the same phone number if one exists.
- Car workshops: `vehicles`, up to 10 vehicles `[{"make": "Camry 2022", "plate": "ABC 1234", "service": "…", "note": "…"}]`; each vehicle takes one unit of the provider's capacity.
- An already-booked time returns `422` on `time`. API bookings do not require prepayment, their source is `api`, and the customer receives the same confirmation as for staff bookings.
- `reschedule` `{"date", "time"}`, `status` `{"status": "booked|arrived|no_show"}`, and `cancel` `{"reason"}` for open appointments.
- List filters: `status` (`pending_payment`, `booked`, `arrived`, `no_show`, `cancelled`), `service`, `branch`, `customer`, `starts_since`, `starts_until`, `updated_since`.

### Work orders

| Method | Path | Scope |
|---|---|---|
| GET | `/work-orders` | `work_orders:read` |
| GET | `/work-orders/{id}` | `work_orders:read` |
| POST | `/work-orders` | `work_orders:write` |
| PATCH | `/work-orders/{id}` | `work_orders:write` |
| POST | `/work-orders/{id}/status` | `work_orders:write` |

A work order for servicing a vehicle or device, tailoring, or general work (`kind`: `vehicle`, `device`, `tailoring`, `general`).

```json
{ "branch": "b1…", "kind": "device", "item": "iPhone 15", "identifier": "356789…", "problem": "Cracked screen",
  "customer_name": "Majed", "customer_phone": "0551234567", "estimate": 450, "promised_on": "2026-12-15",
  "tasks": [ { "type": "repair", "text": "Replace the screen" } ], "items": [ { "product": "a1…", "quantity": 1 } ] }
```

- `service_center` is a service center location in the branch (from `/locations`), and `items` are the parts and labor, using the business's items (`price` for items without a price).
- `PATCH` updates `report` (the technician's report), `notes`, `estimate`, `promised_on`, `item`, `identifier`, `problem`, `tasks`, and `items` on an open order.
- Statuses: `new` → `in_progress` → `ready` → `delivered`, or `cancelled`. "Ready" requires the technician's report (`422` on `report`), and "Delivered" requires the parts invoice to be collected at the register.
- List filters: `status`, `kind`, `branch`, `customer`, `updated_since`.

### Shipments (shipping and delivery companies)

| Method | Path | Scope |
|---|---|---|
| GET | `/shipment-types` | `shipments:read` |
| GET | `/service-points` | `shipments:read` |
| GET | `/shipping-rates` | `shipments:read` |
| GET | `/shipments` | `shipments:read` |
| GET | `/shipments/{id}` | `shipments:read` |
| POST | `/shipments` | `shipments:write` |
| POST | `/shipments/{id}/status` | `shipments:write` |

For businesses whose activity is a shipping company: shipment types with their delivery methods and limits, service points (`branch`, `hub`, `point`, `locker`), and pricing before creation:
`GET /shipping-rates?type=PARCEL&from=Riyadh&to=Jeddah&weight=12&cod_amount=100&method=door` (chargeable weight: actual or volumetric, whichever is greater).

```json
{ "type": "PARCEL", "method": "door", "reference": "ORD-77", "cod_amount": 100,
  "sender": { "name": "Rose Store", "phone": "0551112233", "city": "Riyadh" },
  "receiver": { "name": "Sara", "phone": "0559876543", "city": "Jeddah", "national_address": "RRRD2929" },
  "pieces": [ { "weight": 3, "length": 50, "width": 40, "height": 30 }, { "weight": 2 } ] }
```

- `type` is the type code or ID. The receiver's short national address is required for door delivery (`door`), `destination_point` is required for `point`, `locker`, and `branch`, and lockers accept prepaid shipments only.
- The response includes the shipment number `number`, a barcode for each piece, the price, and the public tracking link `tracking_url`. `/shipments/{id}` accepts the ID or the shipment number, and includes `pieces` and `events` (the status history).
- `status` `{"status", "point", "note"}` with allowed transitions only (`422` on `status`); a `failed` delivery attempt requires a `note`. The receiver is notified of each status, just as from the dashboard.
- List filters: `status`, `reference`, `customer`, `created_since`, `updated_since`.

### Restaurant

| Method | Path | Scope |
|---|---|---|
| GET | `/dining-tables` | `restaurant:read` |
| GET | `/restaurant-orders` | `restaurant:read` |
| GET | `/restaurant-orders/{id}` | `restaurant:read` |
| GET | `/kitchen-tickets` | `restaurant:read` |
| POST | `/kitchen-tickets/{id}/advance` | `restaurant:write` |

- A table includes `occupied` and `open_order` (the open order on it), `floor` and `section` ({id, name, name_en}; the section also has `kind`), capacity from `min_seats` to `seats`, `kind` (`families`, `individuals` or `mixed`; the section's kind unless the table overrides it) and `shape` (`square`, `round`, `rect`, `booth` or null). `area` is the section name (kept for compatibility). `open_seating` true = an open seating area without numbers (e.g. «Outdoor seating», TAS-3937): it takes many orders at once, so it is never `occupied`, and each order has its place description in the order's `seat_label`; `seats` 0 = no capacity limit.
- Restaurant order: the `service` type (`dine_in`, `takeaway`, `pickup`, `delivery`), the table, the items with kitchen notes and modifiers, and `kitchen_tickets` (`new` → `preparing` → `ready` → `served`). The status is `open`, `paid`, or `cancelled`.
- `advance` moves the ticket to its next status, or to a specific `{"status"}`, for an external kitchen display, and notifies the register and the customer when it is ready, just like the kitchen screen.
- Customer orders from an external channel are sent to `POST /orders` and reach the kitchen like online store orders.

## Webhooks

Instead of polling the API every minute, add an **endpoint** (an HTTPS URL in your system) from **Settings → API → Webhooks** or through the API, and choose its events. It receives a JSON `POST` request within seconds of each event.

| Event | When |
|---|---|
| `product.created` / `product.updated` / `product.deleted` | A product is added, updated, or deleted (from anywhere: the dashboard, an import, or the API) |
| `stock.changed` | An item's stock changes at any location (sale, purchase, transfer, or count); the object is the item's stock across all locations |
| `customer.created` / `customer.updated` | A customer is added, or their details, balance, or points change |
| `invoice.created` | A sales invoice or return is issued (`type`) |
| `order.created` | A new online order (after payment, if paid online) |
| `order.updated` | The order status changes; `previous_attributes.status` holds the previous status |
| `booking.created` / `booking.updated` | A new booking, or a change to its status or time (`previous_attributes.status` and `starts_at`) |
| `work_order.created` / `work_order.updated` | A new work order, or a change to its status |
| `shipment.created` / `shipment.updated` | A new shipment, or a change to its status (the object includes the status history) |
| `restaurant_order.created` / `restaurant_order.updated` | A new restaurant order, or it is paid or cancelled |
| `kitchen_ticket.created` / `kitchen_ticket.updated` | A new kitchen ticket, or a change to its status (preparing, ready, served) |
| `ping` | The test event from the "Send test event" button |

`*` means all events, including ones added later. Multiple changes to an object within the same operation produce a single event with its final state, and an operation that fails sends nothing.

```json
{"id": "k3m…", "object": "event", "type": "order.created", "api_version": "v1", "created_at": "2026-12-11T09:30:00Z",
 "data": {"object": {"id": "…", "object": "order", "status": "new", …}}}
```

### Headers and verification

| Header | Value |
|---|---|
| `Lfeen-Signature` | `t=<unix>,v1=<HMAC-SHA256(secret, t + "." + raw_body) hex>` |
| `Lfeen-Event` | The event type |
| `Lfeen-Event-Id` | The event ID (for deduplication: an event may be delivered more than once) |
| `Lfeen-Delivery` | The delivery attempt ID (in the Delivery log) |

The `whsec_…` secret is returned when you create the endpoint through the API, is shown in Settings to users with the required permission, and can be rotated there (the old secret stops working immediately). Compute the signature over the raw body before parsing it, compare it using a constant-time comparison, and reject the request if `t` is more than 5 minutes old.

```php
[$t, $v1] = sscanf($_SERVER['HTTP_LFEEN_SIGNATURE'], 't=%d,v1=%s');
$ok = abs(time() - $t) < 300 && hash_equals(hash_hmac('sha256', $t.'.'.file_get_contents('php://input'), $secret), $v1);
```

### Delivery and retries

- Success is a `2xx` response within 10 seconds (redirects are not followed). Otherwise the delivery is retried after 1, 5, and 30 minutes, then after 2, 5, 10, and 10 hours: 8 attempts over about 28 hours.
- Continuous failure for 3 days disables the endpoint (`disabled_reason: failing`) and notifies the store owners. Re-enable it from Settings or with `PATCH /webhooks/{id}` `{"status": "enabled"}`.
- **Delivery log** in Settings (30 days): every attempt with its body, the server's response, and its duration, plus manual redelivery (a single immediate attempt, even for a disabled endpoint).

### Managing endpoints and events (`webhooks:read` and `webhooks:write`)

```
GET    /webhooks                 Webhook endpoints
POST   /webhooks                 {"url", "events": ["order.created"], "description"} → 201 with the secret (shown once)
GET    /webhooks/{id}
PATCH  /webhooks/{id}            url, events, description, and status (enabled | disabled)
DELETE /webhooks/{id}
GET    /events?type=order.created  Recorded events (30 days), newest first
GET    /events/{id}
```

Events are recorded only when the store has an active endpoint subscribed to them, so `/events` is a way to catch up on what your system missed, not a replacement for endpoints. The limit is 10 endpoints per store.

## OAuth for third-party apps

An API key suits your own system for your own business. If you are building a service that many merchants connect to their stores, register an **app** and ask each merchant for consent with OAuth 2.0 (`authorization_code` with PKCE). The app can then access that business's data only within the scopes the merchant approved.

1. Register the app from **Settings → API → Apps → + App**: name, description, and website (shown to the merchant), redirect URIs (https, or `http://localhost` for testing; matched exactly), and the maximum scopes. The `client_id` (`lf_app_…`) and secret (`lf_sec_…`) are shown once.
2. Send the merchant to the consent page:

```
GET /oauth/apps/authorize?client_id=lf_app_…&redirect_uri=https://app.example.com/callback
    &response_type=code&scope=products:read orders:write&state=<random>
    &code_challenge=<BASE64URL(SHA256(verifier))>&code_challenge_method=S256
```

The merchant signs in (users with the Settings permission), sees the app's name and scopes, and approves or denies. `scope` must be within the app's scopes (if omitted, all of them); a scope outside them returns `error=invalid_scope`, and a denial returns `error=access_denied`, both with `state`.

3. The merchant is redirected back to your URI with a `code` that is valid for 10 minutes and can be used once. Exchange it from your server (pass the secret via HTTP Basic or in the body):

```
POST /oauth/apps/token
grant_type=authorization_code&code=…&redirect_uri=…&code_verifier=…&client_id=lf_app_…&client_secret=lf_sec_…
```

```json
{ "access_token": "lf_oat_…", "token_type": "Bearer", "expires_in": 3600, "refresh_token": "lf_ort_…",
  "scope": "products:read orders:read orders:write", "account": { "id": "…", "name": "…" } }
```

4. Send the `access_token` in `Authorization: Bearer` exactly like an API key (same scopes, rate limits, request log, and Idempotency-Key), and `/me` returns `key.auth = "oauth"` and `key.app`. Store the tokens per `account.id`.
5. Refresh before the hour is up: `grant_type=refresh_token&refresh_token=lf_ort_…` with the secret. Refresh tokens are valid for 90 days and rotate on every refresh (the old one stops working).
6. Revoke a token from your server: `POST /oauth/apps/revoke` `token=…` with the secret.

- Token errors use the OAuth format: `401 invalid_client` (the app or secret), `400 invalid_grant` (an authorization code or refresh token that is invalid, used, or revoked), and `400 unsupported_grant_type`.
- The merchant can disconnect from **Apps → Connected apps**: its tokens stop working immediately, and any webhook endpoints the app created are deleted. Narrowing an app's scopes narrows every existing connection, and deleting the app revokes every connection. A second approval from the same business updates its existing connection rather than creating a new one.
- The rate limit per connection is 300 requests per minute.

## Request log

Every request with a valid key is logged (method, path, status, duration, IP address, error code, and Idempotency-Key) and appears in **Settings → API → Request log** for 90 days, searchable by request ID.

## Sandbox

Test your integration before it touches your business data: from **Settings → API → Sandbox**, choose a type (retail store, restaurant, or shipping company) to create a separate test business with ready-made data (items with stock, customers, sales and an open shift, or shipment types with their rate cards). Then create a **test key** (`lf_test_…`) that works only on it.

- The URL is the same, `/api/public/v1`, and the key determines the environment: `lf_test_` for the sandbox business and `lf_live_` for your business. `/me` returns `key.mode`.
- Nothing leaves the sandbox to a real person: no SMS, WhatsApp, or email, and online payments are simulated.
- Webhooks work there just as in production: add an endpoint with the test key (`POST /webhooks`).
- **Reset** deletes the sandbox with all its data and keys and creates a new one. The request log includes requests from both environments.

## Developer portal

- Guide, reference, the "Try it" console, and examples: `/developers`.
- An OpenAPI 3.1 file generated from the routes themselves (method, scope, Idempotency-Key, and path parameters): `/developers/openapi.json`. Import it into Postman, Insomnia, or client generators.
- Every addition stays within v1 without breaking existing behavior: new response fields, and new resources, scopes, and events. Breaking changes ship in v2, and v1 remains available.
