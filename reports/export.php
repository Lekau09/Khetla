<?php
/**
 * Khetla — CSV Export
 */
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/lang.php';

$user     = auth_required(['owner','admin']);
$tenantId = current_tenant();

$type = $_GET['type'] ?? 'sales';
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to']   ?? date('Y-m-d');

if ($type === 'sales') {
    $stmt = db()->prepare("
        SELECT s.id, s.sale_date, s.payment_method, s.total, s.source, u.name as cashier,
               GROUP_CONCAT(p.name SEPARATOR '; ') as items,
               GROUP_CONCAT(si.qty  SEPARATOR '; ') as quantities
        FROM sales s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN sale_items si ON si.sale_id = s.id
        LEFT JOIN products p ON p.id = si.product_id
        WHERE s.tenant_id = ? AND s.sale_date BETWEEN ? AND ?
        GROUP BY s.id ORDER BY s.sale_date DESC
    ");
    $stmt->execute([$tenantId, $from, $to]);
    $rows = $stmt->fetchAll();
    output_csv("khetla_sales_{$from}_{$to}.csv",
        ['ID','Date','Cashier','Items','Quantities','Payment','Total (LSL)','Source'],
        array_map(fn($r) => [
            $r['id'], $r['sale_date'], $r['cashier'],
            $r['items'], $r['quantities'],
            $r['payment_method'], number_format($r['total'],2), $r['source']
        ], $rows)
    );
}

if ($type === 'inventory') {
    $stmt = db()->prepare("
        SELECT p.sku, p.name, c.name as category, s.name as supplier,
               p.unit, p.current_stock, p.unit_cost, p.selling_price,
               p.reorder_threshold, p.current_stock * p.unit_cost as stock_value
        FROM products p
        LEFT JOIN categories c ON c.id=p.category_id
        LEFT JOIN suppliers s ON s.id=p.supplier_id
        WHERE p.tenant_id=? AND p.is_active=1 ORDER BY p.name
    ");
    $stmt->execute([$tenantId]);
    $rows = $stmt->fetchAll();
    output_csv("khetla_inventory_" . date('Ymd') . ".csv",
        ['SKU','Name','Category','Supplier','Unit','Current Stock','Unit Cost','Selling Price','Reorder At','Stock Value'],
        array_map(fn($r) => [
            $r['sku'],$r['name'],$r['category'],$r['supplier'],
            $r['unit'],$r['current_stock'],
            number_format($r['unit_cost'],2),number_format($r['selling_price'],2),
            $r['reorder_threshold'],number_format($r['stock_value'],2)
        ], $rows)
    );
}

if ($type === 'audit') {
    $stmt = db()->prepare("
        SELECT sm.created_at, p.sku, p.name as product_name, sm.type, sm.qty_change,
               sm.stock_after, sm.reference, sm.note, u.name as user_name
        FROM stock_movements sm
        LEFT JOIN products p ON p.id = sm.product_id
        LEFT JOIN users    u ON u.id = sm.user_id
        WHERE sm.tenant_id = ? AND DATE(sm.created_at) BETWEEN ? AND ?
        ORDER BY sm.created_at DESC
    ");
    $stmt->execute([$tenantId, $from, $to]);
    $rows = $stmt->fetchAll();
    output_csv("khetla_audit_{$from}_{$to}.csv",
        ['Timestamp','SKU','Product','Movement Type','Qty Change','Stock After','Reference','Note','Staff'],
        array_map(fn($r) => [
            $r['created_at'], $r['sku'], $r['product_name'], $r['type'],
            $r['qty_change'], $r['stock_after'], $r['reference'], $r['note'], $r['user_name']
        ], $rows)
    );
}

if ($type === 'supplier') {
    $stmt = db()->prepare("
        SELECT s.name, s.phone, s.email, s.avg_lead_time_days, s.fill_rate,
               COUNT(po.id) as total_orders,
               SUM(po.status='delivered') as delivered_count
        FROM suppliers s
        LEFT JOIN purchase_orders po ON po.supplier_id=s.id AND po.tenant_id=?
        WHERE s.tenant_id=? GROUP BY s.id ORDER BY s.name
    ");
    $stmt->execute([$tenantId,$tenantId]);
    $rows = $stmt->fetchAll();
    output_csv("khetla_suppliers_" . date('Ymd') . ".csv",
        ['Supplier','Phone','Email','Avg Lead Time (days)','Fill Rate (%)','Total Orders','Delivered'],
        array_map(fn($r) => [
            $r['name'],$r['phone'],$r['email'],
            $r['avg_lead_time_days'],$r['fill_rate'],
            $r['total_orders'],$r['delivered_count']
        ], $rows)
    );
}

// Fallback
flash('danger','Invalid export type.');
header('Location: /khetla/reports/index.php');
exit;
