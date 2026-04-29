<?php
/**
 * Khetla — Setup Script
 * Creates the khetla_db database and seeds demo data.
 * Run once at: http://localhost/khetla/setup.php
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'khetla_db');

$log = [];
$errors = [];

function logMsg(string $msg, bool $ok = true): void {
    global $log, $errors;
    if ($ok) { $log[] = "✅ $msg"; }
    else      { $errors[] = "❌ $msg"; }
}

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Drop & recreate DB
    $pdo->exec("DROP DATABASE IF EXISTS `" . DB_NAME . "`");
    $pdo->exec("CREATE DATABASE `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_NAME . "`");
    logMsg("Database '" . DB_NAME . "' created");

    // ── SCHEMA ────────────────────────────────────────────────────────────────

    $pdo->exec("
    CREATE TABLE tenants (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name        VARCHAR(120) NOT NULL,
        slug        VARCHAR(80)  NOT NULL UNIQUE,
        owner_email VARCHAR(120),
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    logMsg("Table: tenants");

    $pdo->exec("
    CREATE TABLE users (
        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id    INT UNSIGNED NOT NULL,
        name         VARCHAR(120) NOT NULL,
        email        VARCHAR(120) NOT NULL UNIQUE,
        password     VARCHAR(255) NOT NULL,
        role         ENUM('owner','assistant','supplier','admin') DEFAULT 'owner',
        phone        VARCHAR(20),
        lang         ENUM('en','st') DEFAULT 'en',
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    )");
    logMsg("Table: users");

    $pdo->exec("
    CREATE TABLE categories (
        id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        icon VARCHAR(30) DEFAULT 'box'
    )");
    logMsg("Table: categories");

    $pdo->exec("
    CREATE TABLE suppliers (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id   INT UNSIGNED NOT NULL,
        user_id     INT UNSIGNED,
        name        VARCHAR(120) NOT NULL,
        contact     VARCHAR(120),
        phone       VARCHAR(20),
        email       VARCHAR(120),
        address     TEXT,
        avg_lead_time_days DECIMAL(5,1) DEFAULT 3.0,
        fill_rate   DECIMAL(5,2) DEFAULT 100.00,
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE SET NULL
    )");
    logMsg("Table: suppliers");

    $pdo->exec("
    CREATE TABLE products (
        id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id        INT UNSIGNED NOT NULL,
        supplier_id      INT UNSIGNED,
        category_id      INT UNSIGNED,
        sku              VARCHAR(40)  NOT NULL,
        name             VARCHAR(180) NOT NULL,
        unit             VARCHAR(20)  DEFAULT 'unit',
        unit_cost        DECIMAL(10,2) NOT NULL DEFAULT 0,
        selling_price    DECIMAL(10,2) NOT NULL DEFAULT 0,
        current_stock    INT          NOT NULL DEFAULT 0,
        reorder_threshold INT         NOT NULL DEFAULT 10,
        barcode          VARCHAR(60),
        is_active        TINYINT(1)   DEFAULT 1,
        created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id)   REFERENCES tenants(id),
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
        UNIQUE KEY uq_sku_tenant (sku, tenant_id)
    )");
    logMsg("Table: products");

    $pdo->exec("
    CREATE TABLE sales (
        id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id      INT UNSIGNED NOT NULL,
        user_id        INT UNSIGNED,
        payment_method ENUM('cash','mpesa','ecocash','credit') DEFAULT 'cash',
        total          DECIMAL(10,2) NOT NULL DEFAULT 0,
        note           TEXT,
        source         ENUM('web','sms','ussd') DEFAULT 'web',
        sale_date      DATE,
        created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE SET NULL
    )");
    logMsg("Table: sales");

    $pdo->exec("
    CREATE TABLE sale_items (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        sale_id     INT UNSIGNED NOT NULL,
        product_id  INT UNSIGNED NOT NULL,
        qty         INT          NOT NULL,
        unit_price  DECIMAL(10,2) NOT NULL,
        FOREIGN KEY (sale_id)    REFERENCES sales(id)    ON DELETE CASCADE,
        FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT
    )");
    logMsg("Table: sale_items");

    $pdo->exec("
    CREATE TABLE stock_movements (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id   INT UNSIGNED NOT NULL,
        product_id  INT UNSIGNED NOT NULL,
        user_id     INT UNSIGNED,
        type        ENUM('sale','goods_received','adjustment_damage','adjustment_theft','adjustment_return','adjustment_other') NOT NULL,
        qty_change  INT NOT NULL,
        stock_after INT NOT NULL,
        reference   VARCHAR(80),
        note        TEXT,
        created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id)  REFERENCES tenants(id),
        FOREIGN KEY (product_id) REFERENCES products(id),
        FOREIGN KEY (user_id)    REFERENCES users(id) ON DELETE SET NULL
    )");
    logMsg("Table: stock_movements");

    $pdo->exec("
    CREATE TABLE purchase_orders (
        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id    INT UNSIGNED NOT NULL,
        supplier_id  INT UNSIGNED NOT NULL,
        created_by   INT UNSIGNED,
        status       ENUM('draft','sent','confirmed','dispatched','delivered','cancelled') DEFAULT 'draft',
        note         TEXT,
        expected_date DATE,
        delivered_at DATETIME,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id)   REFERENCES tenants(id),
        FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
        FOREIGN KEY (created_by)  REFERENCES users(id) ON DELETE SET NULL
    )");
    logMsg("Table: purchase_orders");

    $pdo->exec("
    CREATE TABLE po_items (
        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        po_id        INT UNSIGNED NOT NULL,
        product_id   INT UNSIGNED NOT NULL,
        qty_ordered  INT NOT NULL,
        qty_received INT DEFAULT 0,
        unit_cost    DECIMAL(10,2),
        FOREIGN KEY (po_id)       REFERENCES purchase_orders(id) ON DELETE CASCADE,
        FOREIGN KEY (product_id)  REFERENCES products(id)
    )");
    logMsg("Table: po_items");

    $pdo->exec("
    CREATE TABLE mobile_money_txns (
        id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id    INT UNSIGNED NOT NULL,
        provider     ENUM('mpesa','ecocash') NOT NULL,
        txn_ref      VARCHAR(60)  NOT NULL,
        amount       DECIMAL(10,2) NOT NULL,
        direction    ENUM('in','out') NOT NULL,
        counterparty VARCHAR(120),
        rawsms       TEXT,
        sale_id      INT UNSIGNED,
        reconciled   TINYINT(1) DEFAULT 0,
        txn_at       DATETIME,
        created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id)  REFERENCES tenants(id),
        FOREIGN KEY (sale_id)    REFERENCES sales(id) ON DELETE SET NULL
    )");
    logMsg("Table: mobile_money_txns");

    $pdo->exec("
    CREATE TABLE forecasts (
        id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id     INT UNSIGNED NOT NULL,
        product_id    INT UNSIGNED NOT NULL,
        model         ENUM('sma','holt_winters') DEFAULT 'sma',
        horizon_days  INT DEFAULT 7,
        predicted_qty DECIMAL(10,2),
        rop           DECIMAL(10,2),
        safety_stock  DECIMAL(10,2),
        computed_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id)  REFERENCES tenants(id),
        FOREIGN KEY (product_id) REFERENCES products(id)
    )");
    logMsg("Table: forecasts");

    $pdo->exec("
    CREATE TABLE alerts (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id  INT UNSIGNED NOT NULL,
        user_id    INT UNSIGNED,
        type       ENUM('stockout','overstock','bullwhip','reorder','anomaly','info') NOT NULL,
        title      VARCHAR(180) NOT NULL,
        message    TEXT,
        ack_at     DATETIME,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id),
        FOREIGN KEY (user_id)   REFERENCES users(id) ON DELETE SET NULL
    )");
    logMsg("Table: alerts");

    $pdo->exec("
    CREATE TABLE sms_log (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id  INT UNSIGNED NOT NULL,
        direction  ENUM('in','out') DEFAULT 'out',
        phone      VARCHAR(20),
        message    TEXT NOT NULL,
        status     ENUM('queued','sent','failed','received') DEFAULT 'queued',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
    )");
    logMsg("Table: sms_log");

    // ── SEED DATA ──────────────────────────────────────────────────────────────

    // Tenants
    $pdo->exec("INSERT INTO tenants (name, slug, owner_email) VALUES
        ('Mateboho General Store', 'mateboho-store', 'mateboho@khetla.co.ls'),
        ('Thabo Rural Retailer',   'thabo-rural',    'thabo@khetla.co.ls'),
        ('Maseru Wholesale Co.',   'maseru-wholesale','supplier@maseru-wholesale.co.ls')");
    logMsg("Seeded: tenants");

    // Users (bcrypt-hashed passwords: owner123, assist123, supply123, admin123)
    $ownerHash   = password_hash('owner123',  PASSWORD_DEFAULT);
    $assistHash  = password_hash('assist123', PASSWORD_DEFAULT);
    $supplyHash  = password_hash('supply123', PASSWORD_DEFAULT);
    $adminHash   = password_hash('admin123',  PASSWORD_DEFAULT);

    $pdo->exec("INSERT INTO users (tenant_id, name, email, password, role, phone) VALUES
        (1, 'Mateboho Mokhethi', 'mateboho@khetla.co.ls',          '$ownerHash',  'owner',    '+26650001001'),
        (1, 'Lerato Nkosi',     'lerato@khetla.co.ls',             '$assistHash', 'assistant','+26650001002'),
        (3, 'Supplier Admin',   'supplier@maseru-wholesale.co.ls', '$supplyHash', 'supplier', '+26650001003'),
        (1, 'System Admin',     'admin@khetla.co.ls',              '$adminHash',  'admin',    '+26650001000')");
    logMsg("Seeded: users");

    // Categories
    $pdo->exec("INSERT INTO categories (name, icon) VALUES
        ('Grains & Cereals', 'grain'),
        ('Cooking Oils',     'droplet'),
        ('Beverages',        'coffee'),
        ('Household',        'home'),
        ('Personal Care',    'heart'),
        ('Dairy',            'thermometer'),
        ('Snacks',           'package')");
    logMsg("Seeded: categories");

    // Suppliers
    $pdo->exec("INSERT INTO suppliers (tenant_id, user_id, name, contact, phone, email, avg_lead_time_days, fill_rate) VALUES
        (1, 3, 'Maseru Wholesale Co.', 'John Motaung', '+26658001001', 'orders@maseru-wholesale.co.ls', 3.0, 94.5),
        (1, NULL, 'Lesotho Millers Ltd', 'Maria Lefosa', '+26658002001', 'supply@lesotho-millers.co.ls', 5.0, 88.0),
        (1, NULL, 'SA Beverages Import', 'Thabo Dlamini', '+26658003001', 'orders@sa-beverages.co.ls', 7.0, 97.0)");
    logMsg("Seeded: suppliers");

    // Products
    $pdo->exec("INSERT INTO products (tenant_id, supplier_id, category_id, sku, name, unit, unit_cost, selling_price, current_stock, reorder_threshold) VALUES
        (1,1,1,'GRN-001','Maize Meal 5kg','bag',42.00,55.00,48,20),
        (1,2,1,'GRN-002','Sorghum Flour 2kg','bag',28.00,38.00,22,15),
        (1,1,2,'OIL-001','Sunflower Oil 2L','bottle',35.00,48.00,30,12),
        (1,1,2,'OIL-002','Cooking Oil 5L','bottle',72.00,95.00,8,10),
        (1,3,3,'BEV-001','Mageu 500ml','bottle',6.50,9.00,120,40),
        (1,3,3,'BEV-002','Rooibos Tea 40pk','box',18.00,26.00,55,20),
        (1,1,4,'HHD-001','Washing Powder 1kg','bag',22.00,32.00,40,15),
        (1,1,5,'PRC-001','Vaseline 250ml','jar',14.50,22.00,35,12),
        (1,1,6,'DRY-001','Full Cream Milk 1L','litre',13.00,18.00,6,15),
        (1,1,7,'SNK-001','Peanuts 500g','pack',12.00,18.00,90,25)");
    logMsg("Seeded: products");

    // Historical sales (past 60 days)
    $tenantId = 1; $userId = 1;
    $saleDate = new DateTime('-60 days');
    $saleId = 1;
    $insertSales = $pdo->prepare("INSERT INTO sales (tenant_id, user_id, payment_method, total, sale_date, created_at) VALUES (?,?,?,?,?,?)");
    $insertItems = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, qty, unit_price) VALUES (?,?,?,?)");
    $insertMov   = $pdo->prepare("INSERT INTO stock_movements (tenant_id, product_id, user_id, type, qty_change, stock_after, reference) VALUES (?,?,?,?,?,?,?)");

    $allSales = [];
    $salesId  = 1;
    // Generate realistic daily sales with slight upward trend
    for ($d = 0; $d < 60; $d++) {
        $dayStr = $saleDate->format('Y-m-d');
        $numTxns = rand(4, 10);
        $methods = ['cash','mpesa','ecocash'];
        for ($t = 0; $t < $numTxns; $t++) {
            $method = $methods[array_rand($methods)];
            $productId = rand(1, 8);
            $qty = rand(1, 5);
            $price = [55,38,48,95,9,26,32,22,18,18][$productId-1];
            $total = $qty * $price;
            $insertSales->execute([$tenantId, $userId, $method, $total, $dayStr, $dayStr.' '.sprintf('%02d:%02d:00', rand(8,18), rand(0,59))]);
            $siId = $pdo->lastInsertId();
            $insertItems->execute([$siId, $productId, $qty, $price]);
            $allSales[] = ['product_id' => $productId, 'qty' => $qty];
        }
        $saleDate->modify('+1 day');
    }
    logMsg("Seeded: " . count($allSales) . " historical sale records");

    // Purchase Orders
    $pdo->exec("INSERT INTO purchase_orders (tenant_id, supplier_id, created_by, status, expected_date, created_at) VALUES
        (1,1,1,'delivered','2026-04-10','2026-04-05 09:00:00'),
        (1,2,1,'dispatched','2026-04-30','2026-04-25 10:30:00'),
        (1,1,1,'sent','2026-05-05','2026-04-28 14:00:00'),
        (1,1,1,'draft',NULL,'2026-04-28 21:00:00')");
    logMsg("Seeded: purchase_orders");

    $pdo->exec("INSERT INTO po_items (po_id, product_id, qty_ordered, qty_received, unit_cost) VALUES
        (1,1,50,50,42.00),(1,3,24,24,35.00),(1,7,30,30,22.00),
        (2,2,20,0,28.00),(2,1,30,0,42.00),
        (3,1,40,0,42.00),(3,4,15,0,72.00),
        (4,1,50,0,42.00)");
    logMsg("Seeded: po_items");

    // Mobile Money transactions
    $pdo->exec("INSERT INTO mobile_money_txns (tenant_id, provider, txn_ref, amount, direction, counterparty, reconciled, txn_at) VALUES
        (1,'mpesa','MPX20240428001',165.00,'in','Customer A',1,'2026-04-28 09:15:00'),
        (1,'mpesa','MPX20240428002',48.00,'in','Customer B',1,'2026-04-28 10:42:00'),
        (1,'ecocash','ECX20240428001',95.00,'in','Customer C',0,'2026-04-28 11:30:00'),
        (1,'mpesa','MPX20240428003',2800.00,'out','Maseru Wholesale Co.',0,'2026-04-28 12:00:00'),
        (1,'ecocash','ECX20240428002',9.00,'in','Customer D',0,'2026-04-28 13:10:00'),
        (1,'mpesa','MPX20240427001',220.00,'in','Customer E',1,'2026-04-27 08:55:00'),
        (1,'mpesa','MPX20240427002',110.00,'in','Customer F',1,'2026-04-27 14:20:00')");
    logMsg("Seeded: mobile_money_txns");

    // Forecasts (pre-computed for demo)
    $pdo->exec("INSERT INTO forecasts (tenant_id, product_id, model, horizon_days, predicted_qty, rop, safety_stock, computed_at) VALUES
        (1,1,'sma',7,38.50,62.00,15.00,NOW()),
        (1,2,'sma',7,12.00,25.00,8.00,NOW()),
        (1,3,'sma',7,18.00,30.00,9.00,NOW()),
        (1,4,'sma',7,6.50,16.50,5.00,NOW()),
        (1,5,'sma',7,80.00,120.00,30.00,NOW())");
    logMsg("Seeded: forecasts");

    // Alerts
    $pdo->exec("INSERT INTO alerts (tenant_id, user_id, type, title, message) VALUES
        (1,1,'stockout','Low Stock: Cooking Oil 5L','Current stock (8 units) is below reorder threshold (10). Order now to avoid stockout.'),
        (1,1,'stockout','Low Stock: Dairy — Full Cream Milk 1L','Stock is critically low at 6 units. Lead time: 3 days.'),
        (1,1,'bullwhip','Bullwhip Alert: Maize Meal 5kg','Order variance is 2.3× higher than sales variance this month. Consider reducing order frequency.'),
        (1,1,'reorder','Reorder Suggestion: Maize Meal 5kg','Based on 7-day forecast (38.5 units), recommend ordering 50 bags from Maseru Wholesale Co.'),
        (1,1,'anomaly','Sales Spike: Mageu 500ml','Sales 42% above 4-week average today. Possible seasonal uptick.'),
        (1,1,'info','Purchase Order #3 Sent','Order for 40× Maize Meal + 15× Cooking Oil sent to Maseru Wholesale Co.')");
    logMsg("Seeded: alerts");

    // SMS Log seed
    $pdo->exec("INSERT INTO sms_log (tenant_id, direction, phone, message, status) VALUES
        (1,'in', '+26657811234','SALE 001 2 55.00','received'),
        (1,'out','+26657811234','Khetla: Stock updated. Maize Meal 5kg: -2 units (stock: 46). Balance: LSL 110.00 received.','sent'),
        (1,'in', '+26657811234','SALE 005 10 9.00','received'),
        (1,'out','+26657811234','Khetla: Stock updated. Mageu 500ml: -10 units (stock: 110). Balance: LSL 90.00 received.','sent'),
        (1,'out','+26657811234','Khetla ALERT: Cooking Oil 5L below reorder point. Order from Maseru Wholesale? Reply YES to confirm.','sent')");
    logMsg("Seeded: sms_log");

    logMsg("✨ All done! Khetla database is ready.");

} catch (PDOException $e) {
    logMsg("Database error: " . $e->getMessage(), false);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Khetla — Setup</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700&family=Inter:wght@400;500&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet">
<style>
  *{margin:0;padding:0;box-sizing:border-box}
  body{background:#060E1C;color:#F0F4FA;font-family:'Inter',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem}
  .card{background:rgba(255,255,255,0.05);border:1px solid rgba(255,255,255,0.1);border-radius:16px;padding:2.5rem;max-width:640px;width:100%;backdrop-filter:blur(12px)}
  h1{font-family:'Outfit',sans-serif;font-size:1.8rem;margin-bottom:.25rem;background:linear-gradient(135deg,#E8A020,#0D4C73);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
  .sub{color:#8BA4C0;margin-bottom:2rem;font-size:.9rem}
  .log-item{padding:.45rem .75rem;border-radius:8px;margin:.3rem 0;font-size:.88rem;font-family:'JetBrains Mono',monospace}
  .ok{background:rgba(45,158,107,.12);color:#4abd87}
  .err{background:rgba(192,57,43,.12);color:#e07060}
  .actions{margin-top:2rem;display:flex;gap:1rem}
  a.btn{display:inline-block;padding:.75rem 1.5rem;border-radius:10px;text-decoration:none;font-family:'Outfit',sans-serif;font-weight:600;font-size:.95rem;transition:.2s}
  .btn-primary{background:linear-gradient(135deg,#0D4C73,#1a6fa3);color:#fff}
  .btn-secondary{background:rgba(255,255,255,0.07);color:#F0F4FA;border:1px solid rgba(255,255,255,0.12)}
  .btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.4)}
  .badge{display:inline-block;padding:.2rem .7rem;border-radius:20px;font-size:.75rem;font-weight:600;margin-bottom:1.5rem}
  .badge-ok{background:rgba(45,158,107,.2);color:#4abd87}
  .badge-err{background:rgba(192,57,43,.2);color:#e07060}
</style>
</head>
<body>
<div class="card">
  <h1>⚙ Khetla Setup</h1>
  <p class="sub">Database initialisation and seed script</p>
  <?php if (empty($errors)): ?>
    <span class="badge badge-ok">✅ Setup Successful — <?= count($log) ?> operations</span>
  <?php else: ?>
    <span class="badge badge-err">⚠ <?= count($errors) ?> error(s) encountered</span>
  <?php endif; ?>
  <?php foreach ($log as $l): ?>
    <div class="log-item ok"><?= htmlspecialchars($l) ?></div>
  <?php endforeach; ?>
  <?php foreach ($errors as $e): ?>
    <div class="log-item err"><?= htmlspecialchars($e) ?></div>
  <?php endforeach; ?>
  <div class="actions">
    <a href="/khetla/auth/login.php" class="btn btn-primary">→ Go to Login</a>
    <a href="/khetla/setup.php" class="btn btn-secondary">↺ Re-run Setup</a>
  </div>
</div>
</body>
</html>
