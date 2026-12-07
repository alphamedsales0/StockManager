<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/database_connect.php';

$ref = $_GET['ref'] ?? '';
if (!$ref) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Référence manquante']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM form_submissions WHERE reference_number = ? LIMIT 1");
    $stmt->execute([$ref]);
    $submission = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$submission) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Nicht gefunden']);
        exit;
    }

    echo json_encode(['success' => true, 'submission' => $submission]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}