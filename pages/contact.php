<?php
/*
 * Contact / Inquiry page
 * Anyone can send a question. It is saved to the inquiry table,
 * the store gets a notification email and the customer gets a copy.
 * Logged-in customers can link one of their orders and see their past inquiries.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/mailer.php';

$pdo    = db();
$user   = current_user();
$errors = [];

$storeEmail   = 'apparelrokunin09@gmail.com';
$inquiryTypes = ['Order Update', 'Product Question', 'Other'];   // same as the ENUM in schema.sql
$minMessage   = 10;
$maxMessage   = 1000;

// The logged-in customer's own orders (for the "Related order" dropdown)
$myOrders = [];
if ($user) {
    $stmt = $pdo->prepare(
        'SELECT order_id, order_code, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT 20'
    );
    $stmt->execute([$user['user_id']]);
    $myOrders = $stmt->fetchAll();
}

// Form values (pre-filled from the logged-in account)
$old = [
    'name'         => $user['full_name'] ?? '',
    'email'        => $user['email'] ?? '',
    'inquiry_type' => $_GET['type'] ?? '',
    'order_id'     => '',
    'message'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    foreach ($old as $key => $value) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    // ---------- Server-side validation ----------
    if (!preg_match("/^[A-Za-z][A-Za-z .'\/@-]*$/", $old['name']) || mb_strlen($old['name']) > 100) {
        $errors['name'] = 'Enter your name (letters, spaces and . \' / @ - only).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 150) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (!in_array($old['inquiry_type'], $inquiryTypes, true)) {
        $errors['inquiry_type'] = 'Choose what your inquiry is about.';
    }

    // The order must belong to the logged-in customer
    $orderId = null;
    if ($old['order_id'] !== '') {
        $myOrderIds = array_map('intval', array_column($myOrders, 'order_id'));
        if ($user && ctype_digit($old['order_id']) && in_array((int) $old['order_id'], $myOrderIds, true)) {
            $orderId = (int) $old['order_id'];
        } else {
            $errors['order_id'] = 'Choose one of your own orders.';
        }
    }

    $messageLength = mb_strlen($old['message']);
    if ($messageLength < $minMessage || $messageLength > $maxMessage) {
        $errors['message'] = "Write a message between {$minMessage} and {$maxMessage} characters.";
    }

    // ---------- Save ----------
    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO inquiry (user_id, name, email, inquiry_type, order_id, message)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user['user_id'] ?? null,
            $old['name'],
            $old['email'],
            $old['inquiry_type'],
            $orderId,
            $old['message'],
        ]);
        $inquiryId = (int) $pdo->lastInsertId();
        $reference = 'INQ-' . $inquiryId;

        // Order code for the emails
        $orderCode = '';
        foreach ($myOrders as $o) {
            if ((int) $o['order_id'] === $orderId) {
                $orderCode = $o['order_code'];
            }
        }

        // Emails (skipped quietly if email is not set up)
        if (mail_configured()) {
            $summary = '<ul>'
                . '<li>Reference: <strong>' . e($reference) . '</strong></li>'
                . '<li>Type: ' . e($old['inquiry_type']) . '</li>'
                . ($orderCode !== '' ? '<li>Order: ' . e($orderCode) . '</li>' : '')
                . '</ul>'
                . '<p style="white-space:pre-line;border-left:3px solid #BF5710;padding-left:10px;">' . e($old['message']) . '</p>';

            // 1. Notify the store
            send_email(
                $storeEmail,
                'Rokunin Apparel',
                'New inquiry ' . $reference . ' – ' . $old['inquiry_type'],
                email_layout(
                    'New customer inquiry',
                    '<p>From: ' . e($old['name']) . ' (' . e($old['email']) . ')</p>' . $summary
                )
            );

            // 2. Copy for the customer
            send_email(
                $old['email'],
                $old['name'],
                'We received your inquiry (' . $reference . ')',
                email_layout(
                    'We received your inquiry',
                    '<p>Hi ' . e($old['name']) . ',</p>'
                    . '<p>Thank you for contacting Rokunin Apparel. We usually reply within 1–2 working days.</p>'
                    . $summary
                )
            );
        }

        $_SESSION['contact_notice'] = 'Thank you! Your inquiry ' . $reference . ' has been sent. We usually reply within 1–2 working days.';
        redirect('pages/contact.php');
    }
}

$notice = $_SESSION['contact_notice'] ?? '';
unset($_SESSION['contact_notice']);

// Past inquiries of the logged-in customer
$myInquiries = [];
if ($user) {
    $stmt = $pdo->prepare(
        'SELECT i.inquiry_id, i.inquiry_type, i.message, i.status, i.admin_reply, i.created_at, o.order_code
         FROM inquiry i
         LEFT JOIN orders o ON o.order_id = i.order_id
         WHERE i.user_id = ?
         ORDER BY i.created_at DESC
         LIMIT 10'
    );
    $stmt->execute([$user['user_id']]);
    $myInquiries = $stmt->fetchAll();
}

// Small helper to print a field's error message
function contact_field_error(array $errors, string $field): string
{
    $hidden = isset($errors[$field]) ? '' : ' hidden';
    return '<p class="field-error" data-error-for="' . e($field) . '"' . $hidden . '>' . e($errors[$field] ?? '') . '</p>';
}

$pageTitle   = 'Contact Us';
$pageStyles  = ['assets/css/pages.css'];
$pageScripts = ['assets/js/pages.js'];
require __DIR__ . '/../includes/header.php';
?>

<section class="container section info-page">
    <h1>Contact Us</h1>
    <p class="page-intro">Have a question about an order, sizing or our designs? Send us a message and we'll get back to you.</p>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div>
    <?php endif; ?>

    <div class="info-grid">
        <!-- Inquiry form -->
        <div class="info-card">
            <h2>Send an inquiry</h2>
            <form method="post" class="form contact-form" id="contact-form" novalidate
                  data-min-message="<?= $minMessage ?>" data-max-message="<?= $maxMessage ?>">
                <?= csrf_field() ?>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" maxlength="100" required value="<?= e($old['name']) ?>">
                        <?= contact_field_error($errors, 'name') ?>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" maxlength="150" required value="<?= e($old['email']) ?>">
                        <?= contact_field_error($errors, 'email') ?>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="inquiry_type">Inquiry about</label>
                        <select id="inquiry_type" name="inquiry_type" required>
                            <option value="">Choose a topic</option>
                            <?php foreach ($inquiryTypes as $type): ?>
                                <option <?= $old['inquiry_type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= contact_field_error($errors, 'inquiry_type') ?>
                    </div>

                    <!-- Shown only when "Order Update" is chosen (pages.js) -->
                    <div class="form-group" id="order-field">
                        <?php if ($user && $myOrders): ?>
                            <label for="order_id">Related order <span class="muted">(optional)</span></label>
                            <select id="order_id" name="order_id">
                                <option value="">Not about a specific order</option>
                                <?php foreach ($myOrders as $o): ?>
                                    <option value="<?= (int) $o['order_id'] ?>" <?= $old['order_id'] === (string) $o['order_id'] ? 'selected' : '' ?>>
                                        <?= e($o['order_code']) ?> (<?= e(date('d M Y', strtotime($o['created_at']))) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= contact_field_error($errors, 'order_id') ?>
                        <?php elseif ($user): ?>
                            <p class="small-note">You have no orders yet.</p>
                        <?php else: ?>
                            <p class="small-note"><a href="<?= url('pages/login.php') ?>">Log in</a> to link your order,
                                or write your order code (e.g. RKN-2026-000123) in the message.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="message">Message</label>
                    <textarea id="message" name="message" rows="6" maxlength="<?= $maxMessage ?>" required
                              aria-describedby="message-count"><?= e($old['message']) ?></textarea>
                    <p class="small-note char-count" id="message-count" aria-live="polite">0 / <?= $maxMessage ?></p>
                    <?= contact_field_error($errors, 'message') ?>
                </div>

                <button type="submit" class="btn btn-primary">Send inquiry</button>
            </form>
        </div>

        <!-- Other ways to reach us -->
        <div class="info-card">
            <h2>Other ways to reach us</h2>
            <p><strong>Email</strong><br>
                <a href="mailto:<?= e($storeEmail) ?>"><?= e($storeEmail) ?></a></p>
            <p><strong>Reply time</strong><br>
                Usually within 1–2 working days.</p>
            <p><strong>Ordering 10 or more?</strong><br>
                Use our <a href="<?= url('pages/bulk_order.php') ?>">Bulk Order form</a> for a quotation.</p>
            <p><strong>Not sure about your size?</strong><br>
                Check the <a href="<?= url('pages/size_guide.php') ?>">Size Guide</a>.</p>
        </div>
    </div>

    <?php if ($user): ?>
        <div class="info-card">
            <h2>My inquiries</h2>
            <?php if (!$myInquiries): ?>
                <p class="small-note">You haven't sent any inquiries yet.</p>
            <?php else: ?>
                <div class="inquiry-list">
                    <?php foreach ($myInquiries as $inq): ?>
                        <?php $statusClass = 'inquiry-status-' . strtolower(str_replace(' ', '-', $inq['status'])); ?>
                        <article class="inquiry-item">
                            <div class="inquiry-head">
                                <strong>INQ-<?= (int) $inq['inquiry_id'] ?></strong>
                                <span><?= e($inq['inquiry_type']) ?><?= $inq['order_code'] ? ' · ' . e($inq['order_code']) : '' ?></span>
                                <span class="inquiry-status <?= e($statusClass) ?>"><?= e($inq['status']) ?></span>
                            </div>
                            <p class="small-note"><?= e(date('d M Y, g:i a', strtotime($inq['created_at']))) ?></p>
                            <p class="inquiry-message"><?= nl2br(e($inq['message'])) ?></p>
                            <?php if (!empty($inq['admin_reply'])): ?>
                                <div class="inquiry-reply">
                                    <strong>Reply from Rokunin Apparel</strong>
                                    <p><?= nl2br(e($inq['admin_reply'])) ?></p>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
