<?php
/**
 * Handle SMS simulation from the Feature Phone Simulator.
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sms_parser.php';

header('Content-Type: application/json');
$user     = auth_required();
$tenantId = current_tenant();

$message = trim($_POST['message'] ?? '');
if (!$message) {
    echo json_encode(['ok'=>false,'reply'=>'No message provided.']); exit;
}

$result = parse_sms($message, $tenantId, $user['id']);

// Log the reply
if (!empty($result['reply'])) {
    db()->prepare("INSERT INTO sms_log (tenant_id,direction,phone,message,status) VALUES (?,'out',NULL,?,'sent')")
       ->execute([$tenantId, $result['reply']]);
}

echo json_encode($result);
