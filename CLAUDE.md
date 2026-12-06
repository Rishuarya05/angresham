# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

AngResham is a premium saree e-commerce site built with **plain PHP 8.x + MySQL (PDO) + vanilla HTML/CSS/JS**. Despite the "Ang" in the name, there is **no Angular, no framework, no build step, no Composer, no npm**. It is served directly from a XAMPP web root and edited files take effect on the next request.

## Running & common tasks

There is nothing to build or compile. Development happens against a running XAMPP stack.

- **Run the app:** start Apache + MySQL, then open `http://localhost/<folder>/` (this copy: `http://localhost/Angresham-main/`).
- **Import the database (required before first run):**
  ```bash
  "C:\xampp\mysql\bin\mysql.exe" -u root < database/angresham.sql
  "C:\xampp\mysql\bin\mysql.exe" -u root angresham_db < database/sample-data.sql   # optional demo catalogue
  ```
- **Photo demo catalogue (preferred):** `"C:\xampp\php\php.exe" database/seed-demo.php` adds 24 demo sarees (SKUs `DEMO-001`…`DEMO-024`), each showing a real photo from `assets/images/sarees/`, and gives empty categories a photo; re-running is safe and refreshes existing demo sarees' details/photos (stock untouched). `… seed-demo.php --remove` deletes them again (keeps any that real orders reference; photo files stay).
- **DB credentials** live in `config/db.php` (default: host `127.0.0.1`, db `angresham_db`, user `root`, empty password); real values go in the untracked `config/db.local.php`. Likewise `mail-config`, `razorpay-config` and `shiprocket-config` merge an optional `config/<name>.local.php`. The GitHub repo is **public** — never commit real secrets, logs or uploads (see `.gitignore`). There is no migration runner: `database/angresham.sql` is the full schema for fresh installs, and `database/migrations/` holds dated, re-runnable `.sql` files to apply to an existing database (run them with `mysql.exe` in date order).
- **Syntax-check a file before considering it done:** `"C:\xampp\php\php.exe" -l path/to/file.php` (no test suite or linter exists).
- **Admin panel:** `/admin/` → login `admin@angresham.com` / `admin123`.

## How a page is structured

Every entry point is a standalone `.php` file reached by its real path (e.g. `products/product-details.php`) — there is **no router**. The universal pattern:

1. `require_once __DIR__ . '/../config/config.php';` — this is the single bootstrap. It starts the session, defines `ROOT_PATH` and `BASE_URL`, and pulls in `config/db.php` (creating the global `$pdo`) and `includes/functions.php`. Always include it first.
2. Query data via `db()` (the shared PDO). Use `fetch_products()` / `product_select_base()` for product lists rather than hand-writing the image-join.
3. For a full HTML page: set `$page_title`, `$page_css` (array of URLs), `$page_js`, `$active_nav`, `$header_search`, then `require includes/header.php` … markup … `require includes/footer.php`. Render a product tile by `include`-ing `includes/product-card.php` with a `$p` row in scope.
4. For an AJAX/action endpoint: do the work and end with `json_out([...])`; never emit HTML.

**Never hardcode URLs or paths.** `BASE_URL` is auto-derived from the document root (so renaming the `AngResham/` folder needs zero changes). Always build links with `url($path)` and asset links with `asset($path)`, and escape all output with `e($value)`. Money is formatted with `money($amount)`.

## Two separate auth realms

Storefront users and admins are completely independent sessions — do not conflate them.

- **Storefront:** `$_SESSION['user_id']`; helpers `is_logged_in()`, `current_user()`, guard `require_login()`. Users table. Customers log in with **email + password** (no OTP). Sign-up logs the customer in immediately; confirming the email is **optional** (nudge + resend on the profile page) — never block login on confirmation, or customers get locked out whenever an email is delayed or lands in spam. The one exception: if the email only belongs to earlier **guest** orders (row with no password), sign-up sends a link carrying the new password hash in the token payload, and the password is applied only when that link is opened, so nobody can see someone else's past orders by typing their email. Link tokens live in `user_tokens` (only SHA-256 hashes stored); helpers are in `includes/account.php` (`create_user_token`, `find_user_token`, `login_user`, `safe_next`, `send_*_email`). Guest checkout never writes to an account that has a password — `find_or_create_user()` throws `AccountExistsException` and checkout asks them to log in.
- **Email:** everything goes through `send_mail()` in `includes/mailer.php` (Gmail SMTP from `config/mail-config.php`). While that file has no credentials, mail is written to `logs/mail.log`; in development account links are also shown on screen via `dev_link_notice()`.
- **Admin:** `$_SESSION['admin_id']`; helpers `is_admin()`, `current_admin()`, guard `require_admin()`. `admin_users` table. Admins can also sign in from the store's `profile/login.php` with their admin email + password (setting `admin_store_login`, switch in Settings → My account); both login pages share `login_admin()` and the per-IP lockout helpers in `includes/auth.php`. **One-time setup (owner's explicit choice, no password check):** until it has been used once, the footer's "AngResham" links to `admin/setup.php`, where anyone can set the admin email + password and is signed in; it then closes for good (`admin_setup_open()` / setting `admin_setup_done`, claimed atomically) and turns `admin_store_login` on. To reopen it, delete the `admin_setup_done` row from `settings`.

