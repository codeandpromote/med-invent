<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/pricing_engine.php';

if (!is_db_configured()) {
    header('Location: ../install.php');
    exit;
}

try {
    $pdo = db();
} catch (Throwable $ex) {
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Database Connection Issue</title></head><body style="font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;padding:40px 16px;"><div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:24px;"><h2 style="margin:0 0 8px;">Database Connection Required</h2><p style="font-size:14px;color:#475569;margin:0 0 12px;">The Admin Console could not connect to MySQL. Verify your database credentials in <code>config/db.local.php</code> or re-run <code>install.php</code>.</p></div></body></html>';
    exit;
}
$error = '';
$notice = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['mid_admin_id'], $_SESSION['mid_admin_email'], $_SESSION['mid_admin_name']);
    session_regenerate_id(true);
    header('Location: index.php');
    exit;
}

// Check whether any admin user exists (bootstrap first-run protection)
$adminCount = (int)$pdo->query('SELECT COUNT(*) FROM medinvent_admin_users WHERE is_active = 1')->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'bootstrap_admin' && $adminCount === 0) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Session expired. Reload and try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? 'admin@medinventdevices.com'));
        $name = trim((string)($_POST['full_name'] ?? 'Med Invent Administrator'));
        $pass = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($pass) < 8) {
            $error = 'Password must be at least 8 characters.';
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $pdo->prepare('INSERT INTO medinvent_admin_users (email, password_hash, full_name, is_active) VALUES (?, ?, ?, 1)')
                ->execute([$email, $hash, $name ?: 'Med Invent Administrator']);
            session_regenerate_id(true);
            $_SESSION['mid_admin_id'] = (int)$pdo->lastInsertId();
            $_SESSION['mid_admin_email'] = $email;
            $_SESSION['mid_admin_name'] = $name ?: 'Med Invent Administrator';
            header('Location: index.php');
            exit;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Session expired. Reload and try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, email, full_name, password_hash FROM medinvent_admin_users WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user && password_verify($pass, (string)$user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['mid_admin_id'] = (int)$user['id'];
            $_SESSION['mid_admin_email'] = (string)$user['email'];
            $_SESSION['mid_admin_name'] = (string)$user['full_name'];
            header('Location: index.php');
            exit;
        }
        $error = 'Invalid administrator email or password.';
    }
}

$isAuthed = !empty($_SESSION['mid_admin_id']);
$csrf = csrf_token();

// CSV Export for Orders
if ($isAuthed && ($_GET['export'] ?? '') === 'orders_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="medinvent-orders-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($out !== false) {
        fputcsv($out, ['Order Number', 'Created At', 'Status', 'Ordering Person', 'Ordering Mobile', 'Receiving Person', 'Receiving Mobile', 'Hospital/Clinic', 'Billing Address', 'Delivery Address', 'PIN', 'Email', 'GSTIN', 'Base INR', 'GST INR', 'Total Incl GST INR', 'Admin Notes']);
        $rows = $pdo->query('SELECT * FROM medinvent_orders ORDER BY created_at DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['order_number'], $r['created_at'], $r['status'], $r['ordering_name'], $r['ordering_mobile'],
                $r['receiving_name'], $r['receiving_mobile'], $r['hospital_name'], $r['billing_address'],
                $r['delivery_address'], $r['pin_code'], $r['email'], $r['gstin'],
                $r['subtotal_base'], $r['gst_amount'], $r['grand_total_incl_gst'], $r['admin_notes'],
            ]);
        }
        fclose($out);
    }
    exit;
}

