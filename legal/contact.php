<?php
require_once __DIR__ . '/../config/config.php';

// After a successful send we redirect here (Post/Redirect/Get), so a refresh never re-sends the form
// and the browser never shows "Confirm Form Resubmission".
$sent = !empty($_SESSION['contact_sent']); $error = '';
unset($_SESSION['contact_sent']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = false;
    $name = trim($_POST['name'] ?? '');
    $phone = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $recent = 0;
    try {
        $rc = db()->prepare("SELECT COUNT(*) FROM contact_messages WHERE ip_address = ? AND created_at > NOW() - INTERVAL 1 HOUR");
        $rc->execute([$_SERVER['REMOTE_ADDR'] ?? '']);
        $recent = (int)$rc->fetchColumn();
    } catch (Throwable $e) {}
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Your session expired. Please submit the form again.';
    } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
        $sent = true;   // spam bot filled the hidden field — pretend it worked, store nothing
    } elseif ($recent >= 5) {
        $error = 'You\'ve sent several messages already — we\'ll reply soon. For anything urgent, please call or WhatsApp us.';
    } elseif ($name === '' || strlen($phone) < 10 || $message === '') {
        $error = 'Please fill your name, a valid phone number and a message.';
    } elseif ($email !== '' && ($ep = email_problem($email))) {
        $error = $ep;
    } else {
        try {
            db()->prepare(
                "INSERT INTO contact_messages (user_id, full_name, phone, email, message, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([
                is_logged_in() ? (int)$_SESSION['user_id'] : null,
                mb_substr($name, 0, 150), substr($phone, -10), $email !== '' ? mb_substr($email, 0, 150) : null,
                mb_substr($message, 0, 5000), $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
            $sent = true;
            $storeEmail = get_setting('support_email', '');
            if (filter_var($storeEmail, FILTER_VALIDATE_EMAIL)) {
                send_mail($storeEmail, 'AngResham', 'New enquiry from ' . $name,
                    mail_layout('New enquiry', '<p><b>' . e($name) . '</b> · ' . e($phone) . ($email !== '' ? ' · ' . e($email) : '') . '</p><p>' . nl2br(e($message)) . '</p>',
                        'Open the inbox', abs_url('admin/enquiries/index.php')));
            }
        } catch (Throwable $e) {
            $error = 'Sorry, we could not send your message right now. Please try again in a moment.';
        }
    }
    if ($sent) {
        $_SESSION['contact_sent'] = true;
        redirect('legal/contact.php');
    }
}

$legal_title = 'Contact Us';
$legal_sub   = 'We reply within one working day';
require __DIR__ . '/_header.php';

$wa = preg_replace('/\D/', '', get_setting('whatsapp_number', '9999999999'));
$supportEmail = get_setting('support_email', 'support@angresham.com');
?>
<p>We'd love to hear from you. Whether it's a question about a saree, your order, or a return — our team is here to help.</p>

<div class="contact-grid">
    <div class="contact-card">
        <h3>Reach AngResham</h3>
        <?php $biz = business_info(); ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18"/><path d="M9 20v-6h6v6"/></svg></span><div><strong><?= e($biz['legal_name'] ?: $biz['brand']) ?></strong><br><span style="color:var(--muted);font-size:13px;">Premium Saree Boutique<?= $biz['gstin'] ? ' · GSTIN ' . e($biz['gstin']) : '' ?></span></div></div>
        <?php if ($biz['address']): ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/></svg></span><div><strong>Address</strong><br><span style="color:var(--muted);font-size:13.5px;"><?= nl2br(e($biz['address'])) ?></span></div></div>
        <?php endif; ?>
        <?php if ($biz['phone']): ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/></svg></span><div><strong>Customer care</strong><br><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $biz['phone'])) ?>"><?= e($biz['phone']) ?></a></div></div>
        <?php endif; ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span><div><a href="mailto:<?= e($supportEmail) ?>"><?= e($supportEmail) ?></a></div></div>
        <?php if (whatsapp_configured()): ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg></span><div><a href="<?= e(whatsapp_link('Hello AngResham, I need help.')) ?>" target="_blank" rel="noopener">WhatsApp Chat</a><br><span style="color:var(--muted);font-size:13px;">+91 <?= e(substr($wa, -10)) ?></span></div></div>
        <?php endif; ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><div><strong>Support Hours</strong><br><span style="color:var(--muted);font-size:13px;">Mon–Sat, 10:00 AM – 7:00 PM IST · we reply within 1 working day</span></div></div>
        <?php if ($biz['grievance']): ?>
        <div class="contact-item"><span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16M7 20h10"/><path d="M5 8h14"/><path d="m5 8-3 6a3 3 0 0 0 6 0L5 8ZM19 8l-3 6a3 3 0 0 0 6 0l-3-6Z"/></svg></span><div><strong>Grievance Officer</strong><br><span style="color:var(--muted);font-size:13px;"><?= e($biz['grievance']) ?> · <a href="mailto:<?= e($biz['grievance_email']) ?>"><?= e($biz['grievance_email']) ?></a><br>Complaints are acknowledged within 48 hours and resolved within 1 month.</span></div></div>
        <?php endif; ?>
    </div>

    <div class="contact-card">
        <h3>Send a Message</h3>
        <?php if ($sent): ?>
            <div class="alert ok" style="background:#e8f5ec;color:#2e7d4f;padding:12px;border-radius:12px;">Thank you! Your message has been received. We'll get back to you shortly. For a faster response, message us on <a href="<?= e(whatsapp_link('Hello AngResham, I just submitted a contact form.')) ?>" target="_blank" rel="noopener" style="color:#2e7d4f;text-decoration:underline;">WhatsApp</a>.</div>
        <?php else: ?>
            <?php if ($error): ?><div class="alert bad" style="background:#fdecea;color:#c0392b;padding:11px;border-radius:12px;margin-bottom:12px;"><?= e($error) ?></div><?php endif; ?>
            <form class="contact-form" method="post">
                <?= csrf_field() ?>
                <div class="field"><label>Name</label><input name="name" value="<?= e($_POST['name'] ?? '') ?>" required></div>
                <div class="field"><label>Phone</label><input name="phone" inputmode="numeric" maxlength="10" value="<?= e($_POST['phone'] ?? '') ?>" required></div>
                <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>"></div>
                <div class="field"><label>Message</label><textarea name="message" rows="4" required><?= e($_POST['message'] ?? '') ?></textarea></div>
                <div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
                <button class="btn btn-primary btn-block">Send Message</button>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/_footer.php'; ?>
