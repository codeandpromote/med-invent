<?php
declare(strict_types=1);

/**
 * Med Invent Devices — Guided cPanel Installer
 * Automatically locks once config/db.local.php is created.
 * Delete this file after installation for extra security.
 */

$localConfigPath = __DIR__ . '/config/db.local.php';
$schemaPath = __DIR__ . '/database/schema.sql';
$alreadyInstalled = is_file($localConfigPath);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['mid_install_csrf'])) {
    $_SESSION['mid_install_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['mid_install_csrf'];

$error = '';
$success = false;

if (!$alreadyInstalled && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf, $token)) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $dbHost = trim((string)($_POST['db_host'] ?? 'localhost'));
        $dbName = trim((string)($_POST['db_name'] ?? ''));
        $dbUser = trim((string)($_POST['db_user'] ?? ''));
        $dbPass = (string)($_POST['db_pass'] ?? '');
        $adminName = trim((string)($_POST['admin_name'] ?? 'Med Invent Administrator'));
        $adminEmail = trim((string)($_POST['admin_email'] ?? 'admin@medinventdevices.com'));
        $adminPass = (string)($_POST['admin_password'] ?? '');

        if ($dbHost === '' || $dbName === '' || $dbUser === '') {
            $error = 'Please enter MySQL Host, Database Name, and Database Username from cPanel.';
        } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid Admin Email address.';
        } elseif (strlen($adminPass) < 8) {
            $error = 'Admin password must be at least 8 characters long.';
        } elseif (!is_file($schemaPath)) {
            $error = 'Missing database/schema.sql file.';
        } else {
            try {
                $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbName);
                $pdo = new PDO($dsn, $dbUser, $dbPass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);

                // Import schema statements safely
                $sqlRaw = file_get_contents($schemaPath);
                if ($sqlRaw === false) {
                    throw new RuntimeException('Unable to read database/schema.sql');
                }
                // Strip single-line SQL comments and split by semicolon at end of statement
                $lines = preg_split('/\R/', $sqlRaw) ?: [];
                $buffer = '';
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                        continue;
                    }
                    $buffer .= $line . "\n";
                    if (str_ends_with($trimmed, ';')) {
                        $pdo->exec($buffer);
                        $buffer = '';
                    }
                }
                if (trim($buffer) !== '') {
                    $pdo->exec($buffer);
                }

                // Create/Update Admin User with secure bcrypt/argon2 password hash
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO medinvent_admin_users (email, password_hash, full_name, is_active)
                     VALUES (?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), is_active = 1'
                );
                $stmt->execute([$adminEmail, $hash, $adminName ?: 'Med Invent Administrator']);

                // Write config/db.local.php
                $configExport = "<?php\ndeclare(strict_types=1);\nreturn " . var_export([
                    'db_host' => $dbHost,
                    'db_name' => $dbName,
                    'db_user' => $dbUser,
                    'db_pass' => $dbPass,
                ], true) . ";\n";

                if (file_put_contents($localConfigPath, $configExport, LOCK_EX) === false) {
                    throw new RuntimeException('Database tables were created, but config/db.local.php could not be written. Check folder permissions on config/ (755) or copy config/db.local.sample.php manually.');
                }
                @chmod($localConfigPath, 0640);

                $success = true;
                $alreadyInstalled = true;
            } catch (Throwable $ex) {
                $error = 'Installation error: ' . $ex->getMessage();
            }
        }
    }
}

