# eSIM Provider Capability Matrix (Phase 4)

> MASTER.md Phases 4-7. This is the **research/architecture** deliverable that
> MASTER §20 requires *before* any adapter code. It records what the current
> official docs document, what must still be confirmed against a live console,
> and the internal architecture the two adapters will sit behind.
>
> **Docs read (2026-08-10):** eSIM Access `https://docs.esimaccess.com/` (Open API
> `/api/v1/open`, base `https://api.esimaccess.com`) and eSIM Go
> `https://docs.esim-go.com/api/v2_5/` (base `https://api.esim-go.com/v2.5/`).
> Provider docs change: re-verify exact paths/fields against each provider's own
> console at implementation time. **Where a capability was not clearly documented,
> it is marked `CONFIRM` and NOT invented** (MASTER §20 last line).

---

## 1. The two providers at a glance

| | **eSIM Access** | **eSIM Go** |
|---|---|---|
| Role | Reseller/partner API | Wholesale/brand-direct API |
| Base URL | `https://api.esimaccess.com` | `https://api.esim-go.com/v2.5/` |
| API version | `/api/v1/open/*` (v1) | v2.5 (path-versioned) |
| Auth | HMAC-SHA256 signed headers | Static API key header |
| Sandbox | **None** (test on a funded live account) | **CONFIRM** (no public sandbox documented; test bundles / validate mode used instead) |
| Rate limit | ~8 req/s | Enforced, per-guide (`CONFIRM` exact) |
| Units | bytes, Alpha-2 ISO, UTC | bytes, ISO country, UTC |
| Provisioning | **Async** (up to ~30s) + webhook | Synchronous-ish order + `validate` pre-check; usage via callback |
| Idempotency anchor | our `transactionId` on order | our `orderReference` / one order per internal ref |

---

## 2. Authentication

### eSIM Access — HMAC-SHA256 signed request
Every request sends four headers:

```
RT-AccessCode : <access code from console>
RT-RequestID  : <unique per request, e.g. UUID>
RT-Timestamp  : <epoch ms, UTC>
RT-Signature  : HMAC_SHA256(signData, SecretKey)  (hex)
```

`signData` is the **ordered concatenation**:

```
signData = Timestamp + RequestID + AccessCode + RequestBody
```

- `AccessCode`, `SecretKey` are console credentials, **server-side only**, stored
  encrypted in Settings (same pattern as gateway keys). Never sent to the browser.
- `RequestBody` is the exact JSON string that is POSTed (sign the serialized body,
  then send that same string, do not re-encode).

### eSIM Go — API key header

```
X-API-Key: <api key>
```

- Optional IP allowlisting on the account. Key stored encrypted in Settings.

---

## 3. Catalogue

| | eSIM Access | eSIM Go |
|---|---|---|
| Endpoint | `POST /api/v1/open/package/list` | `GET /catalogue`, `GET /catalogue/{bundleName}` |
| Filter | `type` (base / TOPUP), `iccid` (topup context), location code | country / region / group query params |
| Plan id | `packageCode` (+ `slug`) | `bundleName` |
| Name | `name` | `name` / `description` |
| Data | `volume` (bytes) | data amount (bytes) |
| Duration | `duration` + `durationUnit` | `duration` (days) |
| Price | `price`, `retailPrice`, `currencyCode` | `price` (+ consumption pricing at `/catalogue/prices`) |
| Network | operator/network info, `speed` | `groups`, `roaming`, `speed`, `autostart` |
| Top-up flag | `supportTopUpType` | via `compatibleBundle` on an eSIM |
| **Sync rule** | Do **not** poll per page view. Scheduled sync to our DB. | Docs **explicitly warn** against frequent catalogue polling. Scheduled sync only. |

Both catalogues are normalised into **our** `esim_plans` table on a schedule; the
storefront reads our DB, never the provider live.

---

## 4. Ordering & lifecycle

### eSIM Access (async)
```
choose plan -> internal pending order -> generate our transactionId
  -> POST /api/v1/open/esim/order  (packageCode, count, transactionId, price)   [CONFIRM exact path/body]
  -> provider returns orderNo, profiles allocated ASYNCHRONOUSLY (~30s)
  -> ORDER_STATUS webhook (or poll POST /api/v1/open/esim/query by orderNo)      [CONFIRM exact path]
  -> on ready: read ICCID / QR / activation / SM-DP+ -> deliver to customer
```
- **`transactionId` is the idempotency key** the provider documents. We use our
  internal order reference so a retry never double-provisions.
- Order response does **not** mean the eSIM is ready. Never block the browser.

