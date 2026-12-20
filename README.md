# AngResham — Premium Saree E-commerce

A premium, mobile-first saree boutique built with **plain PHP + MySQL + vanilla HTML/CSS/JS** (no React, no Tailwind). Includes a full storefront, customer accounts, Razorpay payments, Shiprocket shipping, order tracking, and a complete admin panel.

- **Theme:** cream · soft pink · maroon · rose-gold · beige
- **Type:** Cormorant Garamond (display) + Jost (body)
- **Stack:** PHP 8.x, MySQL/MariaDB, no build step

---

## 1. Requirements

- XAMPP (Apache + MySQL/MariaDB) or any PHP 8.0+ / MySQL 5.7+ environment
- PHP extensions: `pdo_mysql`, `curl`, `mbstring`, `fileinfo`

## 2. Setup

1. **Place the project** in your web root, e.g. `C:\xampp\htdocs\AngResham`.
2. **Start** Apache and MySQL (XAMPP Control Panel).
3. **Import the database** (phpMyAdmin → Import, or CLI):
   ```bash
   mysql -u root < database/angresham.sql
   mysql -u root angresham_db < database/sample-data.sql   # optional demo catalogue
   ```
4. **Check DB credentials** in `config/db.php` (host `127.0.0.1`, db `angresham_db`; on the live server use the database user your hosting creates).
5. Visit **http://localhost/AngResham/**

> `BASE_URL` is auto-detected from the folder name. If you rename the folder, no code changes are needed.

## 3. Admin Panel

- URL: **/admin/** → **/admin/login.php**
- No admin account ships with the database. Open `/admin/` on a new install: it leads to the one-time setup page where you choose the admin email + password (on a live server it first asks for the code written to `logs/admin-setup-code.log`, which only someone with access to the hosting files can read).

## 4. Payments — Razorpay

Edit `config/razorpay-config.php`:
```php
'key_id'         => 'rzp_test_xxxxx',   // safe for frontend
'key_secret'     => 'xxxxx',            // SERVER ONLY — never exposed
'webhook_secret' => 'xxxxx',
```
- Endpoints: `payment/create-razorpay-order.php`, `payment/verify-payment.php`, `payment/razorpay-webhook.php`, `payment/refund.php`
- Webhook URL to register in Razorpay: `https://yourdomain/AngResham/payment/razorpay-webhook.php`
- Use **test keys first**. COD works without any keys.

## 5. Shipping — Shiprocket

Edit `config/shiprocket-config.php` (email, password, `pickup_location`, `pickup_pincode`).
- Endpoints: `shipment/create-shipment.php`, `shipment/check-serviceability.php`, `shipment/track-shipment.php`, `shipment/cancel-shipment.php`, `shipment/shiprocket-webhook.php`
- Webhook URL: `https://yourdomain/AngResham/shipment/shiprocket-webhook.php`
- Until configured, shipments are recorded in **manual mode** so the order pipeline still works.

## 6. Project Structure

```
config/      db + razorpay + shiprocket config
includes/    header, footer, navbar, product-card, cart-item, functions, auth, razorpay, shiprocket, admin layout
assets/      css (main, home, admin) · js (main, cart, search, wishlist, checkout, profile, admin) · images · uploads
home/ products/ search/ wishlist/ cart/ checkout/ payment/ shipment/ orders/ profile/ legal/
admin/       dashboard, products, categories, orders, payments, shipments, customers, banners, settings
database/    angresham.sql, sample-data.sql
```

## 7. Notes

- **Guests** use `localStorage` for cart/wishlist; **logged-in** users persist to the DB.
- Checkout creates a lightweight account from the buyer's phone, so guest orders link automatically when they log in with the same number.
- Customer accounts use **email + password**. Sign-up logs the customer in straight away (confirming the email is optional), and forgotten passwords are reset from an emailed link (`profile/register.php`, `login.php`, `verify-email.php`, `forgot-password.php`, `reset-password.php`). Emails go through Gmail SMTP configured in `config/mail-config.php`; until delivery is switched on they are written to `logs/mail.log`, and in development the links are also shown on screen.
- Order/cart totals are always recomputed **server-side** — client values are never trusted.
- Product photos: the bundled `assets/images/placeholder.php` generates elegant SVG placeholders so the store looks complete before you upload real images via the admin.

