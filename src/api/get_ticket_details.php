<?php
// get_ticket_details.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once __DIR__ . '/database_connect.php';

if (!isset($pdo) || $pdo === null) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

// ------------------------------------------------------------
// Détecte si une valeur est un Kundennummer (et non un nom)
//   "K20260916-9266", "K12345", "k-999", "20260916-9266",
//   "12345", "2026-09-16" → OUI
//   "Müller GmbH", "Ernest Tansane" → NON
// ------------------------------------------------------------
function isKundennummer($value) {
    if ($value === null) return false;
    $v = trim($value);
    if ($v === '') return false;
    if (preg_match('/^[Kk][0-9\-\.]+$/', $v)) return true;
    if (preg_match('/^[0-9\-\.]+$/', $v))     return true;
    return false;
}

try {
    $id     = isset($_GET['id']) ? (int)$_GET['id'] : null;
    $ref    = isset($_GET['ref']) ? trim($_GET['ref']) : null;
    $source = isset($_GET['source']) ? trim($_GET['source']) : null; // optional

    if (!$id && !$ref) {
        throw new Exception('ID or reference number required');
    }

    $ticket = null;

    // ----- 1) ZUERST in form_submissions suchen -----
    if ($id) {
        $stmt = $pdo->prepare("SELECT * FROM form_submissions WHERE id = :id");
        $stmt->execute([':id' => $id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM form_submissions WHERE reference_number = :ref");
        $stmt->execute([':ref' => $ref]);
    }
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $customer = json_decode($row['customer_data'], true) ?: [];
        $formData = json_decode($row['form_data'], true) ?: [];

        // ---- Résolution company / kundennummer ----
        $companyRaw  = $customer['company'] ?? null;
        $company     = null;
        $kundennummer = null;

        if ($companyRaw !== null && trim($companyRaw) !== '') {
            if (isKundennummer($companyRaw)) {
                $kundennummer = trim($companyRaw);
            } else {
                $company = trim($companyRaw);
            }
        }

        // Si company manque OU si c'est un numéro, tenter de récupérer la vraie firma
        // depuis kunden_gewerbedaten via kundennummer
        $kundennummerLookup = $kundennummer ?: (isset($row['kundennummer']) ? trim($row['kundennummer']) : null);

        if ($kundennummerLookup && (empty($company) || isKundennummer($company))) {
            try {
                $kStmt = $pdo->prepare("
                    SELECT kg.firma
                    FROM kunden k
                    LEFT JOIN kunden_gewerbedaten kg ON kg.kunde_id = k.id
                    WHERE LOWER(TRIM(k.kundennummer)) = LOWER(TRIM(:kn))
                    LIMIT 1
                ");
                $kStmt->execute([':kn' => $kundennummerLookup]);
                $kRow = $kStmt->fetch(PDO::FETCH_ASSOC);
                if ($kRow && !empty($kRow['firma']) && !isKundennummer($kRow['firma'])) {
                    $company = trim($kRow['firma']);
                }
            } catch (Exception $e) {
                // ignore lookup errors
            }
        }

        // Si toujours pas de kundennummer mais la ligne en a un, l'exposer
        if (!$kundennummer && !empty($row['kundennummer'])) {
            $kundennummer = trim($row['kundennummer']);
        }

        // On réinjecte dans customer pour que le front puisse les afficher séparément
        $customer['company']      = $company;        // null si c'était un numéro
        $customer['kundennummer'] = $kundennummer;   // null si c'était une vraie firma

        $ticket = [
            'id'               => (int)$row['id'],
            'source'           => 'form',
            'reference_number' => $row['reference_number'],
            'created_at'       => $row['submission_date'],
            'updated_at'       => $row['updated_at'] ?? $row['submission_date'],
            'status'           => $row['status'],
            'assigned_to'      => $row['assigned_to'] ?? null,
            'last_updated_by'  => $row['last_updated_by'] ?? null,
            'due_date'         => $row['due_date'] ?? null,
            'form_type'        => $row['form_type'],
            'customer'         => $customer,
            'form_data'        => $formData,
            'comments'         => [],
        ];
    }

    // ----- 2) Wenn nicht gefunden, in angebot_requests suchen -----
    if (!$ticket) {
        if ($id) {
            $stmt = $pdo->prepare("SELECT * FROM angebot_requests WHERE id = :id");
            $stmt->execute([':id' => $id]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM angebot_requests WHERE reference = :ref");
            $stmt->execute([':ref' => $ref]);
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            // ---- Résolution company / kundennummer ----
            $companyRaw   = $row['company'] ?? null;
            $company      = null;
            $kundennummer = null;

            if ($companyRaw !== null && trim($companyRaw) !== '') {
                if (isKundennummer($companyRaw)) {
                    $kundennummer = trim($companyRaw);
                } else {
                    $company = trim($companyRaw);
                }
            }

            $customer = [
                'firstname'    => $row['firstname'],
                'lastname'     => $row['lastname'],
                'company'      => $company,        // null si c'était un numéro
                'kundennummer' => $kundennummer,   // null si c'était une vraie firma
                'email'        => $row['email'],
                'phone'        => $row['phone'],
            ];
            $formData = [
                'firstname'        => $row['firstname'],
                'lastname'         => $row['lastname'],
                'company'          => $company,
                'email'            => $row['email'],
                'phone'            => $row['phone'],
                'desired_date'     => $row['desired_date'] ?? null,
                'total_quantity'   => (int)($row['total_quantity'] ?? 0),
                'message'          => $row['message'] ?? '',
                'include_shipping' => (bool)($row['include_shipping'] ?? false),
                'include_vat'      => (bool)($row['include_vat'] ?? false),
                'newsletter'       => (bool)($row['newsletter'] ?? false),
                'cart_items'       => json_decode($row['cart_items'] ?? '[]', true) ?: [],
                'cart_subtotal'    => (float)($row['cart_subtotal'] ?? 0),
                'cart_discount'    => (float)($row['cart_discount'] ?? 0),
                'cart_shipping'    => (float)($row['cart_shipping'] ?? 0),
                'cart_total'       => (float)($row['cart_total'] ?? 0),
            ];
            $ticket = [
                'id'               => (int)$row['id'],
                'source'           => 'angebot',
                'reference_number' => $row['reference'],
                'created_at'       => $row['created_at'],
                'updated_at'       => $row['updated_at'] ?? $row['created_at'],
                'status'           => $row['status'],
                'assigned_to'      => $row['assigned_to'] ?? null,
                'last_updated_by'  => $row['last_updated_by'] ?? null,
                'due_date'         => $row['due_date'] ?? null,
                'form_type'        => 'angebot',
                'customer'         => $customer,
                'form_data'        => $formData,
                'comments'         => [],
            ];
        }
    }

    // ----- Antwort -----
    if ($ticket) {
        echo json_encode(['success' => true, 'ticket' => $ticket], JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Ticket not found']);
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>