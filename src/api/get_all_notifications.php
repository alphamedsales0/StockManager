<?php
// api/get_all_notifications.php
error_log("==== get_all_notifications.php called ====");

$allowed_origins = [
    'https://stckmng.alpha-med-care.com',
    'https://alpha-med-care.com',
    'https://www.alpha-med-care.com',
    'http://localhost:5173',
    'http://localhost:3000',
    'http://127.0.0.1:5173',
    'http://127.0.0.1:3000'
];

if (isset($_SERVER['HTTP_ORIGIN']) && in_array($_SERVER['HTTP_ORIGIN'], $allowed_origins)) {
    header("Access-Control-Allow-Origin: " . $_SERVER['HTTP_ORIGIN']);
    header('Access-Control-Allow-Credentials: true');
} else {
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

// ── Session (cookies cohérents) ─────────────────────────────────
$isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $isSecure,
    'httponly' => true,
    'samesite' => $isSecure ? 'None' : 'Lax'
]);
session_name('STOCKMANAGER');
session_start();

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
require_once __DIR__ . '/database_connect.php';
if (!$pdo) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

// ── Pagination (support limit=all) ──────────────────────────────
$page = max(1, (int)($_GET['page'] ?? 1));
$limitParam = $_GET['limit'] ?? '20';

if ($limitParam === 'all') {
    $limit = null;
    $offset = 0;
} else {
    $limit = min(200, max(1, (int)$limitParam));
    $offset = ($page - 1) * $limit;
}

// ── Filtres ─────────────────────────────────────────────────────
$where  = ['user_id = ?'];
$params = [$userId];

if (isset($_GET['filter']) && $_GET['filter'] === 'unread') {
    $where[] = 'is_read = 0';
}
if (!empty($_GET['type'])) {
    $where[] = 'type = ?';
    $params[] = $_GET['type'];
}
if (!empty($_GET['search'])) {
    $where[] = '(title LIKE ? OR message LIKE ?)';
    $s = '%' . $_GET['search'] . '%';
    $params[] = $s;
    $params[] = $s;
}

$whereSql = implode(' AND ', $where);

// ── Total ───────────────────────────────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

// ── Liste ───────────────────────────────────────────────────────
$sql = "
    SELECT id, type, title, message, is_read, link,
           DATE_FORMAT(created_at, '%d.%m.%Y %H:%i') as formatted_date
    FROM notifications
    WHERE $whereSql
    ORDER BY is_read ASC, created_at DESC
";

if ($limit !== null) {
    $sql .= " LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── Unread count (toujours total) ───────────────────────────────
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$userId]);
$unreadCount = (int)$stmt->fetchColumn();

echo json_encode([
    'success'       => true,
    'notifications' => $notifications,
    'unreadCount'   => $unreadCount,
    'total'         => $total,
    'page'          => $page,
    'limit'         => $limit ?? 'all',
    'returned'      => count($notifications),
]);