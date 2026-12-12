<?php
/*
 * Package 5: Payment, Receipt & Email – shared functions
 *   FR-22 show QR + exact amount        FR-23 upload proof + reference no.
 *   FR-24 status -> payment_submitted   FR-26 email on verify/reject, re-upload after reject
 *   FR-27 auto-cancel unpaid orders after 48 hours
 *   IR-02 payment record, IR-10 / NFR-13 safe file storage
 *
 * Package 6 (Admin) can call:
 *   payment_proof_url($paymentId)       -> link to view the uploaded proof
 *   payment_email_result($paymentId)    -> after setting a payment to verified / rejected
 */
require_once __DIR__ . '/mailer.php';

const PAYMENT_MAX_BYTES    = 5 * 1024 * 1024;   // 5 MB (Table 4.3)
const PAYMENT_DEADLINE_HRS = 48;                // FR-27
const PAYMENT_UPLOAD_DIR   = __DIR__ . '/../uploads/payments';

// ---------- Look-ups ----------

// One order with the customer's details. Pass $userId to make sure the order belongs to that customer.
function payment_order(int $orderId, ?int $userId = null): ?array
{
    $sql = 'SELECT o.*, u.full_name, u.email, u.phone, cs.location AS slot_location, cs.slot_time
            FROM orders o
            JOIN users u ON u.user_id = o.user_id
            LEFT JOIN collection_slot cs ON cs.slot_id = o.slot_id
            WHERE o.order_id = ?' . ($userId !== null ? ' AND o.user_id = ?' : '');
    $s = db()->prepare($sql);
    $s->execute($userId !== null ? [$orderId, $userId] : [$orderId]);
    return $s->fetch() ?: null;
}

