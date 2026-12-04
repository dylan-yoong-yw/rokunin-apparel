<?php
require_once __DIR__.'/../includes/init.php';
$pageTitle='Login'; $pageStyles=['assets/css/account.css']; $error='';
if(is_logged_in()) redirect(is_admin()?'admin/index.php':'pages/dashboard.php');
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify(); $email=trim($_POST['email']??'');
 $s=db()->prepare('SELECT * FROM users WHERE email=?'); $s->execute([$email]); $user=$s->fetch();
 if($user && password_verify($_POST['password']??'', $user['password_hash'])){login_user($user); redirect(is_admin()?'admin/index.php':'pages/dashboard.php');}
 $error='Invalid email or password.';
}
require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>Login</h1>
<?php if(isset($_GET['registered'])||isset($_GET['reset'])): ?><p class="account-success">Account ready. Please log in.</p><?php endif; ?>
<?php if($error): ?><p class="account-error"><?=e($error)?></p><?php endif; ?>
<form method="post"><?=csrf_field()?>
<label>Email<input type="email" name="email" autocomplete="username" required value="<?=e($email??'')?>"></label>
<label>Password<input type="password" name="password" autocomplete="current-password" required></label><button>Login</button></form>
<p><a href="<?=url('pages/forgot_password.php')?>">Forgot password?</a></p><p>New customer? <a href="<?=url('pages/register.php')?>">Register</a></p></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