function esc(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Med Invent Devices — cPanel Installer</title>
  <style>
    * { box-sizing: border-box; }
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#F8FAFC; color:#0F172A; line-height:1.5; padding:32px 16px; }
    .card { max-width:560px; margin:0 auto; background:#fff; border:1px solid #E2E8F0; border-radius:14px; padding:28px; box-shadow:0 4px 16px rgba(15,23,42,.04); }
    h1 { margin:0 0 6px; font-size:22px; }
    .muted { color:#475569; font-size:13px; margin:0 0 20px; }
    .field { margin-bottom:14px; }
    .field label { display:block; font-size:13px; font-weight:600; margin-bottom:4px; }
    .field input { width:100%; padding:10px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:14px; }
    .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
    @media(max-width:540px){ .grid2 { grid-template-columns:1fr; } }
    .btn { display:inline-flex; align-items:center; justify-content:center; padding:11px 18px; border-radius:8px; border:0; background:#1D4ED8; color:#fff; font-weight:600; font-size:14px; cursor:pointer; text-decoration:none; }
    .btn-dark { background:#0F172A; }
    .alert-err { background:#FEF2F2; border:1px solid #FECACA; color:#991B1B; padding:12px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
    .alert-ok { background:#ECFDF5; border:1px solid #A7F3D0; color:#065F46; padding:14px 16px; border-radius:8px; font-size:13px; margin-bottom:18px; }
    hr { border:0; border-top:1px solid #E2E8F0; margin:20px 0; }
  </style>
</head>
<body>
  <div class="card">
    <p style="font-size:12px;font-weight:700;color:#1D4ED8;margin:0 0 4px;">Med Invent Devices Pvt Ltd · cPanel Setup</p>
    <h1>Pricing Calculator Database Installer</h1>

    <?php if ($success): ?>
      <div class="alert-ok">
        <strong>Installation completed successfully!</strong><br />
        All 9 MySQL tables and official Med Invent Devices product rates have been seeded, your Admin login has been securely hashed, and <code>config/db.local.php</code> has been saved.
        <br /><br />
        <strong>Important Security Step:</strong> Please delete <code>install.php</code> from cPanel File Manager now.
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a class="btn" href="index.php">Open Customer Calculator</a>
        <a class="btn btn-dark" href="admin/index.php">Open Admin Console</a>
      </div>
    <?php elseif ($alreadyInstalled): ?>
      <div class="alert-ok">
        This application is already configured (<code>config/db.local.php</code> exists). For security, this installer is locked. Please delete <code>install.php</code> from your server if you have not already done so.
      </div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a class="btn" href="index.php">Open Customer Calculator</a>
        <a class="btn btn-dark" href="admin/index.php">Open Admin Console</a>
      </div>
    <?php else: ?>
      <p class="muted">Enter the MySQL database you created in cPanel → <strong>MySQL® Databases</strong>, plus your Admin Console login credentials.</p>
      <?php if ($error !== ''): ?><div class="alert-err"><?= esc($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>" />
        <div class="grid2">
          <div class="field">
            <label for="db_host">MySQL Host</label>
            <input id="db_host" name="db_host" value="<?= esc((string)($_POST['db_host'] ?? 'localhost')) ?>" required />
          </div>
          <div class="field">
            <label for="db_name">MySQL Database Name *</label>
            <input id="db_name" name="db_name" value="<?= esc((string)($_POST['db_name'] ?? '')) ?>" placeholder="cpaneluser_medinvent" required />
          </div>
        </div>
        <div class="grid2">
          <div class="field">
            <label for="db_user">MySQL Username *</label>
            <input id="db_user" name="db_user" value="<?= esc((string)($_POST['db_user'] ?? '')) ?>" placeholder="cpaneluser_dbuser" required />
          </div>
          <div class="field">
            <label for="db_pass">MySQL Password</label>
            <input id="db_pass" name="db_pass" type="password" autocomplete="new-password" />
          </div>
        </div>

        <hr />
        <p style="font-size:13px;font-weight:700;margin:0 0 12px;">Admin Console Account</p>
        <div class="field">
          <label for="admin_name">Administrator Name</label>
          <input id="admin_name" name="admin_name" value="<?= esc((string)($_POST['admin_name'] ?? 'Med Invent Administrator')) ?>" required />
        </div>
        <div class="grid2">
          <div class="field">
            <label for="admin_email">Admin Email *</label>
            <input id="admin_email" name="admin_email" type="email" value="<?= esc((string)($_POST['admin_email'] ?? 'admin@medinventdevices.com')) ?>" required />
          </div>
          <div class="field">
            <label for="admin_password">Admin Password (min 8 chars) *</label>
            <input id="admin_password" name="admin_password" type="password" minlength="8" required autocomplete="new-password" />
          </div>
        </div>

        <button type="submit" class="btn" style="width:100%;margin-top:6px;">Install Database &amp; Create Admin Account</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