### eSIM Go (validate then transact)
```
choose bundle -> internal pending order
  -> POST /orders  {type: "validate", ...}     (pre-check price/availability, no charge)
  -> POST /orders  {type: "transaction", assign: true, ...}   (real order; can auto-assign bundle to a new eSIM)
  -> returns orderReference; GET /orders/{orderReference} for status
  -> GET /esims/assignments  -> ICCID, Matching ID, SMDP address, QR / direct-install URL
```
- `assign=true` auto-assigns the bundle to a freshly created eSIM.
- Apply a bundle to an existing eSIM (top-up path): `POST /esims/apply`.

---

## 5. Installation / customer data

| Field | eSIM Access | eSIM Go |
|---|---|---|
| ICCID | yes | yes (`iccid`) |
| Activation code / Matching ID | activation code | Matching ID |
| SM-DP+ address | yes | SMDP Address |
| QR | QR code URL | QR + **direct-install URL**, ZIP/JSON/CSV export |
| IMSI / EID / APN / PIN-PUK | when available (`CONFIRM` per plan) | via `/esims/{iccid}` details |
| Usage | `DATA_USAGE` webhook + query | `GET /esims/{iccid}` + usage callback |
| Expiry / validity | `VALIDITY_USAGE` webhook | bundle status |

- Sensitive activation data (QR/activation/SMDP/ICCID) is **authorization-gated**:
  a customer only ever sees their own eSIM. Encrypt at rest where appropriate
  (MASTER §37).
- A **deactivated** eSIM Go profile may return **410** on install-detail fetch, the
  adapter treats 410 as "no longer installable", not a hard error.

---

## 6. Top-up

- **eSIM Access:** query top-up packages with `type=TOPUP` + `iccid`; only show
  compatible plans; purchase routes through the same async order flow.
- **eSIM Go:** `GET /esims/{iccid}/compatibleBundle` to find eligible bundles, then
  `POST /esims/apply` to add data to the existing eSIM.
- **Rule:** never show an incompatible top-up. If a provider/plan does not document
  top-up, the adapter reports "not supported" rather than guessing.

## 7. Cancellation / refund

- **eSIM Access:** cancel/refund applies only to an **inactive, unused** profile
  under documented status conditions (`cancel`; also `suspend`/`unsuspend`/`revoke`).
  Not all eSIMs are cancellable, check current state first.
- **eSIM Go:** `POST /inventory/refund` for an unused bundle; `DELETE
  /esims/{iccid}/bundles/{name}` to revoke an assignment (`CONFIRM` refund window).
- **A provider refund is NOT automatically a customer refund.** Record both the
  provider-side financial event and the customer-side wallet event separately
  (mirrors the SMS `provider_refunded` vs customer refund split).

## 8. Webhooks

- **eSIM Access** sends JSON to a console-configured URL:
  - `ORDER_STATUS` — `orderNo`, `transactionId`, `orderStatus`
  - `ESIM_STATUS` — `orderNo`, `transactionId`, `iccid`, `esimStatus`, `smdpStatus`
  - `DATA_USAGE` — `orderNo`, `transactionId`, `iccid`, `totalVolume`, `orderUsage`, `remain`
  - `VALIDITY_USAGE` — `orderNo`, `transactionId`, `iccid`, `durationUnit`, `totalDuration`, `expiredTime`, `remain`
  - Authenticity signature is **not clearly documented** (`CONFIRM`). Trust model
    is therefore identical to our SMS/payments rule: **webhook is a trigger only**;
    re-verify by querying the provider (`esim/query` by `orderNo`) before changing
    any order/profile/money state. Log raw payloads to `esim_webhook_events`,
    idempotent on `(source, orderNo/eventId)`.
- **eSIM Go** posts a **usage callback** to a configured URL. Same trust model:
  reconcile via `GET /esims/{iccid}` before acting.

## 9. Balance (admin monitoring)

- eSIM Access: `POST /api/v1/open/balance/query` (confirmed path).
- eSIM Go: `GET /organisation` (balance); `POST /organisation/balance` tops up our
  wholesale balance.

---

## 10. Internal architecture (fits the existing SMS design)

The eSIM layer reuses the exact patterns already proven for SMS: one interface,
concrete adapters resolved by key, DTOs, a service that owns the money lifecycle,
`WalletService` as the only balance mutator, and provider **masking** everywhere a
customer can see.

### 10.1 Interface — `app/Contracts/EsimProviderInterface.php`
Adapted from MASTER §36 to real capabilities (a provider that can't do an op reports
"unsupported" rather than throwing):

