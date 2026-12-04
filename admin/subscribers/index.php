<?php
/** AngResham — Admin: newsletter subscribers (list, CSV export, and sending a letter to everyone subscribed). */
require_once __DIR__ . '/../../config/config.php';
require_once ROOT_PATH . '/includes/auth.php';
require_admin();

/** Letter body: plain text with blank lines between paragraphs, plus the one-click unsubscribe line. */
function newsletter_html(array $d, string $unsubUrl): string {
    $body = '';
    foreach (preg_split('/\R{2,}/', trim($d['message'])) as $para) {
        $body .= '<p style="margin:0 0 14px;">' . nl2br(e(trim($para))) . '</p>';
    }
    $cta = '';
    if ($d['cta_label'] !== '' && $d['cta_link'] !== '') {
        $cta = $d['cta_link'];
        if (!preg_match('#^https?://#i', $cta)) {
            $base = rtrim(BASE_URL, '/');
            if ($base !== '' && strpos($cta, $base . '/') === 0) { $cta = substr($cta, strlen($base)); }
            $cta = abs_url(ltrim($cta, '/'));
        }
    }
    $html = mail_layout($d['heading'] !== '' ? $d['heading'] : $d['subject'], $body, $d['cta_label'], $cta);
    $foot = '<p style="margin:8px 0 0;font-size:12px;color:#8A6E72;">You are receiving this because you joined the AngResham Circle. '
          . '<a href="' . e($unsubUrl) . '" style="color:#B76E79;">Unsubscribe in one click</a>.</p>';
    return str_replace('AngResham · Handpicked premium sarees</td>', 'AngResham · Handpicked premium sarees' . $foot . '</td>', $html);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = [
        'subject'   => trim((string)($_POST['subject'] ?? '')),
        'heading'   => trim((string)($_POST['heading'] ?? '')),
        'message'   => trim((string)($_POST['message'] ?? '')),
        'cta_label' => trim((string)($_POST['cta_label'] ?? '')),
        'cta_link'  => trim((string)($_POST['cta_link'] ?? '')),
    ];
    $_SESSION['nl_draft'] = $d;
    $mode = ($_POST['send'] ?? '') === 'all' ? 'all' : 'test';
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['admin_flash'] = ['bad', 'This page expired — please try again.'];
    } elseif ($d['subject'] === '' || $d['message'] === '') {
        $_SESSION['admin_flash'] = ['bad', 'Please write a subject and a message.'];
    } elseif (($d['cta_label'] === '') !== ($d['cta_link'] === '') || ($d['cta_link'] !== '' && preg_match('#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $d['cta_link']))) {
        $_SESSION['admin_flash'] = ['bad', 'For a button, fill in both its text and a link (a page of this site such as products/ or a full https:// address).'];
    } elseif ($mode === 'test') {
        $me = current_admin();
        $ok = send_mail($me['email'], $me['full_name'] ?? 'AngResham', '[Test] ' . $d['subject'], newsletter_html($d, abs_url('newsletter/unsubscribe.php')));
        $_SESSION['admin_flash'] = $ok ? ['ok', 'Test letter sent to ' . $me['email'] . ' — check how it looks, then send it to everyone.']
                                       : ['warn', 'The test could not be emailed (' . (mail_ready() ? 'the mail server refused it — see logs/mail.log' : 'email is not set up yet, so it was written to logs/mail.log') . ').'];
    } elseif (!mail_ready()) {
        $_SESSION['admin_flash'] = ['bad', 'Email is not set up yet, so nothing can reach subscribers. Add the Gmail details in config/mail-config.php first.'];
    } else {
        @set_time_limit(0);
        ignore_user_abort(true);
        $sent = 0; $failed = 0;
        foreach (db()->query("SELECT email, unsubscribe_token FROM newsletter_subscribers WHERE status = 'subscribed' ORDER BY id")->fetchAll() as $r) {
            $ok = send_mail($r['email'], '', $d['subject'], newsletter_html($d, abs_url('newsletter/unsubscribe.php?token=' . $r['unsubscribe_token'])));
            $ok ? $sent++ : $failed++;
        }
        log_activity('newsletter_sent', 'store', null, 'Newsletter "' . $d['subject'] . '" sent to ' . $sent . ' subscriber' . ($sent === 1 ? '' : 's') . ($failed ? ", {$failed} failed" : ''), 'admin');
        unset($_SESSION['nl_draft']);
        $_SESSION['admin_flash'] = [$failed ? 'warn' : 'ok', 'Letter sent to ' . $sent . ' subscriber' . ($sent === 1 ? '' : 's') . ($failed ? " — {$failed} could not be delivered (details in logs/mail.log)." : '.')];
    }
    redirect('admin/subscribers/index.php');
}
$draft = $_SESSION['nl_draft'] ?? ['subject' => '', 'heading' => '', 'message' => '', 'cta_label' => '', 'cta_link' => ''];

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="angresham-subscribers-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'status', 'joined', 'source']);
    foreach (db()->query("SELECT email, status, created_at, source FROM newsletter_subscribers WHERE status = 'subscribed' ORDER BY id DESC") as $r) {
        // Prefix cells that spreadsheet apps would treat as formulas.
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v, [$r['email'], $r['status'], $r['created_at'], $r['source']]));
    }
    exit;
}

