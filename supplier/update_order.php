<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';

$user     = auth_required(['supplier','admin','owner']);
$tenantId = current_tenant();
csrf_check();

$poId      = (int)($_POST['po_id']      ?? 0);
$newStatus = $_POST['new_status'] ?? '';

$allowed = ['confirmed','dispatched','delivered'];
if (!in_array($newStatus, $allowed) || !$poId) {
    flash('danger','Invalid status update.'); header('Location: /khetla/supplier/dashboard.php'); exit;
}

$stmt = db()->prepare("SELECT * FROM purchase_orders WHERE id = ? AND tenant_id = ?");
$stmt->execute([$poId, $tenantId]);
$po = $stmt->fetch();
if (!$po) { flash('danger','Order not found.'); header('Location: /khetla/supplier/dashboard.php'); exit; }

$db = db();
$db->prepare("UPDATE purchase_orders SET status = ?, delivered_at = ? WHERE id = ?")
   ->execute([$newStatus, $newStatus === 'delivered' ? date('Y-m-d H:i:s') : null, $poId]);

// If delivered: update stock (goods received)
if ($newStatus === 'delivered') {
    $items = $db->prepare("SELECT * FROM po_items WHERE po_id = ?");
    $items->execute([$poId]);
    foreach ($items->fetchAll() as $item) {
        record_stock_movement($tenantId, $item['product_id'], $user['id'],
            'goods_received', $item['qty_ordered'], "PO#$poId");
        $db->prepare("UPDATE po_items SET qty_received=qty_ordered WHERE id=?")->execute([$item['id']]);
    }
}

// Alert the owner
$db->prepare("INSERT INTO alerts (tenant_id,user_id,type,title,message) VALUES (?,?,'info',?,?)")
   ->execute([$tenantId,$user['id'],
              "PO #$poId Updated to " . ucfirst($newStatus),
              "Order status changed to '$newStatus'. " . ($newStatus === 'delivered' ? 'Stock has been automatically updated.' : '')]);

flash('success',"Order #$poId marked as " . ucfirst($newStatus) . '.');
header('Location: /khetla/supplier/dashboard.php');
exit;
