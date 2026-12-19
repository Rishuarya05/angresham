<?php
/**
 * AngResham — Customer accounts (email + password) and transactional emails.
 * Links (verify / reset / change email) are single-use, expire, and only their SHA-256 hash is stored.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

/** Thrown by find_or_create_user() when a guest checkout matches a registered account. */
class AccountExistsException extends RuntimeException {}

const PASSWORD_MIN = 8;

function password_problem(string $pw): ?string {
    if (strlen($pw) < PASSWORD_MIN) { return 'Use at least ' . PASSWORD_MIN . ' characters for your password.'; }
    if (strlen($pw) > 200)          { return 'That password is too long.'; }
    return null;
}

function normalize_email(string $email): string {
    return strtolower(trim($email));
}

function user_by_email(string $email): ?array {
    $stmt = db()->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([normalize_email($email)]);
    return $stmt->fetch() ?: null;
}

/* ---------------------------------------------------------------------------
 * Single-use links
 * ------------------------------------------------------------------------- */

function create_user_token(int $userId, string $purpose, int $ttlMinutes, ?string $payload = null): string {
    // Only the newest link of each kind works.
    db()->prepare("UPDATE user_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL")
        ->execute([$userId, $purpose]);
    $raw = bin2hex(random_bytes(32));
    db()->prepare(
        "INSERT INTO user_tokens (user_id, purpose, token_hash, payload, expires_at)
         VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))"
    )->execute([$userId, $purpose, hash('sha256', $raw), $payload, $ttlMinutes]);
    return $raw;
}

/** A valid (unused, unexpired) token row, or null. */
function find_user_token(string $raw, string $purpose): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $raw)) { return null; }
    $stmt = db()->prepare(
        "SELECT * FROM user_tokens
          WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1"
    );
    $stmt->execute([hash('sha256', $raw), $purpose]);
    return $stmt->fetch() ?: null;
}

function use_user_token(int $tokenId): void {
    db()->prepare("UPDATE user_tokens SET used_at = NOW() WHERE id = ?")->execute([$tokenId]);
}

/** True if a link of this kind was issued to the user in the last $seconds (resend cooldown). */
function token_recently_sent(int $userId, string $purpose, int $seconds = 60): bool {
    $stmt = db()->prepare(
        "SELECT 1 FROM user_tokens WHERE user_id = ? AND purpose = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND) LIMIT 1"
    );
    $stmt->execute([$userId, $purpose, $seconds]);
    return (bool)$stmt->fetchColumn();
}

/* ---------------------------------------------------------------------------
 * Login throttling, kept on the server (clearing cookies doesn't reset it), per 15 minutes:
 * 5 misses for one email from one connection, 40 from one connection, 30 for one email from anywhere.
 * ------------------------------------------------------------------------- */

function login_locked(string $email): int {
    $k = normalize_email($email);
    return max(
        rate_limit_wait('login', $k . '|' . client_ip(), 5, 900),
        rate_limit_wait('login-ip', client_ip(), 40, 900),
        rate_limit_wait('login-email', $k, 30, 900)
    );
}

function login_failed(string $email): void {
    $k = normalize_email($email);
    rate_limit_hit('login', $k . '|' . client_ip(), 5, 900);
    rate_limit_hit('login-ip', client_ip(), 40, 900);
    rate_limit_hit('login-email', $k, 30, 900);
    usleep(400000); // slow down guessing
}

function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    // Read the hash fresh (it may have just been rehashed / set) so this session's stamp matches it.
    $h = db()->prepare("SELECT password_hash FROM users WHERE id = ?");
    $h->execute([(int)$user['id']]);
    $_SESSION['user_mark'] = user_session_mark($h->fetchColumn() ?: null);
    if (!empty($user['email'])) { rate_limit_clear('login', normalize_email((string)$user['email']) . '|' . client_ip()); }
    db()->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$user['id']]);
}

/** Only allow redirects back into this site after login. */
function safe_next(string $next, string $default = 'profile/'): string {
    $next = trim($next);
    // Only plain in-site paths: no scheme, no control characters (a TAB in "/\t/evil.com" is dropped
    // by browsers and becomes "//evil.com"), no backslashes, and never a "//" start once tidied.
    if ($next === '' || preg_match('/[\x00-\x20\x7F\\\\]|%(?:[01][0-9a-f]|7f|5c)/i', $next)
        || !preg_match('#^[A-Za-z0-9/_\-.~?=&%\#+]+$#', $next)
        || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $next)) {
        return $default;
    }
    $next = ltrim($next, '/');
    if ($next === '' || preg_match('#^[^?]*//#', rawurldecode($next))) {
        return $default;
    }
    return $next;
}