$rows   = db()->query("SELECT * FROM newsletter_subscribers ORDER BY id DESC LIMIT 500")->fetchAll();
$active = (int)db()->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE status = 'subscribed'")->fetchColumn();

$admin_title      = 'Subscribers';
$admin_active     = 'subscribers';
$admin_breadcrumb = [['Dashboard', url('admin/dashboard.php')], ['Subscribers', null]];
$admin_subtitle   = $active . ' people have joined the AngResham Circle from the footer sign-up — write to them below.';
$admin_actions    = '<a class="btn btn-primary btn-sm" href="' . e(url('admin/subscribers/index.php?export=1')) . '">Download CSV</a>';
$lastSent = db()->query("SELECT created_at FROM activity_log WHERE action = 'newsletter_sent' ORDER BY id DESC LIMIT 1")->fetchColumn();
$admin_help = [
    ['subscribers', 'Everyone here joined from the sign-up box in the store footer.'],
    ['sparkle', 'Write a letter below, <b>send a test to yourself</b>, then send it to all subscribers. Every letter carries a one-click unsubscribe link.'],
];
require_once ROOT_PATH . '/includes/admin-header.php';
?>
<form method="post" class="panel" style="margin-bottom:18px;">
    <?= csrf_field() ?>
    <div class="panel-head"><h3>Send a letter</h3><span class="ph-count"><?= $lastSent ? e('Last sent ' . date('d M Y', strtotime($lastSent))) : 'Nothing sent yet' ?></span></div>
    <?php if (!mail_ready()): ?>
        <div class="alert warn">Email isn't set up yet — letters are only written to <b>logs/mail.log</b>. Add your Gmail details in <b>config/mail-config.php</b> to deliver them.</div>
    <?php elseif ($active > 450): ?>
        <div class="alert warn">A normal Gmail account can send about 500 emails a day — with <?= $active ?> subscribers, part of the list may not go out until tomorrow.</div>
    <?php endif; ?>
    <div class="form-grid">
        <div class="form-field"><label>Subject <span class="req">*</span></label><input name="subject" maxlength="150" value="<?= e($draft['subject']) ?>" placeholder="e.g. The Festive Edit is here" required></div>
        <div class="form-field"><label>Heading inside the letter</label><input name="heading" maxlength="150" value="<?= e($draft['heading']) ?>" placeholder="Leave empty to repeat the subject"></div>
        <div class="form-field full"><label>Message <span class="req">*</span></label><textarea name="message" rows="7" required placeholder="Write as you would to a customer. Leave an empty line between paragraphs."><?= e($draft['message']) ?></textarea></div>
        <div class="form-field"><label>Button text</label><input name="cta_label" maxlength="40" value="<?= e($draft['cta_label']) ?>" placeholder="e.g. Shop the edit (optional)"></div>
        <div class="form-field"><label>Button link</label><input name="cta_link" maxlength="300" value="<?= e($draft['cta_link']) ?>" placeholder="e.g. products/?category=wedding-sarees"></div>
    </div>
    <div class="form-actions" style="margin-top:16px;">
        <button class="btn btn-outline" name="send" value="test"><?= aico('eye', 16) ?> Send a test to me</button>
        <button class="btn btn-primary" name="send" value="all"<?= ($active && mail_ready()) ? '' : ' disabled' ?> data-confirm="Send this letter to all <?= $active ?> subscribers now? It can't be taken back."><?= aico('subscribers', 16) ?> Send to <?= $active ?> subscriber<?= $active === 1 ? '' : 's' ?></button>
    </div>
</form>
<div class="panel flush">
    <div class="table-wrap"><table class="data">
        <thead><tr><th>Email</th><th>Status</th><th>Joined</th><th>Source</th></tr></thead>
        <tbody>
        <?php if (!$rows): ?><tr><td colspan="4" class="empty-cell">No subscribers yet — the sign-up form is in the footer of every page.</td></tr>
        <?php else: foreach ($rows as $r): ?>
            <tr>
                <td><b><?= e($r['email']) ?></b></td>
                <td><span class="badge <?= $r['status'] === 'subscribed' ? 'ok' : 'muted' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                <td><small><?= e(date('d M Y', strtotime($r['created_at']))) ?></small></td>
                <td><small><?= e($r['source'] ?: '—') ?></small></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
</div>
<?php require_once ROOT_PATH . '/includes/admin-footer.php'; ?>
