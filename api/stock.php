<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$user = auth_required();
$tenantId = current_tenant();

// Barcode lookup
if (isset($_GET['barcode'])) {
    $barcode = trim($_GET['barcode']);
    $stmt = db()->prepare("SELECT * FROM products WHERE tenant_id = ? AND (barcode = ? OR sku = ?) AND is_active = 1 LIMIT 1");
    $stmt->execute([$tenantId, $barcode, $barcode]);
    $p = $stmt->fetch();
    if ($p) {
        echo json_encode([
            'id'            => $p['id'],
            'sku'           => $p['sku'],
            'name'          => $p['name'],
            'selling_price' => $p['selling_price'],
            'current_stock' => $p['current_stock'],
        ]);
    } else {
        echo json_encode(null);
    }
    exit;
}

$products = get_products($tenantId);
$result = array_map(fn($p) => [
    'id'                => $p['id'],
    'sku'               => $p['sku'],
    'name'              => $p['name'],
    'current_stock'     => $p['current_stock'],
    'reorder_threshold' => $p['reorder_threshold'],
    'low'               => $p['current_stock'] <= $p['reorder_threshold'],
], $products);

echo json_encode(['ok' => true, 'products' => $result]);
