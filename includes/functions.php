<?php
/**
 * Khetla — Shared Utility Functions
 */

// ── Formatting ────────────────────────────────────────────────────────────────

function lsl(float $amount): string {
    return 'LSL ' . number_format($amount, 2);
}

function pct(float $val, int $decimals = 1): string {
    return number_format($val, $decimals) . '%';
}

function date_label(string $date): string {
    return date('d M Y', strtotime($date));
}

function datetime_label(string $dt): string {
    return date('d M Y, H:i', strtotime($dt));
}

function ago(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff < 60)    return 'just now';
    if ($diff < 3600)  return round($diff/60) . 'm ago';
    if ($diff < 86400) return round($diff/3600) . 'h ago';
    return round($diff/86400) . 'd ago';
}

// ── Flash Messages ────────────────────────────────────────────────────────────

function flash(string $key, string $msg): void {
    $_SESSION['flash'][$key] = $msg;
}

function get_flash(string $key): ?string {
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

// ── Dashboard KPIs ────────────────────────────────────────────────────────────

function get_today_sales(int $tenantId): array {
    $today = date('Y-m-d');
    $stmt = db()->prepare("
        SELECT COUNT(*) as txn_count, COALESCE(SUM(total),0) as total
        FROM sales WHERE tenant_id = ? AND sale_date = ?
    ");
    $stmt->execute([$tenantId, $today]);
    return $stmt->fetch();
}

function get_stock_alerts(int $tenantId): array {
    $stmt = db()->prepare("
        SELECT p.*, c.name as category_name,
               ROUND((p.current_stock / GREATEST(p.reorder_threshold,1))*100,0) as stock_pct
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.tenant_id = ? AND p.is_active = 1 AND p.current_stock <= p.reorder_threshold
        ORDER BY stock_pct ASC
    ");
    $stmt->execute([$tenantId]);
    return $stmt->fetchAll();
}

function get_unread_alerts(int $tenantId): int {
    $stmt = db()->prepare("SELECT COUNT(*) FROM alerts WHERE tenant_id = ? AND ack_at IS NULL");
    $stmt->execute([$tenantId]);
    return (int) $stmt->fetchColumn();
}

function get_recent_sales(int $tenantId, int $limit = 8): array {
    $stmt = db()->prepare("
        SELECT s.*, u.name as cashier,
               GROUP_CONCAT(p.name ORDER BY p.name SEPARATOR ', ') as items
        FROM sales s
        LEFT JOIN users u ON u.id = s.user_id
        LEFT JOIN sale_items si ON si.sale_id = s.id
        LEFT JOIN products p ON p.id = si.product_id
        WHERE s.tenant_id = ?
        GROUP BY s.id
        ORDER BY s.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$tenantId, $limit]);
    return $stmt->fetchAll();
}

function get_weekly_sales_series(int $tenantId, int $days = 28): array {
    $stmt = db()->prepare("
        SELECT sale_date as d, SUM(total) as total
        FROM sales
        WHERE tenant_id = ? AND sale_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        GROUP BY sale_date
        ORDER BY sale_date ASC
    ");
    $stmt->execute([$tenantId, $days]);
    return $stmt->fetchAll();
}

// ── Product Helpers ───────────────────────────────────────────────────────────

function get_products(int $tenantId, bool $activeOnly = true): array {
    $sql = "SELECT p.*, c.name as category_name, s.name as supplier_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN suppliers  s ON s.id = p.supplier_id
            WHERE p.tenant_id = ?";
    if ($activeOnly) $sql .= " AND p.is_active = 1";
    $sql .= " ORDER BY p.name";
    $stmt = db()->prepare($sql);
    $stmt->execute([$tenantId]);
    return $stmt->fetchAll();
}

function get_product(int $id, int $tenantId): ?array {
    $stmt = db()->prepare("SELECT p.*, c.name as category_name, s.name as supplier_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN suppliers s ON s.id = p.supplier_id
        WHERE p.id = ? AND p.tenant_id = ?");
    $stmt->execute([$id, $tenantId]);
    return $stmt->fetch() ?: null;
}

function get_categories(): array {
    return db()->query("SELECT * FROM categories ORDER BY name")->fetchAll();
}

function get_suppliers(int $tenantId): array {
    $stmt = db()->prepare("SELECT * FROM suppliers WHERE tenant_id = ? ORDER BY name");
    $stmt->execute([$tenantId]);
    return $stmt->fetchAll();
}

// ── Stock Movement ────────────────────────────────────────────────────────────

function record_stock_movement(
    int $tenantId, int $productId, int $userId, string $type,
    int $qtyChange, string $reference = '', string $note = ''
): bool {
    $stock = db()->prepare("SELECT current_stock FROM products WHERE id = ? AND tenant_id = ?");
    $stock->execute([$productId, $tenantId]);
    $row = $stock->fetch();
    if (!$row) return false;
    $newStock = $row['current_stock'] + $qtyChange;
    db()->prepare("UPDATE products SET current_stock = ? WHERE id = ?")->execute([$newStock, $productId]);
    db()->prepare("INSERT INTO stock_movements (tenant_id, product_id, user_id, type, qty_change, stock_after, reference, note)
                   VALUES (?,?,?,?,?,?,?,?)")->execute([$tenantId, $productId, $userId, $type, $qtyChange, $newStock, $reference, $note]);
    return true;
}

// ── Purchase Order Helpers ────────────────────────────────────────────────────

function get_pending_orders(int $tenantId): int {
    $stmt = db()->prepare("SELECT COUNT(*) FROM purchase_orders WHERE tenant_id = ? AND status NOT IN ('delivered','cancelled')");
    $stmt->execute([$tenantId]);
    return (int) $stmt->fetchColumn();
}

// ── Bullwhip Calculation ──────────────────────────────────────────────────────

function compute_bullwhip(int $tenantId, int $weeks = 8): float {
    // Sales variance (downstream demand)
    $salesStmt = db()->prepare("
        SELECT YEARWEEK(sale_date,1) as wk, SUM(total) as wkSales
        FROM sales WHERE tenant_id = ? AND sale_date >= DATE_SUB(CURDATE(), INTERVAL ? WEEK)
        GROUP BY wk ORDER BY wk
    ");
    $salesStmt->execute([$tenantId, $weeks]);
    $salesData = array_column($salesStmt->fetchAll(), 'wkSales');

    // Order variance (upstream orders)
    $orderStmt = db()->prepare("
        SELECT YEARWEEK(po.created_at,1) as wk,
               SUM(poi.qty_ordered * poi.unit_cost) as wkOrders
        FROM purchase_orders po
        JOIN po_items poi ON poi.po_id = po.id
        WHERE po.tenant_id = ? AND po.created_at >= DATE_SUB(NOW(), INTERVAL ? WEEK)
        GROUP BY wk ORDER BY wk
    ");
    $orderStmt->execute([$tenantId, $weeks]);
    $orderData = array_column($orderStmt->fetchAll(), 'wkOrders');

    if (count($salesData) < 2 || count($orderData) < 2) return 1.0;

    $salesVar  = stats_variance($salesData);
    $orderVar  = stats_variance($orderData);
    $salesMean = array_sum($salesData) / count($salesData);
    $orderMean = array_sum($orderData) / count($orderData);

    if ($salesMean == 0 || $salesVar == 0) return 1.0;

    // Coefficient of Variation ratio: (CV_orders) / (CV_sales)
    $cvSales  = sqrt($salesVar) / $salesMean;
    $cvOrders = $orderMean > 0 ? (sqrt($orderVar) / $orderMean) : 0;
    if ($cvSales == 0) return 1.0;
    return round($cvOrders / $cvSales, 2);
}

function stats_variance(array $data): float {
    $n = count($data);
    if ($n < 2) return 0.0;
    $mean = array_sum($data) / $n;
    $sq = array_map(fn($x) => pow($x - $mean, 2), $data);
    return array_sum($sq) / ($n - 1);
}

// ── CSV Export ────────────────────────────────────────────────────────────────

function output_csv(string $filename, array $headers, array $rows): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }
    fclose($out);
    exit;
}

// ── Security ──────────────────────────────────────────────────────────────────

function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void {
    if (($_POST['_csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) {
        http_response_code(403);
        die('Invalid CSRF token.');
    }
}
