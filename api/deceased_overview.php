<?php
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/DeceasedRegistry.php';

header('Content-Type: application/json');

$user = new User();
if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Record ID is required']);
    exit;
}

try {
    $record = (new DeceasedRegistry(false))->getById($id);
    if (!$record) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Record not found']);
        exit;
    }

    $progress = $record['progress'];
    $payments = [];
    if (!empty($progress['payment']['account_id'])) {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT amount, payment_method, reference_number, or_number, paid_at
             FROM billing_payments WHERE billing_transaction_id = ? ORDER BY paid_at, id'
        );
        $stmt->execute([(int)$progress['payment']['account_id']]);
        $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $missingDocuments = [];
    foreach ($progress['steps'] as $step) {
        if ($step['key'] === 'documents') $missingDocuments = $step['missing'] ?? [];
    }

    echo json_encode([
        'success' => true,
        'record' => [
            'id' => (int)$record['id'],
            'full_name' => $record['full_name'],
            'reservation_id' => $record['reservation_id'] ? (int)$record['reservation_id'] : null,
            'registration_type' => DeceasedRegistry::normalizeRegistrationType($record['registration_type'] ?? ''),
            'date_of_death' => $record['date_of_death'] ?? null,
        ],
        'progress' => $progress,
        'payments' => $payments,
        'missing_documents' => $missingDocuments,
    ]);
} catch (Throwable $e) {
    error_log('Deceased overview error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load overview']);
}