Auth helpers/guards are in `includes/auth.php`. **Every admin page is protected by including `includes/admin-header.php`, which calls `require_admin()` for you** and also renders the sidebar/topbar shell (configure it via `$admin_title`, `$admin_active`, etc., then close with `includes/admin-footer.php`).

Admin conventions:
- Icons: `aico('name', $size)` from `includes/admin-ui.php` (loaded by `auth.php`) — no emoji icons.
- After a POST, set `$_SESSION['admin_flash'] = ['ok'|'bad'|'warn', 'message']` and `redirect()`; the header shows it once.
- Every mutating admin form/endpoint checks `verify_csrf()`; `AGAdmin.post()` in `admin.js` adds the token from `<meta name="csrf">` automatically.
- Order status changes go through `admin_change_order_status()` (`includes/admin-orders.php`): cancelled/refunded/returned are final, unpaid online orders can't ship, stock is only put back if `order_holds_stock()`, delivered COD ⇒ paid.
- Keep product status in step with stock via `stock_status_for()`; add/edit share `admin/products/_lib.php` + `_form.php`.
- Payment/shipping switches are real: checkout uses `online_payment_enabled()` / `cod_enabled()`, shipments use `sr_active()`.
- Admin-entered links (banners) render through `link_href()`. The homepage offer band shows the newest live promo code — never hardcode codes.
- Admins can preview draft/hidden products on the product page (customers get 404).
- Findability: every admin page can set `$admin_help = [[icon, html], …]` for its "What you can do here" strip. New pages/actions belong in the search palette (`$cmdItems` in `includes/admin-header.php`: Go to / Actions / How do I…); live record search is `admin/search.php`. The only keyboard shortcuts are Ctrl K or / (search) and Esc; the help strip starts folded and the Help dialog lists everyday tasks.
- Confirmations use `data-confirm="…"` on a button, link or form (styled dialog in `admin.js`, also `AGAdmin.confirm()`); don't use the browser's `confirm()`.
- Phones: every `table.data` turns into cards under 640px (`initTableCards()` in `admin.js` labels cells from the `<th>` text; first cell = card title, an unlabelled / Actions / Next step column = footer). Add class `no-cards` to keep a table as a table. Phone rules live at the end of `admin.css`.

Automation (`includes/automation.php`, loaded by `config.php`; switches in Admin → Settings → Automation):
- Event hooks — always use these instead of writing order/shipment rows directly: `finalize_paid_order()` (verify-payment **and** the Razorpay webhook; idempotent), `on_order_placed()`, `apply_shipment_status()` (manual form, Shiprocket webhook, tracking sync, bulk, CSV import), `mark_order_refunded()`, `low_stock_check_order()`.
- Scheduled jobs run via `run_automations()` (≤ every 10 min, file-locked): unpaid-order release + payment reminder, assume-delivered (off by default), tracking sync, review requests, bag reminders, morning summary. Triggered by the `cron/tick.php` heartbeat (sendBeacon from store/admin footers) or `cron/run.php` (CLI / `?key=`).
- Everything is written to `activity_log` via `log_activity()`; `activity_done()` makes reminders send once. Order History on the order page reads it.
- Bulk tools: `admin/orders/bulk.php|print.php|export.php`, `admin/products/bulk.php|export.php|import.php`, `admin/shipments/bulk.php|import-awb.php`; list pages tick rows with `<input class="bulk-check" form="…">` inside a `[data-bulk]` block (JS in `admin.js`).
- `set_setting()` updates the per-request cache, so a read after a write in the same request is fresh.

## Cart / wishlist: guest vs. logged-in (the central duality)

