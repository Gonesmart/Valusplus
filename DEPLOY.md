# SmartSaints, Deployment Runbook

Production deploy for the SMS-verification reseller (Laravel 13 / PHP 8.4).
Target: **Hostinger Premium shared hosting** (LiteSpeed + hPanel), the stack
CLAUDE.md locks in. A VPS works the same way minus the PHP-path and cron notes.

> The **admin adds all live API keys himself** after deploy, from
> **/admin/settings** (encrypted at rest, they override `.env`). You never put
> real provider or gateway keys in `.env` on the server.

---

## 0. Before you touch the server (do this locally)

Node is **not** on shared hosting, so the Vite assets are built locally and
shipped in the repo.

```bash
npm ci
npm run build          # writes public/build/*
git add public/build && git commit -m "Build assets for deploy"   # if changed
git push origin main
```

`public/build/` is committed on purpose (see `.gitignore`). Re-run this whenever
CSS/JS/Blade classes change.

---

## 1. First deploy

1. **Create the MySQL database** in hPanel (Databases → MySQL). Note the DB
   name, user, password, host.

2. **Clone the repo** into the domain's docroot area (Git in hPanel, or SSH):

   ```bash
   git clone <your-private-repo-url> smartsaints
   ```

3. **Set the PHP version to 8.4 for the domain** in hPanel (Advanced → PHP
   Configuration). The CLI path alone is not enough, the web server uses the
   per-domain setting, and a new subdomain defaults to 8.3 (Composer's platform
   check then fails in the browser).

4. **Install PHP deps** with the explicit 8.4 binary (bare `php` is 8.3 and
   fatals on the platform check):

   ```bash
   /opt/alt/php84/usr/bin/php /usr/bin/composer install --no-dev --optimize-autoloader
   ```

5. **Create `.env`** from the template and fill in the real values:

   ```bash
   cp .env.example .env
   ```

   Set at minimum:
   - `APP_NAME=SmartSaints`
   - `APP_ENV=production`, `APP_DEBUG=false`   ← must be false (a stack trace
     leaks real supplier names)
   - `APP_URL=https://yourdomain.com`
   - `DB_DATABASE / DB_USERNAME / DB_PASSWORD / DB_HOST` from step 1
   - `MAIL_*` for your real mailbox (password resets, verification)
   - Leave every `*_API_KEY` / `TRANSACTPAY_*` / `NOWPAYMENTS_*` **blank**, the
     admin sets these in the panel.
   - `PROVIDERS_FAKE` stays unset (real providers in production).

6. **Generate the app key**:

   ```bash
   /opt/alt/php84/usr/bin/php artisan key:generate
   ```

7. **Migrate** (schema only, **never** `db:seed`, seeders are demo data):

   ```bash
   /opt/alt/php84/usr/bin/php artisan migrate --force
   ```

8. **Create the admin** (production-safe, no demo data). The password is read
   interactively so it never lands in shell history:

   ```bash
   /opt/alt/php84/usr/bin/php artisan app:create-admin ahamefulagoodness36@gmail.com
   ```

   This also seeds baseline pricing settings (rate/markup) if the DB is empty.

9. **Point the web root at `public/`** (hPanel → set the domain's document root
   to `.../smartsaints/public`). Then fix asset perms, LiteSpeed 403s on 700:

   ```bash
   chmod -R 755 public/build
   ```

10. **Cache config/routes/views** for production:

    ```bash
    /opt/alt/php84/usr/bin/php artisan config:cache
    /opt/alt/php84/usr/bin/php artisan route:cache
    /opt/alt/php84/usr/bin/php artisan view:cache
    /opt/alt/php84/usr/bin/php artisan storage:link
    ```

11. **Cron jobs** (hPanel → Cron Jobs, no supervisor on shared hosting):

    ```
    # Laravel scheduler (drives order polling / auto-refund sweeps), every minute
    * * * * * /opt/alt/php84/usr/bin/php /home/USER/smartsaints/artisan schedule:run >/dev/null 2>&1

    # Queue worker (database driver), process jobs then exit, re-run each minute
    * * * * * /opt/alt/php84/usr/bin/php /home/USER/smartsaints/artisan queue:work --stop-when-empty --max-time=55 >/dev/null 2>&1
    ```

---

## 2. Go-live checklist (admin, in the browser)

After the site loads, log in as the admin and:

1. **/admin/settings** → set the **USD→NGN rate** + buffer, default markup, and
   the max-price buffer. (Baseline defaults are pre-seeded, confirm them.)
2. **/admin/settings** → paste the **live provider keys** (SMSPool / Get A Text /
   Daisy / Hero) and **gateway keys** (TransactPay ×3, NOWPayments ×2). Use
   **Test connection** for TransactPay and NOWPayments before relying on them.
3. Register each **Webhook URL** (shown on the Settings page) in that provider's
   / gateway's own dashboard, both sandbox and production are separate
   registrations, or nothing auto-credits.
4. Sync the real catalogue, then map + activate + price services:

   ```bash
   /opt/alt/php84/usr/bin/php artisan providers:sync smspool   # per provider you enabled
   ```

   Then **/admin/services** → activate the rows you want to sell and set markup.
5. Do **one** deliberate, cheap live check per SMS provider (they have no
   sandbox, every call spends real money). TransactPay/NOWPayments have
   sandboxes, test those freely first.

---

## 3. Subsequent deploys

```bash
git pull origin main
/opt/alt/php84/usr/bin/php artisan optimize:clear
/opt/alt/php84/usr/bin/php artisan config:cache
/opt/alt/php84/usr/bin/php artisan migrate --force
# if assets changed: re-copy public/build to the docroot and chmod -R 755 it
```

---

## Guardrails (do not skip)

- **`APP_DEBUG=false` in production** — a stack trace leaks the real provider
  names the storefront masks.
- **Never `db:seed` on production** — seeders create demo users, fake catalogue,
  and a funded test account.
- **Never commit `.env` or `*.sqlite`** — already covered by `.gitignore`.
- **Live SMS keys have no sandbox** — every real rent spends money. Build/test
  against `FakeSmsProvider` (`PROVIDERS_FAKE=true`) locally, and use
  `php artisan deposit:simulate <email> <ngn>` to rehearse funding with no spend.
