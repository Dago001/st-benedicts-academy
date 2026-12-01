<?php
/**
 * api/paystack-verify.php
 * Verifies a Paystack transaction reference and returns JSON status.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/paystack.php';
require_once __DIR__ . '/../includes/ApplicationHelper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!Security::checkRateLimit('paystack_verify', 25, 600)) {
    http_response_code(429);
    header('Retry-After: 600');
    echo json_encode(['success' => false, 'message' => 'Too many verification attempts. Please wait a few minutes.']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$csrf = Security::requestCSRFToken($input);
if (!Security::verifyCSRFToken($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Please reload the page.']);
    exit;
}

$reference = trim((string)($input['reference'] ?? ''));
if (!Security::isValidReference($reference)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid payment reference format.']);
    exit;
}

// Enforce server-side minimum fee amount; never trust a lower client-supplied amount
$clientAmount = isset($input['amount']) && is_numeric($input['amount']) ? (float)$input['amount'] : 0.0;
$expectedAmount = max(ApplicationHelper::APPLICATION_FEE, $clientAmount);

$result = paystack_verify_transaction($reference, $expectedAmount);
ApplicationHelper::recordPaymentVerification($reference, $result, isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
echo json_encode($result);
