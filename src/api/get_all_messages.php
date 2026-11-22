<?php
// api/get_all_messages.php
error_log("==== get_all_messages.php called ====");

$allowed_origins = [
    'https://alpha-med-care.com',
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

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'domain' => '',
    'secure' => $isSecure, 'httponly' => true,
    'samesite' => $isSecure ? 'None' : 'Lax'
]);
session_name('STOCKMANAGER');
session_start();

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nicht eingeloggt']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
require_once __DIR__ . '/database_connect.php';
if (!$pdo) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

$page  = max(1, (int)($_GET['page'] ?? 1));
$limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
$offset = ($page - 1) * $limit;

$where = ['m.receiver_id = ?'];
$params = [$userId];

if (isset($_GET['filter']) && $_GET['filter'] === 'unread') {
    $where[] = 'm.is_read = 0';
}
if (!empty($_GET['search'])) {
    $where[] = '(m.subject LIKE ? OR m.message LIKE ? OR u.name LIKE ?)';
    $s = '%' . $_GET['search'] . '%';
    $params[] = $s;
    $params[] = $s;
    $params[] = $s;
}

$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM messages m
    LEFT JOIN users u ON m.sender_id = u.id
    WHERE $whereSql
");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT m.id, m.subject, m.message, m.is_read, m.created_at,
           u.name as sender_name, u.email as sender_email
    FROM messages m
    LEFT JOIN users u ON m.sender_id = u.id
    WHERE $whereSql
    ORDER BY m.is_read ASC, m.created_at DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($messages as &$msg) {
    $msg['formatted_date'] = date('d.m.Y H:i', strtotime($msg['created_at']));
    $msg['preview'] = mb_strlen($msg['message']) > 90
        ? mb_substr($msg['message'], 0, 90) . '…'
        : $msg['message'];
    if (empty($msg['subject'])) $msg['subject'] = 'Kein Betreff';
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
$stmt->execute([$userId]);
$unreadCount = (int)$stmt->fetchColumn();

echo json_encode([
    'success' => true,
    'messages' => $messages,
    'unreadCount' => $unreadCount,
    'total' => $total,
    'page' => $page,
    'limit' => $limit
]);