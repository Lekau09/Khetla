<?php
/**
 * Simulate an incoming M-Pesa push notification.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$user     = auth_required();
$tenantId = current_tenant();

$amount     = round(rand(50,800) * 1.0 + rand(0,99)/100, 2);
$ref        = 'MPX' . strtoupper(substr(uniqid(),0,10));
$customer   = 'Customer ' . chr(rand(65,90)) . rand(1,9);

db()->prepare("INSERT INTO mobile_money_txns (tenant_id,provider,txn_ref,amount,direction,counterparty,reconciled,txn_at)
               VALUES (?,'mpesa',?,?,'in',?,0,NOW())")
   ->execute([$tenantId,$ref,$amount,$customer]);

echo json_encode([
    'ok'       => true,
    'ref'      => $ref,
    'amount'   => $amount,
    'customer' => $customer,
    'message'  => "M-Pesa: You have received LSL $amount from $customer. Ref: $ref.",
]);
