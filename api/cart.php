<?php
require_once __DIR__.'/../includes/init.php';
require_once __DIR__.'/../includes/cart.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $token=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
        if (!hash_equals(csrf_token(),$token)) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Invalid session token. Refresh and try again.']); exit; }
        cart_change($_POST);
    } elseif ($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Method not allowed.']); exit; }
    echo json_encode(['ok'=>true,'cart'=>cart_snapshot()],JSON_THROW_ON_ERROR);
} catch (DomainException $ex) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$ex->getMessage()]); }
catch (Throwable $ex) { error_log($ex->getMessage()); http_response_code(500); echo json_encode(['ok'=>false,'error'=>'Unable to load your cart. Please try again.']); }