## 8. Going live

The admin panel has a **Launch checklist** (sidebar → Store → Launch checklist) that checks every item
below live, explains how to fix each one, and has buttons to remove demo sarees, delete test orders,
clear logs and **download a database backup**. Open it on your computer now and again on the live site.

### What the site does on its own
- `config/environment.php` (`mode => auto`) switches to **production** on any real domain:
  errors are hidden from visitors (and logged to `logs/php-errors.log`), every `http://` visit is
  redirected to `https://`, cookies become secure-only, and security headers are sent.
- `.htaccess` blocks `config/`, `includes/`, `database/`, `logs/`, `docs/`, hidden files and `_partials.php`;
  `assets/uploads/.htaccess` stops anything uploaded from running as code.
- Uploaded photos are resized and their GPS / camera data removed (needs PHP's GD extension — on by default on most hosts).

### Steps
1. **Hosting & domain** — PHP 8.1+ (extensions: pdo_mysql, curl, mbstring, fileinfo, gd), MySQL 5.7+/MariaDB,
   and the free SSL certificate switched on (AutoSSL / Let's Encrypt).
2. **Database** — in the hosting panel create a database + user with a long random password.
   Import a backup from the Launch checklist (or `database/angresham.sql` for an empty store).
   **Never import `database/angresham.sql` into a store that has data — it deletes every table first.**
   After uploading newer files, open the admin panel and press **Update database** when it asks (Launch checklist).
3. **Upload the files** — everything in this folder **except** `.claude/`, `.vscode/` and `docs/`.
   Make sure `logs/` and `assets/uploads/` are writable.
   **Later updates:** replace only the changed code files and never empty the website folder first. The photos
   (`assets/uploads/`), passwords (`config/*.local.php`) and logs exist only on the server, not on GitHub.
   As a safety net the live site keeps a copy of every uploaded photo in `angresham-uploads`, next to `public_html`,
   and puts missing photos back by itself (Launch checklist → *Photos are safe during updates*). Don't delete that folder.
4. **Secrets go in `*.local.php` files** (server only — `.gitignore` keeps them out of git, `.htaccess` keeps them off the web). Each one only needs the values you change:
   - `config/db.local.php` — `<?php $DB_NAME = '…'; $DB_USER = '…'; $DB_PASS = '…';` (hosting database).
   - Email: easiest in **Admin → Settings → Email** (Gmail + 16-letter App Password, checked with Gmail before saving, plus a test email). `config/mail-config.local.php` also works.
   - `config/razorpay-config.local.php` — `<?php return ['key_id' => 'rzp_live_…', 'key_secret' => '…', 'webhook_secret' => '…'];`
   - `config/shiprocket-config.local.php` — optional; manual shipping works without it.
   Never put real keys in the main `config/*.php` files — the repository is public.
5. **Admin → Settings** — fill in Website → *Business & legal details* (registered name, address, phone,
   grievance officer, city), support email, WhatsApp, the **website address** (fills itself in when you first open
   the admin panel on the real domain) and, if GST-registered, GSTIN + usual HSN code + GST rate (ask your CA).
6. **Webhooks**
   - Razorpay → `https://your-domain/payment/razorpay-webhook.php` (payment.authorized, payment.captured, payment.failed, order.paid, refund.processed),
     and Razorpay → Settings → Payment capture → **Automatic**.
   - Shiprocket → `https://your-domain/shipment/courier-update.php` with the `x-api-key` shown in Settings → Shipping
     (Shiprocket refuses addresses that contain its own name).
7. **Scheduler** — add a cron job every 15 minutes: `php /path/to/site/cron/run.php`
   (or an online cron service calling the keyed URL shown in Admin → Automation).
8. **Clean up & test** — remove demo sarees, delete test orders, clear logs; then place one real COD order
   and one real online order yourself, check the emails arrive, and cancel them.
9. **Google** — submit `https://your-domain/sitemap.xml` in Google Search Console.
10. **Backups** — download one from the Launch checklist weekly and turn on your host's automatic backups.
    It holds the database only; download the `assets/uploads` folder from the File Manager now and then too.
