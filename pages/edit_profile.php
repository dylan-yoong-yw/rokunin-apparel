<?php
require_once __DIR__.'/../includes/init.php'; require_login(); if(is_admin()) redirect('admin/index.php');
$id=current_user()['user_id']; $s=db()->prepare('SELECT * FROM users WHERE user_id=?'); $s->execute([$id]); $user=$s->fetch(); if(!$user){logout_user();redirect('pages/login.php');}
$error=''; $pageTitle='Edit Profile'; $pageStyles=['assets/css/account.css'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_verify(); $name=trim($_POST['full_name']??''); $phone=trim($_POST['phone']??''); $institution=trim($_POST['institution']??''); $address=trim($_POST['default_address']??'');
 if(!preg_match('/^[A-Za-z]+(?: [A-Za-z]+)*$/D',$name)||strlen($name)>100) $error='Invalid name.';
 elseif(!preg_match('/^[0-9]{10,15}$/D',$phone)||strlen($institution)>100||strlen($address)>2000) $error='Invalid profile information.';
 else {$s=db()->prepare('UPDATE users SET full_name=?,phone=?,institution=?,default_address=? WHERE user_id=?');$s->execute([$name,$phone,$institution,$address,$id]); $_SESSION['user']['full_name']=$name; redirect('pages/dashboard.php?updated=1');}
}
require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>Edit Profile</h1><?php if($error): ?><p class="account-error"><?=e($error)?></p><?php endif; ?>
<form method="post" data-account><?=csrf_field()?>
<label>Full name<input name="full_name" maxlength="100" required value="<?=e($name??$user['full_name'])?>"></label>
<label>Email<input type="email" value="<?=e($user['email'])?>" readonly></label>
<label>Phone<input name="phone" pattern="[0-9]{10,15}" required value="<?=e($phone??$user['phone'])?>"></label>
<label>Institution<input name="institution" maxlength="100" value="<?=e($institution??$user['institution'])?>"></label>
<label>Address<textarea name="default_address" maxlength="2000"><?=e($address??$user['default_address'])?></textarea></label><button>Save changes</button></form><a href="<?=url('pages/dashboard.php')?>">Cancel</a></section>
<script src="<?=url('assets/js/validation.js')?>"></script><?php require __DIR__.'/../includes/footer.php'; ?>
