<?php
require_once __DIR__.'/../includes/init.php';
require_login();
if($_SERVER['REQUEST_METHOD']==='POST'){csrf_verify(); logout_user(); redirect('pages/login.php');}
$pageTitle='Logout'; $pageStyles=['assets/css/account.css']; require __DIR__.'/../includes/header.php'; ?>
<section class="account-container"><h1>Log out?</h1><form method="post"><?=csrf_field()?><button>Confirm logout</button></form><a href="<?=url('index.php')?>">Cancel</a></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
