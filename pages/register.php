<?php
require_once __DIR__.'/../includes/init.php';
$pageTitle='Register'; $pageStyles=['assets/css/account.css']; $error='';
if(is_logged_in()) redirect(is_admin()?'admin/index.php':'pages/dashboard.php');
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify();
 $name=trim($_POST['full_name']??''); $email=trim($_POST['email']??''); $phone=trim($_POST['phone']??''); $institution=trim($_POST['institution']??''); $password=$_POST['password']??'';
 if(!preg_match('/^[A-Za-z]+(?: [A-Za-z]+)*$/D',$name)||strlen($name)>100) $error='Enter a name containing letters and spaces only.';
 elseif(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>150) $error='Invalid email.';
 elseif(!preg_match('/^[0-9]{10,15}$/D',$phone)||strlen($institution)>100) $error='Invalid phone or institution.';
 elseif(!preg_match('/^(?=.*[A-Z])(?=.*[0-9])(?=.*[^A-Za-z0-9\s])[!-~]{6,8}$/D',$password)) $error='Invalid password format.';
 elseif($password!==($_POST['confirm_password']??'')) $error='Passwords do not match.';
 else {try {$s=db()->prepare("INSERT INTO users(full_name,email,phone,password_hash,role,institution) VALUES(?,?,?,?,'customer',?)"); $s->execute([$name,$email,$phone,password_hash($password,PASSWORD_DEFAULT),$institution]); redirect('pages/login.php?registered=1');} catch(PDOException $ex){if($ex->getCode()!=='23000') throw $ex; $error='Email already registered.';}}
}
require __DIR__.'/../includes/header.php';
?>
<section class="account-container"><h1>Create Account</h1>
<?php if($error): ?><p class="account-error"><?=e($error)?></p><?php endif; ?>
<form method="post" data-account><?=csrf_field()?>
<label>Full name<input name="full_name" maxlength="100" required value="<?=e($name??'')?>"></label>
<label>Email<input type="email" name="email" maxlength="150" required value="<?=e($email??'')?>"></label>
<label>Phone<input type="tel" name="phone" pattern="[0-9]{10,15}" required value="<?=e($phone??'')?>"></label>
<label>Institution (optional)<input name="institution" maxlength="100" value="<?=e($institution??'')?>"></label>
<label>Password<input type="password" name="password" minlength="6" maxlength="8" autocomplete="new-password" required data-new-password></label><small>6–8 characters, uppercase, number, special character, no spaces.</small>
<label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" required></label>
<button>Register</button></form><p>Already registered? <a href="<?=url('pages/login.php')?>">Login</a></p></section>
<script src="<?=url('assets/js/validation.js')?>"></script>
<?php require __DIR__.'/../includes/footer.php'; ?>
