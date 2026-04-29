<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user     = auth_required(['owner']);
$tenantId = current_tenant();
csrf_check();

$thresholds = $_POST['threshold'] ?? [];
foreach ($thresholds as $productId => $val) {
    $productId = (int)$productId;
    $val       = max(0, (int)$val);
    db()->prepare("UPDATE products SET reorder_threshold = ? WHERE id = ? AND tenant_id = ?")
       ->execute([$val, $productId, $tenantId]);
}

$_SESSION['onboarding_step'] = 3;
header('Location: /khetla/onboarding/index.php?step=3');
exit;
