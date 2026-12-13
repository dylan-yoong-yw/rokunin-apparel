<?php
/*
 * Reviews page (SRS FR-36, FR-37)
 * - Everyone can read visible reviews (first name only, "Verified Buyer").
 * - A logged-in customer can review a design they bought in a COMPLETED order,
 *   once per design.
 */
require_once __DIR__ . '/../includes/init.php';

$pdo      = db();
$user     = current_user();
$errors   = [];
$old      = ['product_id' => 0, 'rating' => 0, 'comment' => ''];

// ---------- Designs this customer can still review ----------
// Bought in a completed order, and not reviewed yet.
function reviewable_products(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT oi.product_id, p.name, MAX(o.order_id) AS order_id
           FROM orders o
           JOIN order_item oi ON oi.order_id = o.order_id
           JOIN product p     ON p.product_id = oi.product_id
          WHERE o.user_id = ?
            AND o.status = 'completed'
            AND NOT EXISTS (
                SELECT 1 FROM review r
                 WHERE r.user_id = o.user_id AND r.product_id = oi.product_id
            )
          GROUP BY oi.product_id, p.name
          ORDER BY p.name"
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

$canReview = [];
if ($user !== null && $user['role'] === 'customer') {
    $canReview = reviewable_products($pdo, (int) $user['user_id']);
}

// ---------- Submit a review ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    require_login();

    $old['product_id'] = (int) ($_POST['product_id'] ?? 0);
    $old['rating']     = (int) ($_POST['rating'] ?? 0);
    $old['comment']    = trim((string) ($_POST['comment'] ?? ''));

    // Find the matching eligible design (also proves the customer bought it)
    $match = null;
    foreach ($canReview as $item) {
        if ((int) $item['product_id'] === $old['product_id']) {
            $match = $item;
            break;
        }
    }

    if ($match === null) {
        $errors['product_id'] = 'Choose a design from one of your completed orders.';
    }
    if ($old['rating'] < 1 || $old['rating'] > 5) {
        $errors['rating'] = 'Choose a rating from 1 to 5 stars.';
    }
    $length = mb_strlen($old['comment']);
    if ($length < 5 || $length > 500) {
        $errors['comment'] = 'Write between 5 and 500 characters.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO review (user_id, product_id, order_id, rating, comment)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $user['user_id'],
            $old['product_id'],
            (int) $match['order_id'],
            $old['rating'],
            $old['comment'],
        ]);

        $_SESSION['review_notice'] = 'Thank you! Your review has been posted.';
        redirect('pages/reviews.php#all-reviews');
    }
}

// One-time success message after redirect
$notice = $_SESSION['review_notice'] ?? '';
unset($_SESSION['review_notice']);

// ---------- Read visible reviews ----------
$reviews = $pdo->query(
    'SELECT r.rating, r.comment, r.created_at, r.product_id,
            p.name AS product_name, u.full_name
       FROM review r
       JOIN product p ON p.product_id = r.product_id
       JOIN users u   ON u.user_id = r.user_id
      WHERE r.is_visible = 1
      ORDER BY r.created_at DESC
      LIMIT 100'
)->fetchAll();

$summary = $pdo->query(
    'SELECT COUNT(*) AS total, AVG(rating) AS average FROM review WHERE is_visible = 1'
)->fetch();

// Designs that have reviews, for the filter dropdown
$designs = [];
foreach ($reviews as $r) {
    $designs[(int) $r['product_id']] = $r['product_name'];
}
asort($designs);

$pageTitle   = 'Reviews';
$pageStyles  = ['assets/css/catalogue.css', 'assets/css/pages.css'];
$pageScripts = ['assets/js/pages.js'];
require __DIR__ . '/../includes/header.php';
?>

