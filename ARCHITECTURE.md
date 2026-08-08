# CLAUDE.md — SMS Verification Reseller Build

## What we are building
A fresh, clean SMS verification / virtual-number rental marketplace for a client.
Users fund a wallet, pick a service (WhatsApp, Telegram, etc.) + country, pay from
their balance, and receive the OTP code in their dashboard. We are a **reseller**: we
call upstream provider APIs, mark up their price, and keep the spread.

This is a **new codebase that WE own and understand**. It is NOT an edit of any
existing site. Reference sites are for learning patterns only (see below).

## Stack (DECIDED / BUILT)
- **Laravel 13 (PHP 8.4)** — chosen over procedural PHP for security guardrails around
  money handling (validation, DB transactions, CSRF, auth, encryption), a clean
  service-class adapter pattern, and easy addition of more providers later. Local
  dev runs on **Laravel Herd** (PHP 8.4). Tailwind CSS v4 + Blade components.
- **MySQL/MariaDB** in production, managed via Laravel migrations (no raw-SQL surgery).
  Local dev currently uses **SQLite** (no MySQL server installed locally) — migrations
  are written MySQL-safe regardless.
- **Blade templates** + Tailwind v4 for the front end (see Design). **Vite** builds assets.
- **phpseclib3** is a dependency (RSA for the TransactPay encryption — see Payments).
- Deploys to **Hostinger Premium SHARED hosting** (LiteSpeed + hPanel), **not a VPS**. SSH
  is available but limited to the account home directory and below — **no root/sudo**.
  Composer and `php artisan` run fine in the home dir; anything needing root does not.
  **Node is NOT on the server — build Vite assets locally (`npm run build`) and upload
  `public/build`.** MySQL/MariaDB + phpMyAdmin, subdomains, and free SSL come via hPanel.
  Queue/scheduler run via **hPanel → Advanced → Cron Jobs** (no systemd/supervisor).
  Deploy by `git clone` of the private GitHub repo. NOT Vercel/Netlify; no static-host deploy.
- **Static assets under `public/` need a docroot symlink.** The demo docroot is
  `~/domains/demo.example.com/public_html`. Individual files are symlinked back into
  `dera-auth-demo/public/`; `build/` is a real-file copy, not a symlink, because
  LiteSpeed won't follow directory symlinks. Any new file added under `public/`
  requires `mkdir -p` the directory in the docroot plus `ln -sfn` for the file — a
  `git pull` alone does not deploy it.
- **`public/build/` became git-tracked only as of commit `f603433`** — before that it
  was gitignored and never actually committed despite local rebuilds. The compiled
  CSS/JS now in the repo is what ships (still not built on the server). A new Tailwind
  class not already used elsewhere in the codebase won't exist in the compiled CSS
  until assets are rebuilt locally (`npm run build`) and committed — check with
  `grep -c 'classname' public/build/assets/*.css` before assuming a utility class works.
- **Whenever `public/build/assets` changes (new hashed filenames from a rebuild), the
  docroot's `build/` directory must be re-copied after `git pull`** — it's a real-file
  copy, so pulling alone does not update it. Skipping this means `manifest.json`
  references a hashed filename that doesn't exist yet in the docroot: the site serves
  stale assets or 404s outright.
- **`grep -c` exits status 1 on zero matches, even though it prints `0`.** Chaining it
  with `&&` (e.g. `grep -c 'pattern' file && git pull ...`) silently aborts the whole
  command chain while looking like it ran cleanly. Run the grep as its own standalone
  command and read the result yourself — never chain it with `&&`.
- **Grepping a bare Tailwind class name to verify a change is a false-green trap.**
  Other elements in the same file may already carry that class (e.g. `grep -c 'z-40'
  file` — the sidebar `<aside>` is already `z-40`, so this "confirms" nothing about
  whether the `<header>` you actually changed picked it up). Grep the specific
  element's full line instead (e.g. `grep -n 'inset-x-0 top-0 z-' file`).
- **Test suite is the safety net** (`php artisan test`). Everything money-touching is
  covered with mocked HTTP (`Http::fake`); the base TestCase calls
  `Http::preventStrayRequests()` so a test can never hit a real provider/gateway.
- **Every artisan/composer command on the Hostinger server MUST use
  `/opt/alt/php84/usr/bin/php`, never bare `php`.** Bare `php` on that shell resolves to
  8.3.30, which fails Composer's locked platform requirement (`>= 8.4.1`) and fatals
  inside `vendor/composer/platform_check.php` during autoload — so `artisan` dies
  before Laravel even boots, with no output at all rather than an obvious error.
- **PHP version is set PER-DOMAIN in hPanel, independently of the CLI path above.**
  Getting `/opt/alt/php84/usr/bin/php` right in SSH does not make the web server run
  8.4 for that domain — a newly added domain/subdomain defaults to 8.3 in hPanel, and
  Composer's platform check then fails in the BROWSER (not just the CLI) until the
  domain's PHP version is changed in hPanel to match.
- **`artisan --env=name` fails open.** If `.env.name` doesn't exist, Laravel silently
  falls back to `.env` — no error, no warning, nothing to notice. Always confirm which
  environment actually loaded with `artisan --env=name db:show` before running anything
  destructive against what you think is a different environment.
