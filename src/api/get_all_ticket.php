<?php
// get_all_ticket.php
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

try {
    $statusFilter   = isset($_GET['status'])    ? $_GET['status']    : null;
    $formTypeFilter = isset($_GET['form_type']) ? $_GET['form_type'] : null;
    $searchQuery    = isset($_GET['search'])    ? trim($_GET['search']) : null;

    $page   = isset($_GET['page'])  ? max(1, intval($_GET['page']))  : 1;
    $limit  = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 20;
    $offset = ($page - 1) * $limit;

    function translateStatus($status) {
        $map = [
            'pending'     => 'In Bearbeitung',
            'in_progress' => 'In Prüfung',
            'processing'  => 'In Prüfung',
            'completed'   => 'Abgeschlossen',
            'cancelled'   => 'Storniert'
        ];
        return $map[$status] ?? $status;
    }

    // ------------------------------------------------------------
    // Détecte si une valeur est un Kundennummer (et non un nom)
    //   - "K20260913-3906"   → OUI
    //   - "K12345"           → OUI
    //   - "k-999"            → OUI
    //   - "20260913-3906"    → OUI
    //   - "12345"            → OUI
    //   - "2026-09-13"       → OUI
    //   - ""                 → OUI (vide)
    //   - "Ernest Tansane"   → NON
    //   - "Müller GmbH"      → NON
    // ------------------------------------------------------------
    function isKundennummer($value) {
        if ($value === null) return true;
        $v = trim($value);
        if ($v === '') return true;

        // Commence par K/k suivi de chiffres, tirets ou points
        if (preg_match('/^[Kk][0-9\-\.]+$/', $v)) return true;

        // Purement chiffres / tirets / points (pas une seule lettre)
        if (preg_match('/^[0-9\-\.]+$/', $v)) return true;

        return false;
    }

    // ------------------------------------------------------------
    // Nom client pour form_submissions
    // ------------------------------------------------------------
    $kundenNameFormSql = "
        COALESCE(
            NULLIF(TRIM(
                CASE
                    WHEN kg.firma IS NULL THEN NULL
                    WHEN TRIM(kg.firma) REGEXP '^[Kk][0-9\\-\\.]+$' THEN NULL
                    WHEN TRIM(kg.firma) REGEXP '^[0-9\\-\\.]+$'      THEN NULL
                    ELSE TRIM(kg.firma)
                END
            ), ''),
            NULLIF(TRIM(CONCAT(COALESCE(kp.vorname,''), ' ', COALESCE(kp.nachname,''))), ''),
            IF(JSON_VALID(fs.customer_data),
                NULLIF(TRIM(JSON_UNQUOTE(JSON_EXTRACT(fs.customer_data, '$.company'))), ''),
                NULL
            ),
            IF(JSON_VALID(fs.customer_data),
                NULLIF(TRIM(JSON_UNQUOTE(JSON_EXTRACT(fs.customer_data, '$.name'))), ''),
                NULL
            ),
            IF(JSON_VALID(fs.customer_data),
                NULLIF(TRIM(CONCAT(
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(fs.customer_data, '$.firstname')),''), ' ',
                    COALESCE(JSON_UNQUOTE(JSON_EXTRACT(fs.customer_data, '$.lastname')),'')
                )), ''),
                NULL
            ),
            'Unbekannt'
        )
    ";

    // ------------------------------------------------------------
    // COMPTAGE
    // ------------------------------------------------------------
    $countForm = 0;
    if ($formTypeFilter !== 'angebot') {
        $sql = "SELECT COUNT(*) FROM form_submissions WHERE 1=1";
        $params = [];
        if ($statusFilter)   { $sql .= " AND status = :status";       $params[':status'] = $statusFilter; }
        if ($formTypeFilter) { $sql .= " AND form_type = :form_type"; $params[':form_type'] = $formTypeFilter; }
        if ($searchQuery)    { $sql .= " AND (reference_number LIKE :search OR customer_data LIKE :search)"; $params[':search'] = '%' . $searchQuery . '%'; }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $countForm = (int)$stmt->fetchColumn();
    }

    $countAngebot = 0;
    if ($formTypeFilter === null || $formTypeFilter === 'angebot') {
        $sql = "SELECT COUNT(*) FROM angebot_requests WHERE 1=1";
        $params = [];
        if ($statusFilter) { $sql .= " AND status = :status"; $params[':status'] = $statusFilter; }
        if ($searchQuery)  { $sql .= " AND (reference LIKE :search OR firstname LIKE :search OR lastname LIKE :search OR company LIKE :search)"; $params[':search'] = '%' . $searchQuery . '%'; }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $countAngebot = (int)$stmt->fetchColumn();
    }

    $total = $countForm + $countAngebot;
    $totalPages = ($total > 0) ? (int)ceil($total / $limit) : 1;

    // ------------------------------------------------------------
    // REQUÊTE PRINCIPALE
    // ------------------------------------------------------------
    $sql = "
        SELECT * FROM (
            SELECT
                fs.id,
                'form' AS source,
                fs.reference_number AS ref_nr,
                fs.submission_date  AS ticket_date,
                fs.form_type        AS type,
                fs.customer_data    AS customer_json,
                fs.status,
                {$kundenNameFormSql} AS kundenname
            FROM form_submissions fs
            LEFT JOIN kunden k
                ON LOWER(TRIM(k.kundennummer)) = LOWER(TRIM(fs.kundennummer))
            LEFT JOIN kunden_personendaten kp ON kp.kunde_id = k.id
            LEFT JOIN kunden_gewerbedaten  kg ON kg.kunde_id = k.id
            WHERE 1=1
    ";
    if ($statusFilter) { $sql .= " AND fs.status = :status"; }
    if ($formTypeFilter && $formTypeFilter !== 'angebot') {
        $sql .= " AND fs.form_type = :form_type";
    } elseif ($formTypeFilter === 'angebot') {
        $sql .= " AND 1=0";
    }
    if ($searchQuery) {
        $sql .= " AND (fs.reference_number LIKE :search OR fs.customer_data LIKE :search)";
    }

    $sql .= "
            UNION ALL

            SELECT
                ar.id,
                'angebot' AS source,
                ar.reference  AS ref_nr,
                ar.created_at AS ticket_date,
                'angebot'     AS type,
                NULL AS customer_json,
                ar.status,
                COALESCE(
                    NULLIF(TRIM(
                        CASE
                            WHEN ar.company IS NULL THEN NULL
                            WHEN TRIM(ar.company) REGEXP '^[Kk][0-9\\-\\.]+$' THEN NULL
                            WHEN TRIM(ar.company) REGEXP '^[0-9\\-\\.]+$'      THEN NULL
                            ELSE TRIM(ar.company)
                        END
                    ), ''),
                    NULLIF(TRIM(CONCAT(COALESCE(ar.firstname,''), ' ', COALESCE(ar.lastname,''))), ''),
                    'Unbekannt'
                ) AS kundenname
            FROM angebot_requests ar
            WHERE 1=1
    ";
    if ($statusFilter) { $sql .= " AND ar.status = :status"; }
    if ($formTypeFilter && $formTypeFilter !== 'angebot') {
        $sql .= " AND 1=0";
    }
    if ($searchQuery) {
        $sql .= " AND (ar.reference LIKE :search OR ar.firstname LIKE :search OR ar.lastname LIKE :search OR ar.company LIKE :search)";
    }

    $sql .= "
        ) AS combined
        ORDER BY ticket_date DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);
    if ($statusFilter) { $stmt->bindParam(':status', $statusFilter, PDO::PARAM_STR); }
    if ($formTypeFilter && $formTypeFilter !== 'angebot') {
        $stmt->bindParam(':form_type', $formTypeFilter, PDO::PARAM_STR);
    }
    if ($searchQuery) { $stmt->bindParam(':search', $searchQuery, PDO::PARAM_STR); }
    $stmt->bindParam(':limit',  $limit,  PDO::PARAM_INT);
    $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tickets = [];
    foreach ($rows as $row) {
        if ($row['source'] === 'form') {
            $subjectMap = [
                'service_request' => 'Serviceanforderung',
                'maintenance'     => 'Wartungsvertrag',
                'installation'    => 'Installation',
                'ersatzteile'     => 'Ersatzteile'
            ];
            $subject = $subjectMap[$row['type']] ?? ucfirst($row['type']);
        } else {
            $subject = 'Angebotsanfrage';
        }

        // Sécurité PHP : si le kundenname ressemble encore à un Kundennummer,
        // on tente customer_data JSON, puis fallback 'Unbekannt'
        $kundenname = $row['kundenname'];
        if (isKundennummer($kundenname)) {
            $resolved = null;

            if (!empty($row['customer_json'])) {
                $json = json_decode($row['customer_json'], true);
                if (is_array($json)) {
                    $candidates = [
                        $json['company']   ?? null,
                        $json['name']      ?? null,
                        trim(($json['firstname'] ?? '') . ' ' . ($json['lastname'] ?? '')),
                    ];
                    foreach ($candidates as $cand) {
                        if ($cand !== null && trim($cand) !== '' && !isKundennummer($cand)) {
                            $resolved = trim($cand);
                            break;
                        }
                    }
                }
            }

            $kundenname = $resolved !== null ? $resolved : 'Unbekannt';
        }

        $tickets[] = [
            'id'         => $row['id'],
            'date'       => date('d.m.Y', strtotime($row['ticket_date'])),
            'refNr'      => $row['ref_nr'],
            'name'       => $subject,
            'kundenname' => $kundenname,
            'status'     => translateStatus($row['status']),
            'raw_status' => $row['status'],
            'form_type'  => $row['type'],
            'source'     => $row['source']
        ];
    }

    echo json_encode([
        'success'     => true,
        'tickets'     => $tickets,
        'totalPages'  => $totalPages,
        'currentPage' => $page,
        'total'       => $total
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}