<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/validation.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload']);
    exit;
}

if (!verify_csrf($payload['csrfToken'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Session token expired. Please refresh and try again.']);
    exit;
}

// Simple per-session rate limit (max 1 enquiry per 10 seconds)
$lastSent = (int)($_SESSION['mid_last_enquiry_at'] ?? 0);
if (time() - $lastSent < 10) {
    http_response_code(429);
    echo json_encode(['error' => 'Please wait a few seconds before sending another message.']);
    exit;
}

$validation = validate_enquiry_input($payload);
if (!empty($validation['errors'])) {
    http_response_code(422);
    echo json_encode([
        'error'       => 'Please check the highlighted fields.',
        'fieldErrors' => $validation['errors'],
    ]);
    exit;
}

$clean = $validation['clean'];

try {
    $pdo = db();
    $settings = get_site_settings($pdo);
    $refCode = 'ENQ-' . date('Y') . '-' . random_int(1000, 9999);

    $recipient = filter_var($settings['support_email'], FILTER_VALIDATE_EMAIL)
        ? $settings['support_email']
        : 'info@medinventdevices.com';

    $host = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'medinventdevices.com'));
    $fromHeader = 'no-reply@' . ($host !== '' ? $host : 'medinventdevices.com');

    $mailSubject = '[Calculator Enquiry ' . $refCode . '] ' . $clean['subject'];
    $mailBody = "New Customer Enquiry from Med Invent Devices Pricing Calculator\n"
        . "Reference: {$refCode}\n"
        . "Name: {$clean['sender_name']}\n"
        . "Email: {$clean['sender_email']}\n"
        . ($clean['sender_phone'] !== '' ? "Phone: {$clean['sender_phone']}\n" : '')
        . "----------------------------------------\n\n"
        . $clean['message'] . "\n";

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . strip_header_crlf($settings['company_name'], 80) . ' <' . $fromHeader . '>',
        'Reply-To: ' . $clean['sender_name'] . ' <' . $clean['sender_email'] . '>',
    ];

    $mailSent = @mail($recipient, $mailSubject, $mailBody, implode("\r\n", $headers)) ? 1 : 0;

    $stmt = $pdo->prepare(
        'INSERT INTO medinvent_enquiries (
            reference_code, sender_name, sender_email, sender_phone,
            subject, message, status, mail_sent, ip_address
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $refCode,
        $clean['sender_name'],
        $clean['sender_email'],
        $clean['sender_phone'] !== '' ? $clean['sender_phone'] : null,
        $clean['subject'],
        $clean['message'],
        'New',
        $mailSent,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);

    $_SESSION['mid_last_enquiry_at'] = time();

    echo json_encode([
        'ok'            => true,
        'referenceCode' => $refCode,
        'mailSent'      => (bool)$mailSent,
    ]);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['error' => 'Could not save your enquiry right now. Please try Gmail or Mail App below.']);
}
