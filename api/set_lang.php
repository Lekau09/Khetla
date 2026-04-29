<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

$lang = $_GET['lang'] ?? 'en';
if (!in_array($lang, ['en','st'])) $lang = 'en';

if (!empty($_SESSION['user'])) {
    $_SESSION['user']['lang'] = $lang;
    db()->prepare("UPDATE users SET lang=? WHERE id=?")->execute([$lang, $_SESSION['user']['id']]);
}
$_SESSION['lang'] = $lang;
echo json_encode(['ok'=>true,'lang'=>$lang]);
