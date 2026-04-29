<?php
/**
 * Khetla — Record Sale (POST handler)
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';
require_once __DIR__ . '/../includes/sms.php';

$user     = auth_required(['owner','assistant','admin']);
$tenantId = current_tenant();
csrf_check();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /khetla/sales/index.php'); exit;
}

$items         = $_POST['items']          ?? [];
$paymentMethod = $_POST['payment_method'] ?? 'cash';
$saleDate      = $_POST['sale_date']      ?? date('Y-m-d');
$note          = trim($_POST['note']      ?? '');

if (empty($items)) {
    flash('danger', 'No items provided.');
    header('Location: /khetla/sales/index.php'); exit;
}

$db = db();

try {
    $db->beginTransaction();

    $total = 0.0;
    $validItems = [];

    foreach ($items as $idx => $item) {
        $productId = (int)($item['product_id'] ?? 0);
        $qty       = (int)($item['qty']        ?? 0);
        $price     = (float)($item['price']    ?? 0);

        if (!$productId || $qty <= 0 || $price < 0) continue;

        // Validate product belongs to tenant
        $pStmt = $db->prepare("SELECT * FROM products WHERE id = ? AND tenant_id = ? AND is_active = 1");
        $pStmt->execute([$productId, $tenantId]);
        $product = $pStmt->fetch();
        if (!$product) { flash('danger', "Product #$productId not found."); $db->rollBack(); header('Location: /khetla/sales/index.php'); exit; }

        if ($product['current_stock'] < $qty) {
            flash('danger', "Insufficient stock for {$product['name']}. Available: {$product['current_stock']} units.");
            $db->rollBack(); header('Location: /khetla/sales/index.php'); exit;
        }

        $total += $qty * $price;
        $validItems[] = ['product' => $product, 'qty' => $qty, 'price' => $price];
    }

    if (empty($validItems)) {
        flash('danger', 'No valid items to record.');
        $db->rollBack(); header('Location: /khetla/sales/index.php'); exit;
    }

    // Insert sale
    $sInsert = $db->prepare("INSERT INTO sales (tenant_id, user_id, payment_method, total, note, source, sale_date) VALUES (?,?,?,?,?,'web',?)");
    $sInsert->execute([$tenantId, $user['id'], $paymentMethod, $total, $note, $saleDate]);
    $saleId = $db->lastInsertId();

    // Insert items + update stock
    $iInsert = $db->prepare("INSERT INTO sale_items (sale_id, product_id, qty, unit_price) VALUES (?,?,?,?)");
    foreach ($validItems as $vi) {
        $iInsert->execute([$saleId, $vi['product']['id'], $vi['qty'], $vi['price']]);
        record_stock_movement($tenantId, $vi['product']['id'], $user['id'], 'sale', -$vi['qty'], "SALE#$saleId");
    }

    // Trigger low-stock alert check
    foreach ($validItems as $vi) {
        $newStock = $vi['product']['current_stock'] - $vi['qty'];
        if ($newStock <= $vi['product']['reorder_threshold']) {
            // Insert alert if not already open
            $existsStmt = $db->prepare("SELECT id FROM alerts WHERE tenant_id = ? AND type = 'stockout' AND ack_at IS NULL AND title LIKE ?");
            $existsStmt->execute([$tenantId, '%' . $vi['product']['name'] . '%']);
            if (!$existsStmt->fetch()) {
                $db->prepare("INSERT INTO alerts (tenant_id, user_id, type, title, message) VALUES (?,?,'stockout',?,?)")
                   ->execute([$tenantId, $user['id'],
                              "Low Stock: {$vi['product']['name']}",
                              "Stock is now {$newStock} unit(s) — at or below reorder point ({$vi['product']['reorder_threshold']}). Consider reordering."]);
                // SMS alert to business owner
                $ownerStmt = $db->prepare("SELECT phone FROM users WHERE tenant_id = ? AND role = 'owner' AND phone IS NOT NULL LIMIT 1");
                $ownerStmt->execute([$tenantId]);
                $ownerPhone = $ownerStmt->fetchColumn();
                if ($ownerPhone) {
                    sms_low_stock_alert($tenantId, $ownerPhone, $vi['product']['name'], $newStock, $vi['product']['reorder_threshold']);
                }
            }
        }
    }

    $db->commit();
    flash('success', lsl($total) . " sale recorded successfully (Sale #$saleId).");

} catch (Exception $e) {
    $db->rollBack();
    flash('danger', 'Sale failed: ' . $e->getMessage());
}

header('Location: /khetla/sales/index.php');
exit;
