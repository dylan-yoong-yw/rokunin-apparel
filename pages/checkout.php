<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/cart.php';
header('Cache-Control: no-store');
if (!is_logged_in()) { $_SESSION['checkout_pending']=true; redirect('pages/register.php'); }
if (!cart_customer()) { http_response_code(403); exit('Checkout is for registered customers only.'); }
$user=current_user(); $uid=(int)$user['user_id'];
unset($_SESSION['checkout_pending']);
$step=filter_var($_GET['step']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]) ?: 1;
$error=''; $order=null;
function checkout_slot(int $id,bool $lock=false): ?array {
    $s=db()->prepare('SELECT slot_id,location,slot_time FROM collection_slot WHERE slot_id=? AND is_active=1 AND slot_time>=NOW()'.($lock?' FOR UPDATE':'')); $s->execute([$id]); return $s->fetch()?:null;
}
function checkout_quote(array $cart,array $delivery,bool $lock=false): array {
    if (!$cart['items']||$cart['unavailable']) throw new DomainException('Your cart contains no purchasable items or includes unavailable products. Return to the cart.');
    $fee=0; $slot=null;
    if (($delivery['method']??'')==='courier') { $fee=cart_courier_fee($lock); }
    elseif (($delivery['method']??'')==='meetup') { $slot=checkout_slot($delivery['slot_id'],$lock); if (!$slot) throw new DomainException('That collection slot is no longer available. Choose another delivery option.'); }
    else throw new DomainException('Choose a delivery method.');
    return ['cart'=>$cart,'delivery'=>$delivery,'slot'=>$slot,'fee'=>$fee,'total'=>$cart['subtotal']+$fee];
}
function checkout_signature(array $quote): string { return hash('sha256',json_encode($quote,JSON_THROW_ON_ERROR)); }
if ($step===5) {
    $orderId=filter_var($_GET['order_id']??0,FILTER_VALIDATE_INT);
    $s=db()->prepare('SELECT * FROM orders WHERE order_id=? AND user_id=?'); $s->execute([$orderId,$uid]); $order=$s->fetch();
    if (!$order) { http_response_code(404); exit('Order not found.'); }
    $s=db()->prepare('SELECT p.name,ps.size_label,oi.quantity,oi.unit_price FROM order_item oi JOIN product p ON p.product_id=oi.product_id JOIN product_size ps ON ps.size_id=oi.size_id WHERE oi.order_id=?'); $s->execute([$orderId]); $orderedItems=$s->fetchAll();
} else {
    $cart=cart_snapshot();
    if (!$cart['items']||$cart['unavailable']) redirect('pages/cart.php');
    $state=$_SESSION['checkout_state']??[];
    if (($state['uid']??null)!==$uid) $state=['uid'=>$uid,'stage'=>1];
    if ($step>($state['stage']??1)) redirect('pages/checkout.php?step='.($state['stage']??1));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_verify();
        try {
            $action=$_POST['action']??'';
            if ($step===1 && $action==='review_cart') { $state['stage']=2; unset($state['delivery'],$_SESSION['checkout_review']); $_SESSION['checkout_state']=$state; redirect('pages/checkout.php?step=2'); }
            if ($step===2 && $action==='confirm_account') { $state['stage']=3; unset($_SESSION['checkout_review']); $_SESSION['checkout_state']=$state; redirect('pages/checkout.php?step=3'); }
            if ($step===3 && $action==='delivery') {
                $method=$_POST['method']??''; $address=$_POST['address']??'';
                if (!is_string($address)) throw new DomainException('Invalid address.');
                $address=trim($address);
                if ($method==='courier') { if (strlen($address)<10||strlen($address)>1000) throw new DomainException('Enter a complete delivery address (10–1000 characters).'); $delivery=['method'=>'courier','address'=>$address,'slot_id'=>null]; }
                elseif ($method==='meetup') { $slotId=cart_int($_POST['slot_id']??null,1,2147483647); $delivery=['method'=>'meetup','address'=>null,'slot_id'=>$slotId]; }
                else throw new DomainException('Select a delivery method.');
                $quote=checkout_quote($cart,$delivery); $state['delivery']=$delivery; $state['stage']=4; $_SESSION['checkout_state']=$state; unset($_SESSION['checkout_review']); redirect('pages/checkout.php?step=4');
            }
            if ($step===4 && $action==='place_order') {
                $review=$_SESSION['checkout_review']??[]; $nonce=$_POST['review_token']??'';
                if (!is_string($nonce)||empty($review['token'])||!hash_equals($review['token'],$nonce)) throw new DomainException('Review your order again before confirming.');
                $pdo=db(); $pdo->beginTransaction();
                try {
                    $fresh=checkout_quote(cart_snapshot(true),$state['delivery'],true);
                    if (!hash_equals($review['signature'],checkout_signature($fresh))) throw new DomainException('The cart price or delivery details have changed. Review the updated total and confirm again.');
                    $code='RK'.strtoupper(bin2hex(random_bytes(8))); $d=$fresh['delivery'];
                    $s=$pdo->prepare("INSERT INTO orders(order_code,user_id,delivery_method,slot_id,delivery_address,delivery_fee,total_amount,status) VALUES(?,?,?,?,?,?,?,'pending_payment')");
                    $s->execute([$code,$uid,$d['method'],$d['slot_id'],$d['address'],number_format($fresh['fee']/100,2,'.',''),number_format($fresh['total']/100,2,'.','')]);
                    $id=(int)$pdo->lastInsertId();

if ($id < 1 || $id > 9999) {
    throw new DomainException('Order reference limit reached.');
}

$code = sprintf('RKN-%s-%04d', date('Y'), $id);

$updateCode = $pdo->prepare(
    'UPDATE orders SET order_code=? WHERE order_id=?'
);
$updateCode->execute([$code, $id]);
                    $s=$pdo->prepare('INSERT INTO order_item(order_id,product_id,size_id,quantity,unit_price) VALUES(?,?,?,?,?)');
                    foreach($fresh['cart']['items'] as $item) $s->execute([$id,$item['product_id'],$item['size_id'],$item['qty'],number_format($item['unit']/100,2,'.','')]);
                    $pdo->commit();
                    unset($_SESSION['cart'],$_SESSION['checkout_state'],$_SESSION['checkout_review']);
                    // Package 5: email the order confirmation + QR payment instructions (FR-20). A failed email never blocks the order.
                    try { require_once __DIR__.'/../includes/payment.php'; payment_email_order_submitted($id); } catch(Throwable $mailEx) { error_log('Order email: '.$mailEx->getMessage()); }
                    redirect('pages/checkout.php?step=5&order_id='.$id);
                } catch(Throwable $ex) { if($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
            }
            throw new DomainException('Invalid checkout action.');
        } catch (DomainException $ex) { $error=$ex->getMessage(); }
        catch (Throwable $ex) { error_log($ex->getMessage()); $error='Unable to process checkout. Please try again.'; }
    }
    if ($step===3) {
        $s=db()->prepare('SELECT default_address,phone FROM users WHERE user_id=?'); $s->execute([$uid]); $profile=$s->fetch()?:[];
        $slots=db()->query('SELECT slot_id,location,slot_time FROM collection_slot WHERE is_active=1 AND slot_time>=NOW() ORDER BY slot_time')->fetchAll();
        try { $fee=cart_courier_fee(); } catch(DomainException $ex) { $fee=null; }
        $method=$_POST['method']??($state['delivery']['method']??'courier'); $address=$_POST['address']??($state['delivery']['address']??($profile['default_address']??'')); $selected=$_POST['slot_id']??($state['delivery']['slot_id']??'');
    }
    if ($step===4) {
        try { $quote=checkout_quote($cart,$state['delivery']??[]); $_SESSION['checkout_review']=['token'=>bin2hex(random_bytes(32)),'signature'=>checkout_signature($quote)]; }
        catch(DomainException $ex) { $error=$ex->getMessage(); unset($_SESSION['checkout_review']); $quote=null; }
    }
}
$pageTitle='Checkout'; $pageStyles=['assets/css/cart.css']; $pageScripts=['assets/js/checkout.js']; require __DIR__.'/../includes/header.php';
?>
<section class="container section cart-module checkout-wrap">
<h1>Checkout</h1><ol class="checkout-steps" aria-label="Checkout progress"><?php foreach(['Cart review','Account','Delivery','Review order','Payment'] as $i=>$label): ?><li <?=($step===$i+1)?'aria-current="step"':''?>><?=$i+1?>. <?=e($label)?></li><?php endforeach; ?></ol>
<?php if($error): ?><p class="alert alert-error" role="alert"><?=e($error)?></p><?php endif; ?>
<div class="cart-panel">
<?php if($step===1): ?>
<h2>Review your cart</h2><ul class="checkout-order-list"><?php foreach($cart['items'] as $item): ?><li><span><?=e($item['name'])?> · <?=e($item['size'])?> × <?=$item['qty']?></span><strong><?=cart_money($item['line'])?></strong></li><?php endforeach; ?></ul><p>Subtotal: <strong><?=cart_money($cart['subtotal'])?></strong> (including size surcharges)</p>
<form method="post"><?=csrf_field()?><div class="checkout-actions"><a class="btn btn-secondary" href="<?=e(url('pages/cart.php'))?>">Edit cart</a><button class="btn btn-primary" name="action" value="review_cart">Continue</button></div></form>
<?php elseif($step===2): ?>
<h2>Confirm your account</h2><p>Name: <strong><?=e($user['full_name'])?></strong></p><p>Email: <?=e($user['email'])?></p><p>Orders will be linked to this registered account.</p><form method="post"><?=csrf_field()?><div class="checkout-actions"><a class="btn btn-secondary" href="?step=1">Back</a><button class="btn btn-primary" name="action" value="confirm_account">Continue to delivery</button></div></form>
<?php elseif($step===3): ?>
<h2>Choose delivery</h2><form method="post" class="checkout-form" id="checkout-delivery"><?=csrf_field()?>
<fieldset><legend>Delivery method</legend><label><input type="radio" name="method" value="courier" <?=$method==='courier'?'checked':''?> <?=$fee===null?'disabled':''?> required> Courier (<?=$fee===null?'unavailable':cart_money($fee)?>)</label><label><input type="radio" name="method" value="meetup" <?=$method==='meetup'?'checked':''?> <?=!$slots?'disabled':''?>> Meet-up collection (free)</label></fieldset>
<div id="courier-fields"><label>Delivery address<textarea name="address" maxlength="1000" minlength="10" rows="4" autocomplete="street-address"><?=e(is_string($address)?$address:'')?></textarea></label></div>
<div id="meetup-fields"><label>Collection slot<select name="slot_id"><option value="">Choose a slot</option><?php foreach($slots as $slot): ?><option value="<?=$slot['slot_id']?>" <?=((string)$selected===(string)$slot['slot_id'])?'selected':''?>><?=e($slot['location'].' – '.date('d M Y, g:i a',strtotime($slot['slot_time'])))?></option><?php endforeach; ?></select></label><?php if(!$slots): ?><p>No future collection slots are available. Choose courier.</p><?php endif; ?></div>
<p>Estimated total: <strong id="delivery-total" data-subtotal="<?=$cart['subtotal']?>" data-fee="<?=$fee??0?>"><?=cart_money($cart['subtotal']+($method==='courier'?($fee??0):0))?></strong></p><div class="checkout-actions"><a class="btn btn-secondary" href="?step=2">Back</a><button class="btn btn-primary" name="action" value="delivery">Review order</button></div></form>
<?php elseif($step===4): ?>
<h2>Review and place your order</h2><?php if($quote): ?><ul class="checkout-order-list"><?php foreach($quote['cart']['items'] as $item): ?><li><span><?=e($item['name'])?> · <?=e($item['size'])?> × <?=$item['qty']?></span><strong><?=cart_money($item['line'])?></strong></li><?php endforeach; ?></ul><dl class="checkout-totals"><dt>Base price</dt><dd><?=cart_money($cart['base'])?></dd><dt>Size surcharge</dt><dd><?=cart_money($cart['surcharge'])?></dd><dt>Delivery fee</dt><dd><?=cart_money($quote['fee'])?></dd><dt>Grand total</dt><dd><strong><?=cart_money($quote['total'])?></strong></dd></dl><p>Delivery: <?=e(ucfirst($quote['delivery']['method']))?></p><p class="checkout-address"><?=e($quote['slot']?($quote['slot']['location'].' – '.$quote['slot']['slot_time']):$quote['delivery']['address'])?></p><form method="post"><?=csrf_field()?><input type="hidden" name="review_token" value="<?=e($_SESSION['checkout_review']['token'])?>"><div class="checkout-actions"><a class="btn btn-secondary" href="?step=3">Back</a><button class="btn btn-primary" name="action" value="place_order">Place order</button></div></form><?php else: ?><a class="btn btn-secondary" href="?step=3">Change delivery</a><?php endif; ?>
<?php else: ?>
<h2>Order created</h2><p>Order reference: <strong><?=e($order['order_code'])?></strong></p><p>Status: <?=e(str_replace('_',' ',$order['status']))?></p><p>Order date: <?=e($order['created_at'])?></p><ul class="checkout-order-list"><?php foreach($orderedItems as $item): ?><li><span><?=e($item['name'])?> · <?=e($item['size_label'])?> × <?=(int)$item['quantity']?></span><strong><?=format_rm((float)$item['unit_price']*(int)$item['quantity'])?></strong></li><?php endforeach; ?></ul><p>Delivery fee: <?=format_rm($order['delivery_fee'])?></p><p>Grand total: <strong><?=format_rm($order['total_amount'])?></strong></p>
<?php if($order['status']==='pending_payment' && is_file(__DIR__.'/payment.php')): ?><a class="btn btn-primary" href="<?=e(url('pages/payment.php?order_id='.(int)$order['order_id']))?>">Continue to payment</a><?php elseif($order['status']==='pending_payment'): ?><p class="alert">Your order has been saved and is awaiting payment. The payment module is not connected in this project version.</p><?php endif; ?><div class="checkout-actions"><a class="btn btn-secondary" href="<?=e(url('pages/shop.php'))?>">Continue shopping</a></div>
<?php endif; ?></div></section>
<?php require __DIR__.'/../includes/footer.php'; ?>
