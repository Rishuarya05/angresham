<?php
/**
 * AngResham — Email helpers.
 *
 * Accounts, password resets and order emails all go through send_mail(), which delivers
 * via Gmail SMTP once config/mail-config.php has a Gmail address + App Password.
 * Until then (or if Gmail refuses a message) the email is written to logs/mail.log, and in
 * development the account links are shown on screen so the flows can still be tested.
 */
if (!defined('ROOT_PATH')) { require_once __DIR__ . '/../config/config.php'; }

/**
 * SMTP settings. Base values come from config/mail-config.php (+ config/mail-config.local.php);
 * a Gmail address + App Password saved in Admin → Settings → Email (settings mail_username /
 * mail_password / mail_from_name) wins when both are filled in, so the owner can set it up
 * without editing files on the server. $cfg['source'] = admin | file | '' (not set up).
 */
function mail_config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require ROOT_PATH . '/config/mail-config.php';
        $cfg['source'] = trim((string)($cfg['username'] ?? '')) !== '' && trim((string)($cfg['password'] ?? '')) !== '' ? 'file' : '';
        $u = trim((string)get_setting('mail_username', ''));
        $p = str_replace(' ', '', (string)get_setting('mail_password', ''));
        if ($u !== '' && $p !== '') {
            $cfg['username']   = $u;
            $cfg['password']   = $p;
            $cfg['from_email'] = $u;          // Gmail sends only as the signed-in address
            $cfg['source']     = 'admin';
            $name = trim((string)get_setting('mail_from_name', ''));
            if ($name !== '') { $cfg['from_name'] = $name; }
        }
    }
    return $cfg;
}

/** True only when a transport exists AND Gmail credentials are filled in. */
function mail_ready(): bool {
    if (!function_exists('mail_transport_available') || !mail_transport_available()) { return false; }
    $c = mail_config();
    return trim((string)($c['username'] ?? '')) !== '' && str_replace(' ', '', (string)($c['password'] ?? '')) !== '';
}

/** Gmail SMTP transport (smtp_send below) needs PHP's OpenSSL extension for the encrypted connection. */
function mail_transport_available(): bool {
    return extension_loaded('openssl');
}

/**
 * Open an SMTP session, sign in, run $then($step) and close.
 * Gmail: implicit SSL on 465, or STARTTLS on 587. When the configured port can't be reached
 * (some hosts block one of them) the other one is tried before giving up.
 * Throws RuntimeException with the server's reply on any refusal. Credentials never appear in errors.
 */
function smtp_session(array $c, callable $then): void {
    $host    = (string)$c['host'];
    $port    = (int)$c['port'];
    $enc     = strtolower((string)($c['encryption'] ?? 'ssl')) === 'tls' ? 'tls' : 'ssl';
    $timeout = max(3, (int)($c['timeout'] ?? 10));
    $user    = trim((string)$c['username']);
    $pass    = str_replace(' ', '', (string)$c['password']);

    $tries = [[$enc, $port]];
    if (stripos($host, 'gmail.com') !== false) {
        $tries[] = $enc === 'ssl' ? ['tls', 587] : ['ssl', 465];
    }
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
    $fp = null; $fails = [];
    foreach ($tries as [$e, $p]) {
        $fp = @stream_socket_client(($e === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $p, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if ($fp) { $enc = $e; break; }
        $fails[] = "$p: " . ($errstr !== '' ? $errstr : 'no answer') . " ($errno)";
    }
    if (!$fp) { throw new RuntimeException("Could not connect to $host — " . implode('; ', $fails)); }
    stream_set_timeout($fp, $timeout);

    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') { break; }
        }
        return $data;
    };
    $step = function (?string $line, array $expect, string $label) use ($fp, $read): void {
        if ($line !== null) { fwrite($fp, $line . "\r\n"); }
        $resp = $read();
        if (!in_array((int)substr($resp, 0, 3), $expect, true)) {
            throw new RuntimeException("SMTP $label refused: " . ($resp === '' ? 'no reply (timed out)' : trim($resp)));
        }
    };

    try {
        $helo = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        $step(null, [220], 'greeting');
        $step("EHLO $helo", [250], 'EHLO');
        if ($enc === 'tls') {
            $step('STARTTLS', [220], 'STARTTLS');
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT)) {
                throw new RuntimeException('TLS negotiation failed');
            }
            $step("EHLO $helo", [250], 'EHLO');
        }
        $step('AUTH LOGIN', [334], 'AUTH');
        $step(base64_encode($user), [334], 'login (username)');
        $step(base64_encode($pass), [235], 'login (check the Gmail App Password)');
        $then($step, $fp);
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/** Only checks that the server accepts the login (nothing is sent). Throws like smtp_session(). */
function smtp_login_check(array $c): void {
    smtp_session($c, function () {});
}

