<?php
/**
 * AngResham — Admin: Email (Gmail SMTP) set-up and test.
 * The Gmail address + 16-letter App Password saved here (settings mail_username / mail_password /
 * mail_from_name) are used by send_mail() for every email the store sends; they win over
 * config/mail-config.php. Saving checks the login with Gmail first; "Send a test email" sends a real one
 * and explains any error in plain words. The App Password is never shown again after saving.
 */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_once ROOT_PATH . '/includes/mailer.php';
require_admin();

$me     = current_admin();
$errors = [];
$result = $_SESSION['mail_test'] ?? null;          // ['ok'|'bad', message, help] from the last test (shown once)
unset($_SESSION['mail_test']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = (string)($_POST['do'] ?? '');
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session expired — please try again.';
    } elseif ($do === 'save') {
        $gmail = strtolower(trim((string)($_POST['mail_username'] ?? '')));
        $pass  = preg_replace('/\s+/', '', (string)($_POST['mail_password'] ?? ''));
        $name  = trim(mb_substr(trim((string)($_POST['mail_from_name'] ?? '')), 0, 60));
        $keep  = $pass === '' && get_setting('mail_password', '') !== '' && strcasecmp($gmail, (string)get_setting('mail_username', '')) === 0;
        if (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) { $errors[] = 'Enter the Gmail address the store should send from.'; }
        if (!$keep) {
            if ($pass === '') { $errors[] = 'Paste the 16-letter App Password from your Google account.'; }
            elseif (!preg_match('/^[a-z]{16}$/i', $pass)) { $errors[] = 'An App Password is exactly 16 letters (Google shows it in 4 groups of 4). Your normal Gmail password won’t work here.'; }
        }
        if (!$errors) {
            $cfg = mail_config();
            $cfg['username'] = $gmail;
            $cfg['password'] = $keep ? get_secret_setting('mail_password') : $pass;
            try {
                smtp_login_check($cfg);                                        // ask Gmail before saving
            } catch (Throwable $e) {
                $errors[] = 'Gmail did not accept these details, so nothing was saved. ' . mail_error_help($e->getMessage());
            }
        }
        if (!$errors) {
            set_setting('mail_username', $gmail, 'text', 'email');
            if (!$keep) { set_setting('mail_password', secret_encrypt($pass), 'text', 'email'); }   // encrypted at rest
            set_setting('mail_from_name', $name !== '' ? $name : 'AngResham', 'text', 'email');
            log_activity('setting', 'store', null, 'Email sending set up with ' . $gmail, 'admin');
            $_SESSION['admin_flash'] = ['ok', 'Gmail accepted the login. The store now sends its emails from ' . $gmail . '. Send yourself a test email below to be sure.'];
            redirect('admin/settings/email.php');
        }
    } elseif ($do === 'test') {
        $to = strtolower(trim((string)($_POST['to'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter the email address the test should go to.';
        } elseif (!mail_ready()) {
            $errors[] = 'Save a Gmail address and App Password first.';
        } else {
            $html = mail_layout('Test email', '<p>This is a test from your AngResham store. If you can read this, password-reset links, order confirmations and every other store email will reach your customers too.</p><p style="color:#8A6E72;font-size:13px;">Sent ' . e(date('d M Y, h:i A')) . '.</p>');
            try {
                smtp_send(mail_config(), $to, '', 'Test email from your AngResham store', $html, 'This is a test from your AngResham store. If you can read this, store emails work.');
                $_SESSION['mail_test'] = ['ok', 'Gmail accepted the test email for ' . $to . '. Check that inbox (and the Spam / Promotions folders) in a minute.', ''];
            } catch (Throwable $e) {
                mail_log("FAILED\nTo: $to\nSubject: Test email\nError: " . $e->getMessage());
                $_SESSION['mail_test'] = ['bad', $e->getMessage(), mail_error_help($e->getMessage())];
            }
            redirect('admin/settings/email.php');
        }
    } elseif ($do === 'remove') {
        db()->prepare("DELETE FROM settings WHERE setting_key IN ('mail_username', 'mail_password', 'mail_from_name')")->execute();
        log_activity('setting', 'store', null, 'Email sending details removed from the admin panel', 'admin');
        $_SESSION['admin_flash'] = ['warn', 'Gmail details removed. ' . (trim((string)(require ROOT_PATH . '/config/mail-config.php')['username'] ?? '') !== '' ? 'The details in config/mail-config.php are used again.' : 'The store can’t send emails until you add them again.')];
        redirect('admin/settings/email.php');
    }
}

$cfg      = mail_config();
$ready    = mail_ready();
$source   = $cfg['source'] ?? '';
$saved    = (string)get_setting('mail_username', '');
$failures = mail_recent_failures(5);

$admin_title      = 'Settings';
$admin_active     = 'settings';
$admin_subtitle   = 'Email: the Gmail account the store sends password resets, order emails and newsletters from.';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Settings', url('admin/settings/website-settings.php')], ['Email', null]];
$admin_help = [
    ['lock', 'Use a <b>Gmail App Password</b> (16 letters), not your normal Gmail password: Google Account → Security → turn on 2-Step Verification → search “App passwords” → create one.'],
    ['check', 'Saving asks Gmail to check the login first, so wrong details are never saved.'],
    ['bell', '<b>Send a test email</b> to yourself after saving. If it fails, the reason is explained in plain words.'],
    ['alert', 'A normal Gmail account can send about 500 emails a day.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
require ROOT_PATH . '/admin/settings/_nav.php';
?>
<?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($result): ?>
    <div class="alert <?= $result[0] === 'ok' ? 'ok' : 'bad' ?>">
        <?php if ($result[0] === 'ok'): ?><?= e($result[1]) ?>
        <?php else: ?><b>The test email was not sent.</b> <?= e($result[2]) ?><br><small class="mail-raw">Gmail’s reply: <?= e($result[1]) ?></small><?php endif; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head"><h3><?= aico('bell') ?> Status</h3>
        <span class="badge <?= $ready ? 'ok' : 'bad' ?> no-dot"><?= $ready ? 'Emails are sent' : 'Not set up' ?></span></div>
    <?php if (!extension_loaded('openssl')): ?>
        <p class="muted-text">PHP’s <b>OpenSSL</b> extension is off on this server, so no email can be sent. Turn it on in the hosting panel (PHP settings → Extensions → openssl).</p>
    <?php elseif ($ready): ?>
        <p class="muted-text">Sending from <b><?= e($cfg['username']) ?></b> as “<?= e($cfg['from_name'] ?? 'AngResham') ?>”<?= $source === 'file' ? ' (details from config/mail-config.php on the server)' : '' ?>.</p>
    <?php else: ?>
        <p class="muted-text">No Gmail details yet, so password-reset links, order confirmations and every other email are <b>not sent</b> (they are only written to a log file). Add them below.</p>
    <?php endif; ?>
</div>

<div class="form-2col" style="margin-top:18px;">
    <div class="col-left">
        <form method="post" class="panel" autocomplete="off">
            <?= csrf_field() ?><input type="hidden" name="do" value="save">
            <div class="panel-head"><h3><?= aico('lock') ?> Gmail account</h3></div>
            <div class="form-field"><label>Gmail address <span class="req">*</span></label>
                <input type="email" name="mail_username" required value="<?= e($_POST['mail_username'] ?? ($saved !== '' ? $saved : ($source === 'file' ? $cfg['username'] : ''))) ?>" placeholder="yourstore@gmail.com" autocomplete="off">
                <small class="hint">Emails go out from this address. A Google Workspace address works too.</small></div>
            <div class="form-field" style="margin-top:12px;"><label>App Password <?= $saved !== '' ? '' : '<span class="req">*</span>' ?></label>
                <input type="password" name="mail_password" autocomplete="new-password" spellcheck="false" placeholder="<?= $saved !== '' ? 'Saved — leave empty to keep it' : 'abcd efgh ijkl mnop' ?>">
                <small class="hint">16 letters from Google Account → Security → App passwords (spaces are fine). Not your normal Gmail password.</small></div>
            <div class="form-field" style="margin-top:12px;"><label>Sender name</label>
                <input name="mail_from_name" maxlength="60" value="<?= e($_POST['mail_from_name'] ?? get_setting('mail_from_name', 'AngResham')) ?>" placeholder="AngResham">
                <small class="hint">What customers see as the sender in their inbox.</small></div>
            <div class="form-actions" style="margin-top:16px;"><button class="btn btn-primary"><?= aico('check', 16) ?> Check with Gmail &amp; save</button></div>
        </form>
        <?php if ($saved !== ''): ?>
            <form method="post" class="mail-remove" data-confirm="Remove the Gmail details? The store stops sending emails until you add them again.">
                <?= csrf_field() ?><input type="hidden" name="do" value="remove">
                <button class="btn btn-ghost btn-sm"><?= aico('trash', 15) ?> Remove these Gmail details</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="col-right">
        <form method="post" class="panel">
            <?= csrf_field() ?><input type="hidden" name="do" value="test">
            <div class="panel-head"><h3><?= aico('bell') ?> Send a test email</h3></div>
            <div class="form-field"><label>Send it to</label>
                <input type="email" name="to" required value="<?= e($_POST['to'] ?? ($me['email'] ?? '')) ?>"></div>
            <div class="form-actions" style="margin-top:14px;"><button class="btn btn-outline"<?= $ready ? '' : ' disabled' ?>><?= aico('arrow', 16) ?> Send test email</button></div>
            <?php if (!$ready): ?><small class="hint">Save the Gmail details first.</small><?php endif; ?>
        </form>
        <div class="panel" style="margin-top:18px;">
            <div class="panel-head"><h3><?= aico('alert') ?> Recent email problems</h3></div>
            <?php if (!$failures): ?>
                <p class="empty-line">None — no email has failed recently.</p>
            <?php else: ?>
                <ul class="mail-fails">
                    <?php foreach ($failures as $f): ?>
                        <li><b><?= e(date('d M, h:i A', strtotime($f['time']))) ?></b> <?= e(mail_error_help($f['error'])) ?><small><?= e($f['error']) ?></small></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
