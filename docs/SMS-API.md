# Valusplus SMS API (v1)

Rent SMS verification numbers programmatically. The API sits on top of the same
engine the Valusplus dashboard uses: your **API balance is your wallet balance**,
and undelivered numbers are **auto-refunded** just like on the site.

- **Base URL:** `https://valusplus.online/api/v1/sms`
- **Format:** JSON. Every response is a consistent envelope (see below).
- **Currency:** amounts are in **NGN**.

## Authentication

Create a key in your dashboard under **API Keys**. The secret is shown **once**,
store it securely. Send it on every request:

```
Authorization: Bearer vp_live_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
```

(`X-API-Key: <key>` is also accepted.)

### Scopes

A key carries one or more scopes; a call missing its scope returns `403 FORBIDDEN_SCOPE`.

| Scope | Grants |
|---|---|
| `sms:read` | services, availability, order status, messages |
| `sms:balance` | wallet balance |
| `sms:purchase` | buy a number |
| `sms:cancel` | cancel a number |

## Response envelope

Success:

```json
{ "success": true, "data": { ... } }
```

Error (never a stack trace, never a provider name):

```json
{ "success": false, "error": { "code": "INSUFFICIENT_BALANCE", "message": "Insufficient reseller balance." } }
```

Common error codes: `UNAUTHENTICATED` (401), `FORBIDDEN_SCOPE` (403),
`INSUFFICIENT_BALANCE` (402), `SERVICE_NOT_FOUND` (404), `SERVICE_UNAVAILABLE` (409),
`IN_PROGRESS` (409), `PURCHASE_FAILED` (502), `NOT_FOUND` (404).

## Idempotency

`POST /orders` is idempotent. Send a unique `Idempotency-Key` header; retrying with
the same key returns the **same** order instead of buying twice.

```
Idempotency-Key: 4f9a1c8e-...
```

## Rate limits (per key)

| Bucket | Limit |
|---|---|
| Reads / general | 120 / min |
| Purchase | 30 / min |
| Order + message polling | 60 / min |

Exceeding a bucket returns `429 Too Many Requests`.

## Endpoints

### List services
`GET /services?country={name}&q={search}` (scope `sms:read`)
Without `country`: `{ id, slug, name }` list. With `country`: adds `price_ngn`.

### Check availability
`GET /availability?service={id|slug}&country={name}` (scope `sms:read`)
Returns `{ service, country, available, price_ngn }`.

### Balance
`GET /balance` (scope `sms:balance`) → `{ currency: "NGN", balance }`.

### Buy a number
`POST /orders` (scope `sms:purchase`) body `{ "service": "whatsapp", "country": "United States" }`
Returns `201` with `{ id, status, phone_number, service, country, price_ngn, code, expires_at, created_at }`.

### Get order
`GET /orders/{id}` (scope `sms:read`) → the order, refreshed from the provider.

### Get messages (OTP)
`GET /orders/{id}/messages` (scope `sms:read`) → `{ order_id, status, messages: [{ code, text, received_at }] }`.

### Cancel
`POST /orders/{id}/cancel` (scope `sms:cancel`) → cancels and auto-refunds the wallet.

## Examples

### cURL

```bash
# Buy a number
curl -s https://valusplus.online/api/v1/sms/orders \
  -H "Authorization: Bearer $VALUSPLUS_KEY" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: $(uuidgen)" \
  -d '{"service":"whatsapp","country":"United States"}'

# Poll for the code
curl -s https://valusplus.online/api/v1/sms/orders/123/messages \
  -H "Authorization: Bearer $VALUSPLUS_KEY"
```

### PHP

```php
$res = Http::withToken($key)
    ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
    ->post('https://valusplus.online/api/v1/sms/orders', [
        'service' => 'whatsapp',
        'country' => 'United States',
    ])->json();
```

### JavaScript

```js
const res = await fetch("https://valusplus.online/api/v1/sms/orders", {
  method: "POST",
  headers: {
    "Authorization": `Bearer ${key}`,
    "Content-Type": "application/json",
    "Idempotency-Key": crypto.randomUUID(),
  },
  body: JSON.stringify({ service: "whatsapp", country: "United States" }),
});
const data = await res.json();
```

### Python

```python
import requests, uuid
r = requests.post(
    "https://valusplus.online/api/v1/sms/orders",
    headers={"Authorization": f"Bearer {key}", "Idempotency-Key": str(uuid.uuid4())},
    json={"service": "whatsapp", "country": "United States"},
)
print(r.json())
```
