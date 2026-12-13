<?php
/*
 * Forgot Password page
 * Creates a one-time reset token (valid 30 minutes) and emails the link
 * using the same PHPMailer setup as the order emails (includes/mailer.php).
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/mailer.php';

$pageTitle  = 'Forgot Password';
$pageStyles = ['assets/css/account.css'];
$sent       = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = trim($_POST['email'] ?? '');
    $sent  = true; // always show the same message, so nobody can test which emails are registered

    // Allow one request per minute per browser session
    if (time() - ($_SESSION['reset_requested_at'] ?? 0) >= 60) {
        $_SESSION['reset_requested_at'] = time();

        $s = db()->prepare('SELECT user_id, full_name, email FROM users WHERE email = ?');
        $s->execute([$email]);
        $user = $s->fetch();

        if ($user) {
            // Only the hash is stored; the real token is only in the email link
            $token = bin2hex(random_bytes(32));
            $hash  = hash('sha256', $token);

            $s = db()->prepare(
                'INSERT INTO password_resets (user_id, token_hash, expires_at)
                 VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
                 ON DUPLICATE KEY UPDATE token_hash = VALUES(token_hash), expires_at = VALUES(expires_at)'
            );
            $s->execute([$user['user_id'], $hash]);

            $link = absolute_url('pages/reset_password.php?token=' . $token);

            if (mail_configured()) {
                send_email(
                    $user['email'],
                    $user['full_name'],
                    'Reset your Rokunin Apparel password',
                    email_layout(
                        'Reset your password',
                        '<p>Hi ' . e($user['full_name']) . ',</p>'
                        . '<p>We received a request to reset your password. This link works for 30 minutes and can only be used once.</p>'
                        . email_button('Reset password', $link)
                        . '<p style="font-size:13px;color:#555">If you did not ask for this, you can ignore this email. Your password will not change.</p>'
                    )
                );
            } else {
                error_log('Password reset email not sent: SMTP is not configured.');
            }
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<section class="account-container">
    <h1>Forgot Password</h1>

    <?php if ($sent): ?>
        <p class="account-success">If an account exists for that email, we've sent a reset link.
            It expires in 30 minutes. Check your spam folder if you can't find it.</p>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        <label>Email
            <input type="email" name="email" autocomplete="email" required>
        </label>
        <button>Request reset link</button>
    </form>

    <a href="<?= url('pages/login.php') ?>">Back to login</a>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
