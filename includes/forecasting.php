<?php
/**
 * Khetla — Demand Forecasting Engine
 * Implements SMA, Holt-Winters Exponential Smoothing, and ROP calculation.
 */

/**
 * Simple Moving Average forecast.
 * Returns the predicted demand for the next `$horizon` days.
 */
function forecast_sma(array $dailySales, int $window = 14, int $horizon = 7): array {
    if (empty($dailySales)) {
        return ['predicted' => 0, 'window_avg' => 0, 'data_points' => 0];
    }
    $subset = array_slice($dailySales, -$window);
    $n = count($subset);
    $avg = array_sum($subset) / $n;
    return [
        'predicted'    => round($avg * $horizon, 2),
        'window_avg'   => round($avg, 2),
        'data_points'  => $n,
    ];
}

/**
 * Holt-Winters Double Exponential Smoothing (trend, no seasonality).
 * Returns smoothed series and horizon-step forecast.
 */
function forecast_holt_winters(
    array $dailySales,
    float $alpha = 0.3,
    float $beta  = 0.1,
    int   $horizon = 7
): array {
    if (count($dailySales) < 2) {
        return ['predicted' => array_sum($dailySales), 'trend' => 0, 'smoothed' => []];
    }

    $L = $dailySales[0];
    $T = $dailySales[1] - $dailySales[0];
    $smoothed = [$L];

    for ($i = 1; $i < count($dailySales); $i++) {
        $y     = $dailySales[$i];
        $prevL = $L;
        $L     = $alpha * $y + (1 - $alpha) * ($L + $T);
        $T     = $beta  * ($L - $prevL) + (1 - $beta) * $T;
        $smoothed[] = round($L + $T, 2);
    }

    $predicted = max(0, round(($L + $horizon * $T), 2));
    return ['predicted' => $predicted, 'trend' => round($T, 4), 'smoothed' => $smoothed];
}

/**
 * Calculate Reorder Point (ROP) and safety stock.
 *
 * ROP = (Average Daily Demand × Lead Time) + Safety Stock
 * Safety Stock = Z × σ_demand × √(Lead Time)
 * Z = 1.65 → 95% service level
 */
function calculate_rop(
    array $dailySales,
    float $leadTimeDays = 3.0,
    float $serviceLevel = 0.95,
    int   $window = 14
): array {
    if (empty($dailySales)) {
        return ['rop' => 0, 'safety_stock' => 0, 'avg_daily' => 0, 'std_dev' => 0];
    }
    $subset = array_slice($dailySales, -$window);
    $n = count($subset);
    $mean = array_sum($subset) / $n;
    $variance = array_sum(array_map(fn($x) => pow($x - $mean, 2), $subset)) / max($n - 1, 1);
    $sigma = sqrt($variance);

    // Z-score for service level (approximation)
    $zMap = [0.90 => 1.28, 0.95 => 1.65, 0.99 => 2.33];
    $z = $zMap[$serviceLevel] ?? 1.65;

    $safetyStock = $z * $sigma * sqrt($leadTimeDays);
    $rop = ($mean * $leadTimeDays) + $safetyStock;

    return [
        'rop'          => round($rop, 1),
        'safety_stock' => round($safetyStock, 1),
        'avg_daily'    => round($mean, 2),
        'std_dev'      => round($sigma, 2),
    ];
}

/**
 * Load daily sales history for a product from the DB.
 * Returns an array of floats (qty per day for last N days).
 */
function load_daily_sales(int $productId, int $tenantId, int $days = 60): array {
    $stmt = db()->prepare("
        SELECT si.sale_id, s.sale_date, SUM(si.qty) as qty
        FROM sale_items si
        JOIN sales s ON s.id = si.sale_id
        WHERE si.product_id = ? AND s.tenant_id = ?
          AND s.sale_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
        GROUP BY s.sale_date
        ORDER BY s.sale_date ASC
    ");
    $stmt->execute([$productId, $tenantId, $days]);
    $rows = $stmt->fetchAll();

    // Fill missing days with 0
    $filled = [];
    $indexed = [];
    foreach ($rows as $r) { $indexed[$r['sale_date']] = (float)$r['qty']; }
    for ($i = $days - 1; $i >= 0; $i--) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $filled[] = $indexed[$day] ?? 0.0;
    }
    return $filled;
}

/**
 * Run forecasts for all products in a tenant and store results.
 */
function run_all_forecasts(int $tenantId): int {
    $products = db()->prepare("SELECT id, reorder_threshold FROM products WHERE tenant_id = ? AND is_active = 1");
    $products->execute([$tenantId]);
    $supStmt = db()->prepare("SELECT avg_lead_time_days FROM suppliers s JOIN products p ON p.supplier_id = s.id WHERE p.id = ?");
    $upsert  = db()->prepare("
        INSERT INTO forecasts (tenant_id, product_id, model, horizon_days, predicted_qty, rop, safety_stock, computed_at)
        VALUES (?,?,?,?,?,?,?, NOW())
        ON DUPLICATE KEY UPDATE
            predicted_qty = VALUES(predicted_qty),
            rop = VALUES(rop),
            safety_stock = VALUES(safety_stock),
            computed_at = NOW()
    ");
    $count = 0;
    foreach ($products->fetchAll() as $prod) {
        $daily = load_daily_sales($prod['id'], $tenantId, 30);
        $sma   = forecast_sma($daily, 14, 7);
        $supStmt->execute([$prod['id']]);
        $leadTime = (float) ($supStmt->fetchColumn() ?: 3.0);
        $rop = calculate_rop($daily, $leadTime);
        $upsert->execute([$tenantId, $prod['id'], 'sma', 7, $sma['predicted'], $rop['rop'], $rop['safety_stock']]);
        $count++;
    }
    return $count;
}