// Handle Authenticated Admin Mutations
if ($isAuthed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please reload and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'update_order_status') {
                $allowedStatuses = ['Pending WhatsApp', 'Payment Sent', 'Confirmed', 'Dispatched', 'Quotation Requested', 'Cancelled'];
                $st = (string)($_POST['status'] ?? '');
                if (!in_array($st, $allowedStatuses, true)) {
                    throw new RuntimeException('Invalid order status.');
                }
                $pdo->prepare('UPDATE medinvent_orders SET status = ?, admin_notes = ? WHERE id = ?')
                    ->execute([$st, trim((string)($_POST['admin_notes'] ?? '')), (int)$_POST['order_id']]);
                $notice = 'Order status & notes updated.';
            } elseif ($action === 'adjust_stock') {
                $pid = trim((string)($_POST['product_id'] ?? ''));
                $delta = (int)($_POST['delta'] ?? 0);
                $reason = trim((string)($_POST['reason'] ?? '')) ?: 'Manual stock adjustment';
                if ($delta === 0) {
                    throw new RuntimeException('Enter a non-zero stock delta (+ or -).');
                }
                $pdo->beginTransaction();
                $row = $pdo->prepare('SELECT stock_qty FROM medinvent_products WHERE id = ? FOR UPDATE');
                $row->execute([$pid]);
                $prevVal = $row->fetchColumn();
                if ($prevVal === false) {
                    throw new RuntimeException('Product not found.');
                }
                $prev = (int)$prevVal;
                $next = max(0, $prev + $delta);
                $pdo->prepare('UPDATE medinvent_products SET stock_qty = ? WHERE id = ?')->execute([$next, $pid]);
                $pdo->prepare('INSERT INTO medinvent_inventory_logs (product_id, delta, previous_stock, new_stock, reason, actor) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$pid, $delta, $prev, $next, $reason, $_SESSION['mid_admin_email'] ?? 'Admin']);
                $pdo->commit();
                $notice = "Stock updated ({$prev} → {$next}).";
            } elseif ($action === 'add_product') {
                $sku = trim((string)($_POST['sku'] ?? ''));
                $name = trim((string)($_POST['name'] ?? ''));
                $shortName = trim((string)($_POST['short_name'] ?? '')) ?: $name;
                $cat = in_array($_POST['category'] ?? '', ['expander', 'forceps', 'accessory'], true) ? (string)$_POST['category'] : 'expander';
                $mrp = max(0.0, (float)($_POST['mrp'] ?? 0));
                $gst = max(0.0, min(28.0, (float)($_POST['gst_rate_pct'] ?? 5)));
                $expiry = trim((string)($_POST['expiry_note'] ?? 'Exp 3 Yrs'));
                $desc = trim((string)($_POST['description'] ?? ''));
                $theme = in_array($_POST['accent_theme'] ?? '', ['blue', 'lime', 'terracotta', 'crimson', 'slate'], true) ? (string)$_POST['accent_theme'] : 'blue';
                $img = trim((string)($_POST['image_path'] ?? 'assets/b-hex.jpg')) ?: 'assets/b-hex.jpg';
                $maxQty = max(1, (int)($_POST['max_online_qty'] ?? 20));
                $stock = max(0, (int)($_POST['stock_qty'] ?? 0));
                $reorder = max(0, (int)($_POST['reorder_level'] ?? 20));
                $base1 = max(0.0, (float)($_POST['tier_1_base'] ?? 0));
                $incl1 = max(0.0, (float)($_POST['tier_1_incl'] ?? 0));
                if ($base1 <= 0 && $incl1 > 0) {
                    $base1 = round($incl1 / (1 + $gst / 100), 2);
                } elseif ($incl1 <= 0 && $base1 > 0) {
                    $incl1 = round($base1 * (1 + $gst / 100), 2);
                }
                if ($sku === '' || $name === '' || $incl1 <= 0) {
                    throw new RuntimeException('SKU, Product Name, and 1-Pc rate are required.');
                }
                $id = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $sku) ?? '') ?: ('prod-' . random_int(1000, 9999));
                $id = trim($id, '-');
                $sortOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM medinvent_products')->fetchColumn();

                $pdo->beginTransaction();
                $pdo->prepare(
                    'INSERT INTO medinvent_products (id, sku, name, short_name, category, mrp, expiry_note, gst_rate_pct, description, accent_theme, image_path, max_online_qty, stock_qty, reorder_level, is_active, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
                )->execute([$id, $sku, $name, $shortName, $cat, $mrp, $expiry, $gst, $desc, $theme, $img, $maxQty, $stock, $reorder, $sortOrder]);

                $tierIns = $pdo->prepare('INSERT INTO medinvent_product_tiers (product_id, min_qty, base_rate, incl_gst_rate, pack_label) VALUES (?, ?, ?, ?, ?)');
                $tierIns->execute([$id, 1, $base1, $incl1, '1 Pc Pack']);

                foreach ([5 => '5 Pcs Pack', 10 => '10 Pcs Pack', 20 => '20 Pcs Pack'] as $mq => $lbl) {
                    $tIncl = (float)($_POST["tier_{$mq}_incl"] ?? 0);
                    if ($tIncl > 0) {
                        $tBase = round($tIncl / (1 + $gst / 100), 2);
                        $tierIns->execute([$id, $mq, $tBase, $tIncl, $lbl]);
                    }
                }
                $pdo->commit();
                $notice = "Product '{$name}' added successfully.";
            } elseif ($action === 'update_product') {
                $pid = trim((string)($_POST['product_id'] ?? ''));
                $sku = trim((string)($_POST['sku'] ?? ''));
                $name = trim((string)($_POST['name'] ?? ''));
                $shortName = trim((string)($_POST['short_name'] ?? '')) ?: $name;
                $mrp = max(0.0, (float)($_POST['mrp'] ?? 0));
                $gst = max(0.0, min(28.0, (float)($_POST['gst_rate_pct'] ?? 5)));
                $expiry = trim((string)($_POST['expiry_note'] ?? ''));
                $desc = trim((string)($_POST['description'] ?? ''));
                $reorder = max(0, (int)($_POST['reorder_level'] ?? 20));
                $maxQty = max(1, (int)($_POST['max_online_qty'] ?? 20));
                $isActive = isset($_POST['is_active']) ? 1 : 0;

                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE medinvent_products SET sku=?, name=?, short_name=?, mrp=?, expiry_note=?, gst_rate_pct=?, description=?, reorder_level=?, max_online_qty=?, is_active=? WHERE id=?'
                )->execute([$sku, $name, $shortName, $mrp, $expiry, $gst, $desc, $reorder, $maxQty, $isActive, $pid]);

                // Update tier rates passed as tiers_min[], tiers_incl[]
                $mins = $_POST['tiers_min'] ?? [];
                $incls = $_POST['tiers_incl'] ?? [];
                $labels = $_POST['tiers_label'] ?? [];
                if (is_array($mins) && is_array($incls)) {
                    $pdo->prepare('DELETE FROM medinvent_product_tiers WHERE product_id = ?')->execute([$pid]);
                    $tIns = $pdo->prepare('INSERT INTO medinvent_product_tiers (product_id, min_qty, base_rate, incl_gst_rate, pack_label) VALUES (?, ?, ?, ?, ?)');
                    foreach ($mins as $i => $mVal) {
                        $mq = (int)$mVal;
                        $iv = round((float)($incls[$i] ?? 0), 2);
                        if ($mq > 0 && $iv > 0) {
                            $bv = round($iv / (1 + $gst / 100), 2);
                            $lbl = trim((string)($labels[$i] ?? '')) ?: ($mq === 1 ? '1 Pc' : "{$mq} Pcs Pack");
                            $tIns->execute([$pid, $mq, $bv, $iv, $lbl]);
                        }
                    }
                }
                $pdo->commit();
                $notice = "Product '{$name}' and its tier pricing updated.";
            } elseif ($action === 'save_combo') {
                $cid = trim((string)($_POST['combo_id'] ?? ''));
                $code = strtoupper(trim((string)($_POST['code'] ?? '')));
                $name = trim((string)($_POST['name'] ?? ''));
                $expId = trim((string)($_POST['expander_product_id'] ?? ''));
                $expQty = max(1, (int)($_POST['expander_qty'] ?? 2));
                $frcId = trim((string)($_POST['forceps_product_id'] ?? 'b-hex-forceps'));
                $frcQty = max(1, (int)($_POST['forceps_qty'] ?? 1));
                $price = max(1.0, round((float)($_POST['combo_price_incl_gst'] ?? 0), 2));
                $mrpTotal = max(0.0, round((float)($_POST['mrp_total'] ?? 0), 2));
                $theme = in_array($_POST['accent_theme'] ?? '', ['blue', 'lime', 'terracotta'], true) ? (string)$_POST['accent_theme'] : 'blue';
                $isActive = isset($_POST['is_active']) ? 1 : 0;

                if ($code === '' || $name === '' || $expId === '') {
                    throw new RuntimeException('Combo code, name, and expander product are required.');
                }

                if ($cid === '') {
                    $cid = 'combo-' . strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $code) ?? (string)random_int(100, 999));
                    $pdo->prepare(
                        'INSERT INTO medinvent_combos (id, code, name, expander_product_id, expander_qty, forceps_product_id, forceps_qty, combo_price_incl_gst, mrp_total, accent_theme, is_active)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$cid, $code, $name, $expId, $expQty, $frcId, $frcQty, $price, $mrpTotal, $theme, $isActive]);
                    $notice = "Combo pack '{$name}' created.";
                } else {
                    $pdo->prepare(
                        'UPDATE medinvent_combos SET code=?, name=?, expander_product_id=?, expander_qty=?, forceps_product_id=?, forceps_qty=?, combo_price_incl_gst=?, mrp_total=?, accent_theme=?, is_active=? WHERE id=?'
                    )->execute([$code, $name, $expId, $expQty, $frcId, $frcQty, $price, $mrpTotal, $theme, $isActive, $cid]);
                    $notice = "Combo pack '{$name}' updated.";
                }
            } elseif ($action === 'delete_combo') {
                $cid = trim((string)($_POST['combo_id'] ?? ''));
                $pdo->prepare('DELETE FROM medinvent_combos WHERE id = ?')->execute([$cid]);
                $notice = 'Combo pack deleted.';
            } elseif ($action === 'update_enquiry_status') {
                $allowedEnq = ['New', 'Replied', 'Closed'];
                $st = (string)($_POST['status'] ?? 'New');
                if (!in_array($st, $allowedEnq, true)) {
                    throw new RuntimeException('Invalid enquiry status.');
                }
                $pdo->prepare('UPDATE medinvent_enquiries SET status = ? WHERE id = ?')
                    ->execute([$st, (int)$_POST['enquiry_id']]);
                $notice = 'Enquiry status updated.';
            } elseif ($action === 'update_settings') {
                $termsLines = array_values(array_filter(
                    array_map('trim', preg_split('/\R/', (string)($_POST['terms_text'] ?? '')) ?: []),
                    static function (string $s): bool { return $s !== ''; }
                ));
                $pairs = [
                    'company_name'            => trim((string)($_POST['company_name'] ?? 'Med Invent Devices Pvt Ltd')),
                    'website_url'             => trim((string)($_POST['website_url'] ?? '')),
                    'whatsapp_number'         => preg_replace('/\D+/', '', (string)($_POST['whatsapp_number'] ?? '919051112020')) ?: '919051112020',
                    'display_phone'           => trim((string)($_POST['display_phone'] ?? '+91 90511 12020')),
                    'support_email'           => trim((string)($_POST['support_email'] ?? 'info@medinventdevices.com')),
                    'promo_banner_text'       => trim((string)($_POST['promo_banner_text'] ?? '')),
                    'delivery_coverage_note'  => trim((string)($_POST['delivery_coverage_note'] ?? '')),
                    'distributor_disclaimer'  => trim((string)($_POST['distributor_disclaimer'] ?? '')),
                    'patent_footer_note'      => trim((string)($_POST['patent_footer_note'] ?? '')),
                    'terms_json'              => json_encode($termsLines, JSON_UNESCAPED_UNICODE),
                    'portal_passcode_enabled' => isset($_POST['portal_passcode_enabled']) ? '1' : '0',
                    'portal_passcode'         => trim((string)($_POST['portal_passcode'] ?? 'BHEX2026')),
                ];
                $up = $pdo->prepare('INSERT INTO medinvent_site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                foreach ($pairs as $k => $v) {
                    $up->execute([$k, (string)$v]);
                }
                $notice = 'Site content, terms, and access settings saved.';
            } elseif ($action === 'change_password') {
                $current = (string)($_POST['current_password'] ?? '');
                $next = (string)($_POST['new_password'] ?? '');
                if (strlen($next) < 8) {
                    throw new RuntimeException('New password must be at least 8 characters.');
                }
                $stmt = $pdo->prepare('SELECT password_hash FROM medinvent_admin_users WHERE id = ?');
                $stmt->execute([(int)$_SESSION['mid_admin_id']]);
                $hash = (string)$stmt->fetchColumn();
                if (!password_verify($current, $hash)) {
                    throw new RuntimeException('Current password is incorrect.');
                }
                $pdo->prepare('UPDATE medinvent_admin_users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($next, PASSWORD_DEFAULT), (int)$_SESSION['mid_admin_id']]);
                $notice = 'Admin password updated securely.';
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $ex->getMessage();
        }
    }
}

