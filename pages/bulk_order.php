<?php
/*
 * Bulk Order inquiry page (SRS FR-41)
 * Clubs, faculties and sports teams ask for a quote for 10+ jerseys.
 * Saved to the bulk_inquiry table; a confirmation email is sent if email is set up.
 */
require_once __DIR__ . '/../includes/init.php';
require_once __DIR__ . '/../includes/mailer.php';

$pdo    = db();
$user   = current_user();
$errors = [];

$minQuantity  = 10;
$minLeadDays  = 14; // production needs about two weeks
$earliestDate = date('Y-m-d', strtotime("+{$minLeadDays} days"));

// Designs for the dropdown
$designOptions = ['Rising Sun', 'Kappa', 'Path of Flowers', 'Custom design'];
$styleOptions  = ['Roundneck', 'Roundneck Long Sleeve', 'Polo', 'Polo Long Sleeve'];

// Form values (pre-filled from the logged-in account)
$old = [
    'rep_name'       => $user['full_name'] ?? '',
    'organisation'   => '',
    'email'          => $user['email'] ?? '',
    'phone'          => '',
    'design'         => '',
    'style'          => '',
    'est_quantity'   => '',
    'size_breakdown' => '',
    'required_date'  => '',
    'remarks'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    foreach ($old as $key => $value) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    // ---------- Server-side validation ----------
    if (!preg_match('/^[A-Za-z]+(?: [A-Za-z]+)*$/', $old['rep_name']) || mb_strlen($old['rep_name']) > 100) {
        $errors['rep_name'] = 'Enter a name using letters and spaces only.';
    }
    if ($old['organisation'] === '' || mb_strlen($old['organisation']) > 150) {
        $errors['organisation'] = 'Enter your club, faculty or team name.';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 150) {
        $errors['email'] = 'Enter a valid email address.';
    }
    $phoneDigits = preg_replace('/[\s-]/', '', $old['phone']);
    if (!preg_match('/^\+?[0-9]{10,14}$/', $phoneDigits)) {
        $errors['phone'] = 'Enter a phone number with 10–14 digits.';
    }
    if (!in_array($old['design'], $designOptions, true)) {
        $errors['design'] = 'Choose a design.';
    }
    if (!in_array($old['style'], $styleOptions, true)) {
        $errors['style'] = 'Choose a jersey style.';
    }
    if (!ctype_digit($old['est_quantity']) || (int) $old['est_quantity'] < $minQuantity || (int) $old['est_quantity'] > 1000) {
        $errors['est_quantity'] = "Bulk orders start from {$minQuantity} pieces (maximum 1000).";
    }
    if (mb_strlen($old['size_breakdown']) > 500) {
        $errors['size_breakdown'] = 'Keep the size breakdown under 500 characters.';
    }
    $date = DateTime::createFromFormat('Y-m-d', $old['required_date']);
    if (!$date || $date->format('Y-m-d') !== $old['required_date'] || $old['required_date'] < $earliestDate) {
        $errors['required_date'] = "Choose a date on or after " . date('d M Y', strtotime($earliestDate)) . " (about {$minLeadDays} days for production).";
    }
    if (mb_strlen($old['remarks']) > 1000) {
        $errors['remarks'] = 'Keep remarks under 1000 characters.';
    }

    // ---------- Save ----------
    if (empty($errors)) {
        // design_request keeps the design, style and remarks together
        $designRequest = $old['design'] . ' – ' . $old['style'];
        if ($old['remarks'] !== '') {
            $designRequest .= "\nRemarks: " . $old['remarks'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO bulk_inquiry
                (rep_name, organisation, email, phone, design_request, est_quantity, size_breakdown, required_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $old['rep_name'],
            $old['organisation'],
            $old['email'],
            $phoneDigits,
            $designRequest,
            (int) $old['est_quantity'],
            $old['size_breakdown'] !== '' ? $old['size_breakdown'] : null,
            $old['required_date'],
        ]);
        $bulkId = (int) $pdo->lastInsertId();

        // Confirmation email (skipped quietly if email is not set up)
        if (mail_configured()) {
            $body = email_layout(
                'We received your bulk order inquiry',
                '<p>Hi ' . e($old['rep_name']) . ',</p>'
                . '<p>Thank you for your interest in Rokunin Apparel. Here is a summary of your request (reference <strong>BULK-' . $bulkId . '</strong>):</p>'
                . '<ul>'
                . '<li>Organisation: ' . e($old['organisation']) . '</li>'
                . '<li>Design: ' . e($old['design']) . ' (' . e($old['style']) . ')</li>'
                . '<li>Estimated quantity: ' . (int) $old['est_quantity'] . '</li>'
                . '<li>Needed by: ' . e(date('d M Y', strtotime($old['required_date']))) . '</li>'
                . '</ul>'
                . '<p>Our team will reply with a quotation soon.</p>'
            );
            send_email($old['email'], $old['rep_name'], 'Bulk order inquiry received (BULK-' . $bulkId . ')', $body);
        }

        $_SESSION['bulk_notice'] = 'Thank you! Your inquiry BULK-' . $bulkId . ' has been sent. We will contact you with a quotation soon.';
        redirect('pages/bulk_order.php');
    }
}

$notice = $_SESSION['bulk_notice'] ?? '';
unset($_SESSION['bulk_notice']);

// Small helper to print a field's error message
function field_error(array $errors, string $field): string
{
    $hidden = isset($errors[$field]) ? '' : ' hidden';
    return '<p class="field-error" data-error-for="' . e($field) . '"' . $hidden . '>' . e($errors[$field] ?? '') . '</p>';
}

$pageTitle   = 'Bulk Orders';
$pageStyles  = ['assets/css/pages.css'];
$pageScripts = ['assets/js/pages.js'];
require __DIR__ . '/../includes/header.php';
?>

<section class="container section info-page">
    <h1>Bulk Orders</h1>
    <p class="page-intro">Ordering for a club, faculty or sports team? Get special pricing for
        <strong><?= $minQuantity ?> or more jerseys</strong>. Tell us what you need and we'll send you a quotation.</p>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">Please fix the highlighted fields below.</div>
    <?php endif; ?>

    <div class="info-card">
        <form method="post" class="form bulk-form" id="bulk-form" novalidate
              data-min-qty="<?= $minQuantity ?>" data-earliest-date="<?= e($earliestDate) ?>">
            <?= csrf_field() ?>

            <h2>Contact details</h2>
            <div class="form-grid-2">
                <div class="form-group">
                    <label for="rep_name">Representative name</label>
                    <input type="text" id="rep_name" name="rep_name" maxlength="100" required value="<?= e($old['rep_name']) ?>">
                    <?= field_error($errors, 'rep_name') ?>
                </div>
                <div class="form-group">
                    <label for="organisation">Organisation</label>
                    <input type="text" id="organisation" name="organisation" maxlength="150" required
                           placeholder="e.g. FCSIT Futsal Club" value="<?= e($old['organisation']) ?>">
                    <?= field_error($errors, 'organisation') ?>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="150" required value="<?= e($old['email']) ?>">
                    <?= field_error($errors, 'email') ?>
                </div>
                <div class="form-group">
                    <label for="phone">Phone</label>
                    <input type="tel" id="phone" name="phone" maxlength="16" required placeholder="e.g. 0123456789" value="<?= e($old['phone']) ?>">
                    <?= field_error($errors, 'phone') ?>
                </div>
            </div>

            <h2>Order details</h2>
            <div class="form-grid-2">
                <div class="form-group">
                    <label for="design">Design</label>
                    <select id="design" name="design" required>
                        <option value="">Choose a design</option>
                        <?php foreach ($designOptions as $option): ?>
                            <option <?= $old['design'] === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'design') ?>
                </div>
                <div class="form-group">
                    <label for="style">Style</label>
                    <select id="style" name="style" required>
                        <option value="">Choose a style</option>
                        <?php foreach ($styleOptions as $option): ?>
                            <option <?= $old['style'] === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= field_error($errors, 'style') ?>
                </div>
                <div class="form-group">
                    <label for="est_quantity">Estimated quantity</label>
                    <input type="number" id="est_quantity" name="est_quantity" min="<?= $minQuantity ?>" max="1000" required value="<?= e($old['est_quantity']) ?>">
                    <?= field_error($errors, 'est_quantity') ?>
                </div>
                <div class="form-group">
                    <label for="required_date">Needed by</label>
                    <input type="date" id="required_date" name="required_date" min="<?= e($earliestDate) ?>" required value="<?= e($old['required_date']) ?>">
                    <?= field_error($errors, 'required_date') ?>
                </div>
            </div>

            <div class="form-group">
                <label for="size_breakdown">Size breakdown <span class="muted">(optional)</span></label>
                <input type="text" id="size_breakdown" name="size_breakdown" maxlength="500"
                       placeholder="e.g. S:5, M:10, L:8, XL:2" value="<?= e($old['size_breakdown']) ?>">
                <?= field_error($errors, 'size_breakdown') ?>
            </div>

            <div class="form-group">
                <label for="remarks">Remarks / custom request <span class="muted">(optional)</span></label>
                <textarea id="remarks" name="remarks" maxlength="1000" placeholder="Team name or numbers on the back, custom colours, logos..."><?= e($old['remarks']) ?></textarea>
                <?= field_error($errors, 'remarks') ?>
            </div>

            <button type="submit" class="btn btn-primary">Send inquiry</button>
        </form>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>