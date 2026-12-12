<?php
session_start();
require_once __DIR__ . '/../shared/Database.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please sign in to upgrade your plan.']);
    exit;
}

try {
    $cardNumber = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
    if (strlen($cardNumber) !== 16) {
        http_response_code(400);
        echo json_encode(['error' => 'Enter a valid 16-digit test card number (e.g., 4242 4242 4242 4242).']);
        exit;
    }

    $last4 = substr($cardNumber, -4);
    $pdo = Database::connect();
    $pdo->beginTransaction();

    $txStmt = $pdo->prepare('
        INSERT INTO transactions (user_id, amount_cents, plan_tier, card_last4, status)
        VALUES (:uid, 1900, \'PRO\', :last4, \'PAID\')
        RETURNING id
    ');
    $txStmt->execute(['uid' => $_SESSION['user_id'], 'last4' => $last4]);
    $txId = $txStmt->fetchColumn();

    $userStmt = $pdo->prepare('UPDATE users SET plan_tier = \'PRO\' WHERE id = :uid');
    $userStmt->execute(['uid' => $_SESSION['user_id']]);

    $pdo->commit();
    $_SESSION['plan_tier'] = 'PRO';

    echo json_encode([
        'success' => true,
        'plan_tier' => 'PRO',
        'receipt_id' => $txId,
        'card_last4' => $last4,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Upgrade error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Upgrade failed. Please try again.']);
}