/** Deliver one message through the configured SMTP server. Throws like smtp_session(). */
function smtp_send(array $c, string $to, string $toName, string $subject, string $html, string $text): void {
    $from   = trim((string)($c['from_email'] ?: $c['username']));
    $fromNm = (string)($c['from_name'] ?? 'AngResham');
    $header = fn(string $v): string => preg_match('/[^\x20-\x7E]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
    $clean  = fn(string $v): string => trim(str_replace(["\r", "\n"], ' ', $v));

    smtp_session($c, function (callable $step) use ($from, $fromNm, $to, $toName, $subject, $html, $text, $header, $clean) {
        $step("MAIL FROM:<$from>", [250], 'MAIL FROM');
        $step("RCPT TO:<$to>", [250, 251], 'RCPT TO');
        $step('DATA', [354], 'DATA');

        $boundary = 'ag_' . bin2hex(random_bytes(10));
        $domain   = substr((string)strrchr($from, '@'), 1) ?: 'angresham.local';
        $headers  = [
            'Date: ' . date('r'),
            'From: ' . $header($clean($fromNm)) . " <$from>",
            'To: ' . ($toName !== '' ? $header($clean($toName)) . ' ' : '') . "<$to>",
            'Subject: ' . $header($clean($subject)),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        $replyTo = (string)get_setting('support_email', '');
        if (filter_var($replyTo, FILTER_VALIDATE_EMAIL) && strcasecmp($replyTo, $from) !== 0) {
            $headers[] = 'Reply-To: <' . $clean($replyTo) . '>';
        }
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($text))
              . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($html))
              . "--$boundary--";
        $message = preg_replace('/^\./m', '..', implode("\r\n", $headers) . "\r\n\r\n" . $body); // dot-stuffing
        $step($message . "\r\n.", [250], 'message');
    });
}

/** Plain-words explanation of an SMTP error, for the admin (Settings → Email). */
function mail_error_help(string $err): string {
    $e = strtolower($err);
    if (strpos($e, 'could not connect') !== false) {
        return 'Your server could not reach Gmail (smtp.gmail.com, ports 465 and 587). The hosting company is probably blocking outgoing email — ask Hostinger support to allow SMTP connections to smtp.gmail.com.';
    }
    if (strpos($e, '534') !== false || strpos($e, 'application-specific password') !== false) {
        return 'Gmail needs an App Password here, not your normal Gmail password. Turn on 2-Step Verification, create an App Password and paste its 16 letters.';
    }
    if (strpos($e, '535') !== false || strpos($e, 'app password') !== false || strpos($e, 'login (') !== false) {
        return 'Gmail refused the login: the Gmail address or the App Password is wrong (or the App Password was deleted). Create a new App Password in your Google account and save it again.';
    }
    if (strpos($e, '5.4.5') !== false || strpos($e, 'quota') !== false || strpos($e, 'limit') !== false) {
        return 'This Gmail account reached its daily sending limit (about 500 emails a day). Emails will go again after 24 hours.';
    }
    if (strpos($e, 'rcpt') !== false) {
        return 'Gmail refused the address it was sending to. Check that the email address is correct.';
    }
    if (strpos($e, 'timed out') !== false || strpos($e, '421') !== false || strpos($e, '454') !== false) {
        return 'Gmail was busy or slow to answer. Try again in a few minutes.';
    }
    return 'Gmail did not accept the email. The exact reply is shown above.';
}

/** The latest failed sends from logs/mail.log: [['time' => …, 'error' => …], …] newest first. */
function mail_recent_failures(int $max = 5): array {
    $file = ROOT_PATH . '/logs/mail.log';
    if (!is_file($file)) { return []; }
    $size = filesize($file);
    $fh = @fopen($file, 'rb');
    if (!$fh) { return []; }
    if ($size > 300000) { fseek($fh, -300000, SEEK_END); }
    $txt = (string)stream_get_contents($fh);
    fclose($fh);
    preg_match_all('/^\[([0-9: -]{19})\] FAILED\n(?:.*\n){0,3}?Error: (.*)$/m', $txt, $m, PREG_SET_ORDER);
    $out = [];
    foreach (array_reverse($m) as $row) {
        $out[] = ['time' => $row[1], 'error' => $row[2]];
        if (count($out) >= $max) { break; }
    }
    return $out;
}

