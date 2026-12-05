<?php
require_once __DIR__.'/../includes/init.php';
$pageTitle='Forgot Password'; $pageStyles=['assets/css/account.css']; $sent=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify(); $email=trim($_POST['email']??''); $sent=true;
 if(time()-($_SESSION['reset_requested_at']??0)>=60){
 $_SESSION['reset_requested_at']=time();
 $s=db()->prepare('SELECT user_id,email FROM users WHERE email=?'); $s->execute([$email]); $user=$s->fetch();
 if($user){
 $token=bin2hex(random_bytes(32)); $hash=hash('sha256',$token);
 $s=db()->prepare('INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE)) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at)'); $s->execute([$user['user_id'],$hash]);
 // Configure APP_PUBLIC_URL and PHP mail transport before enabling email delivery.
 $base=defined('APP_PUBLIC_URL')?rtrim(APP_PUBLIC_URL,'/'):'http://localhost'.BASE_URL;
 $link=$base.'/pages/reset_password.php?token='.$token;
 if(defined('RESET_MAIL_FROM') && defined('APP_PUBLIC_URL')){
 if(!mail($user['email'],'Rokunin Apparel password reset',"Reset your password within 30 minutes:\n".$link,'From: '.RESET_MAIL_FROM)) error_log('Password reset email failed.');
 } else {error_log('Password reset email transport is not configured.');}
 }
 }
}
require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>Forgot Password</h1><?php if($sent): ?><p class="account-success">If an account exists, a reset link will be sent when email delivery is configured.</p><?php endif; ?>
<form method="post"><?=csrf_field()?><label>Email<input type="email" name="email" required></label><button>Request reset link</button></form><a href="<?=url('pages/login.php')?>">Back to login</a></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