```php
interface EsimProviderInterface {
    public function syncPlans(): Collection;                 // normalised plan rows
    public function getTopupPlans(string $iccid): Collection; // compatible top-ups
    public function validatePurchase(EsimPlan $plan): EsimValidation; // eSIM Go validate; Access = no-op ok
    public function purchase(EsimPlan $plan, string $transactionId, array $opts = []): EsimPurchaseResult;
    public function getOrderStatus(string $providerOrderRef): EsimOrderStatus;   // async-aware
    public function getProfile(string $iccid): EsimProfile;   // ICCID/QR/SMDP/activation
    public function getUsage(string $iccid): EsimUsage;
    public function topUp(string $iccid, EsimPlan $plan, string $transactionId): EsimPurchaseResult;
    public function cancel(string $iccid): bool;              // false if not cancellable in current state
    public function getBalance(): float;                      // our balance at the provider (admin)
    public function supportsTopUp(): bool;
}
```

DTOs (`app/DataTransferObjects/`): `EsimPurchaseResult`, `EsimProfile`,
`EsimUsage`, `EsimOrderStatus`, `EsimValidation`.

### 10.2 Adapters & registry
- `app/Services/Esim/EsimAccessProvider.php` (Phase 5)
- `app/Services/Esim/EsimGoProvider.php` (Phase 6)
- `app/Services/Esim/FakeEsimProvider.php` — deterministic mock; **the only thing
  tests hit** (eSIM Access has no sandbox, so `Http::fake` + `preventStrayRequests`
  is mandatory, never a live provider call, same rule as SMS).
- `config/esim.php` — provider registry (key -> class, base URL, enabled flag) and a
  masking layout. `App\Enums\EsimProvider` — `label()` (public mask) vs
  `adminLabel()`/`adminName()` (real name, admin-only). Customers never see
  "eSIM Access"/"eSIM Go".

### 10.3 Money lifecycle — `app/Services/Esim/EsimOrderService.php`
Mirrors `OrderService` and MASTER §39:
```
customer pays (wallet debit, committed)  ->  provider validate/purchase
  fail  -> immediate full refund via WalletService + terminal status
  ok    -> provisioning (async for Access) -> success delivers QR
          terminal failure -> refund per rules
```
- Idempotent on our internal `transactionId` for: charge, provider purchase,
  profile creation, refund. A timeout/retry never double-provisions or double-charges.
- Pricing reuses `PricingCalculator`: store `provider_cost` (USD) + markup ->
  `customer_price`; display NGN via `convertUsdToNgn`. Provider cost is never
  overwritten (MASTER §38).

### 10.4 Data model (migrations, Phase 5)
`esim_providers` (or config-only), `esim_plans`, `esim_orders`, `esim_profiles`,
`esim_usages`, `esim_webhook_events`, per MASTER §37. Generic provider column on
each row (`provider`), never a provider-named load-bearing column (the RockySMS
`daisy_activation_id` trap). Encrypt activation/QR/SMDP fields at rest.

### 10.5 Scheduling on shared hosting
No cron/queue worker on Hostinger (CLAUDE §12). Catalogue sync + pending-order
reconciliation run as **detached `exec`** commands (`esim:sync {provider}`,
`esim:reconcile`) via `PHP_CLI_BINARY`, exactly like `catalog:sync`. Admin
"Sync now" spawns it in the background and reads back a status Setting.

### 10.6 Admin (Phase 7, MASTER §42)
Extend the existing bizthom admin shell: eSIM Providers (enable/disable, test
connection, balance, last sync, health), eSIM Plans (cost/price/markup/status),
eSIM Orders (customer, provider ref, ICCID, status). Only zone where real provider
names appear.

### 10.7 Customer experience (Phase 7)
Storefront catalogue with country/region filter -> plan detail -> checkout (wallet)
-> order -> **My eSIMs** (QR + install instructions + usage + top-up where
supported). Blade + polling for async provisioning status, consistent with the SMS
dashboard. Public API stays SMS-only for now (MASTER §43: don't expose eSIM through
the reseller API yet).

---

## 11. Open items to confirm at implementation time (no invention)
1. eSIM Access exact order/query/topup/cancel paths + request bodies (console).
2. eSIM Access webhook authenticity mechanism (signature?) — until confirmed,
   treat as trigger-only and re-verify server-side.
3. eSIM Go rate-limit numbers and refund window.
4. Commercial/funding requirements + minimum balance for each account.
5. Whether either account is funded enough to run the single, deliberate live
   smoke test (Access has no sandbox).
