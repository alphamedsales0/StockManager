<?php
// api/get_notifications.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/notifications_errors.log');

header('Content-Type: application/json; charset=utf-8');

// ── CORS ─────────────────────────────────────────────────────────
$allowed = [
    'https://stckmng.alpha-med-care.com',
    'https://alpha-med-care.com',
    'https://www.alpha-med-care.com',
    'http://localhost:5173',
    'http://localhost:3000',
    'http://127.0.0.1:5173',
    'http://127.0.0.1:3000',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
}
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── Helpers ──────────────────────────────────────────────────────
function jsonError(int $code, string $msg, array $extra = []): void {
    http_response_code($code);
    echo json_encode(
        array_merge(['success' => false, 'error' => $msg], $extra),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// ── Session : IDENTIQUE à get_all_notifications.php ─────────────
$isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $isSecure,
    'httponly' => true,
    'samesite' => $isSecure ? 'None' : 'Lax'
]);
session_name('STOCKMANAGER');   // ✅ LE FIX
session_start();

// ── Auth : supporte tous les formats de session ─────────────────
$userId = 0;
if (!empty($_SESSION['user_id'])) {
    $userId = (int) $_SESSION['user_id'];
} elseif (!empty($_SESSION['user']['id'])) {
    $userId = (int) $_SESSION['user']['id'];
} elseif (!empty($_SESSION['user']) && is_numeric($_SESSION['user'])) {
    $userId = (int) $_SESSION['user'];
}

if ($userId <= 0) {
    jsonError(401, 'Nicht authentifiziert', [
        'session_name' => session_name(),
        'session_id'   => session_id(),
        'session_keys' => array_keys($_SESSION),
    ]);
}

// ── Connexion DB ─────────────────────────────────────────────────
$dbPath = __DIR__ . '/database_connect.php';
if (!file_exists($dbPath)) {
    jsonError(500, 'database_connect.php introuvable', ['path' => $dbPath]);
}
require_once $dbPath;

if (!isset($pdo) || !($pdo instanceof PDO)) {
    jsonError(500, 'Connexion PDO non disponible');
}

// ── Paramètre limit ──────────────────────────────────────────────
$limitParam = $_GET['limit'] ?? '3';
if ($limitParam === 'all') {
    $limit = null;
} else {
    $limit = max(1, min(200, (int) $limitParam));
}

// ── Requête principale ───────────────────────────────────────────
try {
    $limitClause = ($limit !== null) ? " LIMIT " . (int) $limit : "";

    $sql = "
        SELECT id, uid, user_id, type, title, message,
               is_read, link, created_at
        FROM notifications
        WHERE user_id = :uid
        ORDER BY created_at DESC
        {$limitClause}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Normalisation frontend
    $notifications = array_map(function (array $r): array {
        $created = $r['created_at'] ?? null;
        $ts = $created ? strtotime($created) : time();
        $msg = (string) ($r['message'] ?? '');

        return [
            'id'             => (int) $r['id'],
            'uid'            => $r['uid'],
            'type'           => $r['type'] ?? 'info',
            'title'          => $r['title'] ?? '',
            'message'        => $msg,
            'is_read'        => (int) $r['is_read'],
            'link'           => $r['link'] ?? null,
            'created_at'     => $created,
            'formatted_date' => $created ? date('d.m.Y H:i', $ts) : '—',
            'preview'        => mb_substr($msg, 0, 120) . (mb_strlen($msg) > 120 ? '…' : ''),
        ];
    }, $rows ?: []);

    // Compteur unread (total, indépendant de la limite)
    $stmt2 = $pdo->prepare("
        SELECT COUNT(*) FROM notifications
        WHERE user_id = :uid AND is_read = 0
    ");
    $stmt2->bindValue(':uid', $userId, PDO::PARAM_INT);
    $stmt2->execute();
    $unreadCount = (int) $stmt2->fetchColumn();

    echo json_encode([
        'success'       => true,
        'notifications' => $notifications,
        'unreadCount'   => $unreadCount,
        'limit'         => $limit ?? 'all',
        'returned'      => count($notifications),
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('[get_notifications] PDO: ' . $e->getMessage());
    jsonError(500, 'SQL-Fehler', [
        'detail' => $e->getMessage(),
        'sql'    => $sql ?? null,
        'limit'  => $limit,
    ]);
} catch (Throwable $e) {
    error_log('[get_notifications] Throwable: ' . $e->getMessage());
    jsonError(500, 'Serverfehler', ['detail' => $e->getMessage()]);
}