- **A cached config overrides `.env` (and `--env`) entirely.** While
  `bootstrap/cache/config.php` exists, `--env` is ignored completely — the cached
  values win regardless of what's passed on the command line. Run
  `artisan optimize:clear` before any `--env` work, and `artisan config:cache` again
  afterward.
- **`.env.example` ships a SECOND `DB_*` block.** Being later in the file, it overrides
  the database settings added above it. The symptom is a connection attempt as `root`
  with no password — check for a duplicate `DB_*` block before assuming the first one
  you edited is the one taking effect.
- **Deploy (Hostinger shared, all artisan via `/opt/alt/php84/usr/bin/php`):**
  1. `git pull`
  2. `artisan optimize:clear`
  3. `artisan config:cache`
  4. **If build assets changed:** re-copy docroot `build/`, then `chmod -R 755` it.
     `cp -r` recreates it as 700 and LiteSpeed 403s every asset — site loads unstyled.

## Design / UI (client requirement)
- The client wants a build **that looks and feels like RockySMS** — its dashboard
  layout, navigation, and overall structure. Match that UX in Blade templates.
- RockySMS is the DESIGN reference. Perry is the ARCHITECTURE reference. Use each for
  what it does best; do not copy either wholesale.
- **UI similarity target: ~90%, NOT a pixel clone** (refined 2026-07-12). Match
  RockySMS's structure and flow — sidebar layout, the "USA Number" vs "All Country
  Numbers" tab panels, the service table with NGN prices + buy buttons, the wallet
  balance card with a Fund Wallet CTA, the live "Recent SMS Orders" panel, and the
  purchase/deposit/transaction history pages. The "your money is auto-refunded if you
  don't receive an SMS" reassurance messaging stays. But do NOT copy RockySMS's exact
  styling, spacing, or component design — recognizably similar in layout and flow,
  visually our own.