/** Development mode = errors displayed (config/config.php). Un-sent account links are then shown on screen. */
function app_debug(): bool {
    return (string)ini_get('display_errors') === '1';
}

/** Absolute URL for links inside emails. */
function abs_url(string $path = ''): string {
    // Same HTTPS detection as the rest of the site (also behind a hosting proxy / Cloudflare);
    // the live site is always HTTPS, so links in emails sent by the scheduler use https too.
    $https = APP_HTTPS || (defined('APP_ENV') && APP_ENV === 'production');
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

function mail_log(string $entry): void {
    $dir = ROOT_PATH . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    @file_put_contents($dir . '/mail.log', '[' . date('Y-m-d H:i:s') . '] ' . $entry . "\n\n", FILE_APPEND | LOCK_EX);
}

/**
 * Send an HTML email. Returns true only if it was actually delivered to the mail server.
 * Never throws — failures and un-sent mail are recorded in logs/mail.log.
 */
function send_mail(string $toEmail, string $toName, string $subject, string $html): bool {
    $toEmail = trim(str_replace(["\r", "\n"], '', $toEmail));
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) { return false; }
    $text = preg_replace('#<(br|/p|/h[1-6]|/tr|/li)\b[^>]*>#i', "\n", $html);
    $text = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));

    if (!mail_ready()) {
        mail_log("NOT SENT (Gmail details not filled in config/mail-config.php)\nTo: $toEmail\nSubject: $subject\n\n$text");
        return false;
    }
    try {
        smtp_send(mail_config(), $toEmail, $toName, $subject, $html, $text);
        return true;
    } catch (Throwable $e) {
        mail_log("FAILED\nTo: $toEmail\nSubject: $subject\nError: " . $e->getMessage());
        return false;
    }
}

/** Branded email shell (inline styles — email clients ignore stylesheets). */
function mail_layout(string $heading, string $bodyHtml, string $ctaLabel = '', string $ctaUrl = ''): string {
    $cta = '';
    if ($ctaLabel !== '' && $ctaUrl !== '') {
        $cta = '<p style="margin:28px 0 8px;text-align:center;"><a href="' . e($ctaUrl) . '" style="display:inline-block;background:#6E1124;color:#ffffff;text-decoration:none;font-weight:600;letter-spacing:.06em;padding:14px 30px;border-radius:999px;font-family:Arial,sans-serif;font-size:14px;">' . e($ctaLabel) . '</a></p>'
             . '<p style="margin:14px 0 0;font-size:12px;color:#8A6E72;text-align:center;word-break:break-all;">Or paste this link into your browser:<br><a href="' . e($ctaUrl) . '" style="color:#B76E79;">' . e($ctaUrl) . '</a></p>';
    }
    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#F5ECDD;">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5ECDD;padding:28px 12px;"><tr><td align="center">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FBF6EE;border-radius:18px;overflow:hidden;border:1px solid #E9DCC6;">'
         . '<tr><td style="background:#6E1124;padding:26px 28px;text-align:center;">'
         . '<div style="font-family:Georgia,serif;font-size:28px;color:#ffffff;">Ang<em style="color:#D9BE82;">Resham</em></div>'
         . '<div style="font-family:Arial,sans-serif;font-size:10px;letter-spacing:.32em;color:#D9BE82;text-transform:uppercase;margin-top:4px;">Weaving Elegance</div>'
         . '</td></tr>'
         . '<tr><td style="height:4px;background-color:#C2A05A;"></td></tr>'
         . '<tr><td style="padding:30px 30px 34px;font-family:Arial,sans-serif;color:#33161C;font-size:15px;line-height:1.6;">'
         . '<h1 style="margin:0 0 14px;font-family:Georgia,serif;font-weight:normal;color:#6E1124;font-size:26px;">' . e($heading) . '</h1>'
         . $bodyHtml . $cta
         . '</td></tr>'
         . '<tr><td style="padding:18px 30px;background:#F5ECDD;font-family:Arial,sans-serif;font-size:11.5px;color:#8A6E72;text-align:center;">'
         . 'AngResham · Handpicked premium sarees</td></tr></table></td></tr></table></body></html>';
}
