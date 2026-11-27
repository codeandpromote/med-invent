<?php
declare(strict_types=1);

/**
 * Med Invent Devices — Shared Hosting (cPanel) Core Configuration
 * Loads credentials from config/db.local.php (created by install.php) or environment variables.
 */

$localConfigPath = __DIR__ . '/db.local.php';
$localConfig = is_file($localConfigPath) ? (array) require $localConfigPath : [];

define('DB_HOST', (string)($localConfig['db_host'] ?? getenv('MEDINVENT_DB_HOST') ?: 'localhost'));
define('DB_NAME', (string)($localConfig['db_name'] ?? getenv('MEDINVENT_DB_NAME') ?: ''));
define('DB_USER', (string)($localConfig['db_user'] ?? getenv('MEDINVENT_DB_USER') ?: ''));
define('DB_PASS', (string)($localConfig['db_pass'] ?? getenv('MEDINVENT_DB_PASS') ?: ''));
define('DB_CHARSET', 'utf8mb4');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

function is_db_configured(): bool
{
    return DB_NAME !== '' && DB_USER !== '';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_db_configured()) {
        throw new RuntimeException('Database not configured yet. Please run install.php or configure config/db.local.php.');
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['mid_csrf_token'])) {
        $_SESSION['mid_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['mid_csrf_token'];
}

function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['mid_csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals((string)$_SESSION['mid_csrf_token'], (string)$token);
}

function get_site_settings(PDO $pdo): array
{
    $rows = $pdo->query('SELECT setting_key, setting_value FROM medinvent_site_settings')->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[$row['setting_key']] = $row['setting_value'];
    }
    $terms = json_decode($map['terms_json'] ?? '[]', true);
    if (!is_array($terms)) {
        $terms = [];
    }
    return [
        'company_name'            => $map['company_name'] ?? 'Med Invent Devices Pvt Ltd',
        'website_url'             => $map['website_url'] ?? 'https://www.medinventdevices.com/corporate/index2.php',
        'whatsapp_number'         => $map['whatsapp_number'] ?? '919051112020',
        'display_phone'           => $map['display_phone'] ?? '+91 90511 12020',
        'support_email'           => $map['support_email'] ?? 'info@medinventdevices.com',
        'promo_banner_text'       => $map['promo_banner_text'] ?? 'India Direct Customer Rates · Inclusive of GST & Free Shipping across India',
        'delivery_coverage_note'  => $map['delivery_coverage_note'] ?? 'Applicable only within India. Paid using INR account only. Delivered only to an address in India.',
        'distributor_disclaimer'  => $map['distributor_disclaimer'] ?? 'Distributors CANNOT supply COMBO offers. These are discounted promo packs directly from Med Invent Devices.',
        'patent_footer_note'      => $map['patent_footer_note'] ?? "B-HEX® & B-OCTA® Pupil Expanders are globally patented. B-HEX® & Med Invent Devices® logos are imprinted on Forceps\nB-HEX®, B-OCTA® & Med Invent Devices® are Registered Trademarks of Med Invent Devices",
        'terms'                   => $terms,
        'portal_passcode_enabled' => ($map['portal_passcode_enabled'] ?? '0') === '1',
        'portal_passcode'         => $map['portal_passcode'] ?? 'BHEX2026',
    ];
}