- **Color zones** (replaces the earlier single deep-blue-everywhere decision — see
  Locked decisions #10; customer dashboard palette revised 2026-07-16, see #11):
  - **Front end** (landing, login, register, all public/logged-out pages) → deep blue
    `#0d1b71` + white. (`data-zone="public"`.)
  - **Customer dashboard** (the logged-in user zone) → **white canvas + sidebar** with
    **wine `#5C1A2E` as the ACCENT** (active sidebar nav, primary buttons like Buy /
    Fund Wallet, badges, hovers, active tabs). The one dark card — the wallet balance
    hero — is the front-end blue `#0d1b71` gradient. (`data-zone="app"`.)
  - **Admin panel** (role-gated `/admin`) → wine `#5C1A2E` surface (dark wine sidebar,
    white text) — a deliberately distinct, richer zone. UNCHANGED by the 2026-07-16
    revision. (`data-zone="dashboard"`.)
  - Same logo, typography, card styles, button shapes, spacing rhythm, and border
    radii across both zones — only the color changes. A small accent of each zone's
    color should appear in the other (a subtle blue accent in the dashboard, a wine
    accent on the login CTA) so the two zones read as one product, not two.
  - Both palettes are defined as CSS custom properties / a shared design-token set —
    a future color change is one edit, not a find-and-replace across every view.

## Providers (IMPORTANT)
- **Four providers now, via four masked "servers"** (approved 2026-07-22, decision #17):
  SMSPool, Get A Text, **Daisy** (`daisysms.io`), **Hero** (`hero-sms.com`). Daisy and
  Hero are built against their **official APIs only** — see the Daisy/Hero entries below.
- **The RockySMS Daisy clone stays off-limits, unchanged.** `reference/rockysms/api/
  daisy.php` / `daisy-old.php` are a lookalike clone, NOT the real daisysms.io API —
  never trust them for endpoints, params, or response shapes. Only
  `reference/Api-docs/Daisy Sms Api.docx` (official) is source of truth for Daisy.
- **PVA Deals stays excluded** — not built, not planned.
- The **official provider API docs are the source of truth** for every provider, NOT
  reference-site code (RockySMS or Perry). The official docs are in `reference/Api-docs/`.
- **SMSPool** — endpoint `https://api.smspool.net/`, 32-char API key, JSON responses,
  GET or POST. Key endpoints: `country/retrieve_all`, `service/retrieve_all`,
  `purchase/sms` (params: key, country, service, optional pool/areacode → returns
  number, order_id, expires_in), poll `request/active` (PREFERRED over `sms/check`
  to respect the 32 req/sec rate limit), `sms/check`, `resend/sms`, `cancel/sms`.
  Full Postman collection is in the api-docs folder.
- **Get A Text** — base URL `https://getatext.com/api/v1/`. Auth via header
  `Auth: YOUR_API_KEY`. Core endpoint `POST /api/v1/rent-a-number` (params: service
  [required], max_price, carrier, keep_carrier, lock_area_code, area_codes). Pricing
  multipliers: carrier match +20%, area code +20%, both +40%. Rate limit 2 req/sec.
  Full docs are in the api-docs folder.
- **Daisy** (official `daisysms.io`) — endpoint `https://daisysms.io/stubs/handler_api.php`
  (GET + query string, classic SMS-Activate dialect, `api_key` query param). USA numbers
  only, USD balance. `action=getNumber&service=X&max_price=Y` → `ACCESS_NUMBER:id:phone`
  (real cost comes from the `X-Price` response header, not the body); poll
  `action=getStatus&id=Z` → `STATUS_OK:code` / `STATUS_WAIT_CODE` / `STATUS_CANCEL`;
  done `action=setStatus&id=Z&status=6` → `ACCESS_ACTIVATION`; cancel/refund
  `action=setStatus&id=Z&status=8` → `ACCESS_CANCEL`. **`max_price` is required on every
  rent** — Daisy surge-prices and its own docs recommend sending it on every call; 20
  active-rental cap; no resend concept. Optional webhook (`activationId`/`code`/etc, no
  signature — always re-verify via `getStatus`, never trust the payload).
- **Hero** (official `hero-sms.com`) — endpoint
  `https://hero-sms.com/stubs/handler_api.php` (same classic SMS-Activate dialect —
  **NOT** `hero-sms.com/api/v1`, which is a separate newer REST API for Hero's
  email-activation product, not used here). Multi-country, numeric country IDs.
  `action=getNumberV2&service=X&country=Y&maxPrice=Z` → JSON incl. `activationId`,
  `phoneNumber`, `activationCost` (used over plain `getNumber` because V2 is the only
  variant that reports real cost); poll `action=getStatus&id=Z` → same
  `STATUS_OK`/`STATUS_WAIT_CODE`/`STATUS_CANCEL` text dialect as Daisy; done/cancel are
  **dedicated actions** `action=finishActivation`/`cancelActivation` (HTTP 204, no
  body) — not `setStatus`. `getCountries`/`getServicesList`/`getPrices` for catalog
  sync. No documented SMS webhook — poll only.

## Provider masking (CRITICAL business rule — BUILT)
Provider names must NEVER be visible to a customer — exposing "SMSPool" / "Get A Text"
tells them who our suppliers are, so they could buy direct and cut us out.
- Public-facing labels: `getatext` → **"USA"**, `smspool` → **"International"**.
- The single source of truth is `App\Enums\Provider` (`label()` = public mask,
  `adminLabel()` = real supplier name). NEVER hardcode a provider label in a view —
  always go through the enum. The DB keeps the real value (`smspool`/`getatext`); this
  is a presentation-layer mask only.
- Applied everywhere a customer can see: services page, order/history pages, error
  messages ("International numbers are temporarily unavailable"), and page source — no
  raw `provider="smspool"` in HTML comments, data attributes, or JSON responses.
- **Admin panel is the ONE place real names are shown** (via `Provider::adminLabel()`).
- Any new customer-facing surface must be audited for provider leaks before shipping.

## Provider adapter pattern (BUILT)
Each provider is a Laravel service class behind ONE shared interface
(`App\Contracts\SmsProviderInterface`) so app code never calls a provider directly.
Methods: `getServices()`, `getCountries()`, `getPrice()`, `purchaseNumber()` (→
`PurchasedNumber` DTO), `checkStatus()` (→ `OrderStatusResult` DTO), `cancelOrder()`,
`resend()`, `getBalance()`. Concrete classes: `SmsPoolProvider`, `GetATextProvider`,
`DaisyProvider`, `HeroProvider`. Daisy and Hero share a trait
(`Concerns\InteractsWithSmsActivateApi`) for the identical SMS-Activate text-dialect
parsing (`ACCESS_NUMBER:`/`STATUS_OK:`/sentinel errors) — done/cancel differ per
provider (Daisy: `setStatus` sentinels; Hero: dedicated 204 actions) so those stay in
each class, not the trait.
- `ProviderManager` resolves a provider key to its class via `config/providers.php`.
  Adding/removing a provider = one class + one config entry, nothing else.
- **`FakeSmsProvider`** returns deterministic mocked responses for local demo. Enabled
  with `PROVIDERS_FAKE=true` in `.env` (local ONLY — never in production). This is how
  the storefront/order flow is exercised end-to-end without spending real provider money.
- **`max_price`/`maxPrice` guardrail** — `OrderService::purchaseNumber()` computes it
  centrally (cost × `1 + provider_max_price_buffer_percent/100`, a Setting, default
  25%) and injects it into `$options` for any provider flagged
  `requires_max_price => true` in `config/providers.php` (Daisy, Hero only — SMSPool/
  Get A Text are unaffected). A `MAX_PRICE_EXCEEDED`/similar sentinel throws
  `ProviderApiException` (a `RuntimeException`), which the existing controller catch
  already turns into a masked "temporarily unavailable" message — no special-casing.
- **Server selection** — the storefront's two number-type tabs (USA / International)
  each now offer two masked "servers" (`config('providers.servers')` is the single
  source of truth for panel→provider routing): USA Server 1 = Get A Text, USA Server 2
  = Daisy; International Server 1 = SMSPool, International Server 2 = Hero. The
  customer picks a server; masking still holds (never "Daisy"/"Hero"/etc.
  customer-facing) — only "Server 1"/"Server 2" labels appear.
- **Catalog sync** — `php artisan providers:sync {daisy|hero}` pulls each provider's
  service/country/price list via an optional `SupportsCatalogSync` contract (NOT part
  of `SmsProviderInterface` — SMSPool/Get A Text don't implement it, no sync command
  exists for them). New rows land `is_active => false`; map/activate them on the
  existing admin Services & Pricing page. **Sync is read-only (getPrices/
  getServicesList/getBalance, never a rent call) and deliberately ignores
  `PROVIDERS_FAKE`** — it resolves via `ProviderManager::realDriver()` (always the
  real class, via each provider's `real_class` config entry), not the fake-aware
  `driver()` that purchases use. This is what lets a demo show a real, priced
  catalog on Server 2 while `PROVIDERS_FAKE=true` keeps every purchase fake/zero-spend.

## Money engine (BUILT — get this airtight; it's where these apps break)
- **`WalletService`** is the ONLY place a balance is mutated. `credit/debit/refund/adjust`
  each lock the user row (`lockForUpdate`), never hold the lock across an external HTTP
  call, and always write exactly one matching `transactions` ledger row. `balance` is
  excluded from mass-assignment.
- **`OrderService`** owns purchase → poll → auto-refund. Purchase: check balance → debit
  → call provider → create order (debit committed before the provider call; reversed
  immediately if the call fails). Each order stores USD `cost`/`user_price`/`profit`.
  The storefront shows OUR NGN price only — NEVER the raw provider price.
- **Refund logic.** Numbers fail constantly. No code / provider refund / cancel / expiry
  → auto-refund the user's `user_price` in full. `refundOrder()` locks the order row and
  guards on `refund_processed` so we never double-refund.
- **Provider-loss tracking** (so profitability is real): on a refunded order,
  `provider_refunded` records whether the provider gave US the cost back. If not, the
  order's `profit` is set to `-cost` (a real loss); if yes, `profit = 0`. So
  `-SUM(profit) WHERE profit < 0` = total cost eaten on failed orders (the admin P&L
  "cost eaten" figure — the number that decides if the business is profitable).

## Payments — TransactPay (BUILT: hosted checkout is the live deposit path; 3-step flow retained as fallback)
Gateway: **TransactPay** (Nigeria). Real sandbox — used freely for payment testing.
Keys (`api-key` header, server-side only, in `.env`): public, secret, encryption.

**Hosted checkout is the live deposit path** (`WalletController::deposit()` →
`DepositService::initiateHostedCheckout()`). A single call to `/payment/create`
("Payment Link Generation") returns a `redirectUrl` to TransactPay's own checkout
page, where the customer picks card / bank transfer / OPay / PalmPay themselves —
this supersedes the earlier "TransactPay is NOT a hosted-redirect gateway" claim,
which was only ever true of the 3-step endpoints below. Card data never reaches our
server, since the form lives on TransactPay's domain. The reference is embedded in
the `RedirectUrl` we pass (`route('wallet.callback', ['reference' => $reference])`)
rather than relied upon from TransactPay's own return — their docs don't say they
append one. RSA encryption on `/payment/create` is CONFIRMED (verified live against
sandbox, 1 Aug 2026): the encrypted `{"data": ...}` envelope is accepted and a test
payment completed and credited end-to-end.

**The original 3-step Create/Pay/Verify direct API is RETAINED as a fallback**
(`DepositService::initiate()` + `payWithBankTransfer()`), not the live path:
1. **Create Order** (`/payment/order/create`, public key) — creates the order.
2. **Pay Order** (`/payment/order/pay`, public key) — this fallback flow only offers
   **bank transfer**: the response returns a dynamic account number the user
   transfers into (stored on `deposits.meta`). Card was never built on this 3-step
   flow — it's available via hosted checkout above instead.
3. **Verify Payment** (`/payment/order/verify`, **secret key, PLAINTEXT**) — the trust
   anchor for both flows alike.
- **RSA encryption**: create/pay/payment-link request bodies are RSA (PKCS1 v1.5)
  encrypted and sent as `{"data": "<b64>"}` with an `encryption: RSA` header, using
  the encryption key — which is a base64-encoded .NET `<RSAKeyValue>` XML blob (a
  `NNNN!` size prefix + base64 Modulus/Exponent), decoded via phpseclib.
  `TRANSACTPAY_ENCRYPT_ORDERS=true`. **Verify is the exception — it is secret-key +
  plaintext, NOT encrypted** (encrypting it makes TransactPay reject it: "The
  Reference field is required").
- **Success envelope shape differs PER ENDPOINT — do not assume one form covers
  all.** Create Order returns `status:"success"` / `statusCode:"01"`; Verify and
  webhooks return `statusCode:"00"`; Pay Order returns `statusCode:"02"`.
  `/payment/create` (hosted checkout) is a different envelope entirely —
  `isSuccess: true/false` (a BOOLEAN), no `status`/`statusCode` fields at all.
  `TransactPayService::isSuccess()` (the private helper) is written for the
  Create/Pay/Verify family only — hosted checkout's `createPaymentLink()`
  deliberately does NOT reuse it.
- Fees come from TransactPay's Pay Order response (`orderPayment.fee`/`totalAmount`) —
  never hardcoded. The user transfers order amount + fee; we credit the order amount's
  USD value. (Fallback flow only — hosted checkout has no separate fee step.)
- **Webhooks have NO signature/HMAC.** The webhook is a trigger only — `DepositService`
  ALWAYS re-calls Verify server-side and credits only if it returns `statusId 5`
  (Successful). Never trust the payload. Every raw webhook is logged to `webhook_logs`
  (verified/processed flags). Crediting is **idempotent on `gateway_reference`** (locked
  re-check) so a webhook firing twice never double-credits. The webhook route is
  CSRF-exempt (`webhooks/*`). Local webhook testing uses a **cloudflared tunnel**
  (installed) since TransactPay can't reach `127.0.0.1`.
- **The webhook URL MUST be registered in TransactPay's dashboard** (Settings &
  Security → API & Webhooks) or nothing credits automatically — deposits sit
  `Pending` forever until an admin manually clicks Verify, and this fails SILENTLY
  (no error anywhere, nothing to alert on). Confirmed 1 Aug 2026: registering it made
  crediting work hands-off. **Sandbox registration does NOT carry over to
  production** — the production webhook URL must be registered separately, after the
  production account is approved.
- **The webhook payload's reference field is `data.orderReference`, not
  `reference`.** `DepositService::extractReference()` already checks several
  possible paths defensively — this is the one that's actually populated in
  practice.
- **Persistent per-user virtual accounts remain out of scope** (decision 7). The bank
  transfer flow uses TransactPay's per-order dynamic account, not the `virtual_accounts`
  table (still a schema hook for later).

## Payments — NOWPayments (crypto, INCREMENTS 1–4 BUILT & DEPLOYED)
- **Built and deployed:** admin Settings API key + IPN secret (encrypted/masked/
  audited via `Setting::setSecret()`), `testConnection()`, `verifyIpnSignature()`
  (HMAC-SHA512, `hash_equals`, fails closed), `createPayment()`,
  `minimumPaymentAmount()`, `availableCurrencies()`, `getPaymentStatus()`,
  `DepositService::initiateCrypto()`, `DepositService::creditCrypto()`, the
  three-step customer flow (coin picker → amount → pay instructions), and a live
  IPN webhook that verifies the signature and credits via `creditCrypto()`.
- **Inert in production by design.** `NOWPAYMENTS_CRYPTO_DEPOSITS_ENABLED` is off,
  and no IPN URL is registered in the NOWPayments dashboard. Nothing can credit
  until both change — deliberately, pending the production-domain move.
- **Four non-negotiable money rules, enforced in `creditCrypto()` with tests:**
  IPN is trigger-only (always re-call `GET /v1/payment/{id}`); `partially_paid`
  never auto-credits or auto-refunds; overpayment credits `price_amount` only;
  crediting is idempotent.
- **`processed` on `webhook_logs` means money was credited** — deposit non-null
  AND `DepositStatus::Completed`. Not "signature checked" or "payload parsed".
- **Known gap:** `PartiallyPaid` has no admin branch; `expired`/`refunded` leave
  rows `Pending`. Must be resolved before the flag flips.
- **NOWPayments account has IP whitelisting ENABLED, IPv4-only.** The Hostinger shared
  host egresses to `api.nowpayments.io` over IPv6 (`2a02:4780:a:1575:0:2dd8:46a6:1`),
  which the whitelist rejected at the account gate — every call failed `HTTP 403`
  (`{"status":false,"statusCode":403,"code":"ENDPOINT_NOT_ALLOWED","message":"Access
  denied | Invalid IP - <address>"}`) before the API key was ever evaluated. **Fixed by
  whitelisting that IPv6 address** in the NOWPayments dashboard (restriction stays
  enabled). If NOWPayments calls suddenly start 403-ing after a host migration or an IP
  change, check the whitelist first, not the key.
- **Known misleading diagnostic (parked, not a bug).** NOWPayments returns the same
  `403` for a rejected key AND an IP-whitelist block, so
  `NowPaymentsService::lastFailureReason()` reports `'key_rejected'` in both cases and
  the admin screen says "the saved API key was rejected" even when the key is fine.
  Parked improvement: match on `ENDPOINT_NOT_ALLOWED` / "Invalid IP" in the response
  body and surface a distinct "IP not allow-listed" message — needs its own plan and
  approval, not built now.
- **Increment 4 pre-requisite, not yet done:** the IPN URL field in the NOWPayments
  dashboard is currently empty. Set it to the production webhook URL on
  `demo.example.com` only once the webhook route exists in increment 4 — pointing it
  there earlier means NOWPayments POSTs to a 404.
- **`amount_ngn` null-safety — FIXED (commit `bc13cd4`).** `deposits.amount_ngn` is
  nullable because crypto deposits have no NGN leg at all. `DepositService::confirm()`'s
  NGN tamper guard is now gated on `$deposit->amount_ngn !== null`, so a non-NGN-rail
  deposit skips the NGN comparison entirely instead of having its null cast to `0.0` and
  being silently refused against any real payment amount. **Standing requirement, a hard
  gate for increment 4, not optional:** any non-NGN rail MUST supply its own amount
  verification before crediting — for crypto that's a comparison against NOWPayments'
  IPN `price_amount` field (the originally-invoiced amount), not `amount_ngn`. No
  crypto-crediting code ships without that check.
- **Display layer note — FIXED (commit `06350ce`).** `amount_ngn` being null is
  already safe in every SQL aggregate — `SUM()` skips nulls, so NGN volume/revenue
  figures stay correct and naturally exclude crypto deposits by design, no code
  change needed there. **The five per-row Blade call sites** (deposit-history,
  admin deposits list, admin user-detail, wallet transfer page ×2) now route
  through `App\Support\Money::depositAmount($amountNgn, $amountUsd)` instead of
  casting `(float) $deposit->amount_ngn` directly: an NGN-rail deposit renders its
  naira amount unchanged, and a null `amount_ngn` renders the USD amount with a `$`
  prefix instead of the old, silently-wrong "₦0.00".
- **`GET /v1/currencies` (`NowPaymentsService::availableCurrencies()`) is unreliable —
  treat it as a diagnostic, not a live lookup.** It has returned `{"currencies":[]}` at
  HTTP 200 for identical requests minutes apart (232 → 0 → 232 observed 30 July 2026);
  cause unknown. Consequences: this endpoint must NEVER sit in a customer request path;
  an empty result means "unknown", NOT "no coins available"; and the list of coins we
  offer customers is static config, never a live call to this endpoint.

## Schema notes (rebuild clean via migrations — do not inherit baggage)
The reference DBs are templates to LEARN from, not copy. When you design our schema:
- Name activation/order IDs **generically** (e.g. `activation_id`, `provider_order_id`)
  — do NOT use provider-specific names like `daisy_activation_id` (a trap in RockySMS
  where a Daisy-named column was load-bearing for all providers).
- Every order/service row carries a generic `provider` column (values: `smspool`,
  `getatext`, `daisy`, `hero`) so the app knows which adapter fulfilled it.
- Core tables to plan: users (wallet balance, api_key, markup), services, countries,
  orders/rentals (cost/user_price/profit + refund flags), transactions
  (deposit/purchase/refund/adjustment ledger), deposits, settings, notifications.

## Admin panel (BUILT — Phase 1)
Gated at `/admin` by role (`role=admin` only; `EnsureUserIsAdmin` middleware). Seeded
admin: `admin@example.com`. Wine dashboard zone, richer visual style modelled on
Perry's admin (gradient KPI cards, section headers, accent-bar cards) — see the design
tokens in `resources/css/app.css`. Pages:
- **Overview** — KPI cards (Total Users, Revenue, Profit, Active Rentals), pending-
  deposit alert, recent transactions + recent rentals (per-row profit).
- **Profit & Loss** — gross profit, cost-eaten-on-failed-orders, net; per-provider
  breakdown (REAL supplier names here).
- **Settings** — USD→NGN rate, buffer %, default markup as form fields (replaces the
  tinker commands); shows the current cached effective rate.
- **Users** — list + detail (balance, orders, deposits). Manual balance adjustment goes
  through `WalletService::adjust()` — audited `adjustment` ledger row tagged with the
  admin; overdraws refused.
- **Services & Pricing** — table (real provider, cost/markup/final/TTL/status); edit
  per-service markup overrides.
- **Deposits** — list + manual Verify action (runs the same idempotent server-side
  verify; never credits on trust).
- **Transactions** — read-only ledger across all users.
- **Analytics** — NOT yet built (date-range, trend charts, donut, top-services, CSV
  export). Next admin task when approved; charts must be bundled via Vite (npm), not a
  CDN `<script>`.

## Do NOT build (explicit — asked and declined)
- **PVA Deals** — not built, not planned. (Daisy and Hero WERE approved 2026-07-22 and
  are now built against their official APIs — see Providers section — but the RockySMS
  Daisy *clone* code stays off-limits regardless; only the official daisysms.io docs
  are trusted.)
- **A fifth provider** — added only when explicitly told, from its official docs.
  Do not scaffold or design around one now. (The adapter pattern makes it a drop-in.)
- ~~Card payments — deferred (PCI burden)~~ **NO LONGER APPLIES.** Card is now
  available through TransactPay's hosted checkout (see Payments — TransactPay): the
  card form lives on TransactPay's own domain, so card data never reaches our
  server, and the PCI burden that justified deferring it is gone. The original
  3-step Create/Pay/Verify fallback still only offers bank transfer — it never grew
  a card option — but that's a fallback-flow limitation, not a business decision to
  avoid card generally.
- **Admin "System Tools" page** (migrate/git/cache buttons) — too dangerous on prod.
- **Referrals, Asset Store** — we don't have those.
- **Persistent per-user virtual accounts** — schema hook only, out of scope.
- **External FX / live-rate API** — the USD→NGN rate is admin-set, manual, deliberate.

## Reference material (READ-ONLY — study patterns, never copy code)
Located in the `reference/` folder:
- **reference/rockysms/** → primary DESIGN + STRUCTURE reference (procedural PHP). The
  client wants this look/layout. Study its UI/UX, not its code quality.
- **reference/perry/** → ARCHITECTURE reference (Laravel). Study its clean service-class
  organization and adapter structure. Note: uses different providers — study the
  pattern, not the specific providers.
- **reference/Api-docs/** → official SMSPool, Get A Text, TransactPay, Daisy, and Hero
  docs. THESE ARE THE SOURCE OF TRUTH for all provider/payment integration — including
  over the integration-plan doc's own summaries where they conflict (e.g. Hero's real
  base URL is `/stubs/handler_api.php`, not the `/api/v1` the plan doc summarized).
- **Structure-only .sql files** → schema templates to learn from and rebuild clean.
- Do NOT copy from any reference: hardcoded domain-lock / anti-piracy JS kill switches,
  any hardcoded API keys or credentials (Ably keys, SMTP, owner emails/IPs, analytics
  IDs). These belong to previous owners and must never appear in our build. If you find
  any such secrets still present in reference files, flag them but do not reuse them.

## Guardrails (follow every session)
1. **Plan mode first.** This involves real money and a live provider balance. Propose a
   plan and wait for approval before writing/executing. No unsupervised shell commands.
2. **Never expose provider API keys or our prices to the front end.** All provider and
   payment calls go through the Laravel backend. Keys live in `.env`, loaded
   server-side only. Commit a `.env.example` with placeholders, never real `.env`.
3. **Test locally (and against provider/payment sandboxes) before anything touches the shared-hosting server.**
4. When modifying reference-derived logic, summarize what you're changing and why first.
5. Use Laravel conventions (migrations, service classes, form requests, resource
   controllers) rather than reinventing structure.
6. **All four providers — SMSPool, Get A Text, Daisy, Hero — use LIVE keys; there is
   no sandbox for any of them.** Every call against them spends real money from a
   real balance. Never write automated or looped test purchases against any of the
   four. Build and test the full purchase/status/refund flow against **mocked
   provider responses** first (use `FakeSmsProvider` / `PROVIDERS_FAKE=true` for
   local end-to-end demo), and only exercise a real provider call for a single,
   deliberate, manually-approved end-to-end check once the logic is proven — pick
   the cheapest available service/number for that check, or ask the client which one
   to use. Treat every live SMSPool/Get A Text/Daisy/Hero API call as real money
   leaving the account. TransactPay has a real sandbox — use it freely for
   payment-flow testing.
7. **Production runs `APP_DEBUG=false`** (`.env.example` ships production-safe:
   `APP_ENV=production`, `APP_DEBUG=false`). This is a security control — with debug on,
   an unhandled provider exception would render a stack trace that leaks the real
   supplier names. Never flip debug on in production.
8. **Never leak provider names to customers.** Any new customer-facing view/JSON/error
   must go through `Provider::displayName()` (USA/International) and be checked in page
   source for raw `smspool`/`getatext`. Real names are admin-only.
9. **Never run `db:seed` on production.** `DatabaseSeeder` is demo data throughout: a
   `test@example.com` account with a balance, fake deposits and orders, and a
   hardcoded catalogue of 12 services with invented prices that would appear on the
   storefront as real and buyable. Only `seedSettings()` is production-appropriate —
   it's faster and safer to write those five Settings rows by hand than to run the
   full seeder and try to undo the rest.

## First task
Study the reference material and the API docs, then produce (do NOT write app code yet):
1. A proposed clean **Laravel file/folder architecture** for our new build.
2. A proposed clean **database schema** (migrations plan — tables + columns),
   provider-agnostic.
3. The **provider adapter interface** definition both SMSPool and Get A Text will
   implement, plus how the provider registry/config selects between them.
4. A short list of what you still need from me (client's domain, branding assets/logo,
   live vs sandbox keys, any UX preferences beyond the RockySMS match).
Present all four for my approval before building anything.

This was completed and approved. See `.claude/plans/read-claude-md-fully-then-rustling-mango.md`
for the full architecture/schema/adapter proposal. The open questions from point 4 are
now resolved below.

## Locked decisions (approved 2026-07-11)
1. **Domain**: `example.com` — used for `.env` `APP_URL`, TransactPay redirect URLs, CORS.
2. **Branding**: primary blue is `#0d1b71`. No logo yet — use a placeholder until the
   client provides one.
3. **Provider keys — SMSPool and Get A Text have NO sandbox environment.** The keys
   provided for them are LIVE keys against a real balance. TransactPay has a sandbox —
   build and test against it as originally planned. See the new guardrail below; this
   changes how we're allowed to test provider integration code.
4. **Provider selection is MANUAL, by number-type panel** — matching RockySMS's tab
   UX, not auto-routed. Storefront has an "All Country Numbers" panel (→ SMSPool,
   all countries) and a "USA Number" panel (→ Get A Text, and/or SMSPool US). The
   panel the user picks determines the provider; there is no cheapest/auto-fallback
   provider logic.
5. **Currency**: store and account for money in **USD internally** — wallet balance,
   order cost/user_price/profit are all USD-denominated (this matches what SMSPool
   and Get A Text actually charge us in). **Display and charge the user in NGN only**
   — NGN amounts are computed from a stored `usd_ngn_rate` (plus a small admin-set
   buffer/margin) in Settings. The admin updates this rate manually. No external FX
   API / live-rate pull — deliberately avoided (unlike RockySMS's
   `exchangerate-api.com` dependency).
6. **Markup**: a single global percentage default (in Settings) is what's actually
   wired up and used for now. The schema keeps a per-service/per-country override
   column (on `service_pricing`) for a later phase, but it stays unused/inactive at
   launch.
7. **Virtual accounts**: TransactPay supports dedicated per-user account numbers for
   bank-transfer deposits, but integrating that flow is **out of scope for now**. Keep
   a `virtual_accounts` table as a schema hook for a later phase; the launch deposit
   flow does not use it.
8. **Admin**: single admin permission level. No support-staff/tiered-permission role
   for now.
9. **UX**: match RockySMS's dashboard UX closely — tabs, sidebar, overall layout, the
   "your money is auto-refunded if no SMS arrives" messaging, and a recent-orders
   live panel.

## Locked decisions (approved 2026-07-12)
10. **UI similarity is ~90%, not a clone.** Structure/flow matches RockySMS (sidebar,
    the two number-type panels, service table, wallet card, recent-orders panel,
    history pages, refund messaging) but styling/spacing/components are our own — see
    the updated Design / UI section above for the full list.
11. **Color zones — supersedes decision #2's single deep-blue scheme.**
    (Customer-dashboard palette REVISED 2026-07-16 — see below.) Front end
    (public/logged-out pages) is deep blue `#0d1b71` + white. Same logo/typography/card
    styles/button shapes/spacing/radii across all zones; small cross-zone color accents
    tie them together as one product. Palettes live as CSS custom properties
    (`--zone-*`, keyed by a `data-zone` attribute) so a future color change is a
    token-set edit, not a find-and-replace.
    - **REVISION (2026-07-16): the customer/user dashboard is now a WHITE canvas +
      white sidebar with WINE `#5C1A2E` as the ACCENT** — applied to the active
      sidebar nav item, primary buttons (Buy, Fund Wallet), badges, hover states, and
      active tabs (the spots RockySMS uses bright red; we use our wine, not a bright
      red). The single dark card, the wallet balance hero, is the front-end blue
      `#0d1b71` gradient. This replaces the earlier "dashboard = wine background
      everywhere." Driven by the `[data-zone='app']` token block — one edit to restyle.
    - The **admin panel** keeps its wine `#5C1A2E` SURFACE (dark wine sidebar) on
      `data-zone="dashboard"` and is deliberately NOT affected by this revision.

## Locked decisions (approved 2026-07-13 → 07-15)
12. **Provider masking.** Customers never see supplier names: `getatext` → "USA",
    `smspool` → "International", via `App\Enums\Provider`. Real names are admin-only.
    (See the Provider masking section above.)
13. **TransactPay is a 3-step direct API** (Create Order → Pay Order → Verify), NOT a
    hosted redirect. **Bank transfer is the launch payment method** (per-order dynamic
    account); **card is deferred**. Webhooks are unsigned → always re-verify server-side
    before crediting; idempotent on `gateway_reference`. Create/pay bodies are RSA-
    encrypted; verify is plaintext. (See Payments section.)
    **SUPERSEDED (2026-08-01):** this was the launch decision, not a permanent
    architecture choice. Hosted checkout (`/payment/create`) is now the live deposit
    path — a single call returns a redirect URL to TransactPay's own checkout page,
    where the customer picks card / bank transfer / OPay / PalmPay themselves. The
    3-step API above is RETAINED as a fallback, not replaced. Card is available
    through hosted checkout, since the card form lives on TransactPay's domain and
    never touches ours — the PCI reason for deferring it no longer applies. Verify
    remains the trust anchor and webhooks remain unsigned for both flows alike. (See
    Payments — TransactPay section for the full detail.)
14. **Provider-loss tracking on refunds.** `provider_refunded` + a negative `profit`
    (= `-cost`) when we ate the cost make failed-order losses visible in the admin P&L.
15. **Admin panel Phase 1 built** (role-gated, single admin level). Analytics page is
    the next admin task. Do NOT build System Tools / Referrals / Asset Store.
16. **USD→NGN rate is admin-set and lives in Settings** (currently 1400, buffer 2% →
    effective 1428). Managed via the admin Settings screen; the seeder default is 1400.

## Locked decisions (approved 2026-07-22)
17. **Daisy + Hero added, via a 4-server masked layout.** Reverses the earlier
    "exactly TWO providers" line in decision-making terms only — the RockySMS Daisy
    clone stays untouched/off-limits, PVA Deals stays excluded; only official-docs Daisy
    (`daisysms.io`) and Hero (`hero-sms.com`) were approved. Server layout: USA Server 1
    = Get A Text, USA Server 2 = Daisy, International Server 1 = SMSPool, International
    Server 2 = Hero (see the Providers and Provider adapter pattern sections above for
    the full technical detail). `provider_max_price_buffer_percent` Setting (default
    25%) governs the `max_price`/`maxPrice` ceiling sent on every Daisy/Hero rent call.

## Current build status (as of 2026-08-01)
- **BUILT & tested (mocked):** auth (register/login/verify), storefront (now 4 masked
  servers across the USA/All-Country panels, favorites, live recent-orders), order flow
  (buy → number + countdown → poll → code, copy buttons, auto-refund), wallet history
  pages, the money engine (WalletService/OrderService, incl. the centralized
  `max_price` guardrail), all four provider adapters + FakeSmsProvider, the Daisy/Hero
  catalog sync command, TransactPay hosted-checkout deposit flow (`/payment/create` +
  webhook + idempotency) as the live path, the original Create/Pay/Verify flow
  retained as a fallback, the Daisy status webhook, and the admin panel Phase 1. Full
  suite green (`php artisan test`).
- **Verified end-to-end against the real TransactPay sandbox, 1 Aug 2026:** a hosted
  checkout link was generated, a test payment completed on TransactPay's page, the
  webhook fired, and the wallet was credited with NO admin action — the full live
  path, not just individual calls. (The webhook URL must be registered in
  TransactPay's dashboard for this to work hands-off — see Payments — TransactPay.)
  The original 3-step fallback was separately verified earlier: Create Order + Pay
  Order (bank transfer) return live account details; webhook handler runs +
  re-verifies + correctly withholds credit on an unsettled order.
- **All four providers stay MOCKED** until a deliberate, approved live check per
  provider (see guardrail 6 — now covers Daisy/Hero identically to SMSPool/Get A Text).
- **NOT built yet:** admin Analytics page; a fifth provider; Daisy/Hero real keys
  (build is fakes-only until keys are entered via admin Settings). Card payments are
  no longer on this list — card is live via hosted checkout.
- **Local run:** `php artisan serve`; `PROVIDERS_FAKE=true`. Admin `admin@example.com`,
  customer `test@example.com` (both password `password`). cloudflared tunnel available
  for webhook testing.
