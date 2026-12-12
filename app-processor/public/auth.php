<?php
session_start();
require_once __DIR__ . '/../shared/Database.php';

header('Content-Type: application/json');

try {
    $pdo = Database::connect();

    // GET: Return current session status and usage quota
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (empty($_SESSION['user_id'])) {
            echo json_encode(['authenticated' => false]);
            exit;
        }

        $stmt = $pdo->prepare('SELECT id, email, plan_tier FROM users WHERE id = :id');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            session_destroy();
            echo json_encode(['authenticated' => false]);
            exit;
        }

        $_SESSION['plan_tier'] = $user['plan_tier'];

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE user_id = :uid');
        $countStmt->execute(['uid' => $user['id']]);
        $assetCount = (int) $countStmt->fetchColumn();

        echo json_encode([
            'authenticated' => true,
            'email' => $user['email'],
            'plan_tier' => $user['plan_tier'],
            'asset_count' => $assetCount,
            'asset_limit' => $user['plan_tier'] === 'PRO' ? null : 3,
        ]);
        exit;
    }

    // POST: register, login, or logout
    $action = $_POST['action'] ?? '';

    if ($action === 'logout') {
        session_destroy();
        echo json_encode(['success' => true]);
        exit;
    }

    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        http_response_code(400);
        echo json_encode(['error' => 'Enter a valid email and a password of at least 6 characters.']);
        exit;
    }

    if ($action === 'register') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (email, password_hash, plan_tier) VALUES (:email, :hash, \'FREE\') RETURNING id, email, plan_tier');
        try {
            $stmt->execute(['email' => $email, 'hash' => $hash]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                http_response_code(409);
                echo json_encode(['error' => 'An account with that email already exists.']);
                exit;
            }
            throw $e;
        }

        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['plan_tier'] = $user['plan_tier'];

        echo json_encode(['success' => true, 'email' => $user['email'], 'plan_tier' => $user['plan_tier']]);
        exit;
    }

    if ($action === 'login') {
        $stmt = $pdo->prepare('SELECT id, email, password_hash, plan_tier FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid email or password.']);
            exit;
        }

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['plan_tier'] = $user['plan_tier'];

        echo json_encode(['success' => true, 'email' => $user['email'], 'plan_tier' => $user['plan_tier']]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Invalid action.']);
} catch (Throwable $e) {
    error_log('Auth error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Authentication failed.']);
}