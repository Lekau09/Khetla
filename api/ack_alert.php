<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$user     = auth_required();
$tenantId = current_tenant();

$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo json_encode(['ok'=>false]); exit; }

$stmt = db()->prepare("UPDATE alerts SET ack_at=NOW() WHERE id=? AND tenant_id=?");
$stmt->execute([$id, $tenantId]);

$remaining = get_unread_alerts($tenantId);
echo json_encode(['ok'=>true, 'remaining'=>$remaining]);
