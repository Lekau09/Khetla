<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$user = auth_required();
$tenantId = current_tenant();
$action = $_GET['action'] ?? '';

if ($action === 'today') {
    echo json_encode(get_today_sales($tenantId));
    exit;
}

if ($action === 'series') {
    $days = min((int)($_GET['days'] ?? 28), 90);
    echo json_encode(get_weekly_sales_series($tenantId, $days));
    exit;
}

if ($action === 'dashboard') {
    $today   = get_today_sales($tenantId);
    $series  = get_weekly_sales_series($tenantId, 28);
    $alerts  = get_unread_alerts($tenantId);
    $bw      = compute_bullwhip($tenantId);
    $seriesFormatted = array_map(fn($r) => [
        'label' => date('d M', strtotime($r['d'])),
        'total' => round((float)$r['total'], 2),
    ], $series);
    echo json_encode([
        'today_total' => $today['total'],
        'txn_count'   => $today['txn_count'],
        'alert_count' => $alerts,
        'bullwhip'    => $bw,
        'series'      => $seriesFormatted,
    ]);
    exit;
}

echo json_encode(['error' => 'Unknown action']);