This split runs through the whole app and is easy to get wrong:

- **Guests** keep cart & wishlist in `localStorage` (`ag_cart`, `ag_wishlist` keys, managed in `assets/js/main.js`). Server action endpoints like `cart/add-cart.php` short-circuit with `{success:true, guest:true}` and persist nothing.
- **Logged-in users** persist to the `cart` / `wishlist` DB tables; counts are rendered server-side into `<body data-cart-count>`.
- **Logged-in pages mirror the account into the browser:** `includes/header.php` emits `data-mirror-cart` / `data-mirror-wish` (from `account_mirror()`), and `main.js` overwrites `ag_cart` / `ag_wishlist` with them on every page load (and wipes them after logout). So badges, hearts and "Added" states always match the DB.
- **At login**, `profile/profile.js` posts the guest's `ag_cart` / `ag_wishlist` and `merge_guest_into_account()` folds them into the DB (capped at stock).
- At **checkout**, a guest's cart JSON is POSTed as the `items` field and parsed by `parse_guest_cart()`. `find_or_create_user()` then creates a lightweight account keyed on the phone number, so a guest order automatically links up when that person later logs in with the same number.

## Pricing & orders are server-authoritative

**Client-supplied totals are never trusted.** `compute_cart([product_id => qty])` in `includes/functions.php` is the one source of truth for money: it re-fetches products, caps quantities at live stock (out-of-stock lines contribute 0), and returns subtotal/discount/payable/shipping/total. Shipping is free above the `free_shipping_above` setting. Any code that shows or charges a price must go through `compute_cart()`, not sum the client's numbers.

`checkout/place-order.php` is the heart of ordering: it validates input, recomputes the cart, then in a **single DB transaction** inserts the user/address/order/order_items/payment rows and (for COD) decrements stock. COD orders are `confirmed` and reserve stock immediately; Razorpay orders stay `pending`/`unpaid` and only reserve stock on successful `payment/verify-payment.php`.

- **Promo codes:** a code applied via `checkout/apply-coupon.php` lives in `$_SESSION['coupon_code']`; wrap totals with `cart_with_coupon(compute_cart(...))` (checkout summary + place-order only — the cart page shows pre-coupon totals). Validation is `coupon_evaluate()`. `used_count` increments only when an order is final (COD placement or verified payment).
- **The saved cart is emptied only when an order is final** (COD in place-order, Razorpay in verify-payment) so a failed payment can be retried.
- **Razorpay is optional:** `razorpay_ready()` is false while `config/razorpay-config.php` has placeholder keys; checkout then hides online payment and place-order rejects it.
- **Order privacy:** only `can_view_order($order)` (logged-in owner, or the browser session that placed it — see `remember_order()`) may see order details/addresses. Track Order needs Order ID **and** phone unless the viewer owns the order.

## Settings & feature config

Site-wide values (shipping charge, free-shipping threshold, WhatsApp number, contact details, etc.) live in the `settings` table, read via `get_setting($key, $default)` (cached per-request) and written via `set_setting()`. Third-party integrations are file-config:

- **Razorpay** — `config/razorpay-config.php`; server flow in `payment/` and `includes/razorpay.php` (create-order → verify signature → webhook → refund). COD works with no keys.
- **Shiprocket** — `config/shiprocket-config.php`; logic in `includes/shiprocket.php` and `shipment/`. Falls back to a "manual mode" record when unconfigured so the order pipeline still completes.

## Conventions to follow

