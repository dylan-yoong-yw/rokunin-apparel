<?php
// Package 4: session cart; prices are always obtained from MySQL.
function cart_int($value, int $min, int $max): int {
    $n = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if ($n === false) throw new DomainException('Invalid product, size or quantity.');
    return $n;
}
function cart_product(int $product, int $size, bool $lock = false): ?array {
    $sql = 'SELECT p.product_id,p.name,p.base_price,s.size_id,s.size_label,COALESCE(s.surcharge,0) AS surcharge FROM product p JOIN product_size s ON s.product_id=p.product_id WHERE p.product_id=? AND s.size_id=? AND p.is_active=1';
    $stmt = db()->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$product,$size]);
    return $stmt->fetch() ?: null;
}
function cart_cents($amount): int { return (int) round((float)$amount * 100); }
function cart_snapshot(bool $lock = false): array {
    $items=[]; $base=0; $extra=0; $count=0; $unavailable=false;
    foreach ($_SESSION['cart'] ?? [] as $key=>$item) {
        $p=cart_product((int)$item['product_id'],(int)$item['size_id'],$lock);
        if (!$p) { $unavailable=true; continue; }
        $qty=(int)$item['qty']; $b=cart_cents($p['base_price']); $s=cart_cents($p['surcharge']);
        $items[]= ['key'=>(string)$key,'product_id'=>(int)$p['product_id'],'size_id'=>(int)$p['size_id'],'name'=>$p['name'],'size'=>$p['size_label'],'qty'=>$qty,'base'=>$b,'surcharge'=>$s,'unit'=>$b+$s,'line'=>($b+$s)*$qty];
        $base+=$b*$qty; $extra+=$s*$qty; $count+=$qty;
    }
    return ['items'=>$items,'base'=>$base,'surcharge'=>$extra,'subtotal'=>$base+$extra,'count'=>$count,'unavailable'=>$unavailable];
}
function cart_change(array $input): void {
    $action=$input['action'] ?? '';
    $cart=$_SESSION['cart'] ?? [];
    if ($action==='add') {
        $p=cart_int($input['product_id']??null,1,2147483647); $s=cart_int($input['size_id']??null,1,2147483647); $q=cart_int($input['qty']??null,1,20);
        if (!cart_product($p,$s)) throw new DomainException('That product or size is unavailable.');
        $key=$p.':'.$s; $q+=($cart[$key]['qty']??0);
        if ($q>20) throw new DomainException('Maximum 20 units per product and size.');
        if (!isset($cart[$key]) && count($cart)>=50) throw new DomainException('Your cart is full.');
        $cart[$key]=['product_id'=>$p,'size_id'=>$s,'qty'=>$q];
    } elseif ($action==='update' || $action==='remove') {
        $key=$input['key']??'';
        if (!is_string($key) || !isset($cart[$key])) throw new DomainException('Cart item not found.');
        if ($action==='remove') unset($cart[$key]);
        else $cart[$key]['qty']=cart_int($input['qty']??null,1,20);
    } elseif ($action==='clear_unavailable') {
        foreach ($cart as $key=>$item) if (!cart_product($item['product_id'],$item['size_id'])) unset($cart[$key]);
    } else throw new DomainException('Invalid cart action.');
    $_SESSION['cart']=$cart;
    // Any change invalidates a previously reviewed checkout.
    unset($_SESSION['checkout_review'], $_SESSION['checkout_state']);
}
function cart_money(int $cents): string { return format_rm($cents/100); }
function cart_courier_fee(bool $lock=false): int {
    $stmt=db()->prepare("SELECT setting_value FROM settings WHERE setting_key='courier_fee'" . ($lock?' FOR UPDATE':'')); $stmt->execute(); $value=$stmt->fetchColumn();
    if ($value===false || !is_numeric($value) || (float)$value<0 || (float)$value>999999.99) throw new DomainException('Courier delivery is currently unavailable.');
    return cart_cents($value);
}
function cart_customer(): bool { return (current_user()['role']??'')==='customer'; }
