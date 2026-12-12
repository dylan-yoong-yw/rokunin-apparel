<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/cart.php';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_verify();
    try { cart_change($_POST); $_SESSION['cart_notice']='Cart updated.'; }
    catch (DomainException $ex) { $_SESSION['cart_error']=$ex->getMessage(); }
    catch (Throwable $ex) { error_log($ex->getMessage()); $_SESSION['cart_error']='Unable to update cart. Try again.'; }
    redirect('pages/cart.php');
}
$cart=cart_snapshot();
$notice=$_SESSION['cart_notice']??''; $error=$_SESSION['cart_error']??'';
unset($_SESSION['cart_notice'],$_SESSION['cart_error']);
$pageTitle='Shopping Cart'; $pageStyles=['assets/css/cart.css']; $pageScripts=['assets/js/cart.js'];
require __DIR__.'/../includes/header.php';
?>
<section class="container section cart-module" id="cart-module">
<h1>Shopping Cart</h1><p>Review your jerseys, selected sizes and quantities.</p>
<p id="cart-message" role="status" aria-live="polite" class="<?= $error?'alert alert-error':($notice?'alert alert-success':'') ?>"><?=e($error?:$notice)?></p>
<div class="cart-layout"><div class="cart-panel" id="cart-items">
<?php if (!$cart['items']): ?><p>Your cart is empty. <a href="<?=e(url('pages/shop.php'))?>">Browse the shop</a>.</p><?php endif; ?>
<?php foreach ($cart['items'] as $item): ?>
<article class="cart-item"><div><h3><?=e($item['name'])?></h3><p>Size <?=e($item['size'])?> · <?=cart_money($item['base'])?> base + <?=cart_money($item['surcharge'])?> surcharge</p><strong><?=cart_money($item['line'])?></strong></div>
<form method="post" class="cart-actions"><?=csrf_field()?><input type="hidden" name="key" value="<?=e($item['key'])?>"><label>Quantity <input type="number" name="qty" min="1" max="20" required value="<?=$item['qty']?>"></label><button class="btn btn-secondary" name="action" value="update">Update</button><button class="btn btn-danger" name="action" value="remove" formnovalidate>Remove</button></form></article>
<?php endforeach; ?>
<?php if ($cart['unavailable']): ?><form method="post" class="cart-actions"><p>Some products are no longer available.</p><?=csrf_field()?><button class="btn btn-secondary" name="action" value="clear_unavailable">Remove unavailable items</button></form><?php endif; ?>
</div><aside class="cart-panel cart-summary"><h2>Order Summary</h2><dl><dt>Base price</dt><dd id="cart-base"><?=cart_money($cart['base'])?></dd><dt>Size surcharge</dt><dd id="cart-surcharge"><?=cart_money($cart['surcharge'])?></dd><dt>Delivery</dt><dd>At checkout</dd><dt class="cart-total">Subtotal</dt><dd class="cart-total" id="cart-total"><?=cart_money($cart['subtotal'])?></dd></dl><a class="btn btn-primary cart-checkout" id="cart-checkout" <?=(!$cart['items']||$cart['unavailable'])?'hidden':''?> href="<?=e(url('pages/checkout.php'))?>">Proceed to Checkout</a><a href="<?=e(url('pages/shop.php'))?>">Continue shopping</a></aside></div>
</section>
<?php require __DIR__.'/../includes/footer.php'; ?>