$tab = (string)($_GET['tab'] ?? 'dashboard');
$statusFilter = (string)($_GET['status'] ?? '');
$searchQuery = trim((string)($_GET['q'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Med Invent Devices — Admin Console</title>
  <style>
    :root { --navy:#0F172A; --blue:#1D4ED8; --bg:#F8FAFC; --border:#E2E8F0; --muted:#475569; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:var(--bg); color:var(--navy); line-height:1.45; }
    .wrap { max-width:1260px; margin:0 auto; padding:22px 16px 48px; }
    .card { background:#fff; border:1px solid var(--border); border-radius:12px; padding:18px; margin-bottom:16px; }
    table { width:100%; border-collapse:collapse; font-size:13px; }
    th, td { text-align:left; padding:10px 8px; border-bottom:1px solid var(--border); vertical-align:top; }
    th { font-size:11.5px; text-transform:uppercase; letter-spacing:.03em; color:#64748B; background:#F8FAFC; }
    .nav { display:flex; gap:8px; margin-bottom:20px; flex-wrap:wrap; }
    .nav a { text-decoration:none; color:var(--muted); font-weight:600; padding:9px 14px; border-radius:8px; background:#E2E8F0; font-size:13px; }
    .nav a.active { background:var(--navy); color:#fff; }
    .kpis { display:grid; grid-template-columns:repeat(auto-fit, minmax(210px, 1fr)); gap:14px; margin-bottom:16px; }
    .kpi-label { font-size:12px; color:var(--muted); font-weight:600; }
    .kpi-val { font-size:26px; font-weight:800; margin-top:4px; font-variant-numeric:tabular-nums; }
    .grid2 { display:grid; grid-template-columns:1fr; gap:16px; }
    @media(min-width:900px){ .grid2 { grid-template-columns:1fr 1fr; } }
    .form-row { display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:10px; margin-bottom:10px; }
    label.lbl { display:block; font-size:12px; font-weight:600; color:#334155; margin-bottom:4px; }
    input[type=text], input[type=email], input[type=password], input[type=number], select, textarea {
      width:100%; padding:8px 10px; border:1px solid #CBD5E1; border-radius:8px; font-size:13px; font-family:inherit;
    }
    .btn { display:inline-flex; align-items:center; justify-content:center; padding:8px 14px; border-radius:8px; border:0; background:var(--navy); color:#fff; font-weight:600; font-size:12.5px; cursor:pointer; text-decoration:none; }
    .btn-blue { background:var(--blue); }
    .btn-outline { background:#fff; color:var(--navy); border:1px solid #CBD5E1; }
    .btn-danger { background:#B91C1C; }
    .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:#E2E8F0; color:#334155; }
    .badge-warn { background:#FEF3C7; color:#92400E; }
    .badge-ok { background:#DCFCE7; color:#166534; }
    .badge-blue { background:#DBEAFE; color:#1E40AF; }
    .num { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-variant-numeric:tabular-nums; }
    details summary { cursor:pointer; font-weight:600; color:var(--blue); font-size:12px; }
    .bar-track { height:8px; background:#E2E8F0; border-radius:999px; overflow:hidden; margin-top:4px; }
    .bar-fill { height:100%; background:var(--blue); border-radius:999px; }
  </style>
</head>
<body>
<div class="wrap">
<?php if (!$isAuthed): ?>
  <div class="card" style="max-width:430px;margin:60px auto;padding:26px;">
    <p style="margin:0 0 4px;font-size:12px;font-weight:700;color:var(--blue);">Med Invent Devices Pvt Ltd</p>
    <h1 style="margin:0 0 8px;font-size:21px;"><?= $adminCount === 0 ? 'Create Initial Admin Account' : 'Admin Console Sign In' ?></h1>
    <p style="margin:0 0 16px;font-size:13px;color:var(--muted);">
      Ph: +91 90511 12020 · <a href="mailto:info@medinventdevices.com" style="color:var(--blue);">info@medinventdevices.com</a>
    </p>
    <?php if ($error !== ''): ?><div style="background:#FEF2F2;border:1px solid #FECACA;color:#991B1B;padding:10px;border-radius:8px;font-size:12.5px;margin-bottom:14px;"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
      <input type="hidden" name="action" value="<?= $adminCount === 0 ? 'bootstrap_admin' : 'login' ?>" />
      <?php if ($adminCount === 0): ?>
        <div style="margin-bottom:12px;"><label class="lbl">Administrator Name</label><input type="text" name="full_name" value="Med Invent Administrator" required /></div>
      <?php endif; ?>
      <div style="margin-bottom:12px;"><label class="lbl">Email Address</label><input type="email" name="email" value="admin@medinventdevices.com" required /></div>
      <div style="margin-bottom:16px;"><label class="lbl">Password <?= $adminCount === 0 ? '(min 8 chars)' : '' ?></label><input type="password" name="password" required /></div>
      <button type="submit" class="btn btn-blue" style="width:100%;padding:10px;"><?= $adminCount === 0 ? 'Create Admin Account' : 'Sign In' ?></button>
    </form>
    <p style="margin:14px 0 0;text-align:center;font-size:12.5px;"><a href="../index.php" style="color:var(--muted);">← Back to Customer Calculator</a></p>
  </div>
<?php else:
  $settings = get_site_settings($pdo);
  $allOrders = $pdo->query('SELECT * FROM medinvent_orders ORDER BY created_at DESC LIMIT 250')->fetchAll();
  $allProducts = $pdo->query('SELECT * FROM medinvent_products ORDER BY sort_order ASC, id ASC')->fetchAll();
  $allTiersRaw = $pdo->query('SELECT * FROM medinvent_product_tiers ORDER BY min_qty ASC')->fetchAll();
  $tiersByProd = [];
  foreach ($allTiersRaw as $tr) {
      $tiersByProd[$tr['product_id']][] = $tr;
  }
  $allCombos = $pdo->query('SELECT * FROM medinvent_combos ORDER BY expander_product_id ASC, expander_qty ASC')->fetchAll();
  $invLogs = $pdo->query('SELECT l.*, p.name AS product_name FROM medinvent_inventory_logs l LEFT JOIN medinvent_products p ON p.id = l.product_id ORDER BY l.created_at DESC LIMIT 40')->fetchAll();
  $enquiries = $pdo->query('SELECT * FROM medinvent_enquiries ORDER BY created_at DESC LIMIT 100')->fetchAll();

  $orderItemsRaw = $pdo->query('SELECT * FROM medinvent_order_items')->fetchAll();
  $itemsByOrder = [];
  $unitsByRef = [];
  $revByRef = [];
  foreach ($orderItemsRaw as $it) {
      $itemsByOrder[(int)$it['order_id']][] = $it;
      $unitsByRef[$it['item_name']] = ($unitsByRef[$it['item_name']] ?? 0) + (int)$it['quantity'];
      $revByRef[$it['item_name']] = ($revByRef[$it['item_name']] ?? 0.0) + (float)$it['line_total_incl_gst'];
  }

  $activePipeline = 0.0;
  $confirmedValue = 0.0;
  $statusCounts = [];
  foreach ($allOrders as $o) {
      $st = (string)$o['status'];
      $statusCounts[$st] = ($statusCounts[$st] ?? 0) + 1;
      if ($st !== 'Cancelled') {
          $activePipeline += (float)$o['grand_total_incl_gst'];
      }
      if ($st === 'Confirmed' || $st === 'Dispatched') {
          $confirmedValue += (float)$o['grand_total_incl_gst'];
      }
  }
  $lowStockProducts = array_values(array_filter($allProducts, static function (array $p): bool {
      return (int)$p['stock_qty'] <= (int)$p['reorder_level'];
  }));
  $newEnquiryCount = count(array_filter($enquiries, static function (array $eq): bool {
      return $eq['status'] === 'New';
  }));
?>
  <header style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
    <div>
      <h1 style="margin:0;font-size:21px;">Med Invent Devices — Admin Console</h1>
      <div style="font-size:12.5px;color:var(--muted);">
        Signed in as <strong><?= e((string)$_SESSION['mid_admin_email']) ?></strong> · Ph: <?= e($settings['display_phone']) ?> · <a href="mailto:<?= e($settings['support_email']) ?>" style="color:var(--blue);"><?= e($settings['support_email']) ?></a>
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="btn btn-outline" href="../index.php" target="_blank">Open Calculator ↗</a>
      <a class="btn btn-outline" href="?export=orders_csv">Export Orders CSV</a>
      <a class="btn btn-danger" href="?logout=1">Sign Out</a>
    </div>
  </header>

  <?php if ($notice !== ''): ?><div class="card" style="background:#ECFDF5;border-color:#A7F3D0;color:#065F46;font-weight:600;font-size:13px;"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="card" style="background:#FEF2F2;border-color:#FECACA;color:#991B1B;font-weight:600;font-size:13px;"><?= e($error) ?></div><?php endif; ?>

  <nav class="nav">
    <a href="?tab=dashboard" class="<?= $tab === 'dashboard' ? 'active' : '' ?>">Dashboard &amp; Reports</a>
    <a href="?tab=orders" class="<?= $tab === 'orders' ? 'active' : '' ?>">Order Submissions (<?= count($allOrders) ?>)</a>
    <a href="?tab=products" class="<?= $tab === 'products' ? 'active' : '' ?>">Products, Pricing &amp; Inventory (<?= count($allProducts) ?>)</a>
    <a href="?tab=combos" class="<?= $tab === 'combos' ? 'active' : '' ?>">Combo Packs (<?= count($allCombos) ?>)</a>
    <a href="?tab=enquiries" class="<?= $tab === 'enquiries' ? 'active' : '' ?>">Email Enquiries (<?= $newEnquiryCount ?> new)</a>
    <a href="?tab=settings" class="<?= $tab === 'settings' ? 'active' : '' ?>">Site Content &amp; Security</a>
  </nav>

  <?php if ($tab === 'dashboard'): ?>
    <div class="kpis">
      <div class="card"><div class="kpi-label">Total Orders Received</div><div class="kpi-val num"><?= count($allOrders) ?></div></div>
      <div class="card"><div class="kpi-label">Active Pipeline Value</div><div class="kpi-val num"><?= e(format_inr_php($activePipeline)) ?></div></div>
      <div class="card"><div class="kpi-label">Confirmed / Dispatched</div><div class="kpi-val num" style="color:#15803D;"><?= e(format_inr_php($confirmedValue)) ?></div></div>
      <div class="card"><div class="kpi-label">Low-Stock Alerts / New Emails</div><div class="kpi-val num" style="color:#B45309;"><?= count($lowStockProducts) ?> / <?= $newEnquiryCount ?></div></div>
    </div>

    <div class="grid2">
      <div class="card">
        <h2 style="margin:0 0 12px;font-size:16px;">Order Status Breakdown</h2>
        <?php $totalOrd = max(1, count($allOrders)); foreach (['Pending WhatsApp', 'Payment Sent', 'Confirmed', 'Dispatched', 'Quotation Requested', 'Cancelled'] as $st): $cnt = $statusCounts[$st] ?? 0; $pct = round(($cnt / $totalOrd) * 100); ?>
          <div style="margin-bottom:10px;">
            <div style="display:flex;justify-content:space-between;font-size:12.5px;">
              <span><?= e($st) ?></span>
              <strong class="num"><?= $cnt ?> (<?= $pct ?>%)</strong>
            </div>
            <div class="bar-track"><div class="bar-fill" style="width:<?= $pct ?>%;"></div></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="card">
        <h2 style="margin:0 0 12px;font-size:16px;">Low-Stock Watchlist</h2>
        <?php if (empty($lowStockProducts)): ?>
          <p style="font-size:13px;color:#15803D;font-weight:600;">All products are currently above their reorder threshold.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>SKU</th><th>Product</th><th>Stock</th><th>Reorder</th></tr></thead>
            <tbody>
              <?php foreach ($lowStockProducts as $lp): ?>
                <tr>
                  <td class="num"><?= e($lp['sku']) ?></td>
                  <td><strong><?= e($lp['name']) ?></strong></td>
                  <td class="num" style="color:#B91C1C;font-weight:700;"><?= (int)$lp['stock_qty'] ?></td>
                  <td class="num"><?= (int)$lp['reorder_level'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>

    <div class="grid2">
      <div class="card">
        <h2 style="margin:0 0 12px;font-size:16px;">Demand &amp; Revenue by Item</h2>
        <?php if (empty($revByRef)): ?>
          <p style="font-size:13px;color:var(--muted);">No order items recorded yet.</p>
        <?php else: arsort($revByRef); ?>
          <table>
            <thead><tr><th>Item / Pack</th><th>Qty Ordered</th><th>Total Incl. GST</th></tr></thead>
            <tbody>
              <?php foreach ($revByRef as $itemName => $rev): ?>
                <tr>
                  <td><?= e($itemName) ?></td>
                  <td class="num"><?= (int)($unitsByRef[$itemName] ?? 0) ?></td>
                  <td class="num"><strong><?= e(format_inr_php((float)$rev)) ?></strong></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2 style="margin:0 0 12px;font-size:16px;">Recent Inventory Audit Log</h2>
        <table>
          <thead><tr><th>Product</th><th>Delta</th><th>Stock</th><th>Reason</th></tr></thead>
          <tbody>
            <?php foreach (array_slice($invLogs, 0, 10) as $lg): ?>
              <tr>
                <td><?= e((string)($lg['product_name'] ?: $lg['product_id'])) ?><br><small style="color:#64748B;"><?= e($lg['created_at']) ?></small></td>
                <td class="num" style="font-weight:700;color:<?= (int)$lg['delta'] < 0 ? '#B91C1C' : '#15803D' ?>;"><?= (int)$lg['delta'] > 0 ? '+' : '' ?><?= (int)$lg['delta'] ?></td>
                <td class="num"><?= (int)$lg['previous_stock'] ?> → <?= (int)$lg['new_stock'] ?></td>
                <td><?= e($lg['reason']) ?><br><small style="color:#64748B;"><?= e($lg['actor']) ?></small></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php elseif ($tab === 'orders'):
    $filtered = array_filter($allOrders, static function (array $o) use ($statusFilter, $searchQuery): bool {
        if ($statusFilter !== '' && $o['status'] !== $statusFilter) return false;
        if ($searchQuery !== '') {
            $hay = strtolower($o['order_number'] . ' ' . $o['ordering_name'] . ' ' . $o['ordering_mobile'] . ' ' . $o['hospital_name'] . ' ' . $o['pin_code']);
            if (strpos($hay, strtolower($searchQuery)) === false) return false;
        }
        return true;
    });
  ?>
    <div class="card">
      <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px;">
        <input type="hidden" name="tab" value="orders" />
        <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Search order #, name, mobile, hospital, PIN..." style="max-width:300px;" />
        <select name="status" style="max-width:200px;">
          <option value="">All Statuses</option>
          <?php foreach (['Pending WhatsApp', 'Payment Sent', 'Confirmed', 'Dispatched', 'Quotation Requested', 'Cancelled'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn">Filter</button>
        <a href="?tab=orders" class="btn btn-outline">Clear</a>
      </form>

      <div style="overflow-x:auto;">
        <table>
          <thead><tr><th>Order #</th><th>Customer &amp; Hospital</th><th>Contact / PIN</th><th>Total</th><th>Status</th><th>Update</th></tr></thead>
          <tbody>
            <?php foreach ($filtered as $o): $oItems = $itemsByOrder[(int)$o['id']] ?? []; ?>
              <tr>
                <td>
                  <strong class="num"><?= e($o['order_number']) ?></strong><br>
                  <small style="color:#64748B;"><?= e($o['created_at']) ?></small>
                  <details style="margin-top:6px;">
                    <summary>Items &amp; Details (<?= count($oItems) ?>)</summary>
                    <div style="margin-top:6px;padding:8px;background:#F8FAFC;border-radius:8px;font-size:12px;">
                      <?php foreach ($oItems as $oi): ?>
                        <div>• <?= e($oi['item_name']) ?> × <?= (int)$oi['quantity'] ?> = <strong class="num"><?= e(format_inr_php((float)$oi['line_total_incl_gst'])) ?></strong></div>
                      <?php endforeach; ?>
                      <hr style="border:0;border-top:1px solid #E2E8F0;margin:6px 0;" />
                      <div><strong>Billing:</strong> <?= e($o['billing_address']) ?></div>
                      <div><strong>Delivery:</strong> <?= e($o['delivery_address']) ?> (PIN <?= e($o['pin_code']) ?>)</div>
                      <div><strong>Receiver:</strong> <?= e($o['receiving_name']) ?> (<?= e($o['receiving_mobile']) ?>)</div>
                      <?php if (!empty($o['gstin'])): ?><div><strong>GSTIN:</strong> <span class="num"><?= e($o['gstin']) ?></span></div><?php endif; ?>
                      <?php if (!empty($o['customer_notes'])): ?><div><strong>Customer Note:</strong> <?= e($o['customer_notes']) ?></div><?php endif; ?>
                    </div>
                  </details>
                </td>
                <td><strong><?= e($o['ordering_name']) ?></strong><br><small style="color:#64748B;"><?= e($o['hospital_name'] ?: '—') ?></small></td>
                <td class="num"><?= e($o['ordering_mobile']) ?><br><small style="color:#64748B;">PIN <?= e($o['pin_code']) ?></small></td>
                <td class="num"><strong><?= e(format_inr_php((float)$o['grand_total_incl_gst'])) ?></strong><br><small style="color:#64748B;">GST <?= e(format_inr_php((float)$o['gst_amount'])) ?></small></td>
                <td><span class="badge <?= $o['status'] === 'Dispatched' || $o['status'] === 'Confirmed' ? 'badge-ok' : ($o['status'] === 'Pending WhatsApp' ? 'badge-warn' : '') ?>"><?= e($o['status']) ?></span></td>
                <td>
                  <form method="post" style="display:flex;flex-direction:column;gap:6px;min-width:190px;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                    <input type="hidden" name="action" value="update_order_status" />
                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>" />
                    <select name="status">
                      <?php foreach (['Pending WhatsApp', 'Payment Sent', 'Confirmed', 'Dispatched', 'Quotation Requested', 'Cancelled'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $o['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <input type="text" name="admin_notes" value="<?= e((string)$o['admin_notes']) ?>" placeholder="Dispatch / payment note" />
                    <button type="submit" class="btn">Save</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php elseif ($tab === 'products'): ?>
    <!-- Add New Product Form -->
    <div class="card">
      <details>
        <summary style="font-size:15px;">+ Add New Product &amp; Pack Tiers</summary>
        <form method="post" style="margin-top:14px;">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
          <input type="hidden" name="action" value="add_product" />
          <div class="form-row">
            <div><label class="lbl">SKU *</label><input type="text" name="sku" placeholder="e.g. MID B-HEX 3.0" required /></div>
            <div><label class="lbl">Product Name *</label><input type="text" name="name" placeholder="Full display name" required /></div>
            <div><label class="lbl">Short Name</label><input type="text" name="short_name" placeholder="Short summary label" /></div>
            <div>
              <label class="lbl">Category</label>
              <select name="category">
                <option value="expander">Pupil Expander</option>
                <option value="forceps">Forceps</option>
                <option value="accessory">Accessory</option>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div><label class="lbl">MRP (INR) *</label><input type="number" step="0.01" name="mrp" required /></div>
            <div><label class="lbl">GST % *</label><input type="number" step="0.01" name="gst_rate_pct" value="5" required /></div>
            <div><label class="lbl">Expiry / Subtitle</label><input type="text" name="expiry_note" value="Exp 3 Yrs" /></div>
            <div><label class="lbl">Initial Stock Qty</label><input type="number" name="stock_qty" value="50" /></div>
            <div><label class="lbl">Reorder Level</label><input type="number" name="reorder_level" value="20" /></div>
            <div><label class="lbl">Max Online Qty</label><input type="number" name="max_online_qty" value="20" /></div>
          </div>
          <div class="form-row">
            <div><label class="lbl">1 Pc Rate (Incl. GST) *</label><input type="number" step="0.01" name="tier_1_incl" required /></div>
            <div><label class="lbl">5+ Pcs Rate (Incl. GST)</label><input type="number" step="0.01" name="tier_5_incl" placeholder="Optional" /></div>
            <div><label class="lbl">10+ Pcs Rate (Incl. GST)</label><input type="number" step="0.01" name="tier_10_incl" placeholder="Optional" /></div>
            <div><label class="lbl">20+ Pcs Rate (Incl. GST)</label><input type="number" step="0.01" name="tier_20_incl" placeholder="Optional" /></div>
          </div>
          <div class="form-row">
            <div><label class="lbl">Image Path</label><input type="text" name="image_path" value="assets/b-hex.jpg" /></div>
            <div>
              <label class="lbl">Card Theme</label>
              <select name="accent_theme">
                <option value="blue">Blue</option>
                <option value="lime">Lime / Green</option>
                <option value="terracotta">Terracotta / Orange</option>
                <option value="crimson">Crimson / Red</option>
                <option value="slate">Slate</option>
              </select>
            </div>
          </div>
          <div style="margin-bottom:12px;"><label class="lbl">Description (supports line breaks)</label><textarea name="description" rows="2"></textarea></div>
          <button type="submit" class="btn btn-blue">Create Product</button>
        </form>
      </details>
    </div>

    <!-- Existing Products Editor + Inventory Adjustment -->
    <?php foreach ($allProducts as $p): $pTiers = $tiersByProd[$p['id']] ?? []; ?>
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;border-bottom:1px solid #F1F5F9;padding-bottom:10px;">
          <div>
            <strong style="font-size:15px;"><?= e($p['name']) ?></strong>
            <span class="badge" style="margin-left:6px;"><?= e($p['sku']) ?></span>
            <span class="badge <?= (int)$p['stock_qty'] <= (int)$p['reorder_level'] ? 'badge-warn' : 'badge-ok' ?>" style="margin-left:4px;">Stock: <?= (int)$p['stock_qty'] ?> (Reorder ≤ <?= (int)$p['reorder_level'] ?>)</span>
            <?php if (!(int)$p['is_active']): ?><span class="badge">Hidden</span><?php endif; ?>
          </div>
          <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="action" value="adjust_stock" />
            <input type="hidden" name="product_id" value="<?= e($p['id']) ?>" />
            <input type="number" name="delta" placeholder="+50 or -5" style="width:105px;" required />
            <input type="text" name="reason" placeholder="Stock note (e.g. Batch restock)" style="width:200px;" />
            <button type="submit" class="btn">Adjust Stock</button>
          </form>
        </div>

        <details>
          <summary>Edit Product Details &amp; Pack Tier Prices</summary>
          <form method="post" style="margin-top:12px;">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
            <input type="hidden" name="action" value="update_product" />
            <input type="hidden" name="product_id" value="<?= e($p['id']) ?>" />
            <div class="form-row">
              <div><label class="lbl">SKU</label><input type="text" name="sku" value="<?= e($p['sku']) ?>" required /></div>
              <div><label class="lbl">Product Name</label><input type="text" name="name" value="<?= e($p['name']) ?>" required /></div>
              <div><label class="lbl">Short Name</label><input type="text" name="short_name" value="<?= e($p['short_name']) ?>" required /></div>
              <div><label class="lbl">MRP (INR)</label><input type="number" step="0.01" name="mrp" value="<?= e((string)$p['mrp']) ?>" required /></div>
              <div><label class="lbl">GST %</label><input type="number" step="0.01" name="gst_rate_pct" value="<?= e((string)$p['gst_rate_pct']) ?>" required /></div>
            </div>
            <div class="form-row">
              <div><label class="lbl">Expiry / Subtitle</label><input type="text" name="expiry_note" value="<?= e($p['expiry_note']) ?>" /></div>
              <div><label class="lbl">Max Online Qty</label><input type="number" name="max_online_qty" value="<?= (int)$p['max_online_qty'] ?>" /></div>
              <div><label class="lbl">Reorder Alert Level</label><input type="number" name="reorder_level" value="<?= (int)$p['reorder_level'] ?>" /></div>
              <div style="display:flex;align-items:end;padding-bottom:8px;">
                <label style="font-size:13px;font-weight:600;cursor:pointer;"><input type="checkbox" name="is_active" <?= (int)$p['is_active'] ? 'checked' : '' ?> /> Active on Calculator</label>
              </div>
            </div>
            <div style="margin-bottom:10px;"><label class="lbl">Description</label><textarea name="description" rows="2"><?= e($p['description']) ?></textarea></div>

            <div style="background:#F8FAFC;border:1px solid var(--border);border-radius:8px;padding:12px;margin-bottom:12px;">
              <strong style="font-size:12.5px;display:block;margin-bottom:8px;">Pack Tier Rates (Incl. GST — Taxable Base auto-recalculates from GST %)</strong>
              <?php foreach ($pTiers as $t): ?>
                <div class="form-row">
                  <div><label class="lbl">Min Qty</label><input type="number" name="tiers_min[]" value="<?= (int)$t['min_qty'] ?>" /></div>
                  <div><label class="lbl">Incl. GST Rate / Pc (INR)</label><input type="number" step="0.01" name="tiers_incl[]" value="<?= e((string)$t['incl_gst_rate']) ?>" /></div>
                  <div><label class="lbl">Pack Label</label><input type="text" name="tiers_label[]" value="<?= e((string)$t['pack_label']) ?>" /></div>
                </div>
              <?php endforeach; ?>
              <div class="form-row">
                <div><label class="lbl">+ Optional New Tier Min Qty</label><input type="number" name="tiers_min[]" placeholder="e.g. 15" /></div>
                <div><label class="lbl">Incl. GST Rate / Pc</label><input type="number" step="0.01" name="tiers_incl[]" placeholder="Leave blank to skip" /></div>
                <div><label class="lbl">Pack Label</label><input type="text" name="tiers_label[]" placeholder="e.g. 15 Pcs Pack" /></div>
              </div>
            </div>
            <button type="submit" class="btn btn-blue">Save Product &amp; Pricing</button>
          </form>
        </details>
      </div>
    <?php endforeach; ?>

  <?php elseif ($tab === 'combos'): ?>
    <div class="card">
      <details>
        <summary style="font-size:15px;">+ Add New Combo Promo Pack</summary>
        <form method="post" style="margin-top:14px;">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
          <input type="hidden" name="action" value="save_combo" />
          <div class="form-row">
            <div><label class="lbl">Combo Code *</label><input type="text" name="code" placeholder="CMB-BHEX-3" required /></div>
            <div><label class="lbl">Combo Name *</label><input type="text" name="name" placeholder="B-HEX® + B-HEX 23G Forceps (3 + 1 Pack)" required /></div>
            <div>
              <label class="lbl">Expander Product *</label>
              <select name="expander_product_id">
                <?php foreach ($allProducts as $pr): if ($pr['category'] === 'expander'): ?>
                  <option value="<?= e($pr['id']) ?>"><?= e($pr['name']) ?></option>
                <?php endif; endforeach; ?>
              </select>
            </div>
            <div><label class="lbl">Expander Qty *</label><input type="number" name="expander_qty" value="2" required /></div>
          </div>
          <div class="form-row">
            <div>
              <label class="lbl">Forceps Product *</label>
              <select name="forceps_product_id">
                <?php foreach ($allProducts as $pr): if ($pr['category'] === 'forceps'): ?>
                  <option value="<?= e($pr['id']) ?>"><?= e($pr['name']) ?></option>
                <?php endif; endforeach; ?>
              </select>
            </div>
            <div><label class="lbl">Forceps Qty *</label><input type="number" name="forceps_qty" value="1" required /></div>
            <div><label class="lbl">Promo Price Incl. GST (INR) *</label><input type="number" step="0.01" name="combo_price_incl_gst" required /></div>
            <div><label class="lbl">Total MRP (INR)</label><input type="number" step="0.01" name="mrp_total" value="0" /></div>
            <div>
              <label class="lbl">Theme</label>
              <select name="accent_theme"><option value="blue">Blue</option><option value="lime">Lime</option><option value="terracotta">Terracotta</option></select>
            </div>
          </div>
          <label style="font-size:13px;font-weight:600;display:block;margin-bottom:10px;"><input type="checkbox" name="is_active" checked /> Active</label>
          <button type="submit" class="btn btn-blue">Create Combo Pack</button>
        </form>
      </details>
    </div>

    <div class="card" style="overflow-x:auto;">
      <table>
        <thead><tr><th>Code</th><th>Combo Name</th><th>Contents</th><th>Promo Price (Incl. GST)</th><th>MRP Total</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($allCombos as $c): ?>
            <tr>
              <td class="num"><strong><?= e($c['code']) ?></strong></td>
              <td><?= e($c['name']) ?><?= !(int)$c['is_active'] ? ' <span class="badge">Hidden</span>' : '' ?></td>
              <td class="num"><?= (int)$c['expander_qty'] ?> × <?= e($c['expander_product_id']) ?> + <?= (int)$c['forceps_qty'] ?> Forceps</td>
              <td class="num"><strong><?= e(format_inr_php((float)$c['combo_price_incl_gst'])) ?></strong></td>
              <td class="num"><?= e(format_inr_php((float)$c['mrp_total'])) ?></td>
              <td>
                <details>
                  <summary>Edit</summary>
                  <form method="post" style="margin-top:8px;min-width:240px;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                    <input type="hidden" name="action" value="save_combo" />
                    <input type="hidden" name="combo_id" value="<?= e($c['id']) ?>" />
                    <input type="hidden" name="code" value="<?= e($c['code']) ?>" />
                    <input type="hidden" name="expander_product_id" value="<?= e($c['expander_product_id']) ?>" />
                    <input type="hidden" name="forceps_product_id" value="<?= e($c['forceps_product_id']) ?>" />
                    <input type="hidden" name="accent_theme" value="<?= e($c['accent_theme']) ?>" />
                    <div style="margin-bottom:6px;"><label class="lbl">Name</label><input type="text" name="name" value="<?= e($c['name']) ?>" required /></div>
                    <div class="form-row">
                      <div><label class="lbl">Exp Qty</label><input type="number" name="expander_qty" value="<?= (int)$c['expander_qty'] ?>" /></div>
                      <div><label class="lbl">Frc Qty</label><input type="number" name="forceps_qty" value="<?= (int)$c['forceps_qty'] ?>" /></div>
                    </div>
                    <div class="form-row">
                      <div><label class="lbl">Price Incl GST</label><input type="number" step="0.01" name="combo_price_incl_gst" value="<?= e((string)$c['combo_price_incl_gst']) ?>" /></div>
                      <div><label class="lbl">MRP Total</label><input type="number" step="0.01" name="mrp_total" value="<?= e((string)$c['mrp_total']) ?>" /></div>
                    </div>
                    <label style="font-size:12px;display:block;margin-bottom:8px;"><input type="checkbox" name="is_active" <?= (int)$c['is_active'] ? 'checked' : '' ?> /> Active</label>
                    <button type="submit" class="btn btn-blue">Save Combo</button>
                  </form>
                  <form method="post" style="margin-top:8px;" onsubmit="return confirm('Delete this combo pack?');">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                    <input type="hidden" name="action" value="delete_combo" />
                    <input type="hidden" name="combo_id" value="<?= e($c['id']) ?>" />
                    <button type="submit" class="btn btn-danger">Delete</button>
                  </form>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

  <?php elseif ($tab === 'enquiries'): ?>
    <div class="card" style="overflow-x:auto;">
      <h2 style="margin:0 0 12px;font-size:16px;">Customer Email Enquiries (via info@medinventdevices.com Composer)</h2>
      <?php if (empty($enquiries)): ?>
        <p style="font-size:13px;color:var(--muted);">No enquiries received yet.</p>
      <?php else: ?>
        <table>
          <thead><tr><th>Ref / Date</th><th>Sender</th><th>Subject &amp; Message</th><th>Status</th><th>Update</th></tr></thead>
          <tbody>
            <?php foreach ($enquiries as $eq): ?>
              <tr>
                <td><strong class="num"><?= e($eq['reference_code']) ?></strong><br><small style="color:#64748B;"><?= e($eq['created_at']) ?></small></td>
                <td>
                  <strong><?= e($eq['sender_name']) ?></strong><br>
                  <a href="mailto:<?= e($eq['sender_email']) ?>?subject=Re:%20<?= rawurlencode($eq['subject']) ?>" style="color:var(--blue);font-size:12px;"><?= e($eq['sender_email']) ?></a>
                  <?php if (!empty($eq['sender_phone'])): ?><br><small class="num"><?= e($eq['sender_phone']) ?></small><?php endif; ?>
                </td>
                <td><strong><?= e($eq['subject']) ?></strong><div style="font-size:12.5px;color:#334155;white-space:pre-line;margin-top:4px;"><?= e($eq['message']) ?></div></td>
                <td><span class="badge <?= $eq['status'] === 'New' ? 'badge-blue' : ($eq['status'] === 'Replied' ? 'badge-ok' : '') ?>"><?= e($eq['status']) ?></span></td>
                <td>
                  <form method="post" style="display:flex;gap:6px;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
                    <input type="hidden" name="action" value="update_enquiry_status" />
                    <input type="hidden" name="enquiry_id" value="<?= (int)$eq['id'] ?>" />
                    <select name="status">
                      <?php foreach (['New', 'Replied', 'Closed'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $eq['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn">Save</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

  <?php elseif ($tab === 'settings'): ?>
    <div class="grid2">
      <form method="post" class="card">
        <h2 style="margin:0 0 12px;font-size:16px;">Site Content, Terms &amp; Portal Access</h2>
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
        <input type="hidden" name="action" value="update_settings" />
        <div class="form-row">
          <div><label class="lbl">Company Name</label><input type="text" name="company_name" value="<?= e($settings['company_name']) ?>" /></div>
          <div><label class="lbl">Corporate Website URL</label><input type="text" name="website_url" value="<?= e($settings['website_url']) ?>" /></div>
        </div>
        <div class="form-row">
          <div><label class="lbl">WhatsApp Number (with 91)</label><input type="text" name="whatsapp_number" value="<?= e($settings['whatsapp_number']) ?>" /></div>
          <div><label class="lbl">Display Phone</label><input type="text" name="display_phone" value="<?= e($settings['display_phone']) ?>" /></div>
          <div><label class="lbl">Support Email</label><input type="email" name="support_email" value="<?= e($settings['support_email']) ?>" /></div>
        </div>
        <div style="margin-bottom:10px;"><label class="lbl">Promo Banner Text</label><input type="text" name="promo_banner_text" value="<?= e($settings['promo_banner_text']) ?>" /></div>
        <div style="margin-bottom:10px;"><label class="lbl">Delivery Coverage Note</label><input type="text" name="delivery_coverage_note" value="<?= e($settings['delivery_coverage_note']) ?>" /></div>
        <div style="margin-bottom:10px;"><label class="lbl">Distributor Disclaimer (Combo Section)</label><input type="text" name="distributor_disclaimer" value="<?= e($settings['distributor_disclaimer']) ?>" /></div>
        <div style="margin-bottom:10px;"><label class="lbl">Footer Patent &amp; Trademark Notice (2 lines)</label><textarea name="patent_footer_note" rows="3"><?= e($settings['patent_footer_note']) ?></textarea></div>
        <div style="margin-bottom:12px;"><label class="lbl">Customer Terms (one per line)</label><textarea name="terms_text" rows="5"><?= e(implode("\n", $settings['terms'])) ?></textarea></div>
        <div style="padding:12px;background:#F8FAFC;border:1px solid var(--border);border-radius:8px;margin-bottom:12px;">
          <label style="font-size:13px;font-weight:700;display:block;margin-bottom:8px;"><input type="checkbox" name="portal_passcode_enabled" <?= $settings['portal_passcode_enabled'] ? 'checked' : '' ?> /> Enable Shared Customer Portal Passcode</label>
          <label class="lbl">Shared Passcode</label>
          <input type="text" name="portal_passcode" value="<?= e($settings['portal_passcode']) ?>" />
        </div>
        <button type="submit" class="btn btn-blue">Save Site Content</button>
      </form>

      <form method="post" class="card" style="align-self:start;">
        <h2 style="margin:0 0 12px;font-size:16px;">Change Admin Password</h2>
        <p style="font-size:12.5px;color:var(--muted);margin:0 0 14px;">Passwords are stored using PHP's secure one-way <code>password_hash()</code>.</p>
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
        <input type="hidden" name="action" value="change_password" />
        <div style="margin-bottom:10px;"><label class="lbl">Current Password</label><input type="password" name="current_password" required /></div>
        <div style="margin-bottom:14px;"><label class="lbl">New Password (min 8 chars)</label><input type="password" name="new_password" minlength="8" required /></div>
        <button type="submit" class="btn">Update Password</button>
      </form>
    </div>
  <?php endif; ?>
<?php endif; ?>
</div>
</body>
</html>
