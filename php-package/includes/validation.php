<?php
declare(strict_types=1);

function normalize_indian_mobile(string $raw): string
{
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        return substr($digits, 2);
    }
    if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        return substr($digits, 1);
    }
    return $digits;
}

function strip_header_crlf(string $value, int $maxLen = 200): string
{
    $clean = trim(preg_replace('/[\r\n]+/', ' ', $value) ?? '');
    return mb_substr($clean, 0, $maxLen);
}

function validate_customer_input(array $input): array
{
    $errors = [];

    $clean = [
        'ordering_name'    => strip_header_crlf((string)($input['orderingName'] ?? $input['ordering_name'] ?? ''), 120),
        'ordering_mobile'  => normalize_indian_mobile((string)($input['orderingMobile'] ?? $input['ordering_mobile'] ?? '')),
        'billing_address'  => mb_substr(trim((string)($input['billingAddress'] ?? $input['billing_address'] ?? '')), 0, 500),
        'delivery_address' => mb_substr(trim((string)($input['deliveryAddress'] ?? $input['delivery_address'] ?? '')), 0, 500),
        'pin_code'         => trim((string)($input['pinCode'] ?? $input['pin_code'] ?? '')),
        'receiving_name'   => strip_header_crlf((string)($input['receivingName'] ?? $input['receiving_name'] ?? ''), 120),
        'receiving_mobile' => normalize_indian_mobile((string)($input['receivingMobile'] ?? $input['receiving_mobile'] ?? '')),
        'hospital_name'    => strip_header_crlf((string)($input['hospitalName'] ?? $input['hospital_name'] ?? ''), 160),
        'email'            => strip_header_crlf((string)($input['email'] ?? ''), 160),
        'gstin'            => strtoupper(strip_header_crlf((string)($input['gstin'] ?? ''), 20)),
        'notes'            => mb_substr(trim((string)($input['notes'] ?? '')), 0, 1000),
    ];

    if (mb_strlen($clean['ordering_name']) < 2) {
        $errors['orderingName'] = 'Please enter the full name of the person ordering.';
    }
    if (!preg_match('/^[6-9]\d{9}$/', $clean['ordering_mobile'])) {
        $errors['orderingMobile'] = 'Enter a valid 10-digit Indian mobile number.';
    }
    if (mb_strlen($clean['billing_address']) < 8) {
        $errors['billingAddress'] = 'Enter a complete billing address in India.';
    }
    if (mb_strlen($clean['delivery_address']) < 8) {
        $errors['deliveryAddress'] = 'Enter a complete delivery address in India.';
    }
    if (!preg_match('/^[1-9]\d{5}$/', $clean['pin_code'])) {
        $errors['pinCode'] = 'Enter a valid 6-digit Indian PIN code.';
    }
    if (mb_strlen($clean['receiving_name']) < 2) {
        $errors['receivingName'] = 'Please enter the name of the person receiving delivery.';
    }
    if (!preg_match('/^[6-9]\d{9}$/', $clean['receiving_mobile'])) {
        $errors['receivingMobile'] = 'Enter a valid 10-digit Indian mobile number for receiver.';
    }
    if ($clean['email'] !== '' && !filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address or leave blank.';
    }
    if ($clean['gstin'] !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $clean['gstin'])) {
        $errors['gstin'] = 'Enter a valid 15-character GSTIN or leave blank.';
    }

    return ['clean' => $clean, 'errors' => $errors];
}

function validate_enquiry_input(array $input): array
{
    $errors = [];

    $clean = [
        'sender_name'  => strip_header_crlf((string)($input['senderName'] ?? $input['sender_name'] ?? ''), 120),
        'sender_email' => strip_header_crlf((string)($input['senderEmail'] ?? $input['sender_email'] ?? ''), 160),
        'sender_phone' => strip_header_crlf((string)($input['senderPhone'] ?? $input['sender_phone'] ?? ''), 24),
        'subject'      => strip_header_crlf((string)($input['subject'] ?? ''), 180),
        'message'      => mb_substr(trim((string)($input['message'] ?? '')), 0, 3000),
    ];

    if (mb_strlen($clean['sender_name']) < 2) {
        $errors['senderName'] = 'Please enter your name.';
    }
    if (!filter_var($clean['sender_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['senderEmail'] = 'Please enter a valid email address.';
    }
    if (mb_strlen($clean['subject']) < 3) {
        $errors['subject'] = 'Please enter a subject.';
    }
    if (mb_strlen($clean['message']) < 6) {
        $errors['message'] = 'Please enter your message (at least 6 characters).';
    }

    return ['clean' => $clean, 'errors' => $errors];
}
