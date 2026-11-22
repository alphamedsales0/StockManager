<?php
// api/get_message_detail.php
error_log("==== get_message_detail.php called ====");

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

// Récupérer l'ID du message (GET ?id=… ou POST JSON)
$id = 0;
if (!empty($_GET['id'])) {
    $id = (int)$_GET['id'];
} else {
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);
}

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ungültige ID']);
    exit;
}

require_once __DIR__ . '/database_connect.php';
if (!$pdo) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    exit;
}

// Charger le message (l'utilisateur doit être destinataire OU expéditeur)
$stmt = $pdo->prepare("
    SELECT m.id, m.subject, m.message, m.is_read, m.created_at,
           m.sender_id, m.receiver_id,
           s.name  AS sender_name,   s.email AS sender_email,
           r.name  AS receiver_name, r.email AS receiver_email
    FROM messages m
    LEFT JOIN users s ON m.sender_id   = s.id
    LEFT JOIN users r ON m.receiver_id = r.id
    WHERE m.id = ? AND (m.receiver_id = ? OR m.sender_id = ?)
    LIMIT 1
");
$stmt->execute([$id, $userId, $userId]);
$msg = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$msg) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Nachricht nicht gefunden']);
    exit;
}

// Marquer comme lu (uniquement si destinataire et non lu)
if ((int)$msg['receiver_id'] === $userId && (int)$msg['is_read'] === 0) {
    $upd = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = ? AND receiver_id = ?");
    $upd->execute([$id, $userId]);
    $msg['is_read'] = 1;
}

// Formatage
$msg['formatted_date'] = date('d.m.Y H:i', strtotime($msg['created_at']));
if (empty($msg['subject'])) $msg['subject'] = 'Kein Betreff';

echo json_encode([
    'success' => true,
    'message' => $msg,
]);