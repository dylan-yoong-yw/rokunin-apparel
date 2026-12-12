<?php
require_once __DIR__.'/../includes/init.php'; require_login();
if(is_admin()) redirect('admin/index.php');
$s=db()->prepare('SELECT * FROM users WHERE user_id=?'); $s->execute([current_user()['user_id']]); $user=$s->fetch(); if(!$user){logout_user();redirect('pages/login.php');}
$pageTitle='My Account'; $pageStyles=['assets/css/account.css']; require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>My Account</h1><p>Welcome, <?=e($user['full_name'])?>!</p>
<?php if(isset($_GET['updated'])): ?><p class="account-success">Profile updated.</p><?php endif; ?>
<dl><?php foreach(['full_name'=>'Name','email'=>'Email','phone'=>'Phone','institution'=>'Institution','default_address'=>'Address','role'=>'Role'] as $key=>$label): ?><dt><?=e($label)?></dt><dd><?=e($user[$key]??'')?> </dd><?php endforeach; ?></dl>
<p><a href="<?=url('pages/edit_profile.php')?>">Edit profile</a></p><p><a href="<?=url('pages/orders.php')?>">My orders &amp; payments</a></p><form method="post" action="<?=url('pages/logout.php')?>"><?=csrf_field()?><button>Logout</button></form></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