- **CSRF:** state-changing POST endpoints verify with `verify_csrf($_POST['csrf'] ?? '')` and return HTTP **419** on failure (see `checkout/place-order.php`); forms embed the token via `csrf_field()`. Match this when adding new mutating endpoints. (Some older cart/wishlist endpoints predate this and don't check — prefer adding the check to new code.)
- **AJAX contract:** endpoints return JSON `{success: bool, message?, ...}` via `json_out($data, $httpCode)`; the client uses the `sync()` helper in `main.js` (which prefixes `window.AG_BASE`). Product `status` is an enum including `active` and `out_of_stock`.
- **Styling:** `assets/css/main.css` + `components.css` load on every storefront page (admin uses `admin.css`); add page-specific CSS via the `$page_css` array. The theme is cream/soft-pink/maroon/rose-gold with **Cormorant Garamond** (display) + **Jost** (body), loaded in `includes/header.php`. Icons are inline SVG drawn with `currentColor` — no icon font/library. See `docs/ui-redesign-notes.md` for the design system.
- **LUX layer:** `assets/css/lux.css` + `assets/js/lux.js` load on every storefront page (animations, reveals, petals, lightbox — all disabled under `prefers-reduced-motion`; there is deliberately no custom cursor). **Scroll performance rules:** animate only `transform`/`opacity` in anything that runs while scrolling (no `filter: blur` reveals, no `backdrop-filter` on fixed/sticky bars), never change the sticky header's height on scroll (the utility bar lives outside it), and don't run per-frame `requestAnimationFrame` loops while idle. Subpages open with the shared banner: set `$ph_title`, `$ph_accent`, `$ph_eyebrow`, `$ph_sub`, `$ph_crumbs`, … then `include includes/page-hero.php` (`$ph_petals = false` on cart, checkout and order pages). The welcome curtain (`.lx-intro`) only plays when a visit starts on the homepage; there is no top scroll bar and no back-to-top button (the bottom-right corner belongs to the Install app button).
- **COUTURE layer:** `assets/css/couture.css` + `assets/js/couture.js` load last on every storefront page (editorial type, two-row desktop header with mega menu in `includes/navbar.php`, editorial product cards, homepage chapters, newsletter band + richer footer in `includes/footer.php`). Motion hooks: add `data-split-reveal` to a heading (words rise), `data-curtain` to an image block (curtain unveil — revealed by a scroll position check in `couture.js`, because Chrome's IntersectionObserver never reports a fully clip-path'd element as visible), `data-inview` for custom `.cx-in` choreography, `data-tilt` for pointer tilt. Newsletter sign-ups go to `newsletter_subscribers` via `newsletter/subscribe.php` (admin list + CSV in `admin/subscribers/`); footer social icons appear only for URLs set in Settings.
- **MOBILE layer:** `assets/css/mobile.css` loads after couture.css on every storefront page; every rule sits in a `max-width` query so desktop is untouched. Phone-only polish goes here (compact product cards with a round bag button, slim filter chips, shorter page banners, cart sticky checkout bar `#cartBar`, homepage bridal photos as a swipe row, 16px form fields so iPhone doesn't zoom). Pages with a bottom buy bar reserve its room with body padding, never with padding inside the page (that left big empty gaps). The "Phone fit" block at the end of mobile.css keeps phones tidy: the product page column is `minmax(0, 1fr)` (a wide row used to push the page sideways), the product photo is capped at 53svh so name + price show above the buy bar, buy-bar labels shrink on 320–389px screens instead of clipping, the homepage hero is compact so categories peek in, and the Install app label folds into a round icon after 5 s. Check phone layouts at 320 / 360 / 390 / 412 px in iframes — headless Chrome won't render a window narrower than ~500 px.
- **Installable app (PWA):** `manifest.php` + `sw.js` (root; network-only for pages so prices/cart are never stale, stale-while-revalidate for `/assets/` files, `offline.html` when there is no internet; served with `no-cache` via `.htaccess`). `assets/js/install.js` registers it and drives the floating **Install app** button (`includes/install-button.php`, styles at the end of `components.css`): Chrome/Edge/Android use the browser prompt, iPhone/iPad get a Share → Add to Home Screen guide; always on screen in the browser (no ×), hidden only inside the installed app; it sits above the cart / checkout / product buy bars. Bump `VERSION` in `sw.js` when changing what it caches. Needs HTTPS on the live site.
- **Emails:** every form where someone gives us an email (sign-up, account email change, checkout, newsletter, notify-me, contact, admin setup / admin email change) validates with `email_problem()` (`includes/functions.php`): strict format, misspelt popular providers ("gamail.com" → "did you mean …@gmail.com?" — typo domains often really exist, so DNS alone can't catch them) and domains with no DNS records. Login and forgot-password stay lenient so older accounts are never locked out; on edit pages the check runs only when the email actually changes.
- **No zoom (owner's choice):** viewport `maximum-scale=1, user-scalable=no`, `html { touch-action: manipulation }` (main.css + admin.css) and `assets/js/no-zoom.js` (iPhone pinch, Ctrl/⌘ + wheel / ± / 0) on every storefront page, admin pages, admin login/setup and invoices. The product photo zoom has its own code and still works.
- **WhatsApp:** use `wa_help_link()` for help buttons; while the `whatsapp_number` setting is the 9999999999 placeholder (`whatsapp_configured()` false) WhatsApp UI is hidden and links fall back to the Contact page.
- **Reviews** (`includes/reviews.php`, `product_reviews`): only customers with a delivered order containing the product can review; every new/edited review is `pending` until approved in `admin/reviews/`. `product_rating()` returns real averages (count 0 ⇒ show no stars). Never reintroduce generated ratings.
- **Order buttons:** `invoice_available($order)` / `order_trackable($order)` (in `includes/automation.php`) decide when Invoice and Track Order show — never for an order that was called off (`order_called_off()`: cancelled, or refunded without a delivery). Newsletter letters are written and sent from `admin/subscribers/` (test to yourself first; each letter has the subscriber's one-click unsubscribe link).
- **Returns** go through `refund_requests` (customer form on `orders/order-details.php` within `return_window_days()`, admin decisions in `admin/returns/`). **Invoices**: `orders/invoice.php` (owner or admin). **Back-in-stock**: `stock_alerts` + `send_stock_alerts($productId)` — call it after anything that raises stock.
- **Listing pages** load `PRODUCTS_PER_PAGE` at a time (`fetch_products(..., $limit, $offset)`, `count_products()`); `products/filter-products.php?page=N` returns cards to append.
- **assets/js/commerce.js** (all storefront pages): mini-cart drawer, quick view, recently viewed (`ag_viewed`), header search suggestions (`search/suggest.php`).
- **SEO**: `includes/header.php` emits canonical/OG/Twitter tags; pages may set `$page_image`, `$page_type`, `$page_jsonld`, `$page_noindex`. `robots.txt`/`sitemap.xml`/unknown URLs are rewritten to `robots.php`/`sitemap.php`/`404.php` by relative rules in `.htaccess`. Use `includes/not-found.php` (set `$nf_title`, `$nf_message`) for 404s.
- **Schema changes** go in both `database/angresham.sql` and a dated, re-runnable file in `database/migrations/`.
- **Product images:** always resolve display URLs through `image_url($path, $fallbackName, $seed)`, which yields an SVG placeholder (`assets/images/placeholder.php`) when no image is set. Uploads are handled by `save_product_images()` into `assets/uploads/products`. Orders store the photo as a site-relative path (`compute_cart()` item `image_path`); `image_rel_path()` normalises older rows that saved a display URL.

## Environments, security & going live

- `config/environment.php` (`mode => auto`): localhost / `*.test` / CLI = development (errors on screen); any other host = production → `APP_ENV`/`APP_DEBUG` constants, errors hidden and logged to `logs/php-errors.log`, http→https redirect (`force_https`), HSTS, secure session cookie (`AGSESSID`, HttpOnly, SameSite=Lax), security headers, friendly fatal-error page. Use `APP_HTTPS` (proxy-aware) rather than `$_SERVER['HTTPS']`.
- `.htaccess` blocks `config/ includes/ database/ logs/ docs/`, dotfiles (except `.well-known`) and `_*.php` partials; `assets/uploads/.htaccess` forbids script execution. Never link to a file inside those folders.
- Storefront AJAX: `includes/header.php` adds the CSRF token to every same-site POST as `X-CSRF-Token`; endpoints check `verify_csrf_request()` (form field or header). The Shiprocket webhook requires its `shiprocket_webhook_token` (shown in Settings → Shipping).
- Business identity for legal pages comes from `business_info()` (Settings → Website → Business & legal details). Legal pages: privacy, terms, cancellation & returns, shipping, contact, about, FAQ.
- Photos are compressed twice: in the admin's browser before upload (`admin.js`, preset in `window.AG_IMG`; single inputs opt in with `data-compress="<max px>"`) and on the server by `optimize_uploaded_image()` (upright, resized, WebP, EXIF/GPS stripped, memory-guarded; needs GD). Presets: `image_presets()` / setting `image_compression` (Settings → Website → Photo compression); category photos are capped at `PHOTO_MAX_CATEGORY`, banners at `PHOTO_MAX_BANNER`. `recompress_existing_uploads()` (Launch checklist → Compress older photos) converts old JPG/PNG uploads and re-points every reference. `asset()` / `with_version()` add `?v=<mtime>` to CSS/JS for long caching.
- **Admin → Launch checklist** (`admin/settings/launch.php`) checks every go-live item and offers demo removal, test-order deletion, log clearing and a full SQL backup. "Mark the store as live" (setting `store_launched`, `store_launched()`) locks demo removal and test-order deletion, server-side too, so real orders can't be wiped. README §8 has the deployment steps.