<section class="container section info-page">
    <h1>Customer Reviews</h1>

    <?php if ((int) $summary['total'] > 0): ?>
        <p class="page-intro">
            <span class="review-stars"><?= number_format((float) $summary['average'], 1) ?>/5</span>
            from <?= (int) $summary['total'] ?> verified review<?= (int) $summary['total'] === 1 ? '' : 's' ?>.
        </p>
    <?php endif; ?>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($notice) ?></div>
    <?php endif; ?>

    <!-- ---------- Write a review ---------- -->
    <div class="info-card">
        <h2>Write a review</h2>

        <?php if ($user === null): ?>
            <p>Only verified buyers can review. <a href="<?= url('pages/login.php') ?>">Log in</a> to review a jersey from a completed order.</p>
        <?php elseif ($user['role'] !== 'customer'): ?>
            <p class="muted">Administrators cannot post reviews.</p>
        <?php elseif (empty($canReview)): ?>
            <p class="muted">You can review a design once your order for it is completed. Nothing to review right now.</p>
        <?php else: ?>
            <form method="post" class="form" id="review-form" novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="product_id">Design</label>
                    <select id="product_id" name="product_id" required>
                        <option value="">Choose a design you bought</option>
                        <?php foreach ($canReview as $item): ?>
                            <option value="<?= (int) $item['product_id'] ?>" <?= (int) $item['product_id'] === $old['product_id'] ? 'selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="field-error" data-error-for="product_id" <?= isset($errors['product_id']) ? '' : 'hidden' ?>><?= e($errors['product_id'] ?? '') ?></p>
                </div>

                <fieldset class="form-group star-input">
                    <legend>Rating</legend>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input type="radio" id="star-<?= $i ?>" name="rating" value="<?= $i ?>" <?= $old['rating'] === $i ? 'checked' : '' ?>>
                        <label for="star-<?= $i ?>" title="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>">&#9733;</label>
                    <?php endfor; ?>
                    <p class="field-error" data-error-for="rating" <?= isset($errors['rating']) ? '' : 'hidden' ?>><?= e($errors['rating'] ?? '') ?></p>
                </fieldset>

                <div class="form-group">
                    <label for="comment">Comment</label>
                    <textarea id="comment" name="comment" maxlength="500" required placeholder="How is the fit, fabric and print?"><?= e($old['comment']) ?></textarea>
                    <p class="muted small-note"><span id="comment-count"><?= mb_strlen($old['comment']) ?></span>/500</p>
                    <p class="field-error" data-error-for="comment" <?= isset($errors['comment']) ? '' : 'hidden' ?>><?= e($errors['comment'] ?? '') ?></p>
                </div>

                <button type="submit" class="btn btn-primary">Post review</button>
            </form>
        <?php endif; ?>
    </div>

    <!-- ---------- All reviews ---------- -->
    <div id="all-reviews">
        <div class="product-reviews-header">
            <h2>All reviews</h2>
            <?php if (count($designs) > 1): ?>
                <label class="review-filter">
                    <span>Show</span>
                    <select id="review-filter">
                        <option value="all">All designs</option>
                        <?php foreach ($designs as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
        </div>

        <?php if (empty($reviews)): ?>
            <p class="catalogue-empty">No reviews yet. Verified buyers can leave a review after their order is completed.</p>
        <?php else: ?>
            <div class="review-list" id="review-list">
                <?php foreach ($reviews as $review): ?>
                    <?php
                    // Privacy: show the first name only (NFR-27)
                    $nameParts = preg_split('/\s+/', trim((string) $review['full_name']));
                    $firstName = $nameParts[0] ?? 'Customer';
                    $stars     = max(1, min(5, (int) $review['rating']));
                    ?>
                    <article class="review-card" data-product="<?= (int) $review['product_id'] ?>">
                        <div class="review-card-top">
                            <div>
                                <strong><?= e($firstName) ?></strong>
                                <span class="verified-badge">Verified Buyer</span>
                            </div>
                            <time class="muted" datetime="<?= e($review['created_at']) ?>">
                                <?= e(date('d M Y', strtotime((string) $review['created_at']))) ?>
                            </time>
                        </div>
                        <p class="review-product">
                            <a href="<?= url('pages/product.php?id=' . (int) $review['product_id']) ?>"><?= e($review['product_name']) ?></a>
                        </p>
                        <p class="review-stars" aria-label="<?= $stars ?> out of 5 stars">
                            <?= str_repeat('&#9733;', $stars) . str_repeat('&#9734;', 5 - $stars) ?>
                        </p>
                        <p class="review-comment"><?= nl2br(e($review['comment'])) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="catalogue-empty" id="review-filter-empty" hidden>No reviews for this design yet.</p>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>