/* ---------------------------------------------------------------------------
 * Account emails — each returns ['sent' => bool, 'link' => string]
 * ------------------------------------------------------------------------- */

/**
 * Email-confirmation link. $pendingHash is used only when someone claims an earlier guest record:
 * their new password hash rides in the token and is applied when the link is opened, so nobody can
 * log in to (and see) that guest's past orders without proving they own the inbox.
 */
function send_verification_email(array $user, ?string $pendingHash = null): array {
    $raw  = create_user_token((int)$user['id'], 'verify_email', 48 * 60, $pendingHash);
    $link = abs_url('profile/verify-email.php?token=' . $raw);
    $html = mail_layout(
        'Confirm your email',
        '<p>Hello ' . e($user['full_name'] ?: 'there') . ',</p><p>Welcome to AngResham. Please confirm this email address to activate your account. The link is valid for 48 hours.</p>',
        'Confirm my email', $link
    );
    return ['sent' => send_mail($user['email'], (string)$user['full_name'], 'Confirm your AngResham account', $html), 'link' => $link];
}

function send_password_reset_email(array $user): array {
    $raw  = create_user_token((int)$user['id'], 'reset_password', 60);
    $link = abs_url('profile/reset-password.php?token=' . $raw);
    $html = mail_layout(
        'Reset your password',
        '<p>Hello ' . e($user['full_name'] ?: 'there') . ',</p><p>We received a request to reset your AngResham password. This link works once and expires in 60 minutes.</p><p style="color:#8A6E72;font-size:13px;">If you didn\'t ask for this, you can ignore this email — your password stays the same.</p>',
        'Choose a new password', $link
    );
    return ['sent' => send_mail($user['email'], (string)$user['full_name'], 'Reset your AngResham password', $html), 'link' => $link];
}

function send_email_change_email(array $user, string $newEmail): array {
    $raw  = create_user_token((int)$user['id'], 'change_email', 24 * 60, normalize_email($newEmail));
    $link = abs_url('profile/verify-email.php?change=1&token=' . $raw);
    $html = mail_layout(
        'Confirm your new email',
        '<p>Hello ' . e($user['full_name'] ?: 'there') . ',</p><p>Please confirm that you want to use <b>' . e($newEmail) . '</b> for your AngResham account. Until you confirm, your old email keeps working.</p>',
        'Confirm new email', $link
    );
    return ['sent' => send_mail($newEmail, (string)$user['full_name'], 'Confirm your new email — AngResham', $html), 'link' => $link];
}

/** In development, when email isn't set up, show the link that would have been emailed. */
function dev_link_notice(array $res, string $what = 'link'): string {
    if (!empty($res['sent']) || !app_debug() || empty($res['link'])) { return ''; }
    return '<div class="dev-link"><b>Developer mode:</b> email sending isn\'t set up yet, so here is the ' . e($what)
         . ' that would have been emailed:<br><a href="' . e($res['link']) . '">' . e($res['link']) . '</a></div>';
}

/* ---------------------------------------------------------------------------
 * Back-in-stock alerts — call after anything that can raise stock
 * ------------------------------------------------------------------------- */

function send_stock_alerts(int $productId): int {
    try {
        $p = db()->prepare("SELECT id, name, selling_price, stock_quantity, status FROM products WHERE id = ?");
        $p->execute([$productId]);
        $prod = $p->fetch();
        if (!$prod || (int)$prod['stock_quantity'] <= 0 || $prod['status'] !== 'active') { return 0; }

        $a = db()->prepare("SELECT id, email FROM stock_alerts WHERE product_id = ? AND notified_at IS NULL LIMIT 200");
        $a->execute([$productId]);
        $rows = $a->fetchAll();
        if (!$rows) { return 0; }

        $link = abs_url(product_path($productId));
        $html = mail_layout('It\'s back in stock',
            '<p>Good news — <b>' . e($prod['name']) . '</b> is available again at ' . e(money($prod['selling_price'])) . '.</p><p>Popular sarees sell out quickly, so we wanted you to hear first.</p>',
            'Shop it now', $link);
        $mark = db()->prepare("UPDATE stock_alerts SET notified_at = NOW() WHERE id = ?");
        foreach ($rows as $r) {
            send_mail($r['email'], '', $prod['name'] . ' is back in stock — AngResham', $html);
            $mark->execute([$r['id']]); // one alert per sign-up, even if delivery is not set up yet (it is logged)
        }
        return count($rows);
    } catch (Throwable $e) {
        mail_log('Stock alert error for product #' . $productId . ': ' . $e->getMessage());
        return 0;
    }
}

