<?php
/**
 * Khetla — SMS Short-Code Parser
 *
 * Supported grammar:
 *   SALE   {SKU|product_id} {qty} {price}    → record a sale
 *   STOCK  {SKU}                             → query current stock
 *   ORDER  {SKU} {qty}                       → create draft PO
 *   HELP                                     → return usage
 */

function parse_sms(string $raw, int $tenantId, int $userId): array {
    $raw   = trim(strtoupper($raw));
    $parts = preg_split('/\s+/', $raw);
    $cmd   = $parts[0] ?? '';

    return match ($cmd) {
        'SALE'  => sms_cmd_sale($parts, $tenantId, $userId),
        'STOCK' => sms_cmd_stock($parts, $tenantId),
        'ORDER' => sms_cmd_order($parts, $tenantId, $userId),
        'HELP'  => ['ok' => true, 'reply' => "Khetla SMS Help:\nSALE {SKU} {qty} {price}\nSTOCK {SKU}\nORDER {SKU} {qty}"],
        default => ['ok' => false, 'reply' => "Unknown command '$cmd'. Reply HELP for usage."],
    };
}

function sms_cmd_sale(array $parts, int $tenantId, int $userId): array {
    if (count($parts) < 4) {
        return ['ok' => false, 'reply' => 'Usage: SALE {SKU} {qty} {price}'];
    }
    [, $sku, $qty, $price] = $parts;
    $qty   = (int)   $qty;
    $price = (float) $price;

    if ($qty <= 0 || $price <= 0) {
        return ['ok' => false, 'reply' => 'Invalid qty or price.'];
    }

    // Find product by SKU or numeric ID
    $pStmt = db()->prepare("SELECT * FROM products WHERE tenant_id = ? AND (sku = ? OR id = ?) AND is_active = 1 LIMIT 1");
    $pStmt->execute([$tenantId, $sku, is_numeric($sku) ? (int)$sku : 0]);
    $product = $pStmt->fetch();
    if (!$product) {
        return ['ok' => false, 'reply' => "Product '$sku' not found."];
    }
    if ($product['current_stock'] < $qty) {
        return ['ok' => false, 'reply' => "Insufficient stock for {$product['name']}. Available: {$product['current_stock']}."];
    }

    // Create sale record
    $db = db();
    $db->prepare("INSERT INTO sales (tenant_id, user_id, payment_method, total, sale_date, source) VALUES (?,?,'cash',?,CURDATE(),'sms')")
       ->execute([$tenantId, $userId, $qty * $price]);
    $saleId = $db->lastInsertId();
    $db->prepare("INSERT INTO sale_items (sale_id, product_id, qty, unit_price) VALUES (?,?,?,?)")
       ->execute([$saleId, $product['id'], $qty, $price]);

    // Update stock
    require_once __DIR__ . '/functions.php';
    record_stock_movement($tenantId, $product['id'], $userId, 'sale', -$qty, "SALE#$saleId");

    $newStock = $product['current_stock'] - $qty;
    $total    = lsl($qty * $price);
    $reply    = "Khetla: {$product['name']} ×$qty recorded. $total received. Stock now: $newStock.";
    if ($newStock <= $product['reorder_threshold']) {
        $reply .= " ⚠ Low stock alert! Consider reordering.";
    }

    // Log SMS
    db()->prepare("INSERT INTO sms_log (tenant_id, direction, phone, message, status) VALUES (?,'in',NULL,?,?)")
       ->execute([$tenantId, implode(' ', $parts), 'received']);

    return ['ok' => true, 'reply' => $reply, 'sale_id' => $saleId];
}

function sms_cmd_stock(array $parts, int $tenantId): array {
    $sku = $parts[1] ?? '';
    if (!$sku) return ['ok' => false, 'reply' => 'Usage: STOCK {SKU}'];

    $pStmt = db()->prepare("SELECT name, current_stock, reorder_threshold FROM products WHERE tenant_id = ? AND (sku = ? OR id = ?) AND is_active = 1 LIMIT 1");
    $pStmt->execute([$tenantId, $sku, is_numeric($sku) ? (int)$sku : 0]);
    $p = $pStmt->fetch();
    if (!$p) return ['ok' => false, 'reply' => "Product '$sku' not found."];

    $status = $p['current_stock'] <= $p['reorder_threshold'] ? ' ⚠ LOW' : '';
    return ['ok' => true, 'reply' => "Khetla: {$p['name']}: {$p['current_stock']} units in stock{$status}."];
}

function sms_cmd_order(array $parts, int $tenantId, int $userId): array {
    if (count($parts) < 3) return ['ok' => false, 'reply' => 'Usage: ORDER {SKU} {qty}'];
    [, $sku, $qty] = $parts;
    $qty = (int)$qty;

    $pStmt = db()->prepare("SELECT * FROM products WHERE tenant_id = ? AND (sku = ? OR id = ?) AND is_active = 1 LIMIT 1");
    $pStmt->execute([$tenantId, $sku, is_numeric($sku) ? (int)$sku : 0]);
    $product = $pStmt->fetch();
    if (!$product) return ['ok' => false, 'reply' => "Product '$sku' not found."];
    if (!$product['supplier_id']) return ['ok' => false, 'reply' => "No supplier linked to {$product['name']}."];

    $db = db();
    $db->prepare("INSERT INTO purchase_orders (tenant_id, supplier_id, created_by, status) VALUES (?,?,?,'draft')")
       ->execute([$tenantId, $product['supplier_id'], $userId]);
    $poId = $db->lastInsertId();
    $db->prepare("INSERT INTO po_items (po_id, product_id, qty_ordered, unit_cost) VALUES (?,?,?,?)")
       ->execute([$poId, $product['id'], $qty, $product['unit_cost']]);

    return ['ok' => true, 'reply' => "Khetla: Draft PO#$poId created for {$product['name']} ×$qty. Open the app to send."];
}
