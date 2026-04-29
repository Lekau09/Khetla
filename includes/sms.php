<?php
/**
 * Khetla — Africa's Talking SMS Helper
 *
 * Configure AT credentials below or set environment variables.
 * Sandbox: set AT_SANDBOX=true. Supports Lesotho (+266) numbers.
 *
 * Usage:
 *   sms_send('+26650123456', 'Low stock alert: Maize Meal');
 */

/**
 * Load SMS config for a tenant — reads from tenant_settings, falls back to env vars.
 */
function sms_get_config(int $tenantId): array {
    $cfg = ['at_username' => '', 'at_api_key' => '', 'at_sender' => 'Khetla', 'at_sandbox' => '1'];
    if ($tenantId > 0) {
        try {
            $stmt = db()->prepare("SELECT `key`, value FROM tenant_settings WHERE tenant_id = ?");
            $stmt->execute([$tenantId]);
            foreach ($stmt->fetchAll() as $r) { $cfg[$r['key']] = $r['value']; }
        } catch (\Exception $e) {}
    }
    return [
        'username' => $cfg['at_username'] ?: (getenv('AT_USERNAME') ?: 'sandbox'),
        'api_key'  => $cfg['at_api_key']  ?: (getenv('AT_API_KEY')  ?: ''),
        'sender'   => $cfg['at_sender']   ?: (getenv('AT_SENDER')   ?: 'Khetla'),
        'sandbox'  => ($cfg['at_sandbox'] ?? '1') === '1',
    ];
}

function sms_send(string $phone, string $message, int $tenantId = 0): bool {
    $conf = sms_get_config($tenantId);

    // Refuse to send if no API key configured
    if (!$conf['api_key']) return false;

    // Normalise phone: ensure E.164 format
    $phone = preg_replace('/\s+/', '', $phone);
    if (!str_starts_with($phone, '+')) {
        $phone = '+266' . ltrim($phone, '0');
    }

    $endpoint = $conf['sandbox']
        ? 'https://api.sandbox.africastalking.com/version1/messaging'
        : 'https://api.africastalking.com/version1/messaging';

    $payload = http_build_query([
        'username' => $conf['username'],
        'to'       => $phone,
        'message'  => $message,
        'from'     => $conf['sender'],
    ]);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $endpoint,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'apiKey: ' . $conf['api_key'],
            'Content-Type: application/x-www-form-urlencoded',
        ],
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error    = curl_error($ch);
    curl_close($ch);

    $success = ($httpCode === 201 || $httpCode === 200) && !$error;

    // Log to sms_log table if tenantId provided
    if ($tenantId > 0) {
        try {
            db()->prepare(
                "INSERT INTO sms_log (tenant_id, direction, phone, message, status)
                 VALUES (?, 'out', ?, ?, ?)"
            )->execute([$tenantId, $phone, $message, $success ? 'sent' : 'failed']);
        } catch (Exception $e) {
            // non-critical
        }
    }

    return $success;
}

/**
 * Send a low-stock alert SMS to the business owner.
 */
function sms_low_stock_alert(int $tenantId, string $ownerPhone, string $productName, int $currentStock, int $threshold): void {
    if (!$ownerPhone) return;
    $msg = "Khetla Alert: LOW STOCK\n{$productName}: {$currentStock} units remaining (reorder at {$threshold}).\nReorder now to avoid stockout.";
    sms_send($ownerPhone, $msg, $tenantId);
}

/**
 * Send a purchase order notification SMS to a supplier.
 */
function sms_po_notification(int $tenantId, string $supplierPhone, int $poId, string $businessName, string $items, float $total): void {
    if (!$supplierPhone) return;
    $msg = "Khetla PO #{$poId}\nFrom: {$businessName}\nItems: {$items}\nTotal: LSL " . number_format($total, 2) . "\nPlease confirm receipt of this order.";
    sms_send($supplierPhone, $msg, $tenantId);
}

/**
 * Send a WhatsApp-style message (uses same AT API — just a different channel).
 * Requires AT WhatsApp Business API subscription.
 */
function whatsapp_send(string $phone, string $message, int $tenantId = 0): bool {
    // For now, fall back to SMS — WhatsApp channel requires approved templates
    return sms_send($phone, $message, $tenantId);
}
