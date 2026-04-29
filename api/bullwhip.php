<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$user     = auth_required();
$tenantId = current_tenant();

$ratio = compute_bullwhip($tenantId);
$status = $ratio < 1.3 ? 'ok' : ($ratio < 2.0 ? 'caution' : 'critical');

echo json_encode([
    'ok'     => true,
    'ratio'  => $ratio,
    'status' => $status,
    'label'  => $ratio < 1.3 ? 'Healthy' : ($ratio < 2.0 ? 'Caution' : 'Critical'),
]);
