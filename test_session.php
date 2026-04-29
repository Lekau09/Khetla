<?php
/**
 * Test: Session & Database Connection
 */

echo "<h2>🔧 Khetla Diagnostics</h2>";

// 1. Test session
echo "<h3>Session Test:</h3>";
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION['test'] = 'working';
echo $_SESSION['test'] === 'working' ? "✅ Sessions working<br>" : "❌ Sessions broken<br>";

// 2. Test database
echo "<h3>Database Test:</h3>";
try {
    $pdo = new PDO('mysql:host=localhost;dbname=khetla_db', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $result = $pdo->query("SELECT COUNT(*) as user_count FROM users")->fetch();
    echo "✅ Database connected<br>";
    echo "✅ Users in database: " . $result['user_count'] . "<br>";
    
    // List users
    echo "<h3>Demo Users:</h3><ul>";
    $users = $pdo->query("SELECT email, role FROM users")->fetchAll();
    foreach ($users as $user) {
        echo "<li><strong>" . htmlspecialchars($user['email']) . "</strong> (" . $user['role'] . ")</li>";
    }
    echo "</ul>";
} catch (PDOException $e) {
    echo "❌ Database error: " . htmlspecialchars($e->getMessage()) . "<br>";
}

echo "<br><a href='/khetla/auth/login.php'>→ Go to Login</a>";
?>