/** Short status update to the customer (shipped / delivered / cancelled / return decisions). */
function send_order_status_email(int $orderId, string $headline, string $messageHtml): void {
    try {
        $s = db()->prepare("SELECT o.order_number, u.full_name, u.email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = ?");
        $s->execute([$orderId]);
        $o = $s->fetch();
        if (!$o || empty($o['email'])) { return; }
        $html = mail_layout($headline, '<p>Hello ' . e($o['full_name']) . ',</p>' . $messageHtml . '<p style="color:#8A6E72;font-size:13px;">Order ' . e($o['order_number']) . '</p>',
            'View my order', abs_url('orders/track-order.php?order=' . rawurlencode($o['order_number'])));
        send_mail($o['email'], (string)$o['full_name'], $headline . ' — order ' . $o['order_number'], $html);
    } catch (Throwable $e) {
        mail_log('Status email error for order #' . $orderId . ': ' . $e->getMessage());
    }
}

/* ---------------------------------------------------------------------------
 * Order emails (never block checkout)
 * ------------------------------------------------------------------------- */

function send_order_emails(int $orderId): void {
    try {
        $stmt = db()->prepare(
            "SELECT o.*, u.full_name AS customer_name, u.email AS customer_email,
                    a.full_name AS ship_name, a.phone AS ship_phone, a.address_line1, a.city, a.state, a.pincode,
                    (SELECT payment_gateway FROM payments p WHERE p.order_id = o.id ORDER BY p.id DESC LIMIT 1) AS gateway
               FROM orders o JOIN users u ON u.id = o.user_id LEFT JOIN addresses a ON a.id = o.address_id
              WHERE o.id = ? LIMIT 1"
        );
        $stmt->execute([$orderId]);
        $o = $stmt->fetch();
        if (!$o) { return; }
        $it = db()->prepare("SELECT product_name, quantity, total_price FROM order_items WHERE order_id = ?");
        $it->execute([$orderId]);
        $rows = '';
        foreach ($it->fetchAll() as $i) {
            $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #ECDFCD;">' . e($i['product_name']) . ' × ' . (int)$i['quantity'] . '</td>'
                   . '<td style="padding:8px 0;border-bottom:1px solid #ECDFCD;text-align:right;">' . e(money($i['total_price'])) . '</td></tr>';
        }
        $cod   = ($o['gateway'] ?? '') === 'cod';
        $table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:16px 0;">' . $rows
               . '<tr><td style="padding:8px 0;color:#8A6E72;">Shipping</td><td style="padding:8px 0;text-align:right;color:#8A6E72;">' . ((float)$o['shipping_charge'] > 0 ? e(money($o['shipping_charge'])) : 'FREE') . '</td></tr>'
               . '<tr><td style="padding:10px 0;font-weight:bold;color:#6E1124;">' . ($cod ? 'To pay on delivery' : 'Total paid') . '</td><td style="padding:10px 0;text-align:right;font-weight:bold;color:#6E1124;">' . e(money($o['total_amount'])) . '</td></tr></table>';
        $addr  = '<p style="font-size:13.5px;color:#33161C;"><b>Delivering to</b><br>' . e($o['ship_name']) . ' · ' . e($o['ship_phone']) . '<br>'
               . e($o['address_line1']) . '<br>' . e($o['city']) . ', ' . e($o['state']) . ' — ' . e($o['pincode']) . '</p>';

        if (!empty($o['customer_email'])) {
            $html = mail_layout(
                'Thank you for your order',
                '<p>Hello ' . e($o['customer_name']) . ',</p><p>Your order <b>' . e($o['order_number']) . '</b> is confirmed. We\'ll let you know when it ships.</p>' . $table . $addr,
                'Track my order', abs_url('orders/track-order.php?order=' . rawurlencode($o['order_number']))
            );
            send_mail($o['customer_email'], (string)$o['customer_name'], 'Order ' . $o['order_number'] . ' confirmed — AngResham', $html);
        }

        $store = get_setting('support_email', '');
        if ($store !== '' && filter_var($store, FILTER_VALIDATE_EMAIL)) {
            $html = mail_layout('New order ' . $o['order_number'], '<p>' . ($cod ? 'Cash on Delivery' : 'Paid online') . ' · ' . e($o['customer_name']) . '</p>' . $table . $addr,
                'Open in admin', abs_url('admin/orders/order-details.php?id=' . (int)$o['id']));
            send_mail($store, 'AngResham', 'New order ' . $o['order_number'] . ' — ' . money($o['total_amount']), $html);
        }
    } catch (Throwable $e) {
        mail_log('Order email error for order #' . $orderId . ': ' . $e->getMessage());
    }
}
