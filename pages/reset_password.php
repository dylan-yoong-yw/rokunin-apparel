<?php
require_once __DIR__.'/../includes/init.php';
$pageTitle='Reset Password'; $pageStyles=['assets/css/account.css']; $error='';
$token=$_POST['token']??$_GET['token']??''; $valid=is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token); $hash=$valid?hash('sha256',$token):'';
if($valid){$s=db()->prepare('SELECT user_id FROM password_resets WHERE token_hash=? AND expires_at>NOW()');$s->execute([$hash]);$valid=(bool)$s->fetch();}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify(); $password=$_POST['password']??'';
 if(!$valid) $error='Invalid or expired reset link.';
 elseif(!preg_match('/^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s])[!-~]{6,8}$/D',$password)||$password!==($_POST['confirm_password']??'')) $error='Invalid password or passwords do not match.';
 else {$pdo=db();$pdo->beginTransaction();try{$s=$pdo->prepare('SELECT user_id FROM password_resets WHERE token_hash=? AND expires_at>NOW() FOR UPDATE');$s->execute([$hash]);$row=$s->fetch();if(!$row){$pdo->rollBack();$valid=false;$error='Reset link expired or already used.';}else{$s=$pdo->prepare('UPDATE users SET password_hash=? WHERE user_id=?');$s->execute([password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);$s=$pdo->prepare('DELETE FROM password_resets WHERE user_id=?');$s->execute([$row['user_id']]);$pdo->commit();if(is_logged_in()) logout_user();redirect('pages/login.php?reset=1');}}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();throw $ex;}}
}
header('Referrer-Policy: no-referrer'); require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>Reset Password</h1><?php if($error): ?><p class="account-error"><?=e($error)?></p><?php endif; ?>
<?php if($valid): ?><form method="post" data-account><?=csrf_field()?><input type="hidden" name="token" value="<?=e($token)?>"><label>New password<input type="password" name="password" minlength="6" maxlength="8" autocomplete="new-password" data-new-password required></label><small>6–8 characters, uppercase, number, special character, no spaces.</small><label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" required></label><button>Reset password</button></form><?php else: ?><p>Invalid or expired reset link.</p><a href="<?=url('pages/forgot_password.php')?>">Request another link</a><?php endif; ?></section><script src="<?=url('assets/js/validation.js')?>"></script>
<?php require __DIR__.'/../includes/footer.php'; ?>
