<?php
require_once __DIR__.'/../includes/init.php';

$pageTitle = 'Login';
$pageStyles = ['assets/css/account.css'];
$error = '';

// Preserve the intended destination for checkout logins.
$redirectTo = $_POST['redirect'] ?? $_GET['redirect'] ?? '';

// checkout.php sets checkout_pending when a guest tries to check out,
// so after login (or register + login) they go back to checkout.
$fromCheckout = $redirectTo === 'checkout' || !empty($_SESSION['checkout_pending']);

$destination = $fromCheckout
    ? 'pages/checkout.php'
    : 'pages/dashboard.php';

// Redirect users who are already logged in.
if (is_logged_in()) {
    redirect(is_admin() ? 'admin/index.php' : $destination);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $pdo = db();
    $pdo->beginTransaction();

    try {
        // Retrieve account and prevent concurrent login updates.
        $s = $pdo->prepare(
            'SELECT *,
            (locked_until > NOW()) AS is_locked
            FROM users WHERE email = ? FOR UPDATE'
        );

        $s->execute([$email]);
        $user = $s->fetch();

        if (!$user) {
            $error = 'Invalid email or password.';
        }

        // NFR-09: Prevent login during the 15-minute lockout.
        elseif ($user['is_locked']) {
            $error = 'Account temporarily locked. Please try again after 15 minutes.';
        }

        else {
            $failedAttempts = (int) $user['failed_attempts'];

            // Reset failed attempts if the lockout has expired.
            if ($user['locked_until'] !== null) {
                $failedAttempts = 0;

                $s = $pdo->prepare(
                    'UPDATE users
                     SET failed_attempts = 0,
                         locked_until = NULL
                     WHERE user_id = ?'
                );

                $s->execute([$user['user_id']]);
            }

            // Verify password.
            if (password_verify($password, $user['password_hash'])) {

                // Reset failed attempts after successful login.
                $s = $pdo->prepare(
                    'UPDATE users
                     SET failed_attempts = 0,
                         locked_until = NULL
                     WHERE user_id = ?'
                );

                $s->execute([$user['user_id']]);

                $pdo->commit();

                $user['failed_attempts'] = 0;
                $user['locked_until'] = null;

                login_user($user);

                // Redirect admin or customer to the correct page.
                redirect(
                    is_admin()
                        ? 'admin/index.php'
                        : $destination
                );

                exit;
            }

            // Increase failed login attempts.
            $failedAttempts++;

            // NFR-09: Lock account after five consecutive failed attempts.
            if ($failedAttempts >= 5) {
                $s = $pdo->prepare(
                    'UPDATE users
                     SET failed_attempts = ?,
                         locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                     WHERE user_id = ?'
                );

                $s->execute([
                    $failedAttempts,
                    $user['user_id']
                ]);

                $error = 'Too many unsuccessful login attempts. Your account has been locked for 15 minutes.';
            }

            else {
                $s = $pdo->prepare(
                    'UPDATE users
                     SET failed_attempts = ?
                     WHERE user_id = ?'
                );

                $s->execute([
                    $failedAttempts,
                    $user['user_id']
                ]);

                $error = 'Invalid email or password.';
            }
        }

        $pdo->commit();

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($ex->getMessage());
        $error = 'Unable to process login. Please try again.';
    }
}

require __DIR__.'/../includes/header.php';
?>

<section class="account-container">

    <h1>Login</h1>

    <?php if (isset($_GET['registered']) || isset($_GET['reset'])): ?>
        <p class="account-success">
            Account ready. Please log in.
        </p>
    <?php endif; ?>

    <?php if ($fromCheckout): ?>
        <p class="account-info">
            Log in to continue to checkout. Your cart is saved.
        </p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="account-error">
            <?= e($error) ?>
        </p>
    <?php endif; ?>

    <form method="post">

        <?= csrf_field() ?>

        <!-- Preserve checkout destination after form submission -->
        <input
            type="hidden"
            name="redirect"
            value="<?= $fromCheckout ? 'checkout' : '' ?>"
        >

        <label>
            Email
            <input
                type="email"
                name="email"
                autocomplete="username"
                required
                value="<?= e($email ?? '') ?>"
            >
        </label>

        <label>
            Password
            <input
                type="password"
                name="password"
                autocomplete="current-password"
                required
            >
        </label>

        <button>Login</button>

    </form>

    <p>
        <a href="<?= url('pages/forgot_password.php') ?>">
            Forgot password?
        </a>
    </p>

    <p>
        New customer?
        <a href="<?= url('pages/register.php') ?>">
            Register
        </a>
    </p>

</section>

<?php require __DIR__.'/../includes/footer.php'; ?>