function payment_order_items(int $orderId): array
{
    $s = db()->prepare('SELECT p.name, ps.size_label, oi.quantity, oi.unit_price, (oi.quantity * oi.unit_price) AS line_total
                        FROM order_item oi
                        JOIN product p       ON p.product_id = oi.product_id
                        JOIN product_size ps ON ps.size_id   = oi.size_id
                        WHERE oi.order_id = ? ORDER BY oi.item_id');
    $s->execute([$orderId]);
    return $s->fetchAll();
}

// All payment attempts for an order, newest first (supports reject + re-upload)
function payment_history(int $orderId): array
{
    $s = db()->prepare('SELECT p.*, a.full_name AS verified_by_name
                        FROM payment p LEFT JOIN users a ON a.user_id = p.verified_by
                        WHERE p.order_id = ? ORDER BY p.payment_id DESC');
    $s->execute([$orderId]);
    return $s->fetchAll();
}

function payment_latest(int $orderId): ?array
{
    return payment_history($orderId)[0] ?? null;
}

// QR image uploaded by the admin (FR-45, Package 6) or the demo QR
function payment_qr_url(): string
{
    try {
        $s = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'payment_qr'");
        $s->execute();
        $path = $s->fetchColumn();
        if ($path && is_file(__DIR__ . '/../' . ltrim($path, '/'))) return url($path);
    } catch (Throwable $ex) { /* fall back to demo QR */ }
    return url('assets/images/payment-qr-demo.svg');
}

function payment_proof_url(int $paymentId): string
{
    return url('pages/payment_proof.php?payment_id=' . $paymentId);
}

// ---------- Deadline & status ----------

function payment_deadline(array $order): DateTime
{
    return (new DateTime($order['created_at']))->modify('+' . PAYMENT_DEADLINE_HRS . ' hours');
}

// FR-27: cancel orders that never received any payment proof within 48 hours.
// Called whenever a payment / order page is opened (no cron job needed on free hosting).
function payment_expire_overdue(): void
{
    db()->exec("UPDATE orders o SET o.status = 'cancelled'
                WHERE o.status = 'pending_payment'
                  AND o.created_at < (NOW() - INTERVAL " . PAYMENT_DEADLINE_HRS . " HOUR)
                  AND NOT EXISTS (SELECT 1 FROM payment p WHERE p.order_id = o.order_id)");
}

// Can the customer upload a proof now? (first time, or again after a rejection)
function payment_can_upload(array $order, ?array $latest): bool
{
    if ($latest === null) return $order['status'] === 'pending_payment';
    // After a rejection the admin should set the order back to pending_payment,
    // but we also accept payment_submitted so the customer is never stuck.
    return $latest['status'] === 'rejected'
        && in_array($order['status'], ['pending_payment', 'payment_submitted'], true);
}

// Text + colour class for status badges (UIR-17: always a text label, not colour only)
function payment_status_label(string $status): array
{
    $map = [
        'pending_payment'   => ['Awaiting payment', 'badge-warn'],
        'payment_submitted' => ['Payment submitted – awaiting verification', 'badge-info'],
        'confirmed'         => ['Payment verified – order confirmed', 'badge-ok'],
        'in_production'     => ['In production', 'badge-info'],
        'ready'             => ['Ready for collection / shipped', 'badge-ok'],
        'completed'         => ['Completed', 'badge-ok'],
        'cancelled'         => ['Cancelled', 'badge-bad'],
        'submitted'         => ['Submitted – awaiting verification', 'badge-info'],
        'verified'          => ['Verified', 'badge-ok'],
        'rejected'          => ['Rejected', 'badge-bad'],
    ];
    return $map[$status] ?? [ucwords(str_replace('_', ' ', $status)), 'badge-info'];
}

function payment_badge(string $status): string
{
    [$text, $class] = payment_status_label($status);
    return '<span class="status-badge ' . $class . '">' . e($text) . '</span>';
}

// Has the payment been verified? (receipt shows PAID only then)
function payment_is_paid(array $order): bool
{
    return in_array($order['status'], ['confirmed', 'in_production', 'ready', 'completed'], true);
}

// ---------- Upload ----------

/**
 * Validate and save a proof of payment. Throws DomainException with a user-friendly message.
 * Returns the new payment_id.
 */
function payment_submit_proof(int $orderId, int $userId, array $file, string $reference): int
{
    // Reference number: 4–30 letters or digits (Table 4.3)
    $reference = strtoupper(preg_replace('/\s+/', '', $reference)); // spaces are removed
    if (!preg_match('/^[A-Z0-9]{4,30}$/', $reference)) {
        throw new DomainException('Transaction reference must be 4–30 letters or digits (no spaces or symbols).');
    }

    // File checks – NFR-13: type, real file signature and size
    if (!isset($file['error']) || is_array($file['error'])) throw new DomainException('Please choose one file to upload.');
    if ($file['error'] === UPLOAD_ERR_NO_FILE) throw new DomainException('Please upload your proof of payment.');
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) throw new DomainException('The file is larger than 5 MB.');
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new DomainException('Upload failed. Please try again.');
    if ($file['size'] <= 0 || $file['size'] > PAYMENT_MAX_BYTES) throw new DomainException('The file must be smaller than 5 MB.');

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    if (!isset($allowed[$mime])) throw new DomainException('Only JPG, PNG or PDF files are accepted.');

    if ($mime === 'application/pdf') {
        $head = file_get_contents($file['tmp_name'], false, null, 0, 5);
        if ($head !== '%PDF-') throw new DomainException('That PDF file appears to be damaged.');
    } elseif (@getimagesize($file['tmp_name']) === false) {
        throw new DomainException('That image file appears to be damaged.');
    }

    // Random file name – never trust the user's file name
    if (!is_dir(PAYMENT_UPLOAD_DIR) && !mkdir(PAYMENT_UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('Cannot create uploads/payments folder.');
    }
    $fileName = 'order' . $orderId . '_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    $relative = 'uploads/payments/' . $fileName;   // stored in DB (IR-10: path only)
    $target   = PAYMENT_UPLOAD_DIR . '/' . $fileName;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Lock the order row so a double-click cannot create two payments (NFR-20)
        $s = $pdo->prepare('SELECT order_id, status, created_at FROM orders WHERE order_id = ? AND user_id = ? FOR UPDATE');
        $s->execute([$orderId, $userId]);
        $order = $s->fetch();
        if (!$order) throw new DomainException('Order not found.');

        $s = $pdo->prepare('SELECT status FROM payment WHERE order_id = ? ORDER BY payment_id DESC LIMIT 1');
        $s->execute([$orderId]);
        $last = $s->fetch() ?: null;

        if (!payment_can_upload($order, $last)) {
            throw new DomainException('This order is not waiting for a payment proof.');
        }
        if ($last === null && new DateTime() > payment_deadline($order)) {
            throw new DomainException('The 48-hour payment window for this order has ended.');
        }

        if (!move_uploaded_file($file['tmp_name'], $target)) throw new RuntimeException('move_uploaded_file failed');

        $s = $pdo->prepare("INSERT INTO payment (order_id, proof_path, reference_no, status) VALUES (?, ?, ?, 'submitted')");
        $s->execute([$orderId, $relative, $reference]);
        $paymentId = (int) $pdo->lastInsertId();

        $pdo->prepare("UPDATE orders SET status = 'payment_submitted' WHERE order_id = ?")->execute([$orderId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if (is_file($target)) @unlink($target);
        throw $ex;
    }

    return $paymentId;
}

// ---------- Emails (Table 4.8) ----------

function payment_items_table(array $items, array $order): string
{
    $rows = '';
    foreach ($items as $it) {
        $rows .= '<tr><td style="padding:6px;border-bottom:1px solid #ddd">' . e($it['name']) . ' (' . e($it['size_label']) . ')</td>'
               . '<td style="padding:6px;border-bottom:1px solid #ddd;text-align:center">' . (int) $it['quantity'] . '</td>'
               . '<td style="padding:6px;border-bottom:1px solid #ddd;text-align:right">' . format_rm($it['line_total']) . '</td></tr>';
    }
    return '<table style="width:100%;border-collapse:collapse;font-size:14px">'
         . '<tr style="background:#eef1f6"><th style="padding:6px;text-align:left">Item</th><th style="padding:6px">Qty</th><th style="padding:6px;text-align:right">Amount</th></tr>'
         . $rows
         . '<tr><td colspan="2" style="padding:6px;text-align:right">Delivery fee</td><td style="padding:6px;text-align:right">' . format_rm($order['delivery_fee']) . '</td></tr>'
         . '<tr><td colspan="2" style="padding:6px;text-align:right"><strong>Total</strong></td><td style="padding:6px;text-align:right"><strong>' . format_rm($order['total_amount']) . '</strong></td></tr>'
         . '</table>';
}

// FR-20: "Order submitted" – order ID, items, total, QR instructions, 48-hour deadline
function payment_email_order_submitted(int $orderId): bool
{
    $order = payment_order($orderId);
    if (!$order) return false;
    $deadline = payment_deadline($order)->format('d M Y, g:i a');
    $html = '<p>Hi ' . e($order['full_name']) . ',</p>'
          . '<p>Thank you for your order <strong>' . e($order['order_code']) . '</strong>.</p>'
          . payment_items_table(payment_order_items($orderId), $order)
          . '<h3 style="color:#1F3864">How to pay</h3><ol>'
          . '<li>Open the payment page and scan our DuitNow QR with your banking or e-wallet app.</li>'
          . '<li>Pay exactly <strong>' . format_rm($order['total_amount']) . '</strong>.</li>'
          . '<li>Upload your payment screenshot / receipt and enter the transaction reference number.</li></ol>'
          . '<p style="color:#b3261e"><strong>Please pay before ' . e($deadline) . '.</strong> Unpaid orders are cancelled automatically after 48 hours.</p>'
          . email_button('Pay now', absolute_url('pages/payment.php?order_id=' . $orderId));
    return send_email($order['email'], $order['full_name'], 'Order ' . $order['order_code'] . ' received – please complete payment', $html);
}

// Customer: "we got your proof" + Admins: "new payment proof" alert with link
function payment_email_proof_received(int $paymentId): void
{
    $s = db()->prepare('SELECT * FROM payment WHERE payment_id = ?');
    $s->execute([$paymentId]);
    $pay = $s->fetch();
    if (!$pay) return;
    $order = payment_order((int) $pay['order_id']);

    $html = '<p>Hi ' . e($order['full_name']) . ',</p>'
          . '<p>We have received your proof of payment for order <strong>' . e($order['order_code']) . '</strong>.</p>'
          . '<p>Reference no.: <strong>' . e($pay['reference_no']) . '</strong><br>Amount: <strong>' . format_rm($order['total_amount']) . '</strong></p>'
          . '<p>Our team will verify it soon. You will get another email once it is verified.</p>'
          . email_button('View transaction details', absolute_url('pages/receipt.php?order_id=' . $order['order_id']));
    send_email($order['email'], $order['full_name'], 'Payment proof received – ' . $order['order_code'], $html);

    // Alert every administrator
    $admins = db()->query("SELECT email, full_name FROM users WHERE role = 'admin'")->fetchAll();
    $adminHtml = '<p>A new payment proof was uploaded.</p>'
               . '<p>Order: <strong>' . e($order['order_code']) . '</strong><br>Customer: ' . e($order['full_name']) . ' (' . e($order['email']) . ')'
               . '<br>Amount: <strong>' . format_rm($order['total_amount']) . '</strong><br>Reference no.: ' . e($pay['reference_no']) . '</p>'
               . email_button('Open in admin panel', absolute_url('admin/index.php'));
    foreach ($admins as $a) {
        send_email($a['email'], $a['full_name'], '[Admin] New payment proof – ' . $order['order_code'], $adminHtml);
    }
}

/**
 * FR-26: email the customer after the admin verifies or rejects a payment.
 * Package 6 calls this right after updating payment.status (and orders.status).
 * Verified -> receipt PDF attached. Rejected -> reason + re-upload link.
 */
function payment_email_result(int $paymentId): bool
{
    $s = db()->prepare('SELECT * FROM payment WHERE payment_id = ?');
    $s->execute([$paymentId]);
    $pay = $s->fetch();
    if (!$pay || $pay['status'] === 'submitted') return false;
    $order = payment_order((int) $pay['order_id']);

    if ($pay['status'] === 'verified') {
        require_once __DIR__ . '/receipt_pdf.php';
        $pdf = receipt_pdf_string((int) $order['order_id']);
        $html = '<p>Hi ' . e($order['full_name']) . ',</p>'
              . '<p>Good news! Your payment for order <strong>' . e($order['order_code']) . '</strong> has been <strong style="color:#1e7a3c">verified</strong>. Your order is confirmed and will be included in the next production batch.</p>'
              . '<p>Your official receipt is attached as a PDF.</p>'
              . email_button('View receipt online', absolute_url('pages/receipt.php?order_id=' . $order['order_id']));
        return send_email($order['email'], $order['full_name'], 'Payment verified – ' . $order['order_code'], $html,
            [['name' => 'Receipt-' . $order['order_code'] . '.pdf', 'data' => $pdf, 'type' => 'application/pdf']]);
    }

    $html = '<p>Hi ' . e($order['full_name']) . ',</p>'
          . '<p>Unfortunately we could not verify your payment for order <strong>' . e($order['order_code']) . '</strong>.</p>'
          . '<p><strong>Reason:</strong> ' . e($pay['reject_reason'] ?: 'Not stated') . '</p>'
          . '<p>Please upload a clearer or correct proof of payment using the button below.</p>'
          . email_button('Upload proof again', absolute_url('pages/payment.php?order_id=' . $order['order_id']));
    return send_email($order['email'], $order['full_name'], 'Payment rejected – action needed for ' . $order['order_code'], $html);
}
