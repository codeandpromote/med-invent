<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/pricing_engine.php';

if (!is_db_configured()) {
    if (is_file(__DIR__ . '/install.php')) {
        header('Location: install.php');
        exit;
    }
    http_response_code(503);
    echo 'Database is not configured. Please copy config/db.local.sample.php to config/db.local.php and set your cPanel MySQL credentials.';
    exit;
}

try {
    $pdo = db();
    $settings = get_site_settings($pdo);
    $catalog = load_active_catalog($pdo);
} catch (Throwable $ex) {
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Calculator Setup Required</title></head><body style="font-family:system-ui,sans-serif;background:#F8FAFC;color:#0F172A;padding:40px 16px;"><div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:24px;"><h2 style="margin:0 0 8px;">Database Setup Needed</h2><p style="font-size:14px;color:#475569;margin:0 0 12px;">The calculator could not connect to the MySQL database or load its tables. Please check <code>config/db.local.php</code> or run <code>install.php</code>.</p></div></body></html>';
    exit;
}

// Shared Portal Passcode Gate (when enabled by Admin)
$passcodeError = '';
if ($settings['portal_passcode_enabled']) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_passcode'])) {
        if (verify_csrf($_POST['csrf_token'] ?? '') && hash_equals($settings['portal_passcode'], trim((string)$_POST['portal_passcode']))) {
            $_SESSION['mid_portal_unlocked'] = true;
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        } else {
            $passcodeError = 'Incorrect access passcode. Please contact Med Invent Devices.';
        }
    }
}

$isUnlocked = !$settings['portal_passcode_enabled'] || !empty($_SESSION['mid_portal_unlocked']);
$csrf = csrf_token();
$waDigits = preg_replace('/\D+/', '', (string)$settings['whatsapp_number']) ?: '919051112020';
$telDigits = preg_replace('/\s+/', '', (string)$settings['display_phone']) ?: '+919051112020';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>'Pupil Expander' (B-HEX, B-HEX 2.0, B-OCTA) &amp; 'B-HEX Forceps' Order Calculator — <?= e($settings['company_name']) ?></title>
  <meta name="description" content="Direct India Customer Pricing &amp; WhatsApp Ordering Calculator for B-HEX, B-HEX 2.0, B-OCTA 8.00 Pupil Expanders and B-HEX 23G Forceps by Med Invent Devices Pvt Ltd." />
  <style>
    :root {
      --navy:#0F172A; --blue:#1D4ED8; --blue-dark:#1E3A8A; --green:#15803D;
      --bg:#F8FAFC; --card:#FFFFFF; --border:#E2E8F0; --muted:#475569; --soft:#F1F5F9;
    }
    * { box-sizing:border-box; }
    html { scroll-behavior:smooth; }
    body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif; background:var(--bg); color:var(--navy); line-height:1.5; }
    a { color:inherit; }
    .wrap { max-width:1240px; margin:0 auto; padding:0 16px; }
    header.topbar { background:#fff; border-bottom:1px solid var(--border); position:sticky; top:0; z-index:30; }
    .topbar-inner { display:flex; align-items:center; justify-content:space-between; gap:18px; padding:12px 0; }
    .brand { font-weight:800; font-size:18px; letter-spacing:-0.02em; text-decoration:none; white-space:nowrap; }
    .nav-links { display:none; align-items:center; gap:18px; font-size:13.5px; font-weight:500; color:var(--muted); }
    @media(min-width:1024px){ .nav-links { display:flex; } }
    .nav-links a, .nav-links button { background:none; border:0; padding:0; font:inherit; cursor:pointer; text-decoration:none; white-space:nowrap; }
    .nav-links a:hover { color:var(--navy); }
    .nav-links .nav-accent { color:var(--blue); font-weight:600; }
    .nav-links .nav-accent:hover { color:var(--blue-dark); text-decoration:underline; }
    .contact-stack { display:flex; flex-direction:column; align-items:flex-end; gap:3px; flex-shrink:0; }
    .phone-pill { display:inline-flex; align-items:center; gap:6px; background:var(--navy); color:#fff; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:600; text-decoration:none; white-space:nowrap; }
    .phone-pill:hover { background:#1E293B; }
    .email-link { font-size:11.5px; font-weight:500; color:var(--blue); text-decoration:none; white-space:nowrap; }
    .email-link:hover { text-decoration:underline; color:var(--blue-dark); }

    main { padding:24px 0 88px; }
    @media(min-width:1024px){ main { padding-bottom:56px; } }
    .hero { display:grid; grid-template-columns:1fr; gap:24px; background:#fff; border:1px solid var(--border); border-radius:14px; padding:22px; margin-bottom:28px; }
    @media(min-width:1024px){ .hero { grid-template-columns:1.35fr 1fr; padding:28px; align-items:stretch; } }
    .hero-kicker { font-size:12px; font-weight:600; color:var(--blue); margin:0; }
    .hero h1 { font-size:26px; line-height:1.2; letter-spacing:-0.02em; margin:8px 0 0; }
    @media(min-width:640px){ .hero h1 { font-size:30px; } }
    .hero-desc { font-size:14px; color:var(--muted); margin:12px 0 0; max-width:560px; }
    .hero-meta { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:10px; border-top:1px solid #F1F5F9; padding-top:14px; margin-top:20px; font-size:12.5px; color:#334155; }
    @media(max-width:639px){ .hero-meta { grid-template-columns:1fr; } }
    .hero-visual { border-radius:12px; overflow:hidden; border:1px solid var(--border); background:#C7651D; display:flex; align-items:center; justify-content:center; min-height:220px; }
    .hero-visual img { width:100%; height:100%; object-fit:contain; display:block; }

    .mobile-res { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }
    @media(min-width:1024px){ .mobile-res { display:none; } }
    .chip-btn { background:#F8FAFC; border:1px solid var(--border); color:var(--blue); font-size:12px; font-weight:600; padding:6px 11px; border-radius:8px; cursor:pointer; text-decoration:none; }

    /* Mobile-first vertical flow: 01 Products -> 02 Combos -> Order Summary & Details -> Rate Card & Resources */
    .layout-grid { display:flex; flex-direction:column; gap:28px; }
    .grid-products { order:1; min-width:0; width:100%; }
    .grid-combos { order:2; min-width:0; width:100%; scroll-margin-top:84px; }
    .grid-checkout { order:3; min-width:0; width:100%; scroll-margin-top:84px; }
    .grid-resources { order:4; min-width:0; width:100%; }
    .sticky-col { position:static; }
    @media(min-width:1024px){
      .layout-grid { display:grid; grid-template-columns:minmax(0,1.38fr) minmax(0,0.96fr); gap:36px 28px; align-items:start; }
      .grid-products { order:1; grid-column:1 / 2; grid-row:1; }
      .grid-checkout { order:2; grid-column:2 / 3; grid-row:1; }
      .grid-combos { order:3; grid-column:1 / -1; grid-row:2; }
      .grid-resources { order:4; grid-column:1 / -1; grid-row:3; }
      .sticky-col { position:sticky; top:82px; }
    }

    .sec-title { font-size:20px; font-weight:800; letter-spacing:-0.015em; margin:0; }
    .guide-lines { margin-top:8px; display:flex; flex-direction:column; gap:5px; font-size:14px; }
    .guide-line { display:flex; flex-wrap:wrap; align-items:center; gap:8px; }
    .guide-q { font-weight:700; color:var(--navy); }
    .guide-link { background:none; border:0; padding:0; font:inherit; font-weight:600; color:var(--blue); cursor:pointer; }
    .guide-link:hover { color:var(--blue-dark); text-decoration:underline; }
    .sec-sub { margin:8px 0 0; font-size:13.5px; color:var(--muted); }

    .card { background:#fff; border:1px solid var(--border); border-radius:14px; overflow:hidden; margin-bottom:16px; }
    .prod-top { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:8px 16px; font-size:12px; border-bottom:1px solid var(--border); }
    .theme-blue { background:#EFF6FF; color:#1E3A8A; }
    .theme-lime { background:#F0FDF4; color:#14532D; }
    .theme-terracotta { background:#FFF7ED; color:#7C2D12; }
    .theme-crimson { background:#FEF2F2; color:#7F1D1D; }
    .theme-slate { background:#F1F5F9; color:#0F172A; }

    .prod-body { padding:16px; }
    .prod-row { display:flex; gap:14px; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; }
    .prod-left { display:flex; gap:14px; align-items:flex-start; flex:1; min-width:240px; }
    .prod-thumb { width:112px; height:84px; flex-shrink:0; border-radius:10px; overflow:hidden; border:1px solid var(--border); background:#fff; }
    .prod-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
    .prod-name { margin:0; font-size:16px; font-weight:700; }
    .prod-desc { margin:5px 0 0; font-size:12.5px; color:var(--muted); white-space:pre-line; line-height:1.45; }
    .prod-ctrl { text-align:right; min-width:142px; }
    .rate-label { font-size:11px; color:#64748B; }
    .rate-val { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:18px; font-weight:700; font-variant-numeric:tabular-nums; }
    .stepper { display:inline-flex; align-items:center; gap:6px; margin-top:8px; }
    .step-btn { width:34px; height:34px; border-radius:8px; border:1px solid #CBD5E1; background:#fff; font-size:16px; font-weight:700; cursor:pointer; }
    .step-btn:hover { background:#F1F5F9; }
    .qty-box { width:58px; height:34px; border:1px solid #CBD5E1; border-radius:8px; text-align:center; font-family:ui-monospace,monospace; font-weight:700; font-size:14px; }
    .tiers-wrap { margin-top:14px; padding-top:12px; border-top:1px solid #F1F5F9; }
    .tiers-hdr { display:flex; justify-content:space-between; font-size:11.5px; color:#64748B; margin-bottom:8px; gap:8px; flex-wrap:wrap; }
    .tiers-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(110px, 1fr)); gap:8px; }
    .tier-btn { border:1px solid #CBD5E1; background:#F8FAFC; border-radius:8px; padding:8px; text-align:left; cursor:pointer; transition:all .12s; }
    .tier-btn:hover { border-color:var(--blue); background:#EFF6FF; }
    .tier-btn.active { border-color:var(--blue); background:#EFF6FF; box-shadow:0 0 0 1px var(--blue); }
    .tier-btn .t-top { font-size:12px; font-weight:700; color:var(--navy); }
    .tier-btn .t-rate { font-family:ui-monospace,monospace; font-size:12px; font-weight:700; color:var(--blue-dark); }
    .tier-btn .t-base { font-size:10.5px; color:#64748B; }
    .quote-banner { margin-top:10px; background:#FFFBEB; border:1px solid #FDE68A; color:#92400E; padding:9px 12px; border-radius:8px; font-size:12px; font-weight:600; }

    .combo-disclaimer { margin:10px 0 0; padding:10px 14px; border-radius:8px; border:1px solid #FECACA; background:#FEF2F2; color:#B91C1C; font-size:12.5px; font-weight:600; }
    .combo-cols { display:grid; grid-template-columns:1fr; gap:16px; margin-top:16px; }
    @media(min-width:768px){ .combo-cols { grid-template-columns:repeat(3, 1fr); } }
    @media(min-width:1024px){ .combo-cols { gap:22px; } }
    .combo-col { background:#fff; border:1px solid var(--border); border-radius:14px; overflow:hidden; display:flex; flex-direction:column; height:100%; }
    .combo-col-hdr { min-height:74px; padding:14px 18px; border-bottom:1px solid var(--border); display:flex; flex-direction:column; justify-content:center; }
    .combo-col-title { font-size:14.5px; font-weight:700; line-height:1.3; letter-spacing:-0.01em; }
    .combo-col-sub { font-size:12px; font-weight:600; opacity:.85; margin-top:2px; }
    .combo-item { padding:14px 18px; border-bottom:1px solid #F1F5F9; display:flex; flex-direction:row; align-items:center; justify-content:space-between; gap:12px; flex:1; }
    @media(min-width:768px) and (max-width:1023px){ .combo-item { flex-direction:column; align-items:stretch; } .combo-stepper { width:100%; } }
    .combo-item:last-child { border-bottom:0; }
    .combo-label { font-size:13.5px; font-weight:600; color:#0F172A; }
    .combo-price-row { display:flex; align-items:baseline; gap:10px; margin-top:4px; flex-wrap:wrap; }
    .combo-price { font-family:ui-monospace,monospace; font-size:15.5px; font-weight:700; }
    .combo-save { font-size:12px; font-weight:700; color:var(--green); white-space:nowrap; }
    .combo-stepper { display:flex; align-items:center; justify-content:space-between; gap:4px; border:1px solid var(--border); background:#F8FAFC; border-radius:9px; padding:4px; flex-shrink:0; }
    .combo-stepper .step-btn { width:34px; height:34px; border-radius:6px; border:1px solid var(--border); background:#fff; }
    .combo-stepper .qty-box { border:0; background:transparent; width:38px; height:32px; }

    .res-btn-row { display:flex; flex-wrap:wrap; gap:10px; margin-top:14px; }
    .res-btn { display:inline-flex; align-items:center; gap:7px; padding:10px 16px; background:#fff; border:1px solid #CBD5E1; border-radius:10px; color:var(--blue); font-size:12.5px; font-weight:700; cursor:pointer; }
    .res-btn:hover { border-color:var(--blue); background:#EFF6FF; }

    .summary-card { background:#fff; border:1px solid var(--border); border-radius:14px; padding:20px; }
    .sum-line { display:flex; justify-content:space-between; gap:10px; font-size:13px; padding:6px 0; border-bottom:1px dashed #E2E8F0; }
    .sum-line:last-child { border-bottom:0; }
    .sum-totals { border-top:1px solid var(--border); margin-top:12px; padding-top:12px; font-size:13px; }
    .sum-row { display:flex; justify-content:space-between; margin-bottom:6px; color:var(--muted); }
    .sum-grand { display:flex; justify-content:space-between; align-items:baseline; border-top:1px solid var(--border); padding-top:10px; margin-top:8px; font-weight:800; font-size:17px; color:var(--navy); }
    .num { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-variant-numeric:tabular-nums; }
    .combo-opt { background:#ECFDF5; border:1px solid #A7F3D0; color:#065F46; border-radius:10px; padding:12px; margin-bottom:12px; font-size:12.5px; }
    .combo-opt button { margin-top:8px; background:#059669; color:#fff; border:0; padding:7px 12px; border-radius:7px; font-size:12px; font-weight:700; cursor:pointer; }

    .form-grid { display:grid; grid-template-columns:1fr; gap:10px; margin-top:14px; }
    @media(min-width:540px){ .form-grid.two { grid-template-columns:1fr 1fr; } }
    .field label { display:block; font-size:12px; font-weight:600; color:#334155; margin-bottom:4px; }
    .field input, .field textarea { width:100%; padding:9px 11px; border:1px solid #CBD5E1; border-radius:8px; font-size:13.5px; font-family:inherit; }
    .field input:focus, .field textarea:focus { outline:none; border-color:var(--blue); }
    .btn-wa { width:100%; margin-top:12px; padding:13px 18px; border:0; border-radius:10px; background:var(--green); color:#fff; font-weight:700; font-size:14.5px; cursor:pointer; }
    .btn-wa:hover { background:#166534; }
    .btn-wa:disabled { opacity:.6; cursor:not-allowed; }
    .err-msg { color:#B91C1C; font-size:12px; margin-top:4px; font-weight:500; }

    footer { background:#fff; border-top:1px solid var(--border); padding:22px 0; font-size:12.5px; color:var(--muted); }
    .footer-inner { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:14px; }
    .patent-note { color:var(--blue-dark); font-weight:600; white-space:pre-line; margin:0 0 6px; }

    .modal-backdrop { position:fixed; inset:0; background:rgba(15,23,42,.62); z-index:60; display:none; align-items:center; justify-content:center; padding:16px; }
    .modal-backdrop.open { display:flex; }
    .modal-box { background:#fff; border-radius:14px; border:1px solid var(--border); width:100%; max-width:900px; max-height:92vh; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 20px 50px rgba(0,0,0,.25); }
    .modal-box.narrow { max-width:580px; }
    .modal-hdr { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:14px 18px; border-bottom:1px solid var(--border); background:#F8FAFC; }
    .modal-body { padding:16px; overflow-y:auto; flex:1; background:#F8FAFC; }
    .modal-body.white { background:#fff; }
    .modal-body img { width:100%; height:auto; border-radius:10px; border:1px solid var(--border); background:#fff; display:block; }
    .modal-body iframe { width:100%; height:72vh; border:1px solid var(--border); border-radius:10px; background:#fff; }
    .close-btn { border:0; background:transparent; font-size:22px; line-height:1; cursor:pointer; color:#475569; padding:4px 8px; border-radius:6px; }
    .close-btn:hover { background:#E2E8F0; color:#0F172A; }

    .mobile-sticky { position:fixed; left:0; right:0; bottom:0; z-index:25; background:rgba(255,255,255,.96); border-top:1px solid var(--border); padding:10px 16px; display:flex; justify-content:space-between; align-items:center; gap:12px; backdrop-filter:blur(6px); }
    @media(min-width:1024px){ .mobile-sticky { display:none; } }
  </style>
</head>
<body>
<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand" href="<?= e($settings['website_url']) ?>" target="_blank" rel="noopener noreferrer">Med Invent Devices</a>

    <nav class="nav-links" aria-label="Primary Navigation">
      <a href="#calculator">Calculator</a>
      <a href="#combos">Combo Packs</a>
      <a href="#rate-card">Rate Card</a>
      <button type="button" class="nav-accent" onclick="openResource('catalogue')">Catalogue</button>
      <button type="button" class="nav-accent" onclick="openResource('ready-reckoner')">Ready Reckoner</button>
      <button type="button" class="nav-accent" onclick="openResource('stocking-guide')">Stocking Guide</button>
      <a href="admin/index.php">Admin Console</a>
    </nav>

    <div class="contact-stack">
      <a class="phone-pill" href="https://wa.me/<?= e($waDigits) ?>" target="_blank" rel="noopener noreferrer">
        <span><?= e($settings['display_phone']) ?></span>
      </a>
      <a class="email-link" href="mailto:<?= e($settings['support_email']) ?>?subject=Product%20%2F%20Order%20Enquiry" onclick="event.preventDefault(); openEmailModal();">
        <?= e($settings['support_email']) ?>
      </a>
    </div>
  </div>
</header>

<main class="wrap">
<?php if (!$isUnlocked): ?>
  <div class="card" style="max-width:440px;margin:48px auto;padding:24px;">
    <h1 style="margin:0 0 8px;font-size:20px;">Customer Order Portal Access</h1>
    <p style="font-size:13.5px;color:var(--muted);margin:0 0 16px;">Enter the shared customer access passcode provided by <?= e($settings['company_name']) ?>.</p>
    <?php if ($passcodeError !== ''): ?><p class="err-msg"><?= e($passcodeError) ?></p><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>" />
      <div class="field">
        <label for="portal_passcode">Access Passcode</label>
        <input id="portal_passcode" name="portal_passcode" type="password" required />
      </div>
      <button type="submit" class="btn-wa" style="background:var(--blue);">Unlock Calculator</button>
    </form>
  </div>
<?php else: ?>
  <!-- Compact Clinical Hero Split -->
  <section class="hero">
    <div style="display:flex;flex-direction:column;justify-content:space-between;">
      <div>
        <p class="hero-kicker"><?= e($settings['company_name']) ?> · Direct India Customer Pricing</p>
        <h1>'Pupil Expander' (B-HEX, B-HEX 2.0, B-OCTA) &amp; 'B-HEX Forceps' Order Calculator</h1>
        <p class="hero-desc">Select individual packs from 1 to 20 pcs, combine discounted promo combos, view exact GST-inclusive totals with free shipping across India, and submit an itemized order request on WhatsApp.</p>
      </div>

      <div class="mobile-res">
        <button type="button" class="chip-btn" onclick="openResource('catalogue')">Catalogue</button>
        <button type="button" class="chip-btn" onclick="openResource('ready-reckoner')">Ready Reckoner</button>
        <button type="button" class="chip-btn" onclick="openResource('stocking-guide')">Stocking Guide</button>
        <a class="chip-btn" style="color:var(--navy);" href="admin/index.php">Admin Console</a>
      </div>

      <div class="hero-meta">
        <div>✓ All rates inclusive of GST</div>
        <div>✓ Free shipping within India</div>
        <div><a href="#calculator" style="font-weight:700;text-decoration:none;">Start selecting ↓</a></div>
      </div>
    </div>

    <div class="hero-visual">
      <img src="assets/pupil-expander-kit.jpg" alt="Complete Pupil Expander Kit — B-HEX, B-HEX 2.0, B-OCTA 8.00 and B-HEX 23G Forceps" />
    </div>
  </section>

  <!-- Unified Responsive Calculator Grid:
       Mobile (<1024px): 01 Products -> 02 Combos -> Order Summary & Customer Details -> Rate Card & Resources
       Desktop (>=1024px): Row 1 (01 Products + Order Summary & Details) -> Row 2 (Full-Width 02 Combos) -> Row 3 (Rate Card & Resources) -->
  <div id="calculator" class="layout-grid">
    <div class="grid-products">
      <!-- Section 01 -->
      <section>
        <h2 class="sec-title">01. Select Pupil Expanders &amp; B-HEX Forceps</h2>
        <div class="guide-lines">
          <div class="guide-line">
            <span class="guide-q">Which to Order?</span>
            <button type="button" class="guide-link" onclick="openResource('ready-reckoner')">View Ready Reckoner</button>
          </div>
          <div class="guide-line">
            <span class="guide-q">I do Phaco/ MSICS/ Both. Which Pupil Expander should I stock?</span>
            <button type="button" class="guide-link" onclick="openResource('stocking-guide')">View Stocking Guide</button>
          </div>
        </div>
        <p class="sec-sub">Enter any quantity from 1 to 20 pcs. Intermediate quantities automatically receive the lower pack tier rate.</p>

        <div id="product-list" style="margin-top:16px;"></div>
      </section>
    </div>

    <!-- Section 02: Discounted Combo Promo Packs (2nd on mobile before details; full-width Row 2 on desktop) -->
    <section id="combos" class="grid-combos">
      <h2 class="sec-title">02. Discounted Combo Promo Packs</h2>
      <p class="sec-sub">Select multiple identical combos or pair combos with additional standalone expanders.</p>
      <div class="combo-disclaimer"><?= e($settings['distributor_disclaimer']) ?></div>
      <div id="combo-columns" class="combo-cols"></div>
    </section>

    <!-- Right Sticky Summary & Checkout (3rd on mobile after combos; Row 1 right column on desktop) -->
    <aside id="checkout-summary" class="sticky-col grid-checkout">
      <div class="summary-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
          <h2 style="margin:0;font-size:18px;">Order Request Summary</h2>
          <button type="button" onclick="resetAll()" style="background:none;border:0;font-size:12px;color:#64748B;cursor:pointer;text-decoration:underline;">Reset</button>
        </div>
        <div id="unit-counts" style="font-size:12px;color:#64748B;margin-bottom:12px;">0 Expanders · 0 Forceps</div>

        <div id="combo-opt-box" class="combo-opt" style="display:none;"></div>
        <div id="summary-lines"></div>

        <div class="sum-totals">
          <div class="sum-row"><span>Taxable Base Value</span><span id="sum-base" class="num">₹0</span></div>
          <div class="sum-row"><span>Included GST Component</span><span id="sum-gst" class="num">₹0</span></div>
          <div class="sum-row"><span>Pan-India Shipping</span><span style="color:var(--green);font-weight:700;">FREE (₹0)</span></div>
          <div class="sum-grand">
            <span>Total Payable (INR)</span>
            <span id="sum-grand" class="num">₹0</span>
          </div>
          <div id="sum-mrp-savings-row" class="sum-row" style="margin-top:6px;color:var(--green);font-weight:700;display:none;">
            <span>Total Savings vs MRP</span>
            <span id="sum-mrp-savings" class="num"></span>
          </div>
        </div>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;" />

        <form id="order-form" novalidate>
          <h3 style="margin:0 0 4px;font-size:15px;">Customer &amp; Delivery Details (India)</h3>
          <p style="margin:0 0 12px;font-size:12px;color:var(--muted);"><?= e($settings['delivery_coverage_note']) ?></p>

          <div class="form-grid two">
            <div class="field"><label>Person Ordering Name *</label><input name="orderingName" required /></div>
            <div class="field"><label>Ordering Mobile (10 digits) *</label><input name="orderingMobile" inputmode="numeric" required /></div>
          </div>
          <div class="form-grid">
            <div class="field"><label>Billing Address (India) *</label><textarea name="billingAddress" rows="2" required></textarea></div>
            <div class="field"><label>Delivery Address (India) *</label><textarea name="deliveryAddress" rows="2" required></textarea></div>
          </div>
          <div class="form-grid two">
            <div class="field"><label>PIN Code (6 digits) *</label><input name="pinCode" inputmode="numeric" maxlength="6" required /></div>
            <div class="field"><label>Hospital / Clinic (Optional)</label><input name="hospitalName" /></div>
          </div>
          <div class="form-grid two">
            <div class="field"><label>Person Receiving Name *</label><input name="receivingName" required /></div>
            <div class="field"><label>Receiving Mobile (10 digits) *</label><input name="receivingMobile" inputmode="numeric" required /></div>
          </div>
          <div class="form-grid two">
            <div class="field"><label>Email (Optional)</label><input name="email" type="email" /></div>
            <div class="field"><label>GSTIN (Optional, 15 chars)</label><input name="gstin" maxlength="15" /></div>
          </div>
          <div class="form-grid">
            <div class="field"><label>Order Notes (Optional)</label><input name="notes" placeholder="Preferred dispatch date or invoice remarks" /></div>
          </div>

          <div id="form-error" class="err-msg"></div>
          <button type="submit" id="submit-btn" class="btn-wa">Send order request on WhatsApp</button>
        </form>

        <div id="order-success" style="display:none;margin-top:14px;border:1px solid #86EFAC;background:#F0FDF4;border-radius:10px;padding:14px;">
          <strong style="color:#14532D;font-size:14px;">Order Recorded: <span id="res-order-no" class="num"></span></strong>
          <p style="font-size:12.5px;color:#166534;margin:4px 0 10px;">Tap below to open your itemized order request in WhatsApp and send it to <?= e($settings['display_phone']) ?>.</p>
          <a id="wa-open-link" href="#" target="_blank" rel="noopener noreferrer" class="btn-wa" style="display:block;text-align:center;text-decoration:none;margin-top:0;">Open Itemized Message in WhatsApp</a>
        </div>

        <div style="margin-top:16px;padding-top:12px;border-top:1px solid #F1F5F9;">
          <p style="margin:0 0 6px;font-size:11.5px;font-weight:700;color:#334155;">Ordering &amp; Payment Terms</p>
          <ol style="margin:0;padding-left:18px;font-size:11.5px;color:#64748B;">
            <?php foreach ($settings['terms'] as $term): ?>
              <li style="margin-bottom:4px;"><?= e($term) ?></li>
            <?php endforeach; ?>
          </ol>
        </div>
      </div>
    </aside>

    <!-- Official Rate Card Reference & Bottom Quick Reference Tabs (4th on both mobile and desktop) -->
    <div class="grid-resources">
      <section id="rate-card" class="card" style="padding:18px;scroll-margin-top:84px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
          <div>
            <h2 style="margin:0;font-size:16px;">Official Customer Rate Sheet Reference</h2>
            <p style="margin:3px 0 0;font-size:12.5px;color:var(--muted);">Verify published pack tiers, MRP, and combo pricing directly against the Med Invent Devices rate card.</p>
          </div>
          <button type="button" id="toggle-rate-btn" class="res-btn" style="color:var(--navy);" onclick="toggleRateCard()">View Official Rate Sheet</button>
        </div>
        <div id="rate-card-img" style="display:none;margin-top:14px;">
          <img src="assets/rate-card.jpg" alt="Med Invent Devices Official Customer Rate Sheet" style="width:100%;height:auto;border-radius:10px;border:1px solid var(--border);" />
        </div>
      </section>

      <!-- Bottom Quick Reference Tabs -->
      <div class="res-btn-row">
        <button type="button" class="res-btn" onclick="openResource('catalogue')">View Catalogue</button>
        <button type="button" class="res-btn" onclick="openResource('ready-reckoner')">View Ready Reckoner</button>
        <button type="button" class="res-btn" onclick="openResource('stocking-guide')">View Stocking Guide</button>
      </div>
    </div>
  </div>
<?php endif; ?>
</main>

<footer>
  <div class="wrap footer-inner">
    <div>
      <p class="patent-note"><?= e($settings['patent_footer_note']) ?></p>
      <div>
        Ph: <a href="tel:<?= e($telDigits) ?>" style="font-weight:600;color:var(--navy);text-decoration:none;"><?= e($settings['display_phone']) ?></a>
        &nbsp;·&nbsp;
        email: <a href="mailto:<?= e($settings['support_email']) ?>" onclick="event.preventDefault(); openEmailModal();" style="font-weight:600;color:var(--blue);text-decoration:none;"><?= e($settings['support_email']) ?></a>
      </div>
    </div>
    <div style="display:flex;gap:16px;">
      <a href="<?= e($settings['website_url']) ?>" target="_blank" rel="noopener noreferrer">medinventdevices.com</a>
      <a href="admin/index.php">Admin Panel</a>
    </div>
  </div>
</footer>

<?php if ($isUnlocked): ?>
<div class="mobile-sticky">
  <div>
    <div id="mob-counts" style="font-size:11px;color:#64748B;">0 Exp · 0 Frc · Free Shipping</div>
    <div id="mob-total" class="num" style="font-size:16px;font-weight:800;">₹0</div>
  </div>
  <a href="#checkout-summary" style="background:var(--green);color:#fff;padding:10px 14px;border-radius:8px;font-size:12.5px;font-weight:700;text-decoration:none;">Review &amp; Send</a>
</div>
<?php endif; ?>

<!-- Resource Viewer Modal (Catalogue, Ready Reckoner, Stocking Guide) -->
<div id="resource-modal" class="modal-backdrop" role="dialog" aria-modal="true" onclick="if(event.target===this) closeResource();">
  <div class="modal-box">
    <div class="modal-hdr">
      <div>
        <strong id="res-modal-title" style="font-size:15px;"></strong>
        <div id="res-modal-sub" style="font-size:12px;color:#64748B;"></div>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <a id="res-modal-link" href="#" target="_blank" rel="noopener noreferrer" class="chip-btn">Open Full</a>
        <button type="button" class="close-btn" aria-label="Close" onclick="closeResource()">&times;</button>
      </div>
    </div>
    <div id="res-modal-body" class="modal-body"></div>
  </div>
</div>

<!-- Email Composer Modal -->
<div id="email-modal" class="modal-backdrop" role="dialog" aria-modal="true" onclick="if(event.target===this) closeEmailModal();">
  <div class="modal-box narrow">
    <div class="modal-hdr">
      <div>
        <strong style="font-size:15px;">Compose Email to <?= e($settings['company_name']) ?></strong>
        <div style="font-size:12px;color:#64748B;">To: <span class="num" style="color:var(--blue);font-weight:700;"><?= e($settings['support_email']) ?></span></div>
      </div>
      <button type="button" class="close-btn" aria-label="Close" onclick="closeEmailModal()">&times;</button>
    </div>
    <div class="modal-body white">
      <form id="enquiry-form" novalidate>
        <div class="form-grid two">
          <div class="field"><label>Your Name *</label><input name="senderName" required /></div>
          <div class="field"><label>Your Email *</label><input name="senderEmail" type="email" required /></div>
        </div>
        <div class="form-grid two" style="margin-top:10px;">
          <div class="field"><label>Phone / WhatsApp (Optional)</label><input name="senderPhone" /></div>
          <div class="field"><label>Subject *</label><input name="subject" value="Product / Order Enquiry — Pupil Expanders & B-HEX 23G Forceps" required /></div>
        </div>
        <div class="field" style="margin-top:10px;">
          <label>Message *</label>
          <textarea name="message" rows="4" required placeholder="Write your order query, quotation request, or clinical question..."></textarea>
        </div>
        <div id="enq-error" class="err-msg"></div>
        <div id="enq-success" style="display:none;margin-top:10px;padding:10px 12px;border-radius:8px;background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;font-size:12.5px;font-weight:600;"></div>
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid #F1F5F9;">
          <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <a id="enq-mailto-btn" href="mailto:<?= e($settings['support_email']) ?>" target="_blank" rel="noopener noreferrer" class="chip-btn" style="color:var(--navy);">Open Mail App</a>
            <a id="enq-gmail-btn" href="https://mail.google.com/mail/?view=cm&fs=1&to=<?= rawurlencode($settings['support_email']) ?>" target="_blank" rel="noopener noreferrer" class="chip-btn" style="color:var(--navy);">Compose in Gmail</a>
          </div>
          <button type="submit" id="enq-submit-btn" style="background:var(--blue);color:#fff;border:0;padding:9px 16px;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer;">Send Message</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php if ($isUnlocked): ?>
<script>
const PRODUCTS = <?= json_encode($catalog['products'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
const COMBOS = <?= json_encode($catalog['combos'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) ?>;
const CSRF_TOKEN = <?= json_encode($csrf) ?>;
const SUPPORT_EMAIL = <?= json_encode($settings['support_email']) ?>;

const prodById = Object.fromEntries(PRODUCTS.map(p => [p.id, p]));
const prodQty = {};
const comboQty = {};

function escHtml(s){ return String(s||'').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])); }
function formatINR(v){ const r = Math.round(v * 100) / 100; return '₹' + r.toLocaleString('en-IN', { maximumFractionDigits: r % 1 === 0 ? 0 : 2 }); }
function resolveTier(tiers, qty){ let t = tiers[0]; for(const x of tiers){ if(qty >= x.min_qty) t = x; else break; } return t; }

function comboSavingsVsIndividual(combo){
  const exp = prodById[combo.expander_product_id];
  const frc = prodById[combo.forceps_product_id];
  if(!exp || !frc || !exp.tiers.length || !frc.tiers.length) return 0;
  const indiv = resolveTier(exp.tiers, combo.expander_qty).incl_gst_rate * combo.expander_qty
              + resolveTier(frc.tiers, combo.forceps_qty).incl_gst_rate * combo.forceps_qty;
  const sav = Math.round((indiv - parseFloat(combo.combo_price_incl_gst)) * 100) / 100;
  return sav > 0.5 ? sav : 0;
}

function findBestComboSuggestion(){
  const forceps = PRODUCTS.find(p => p.category === 'forceps');
  if(!forceps) return null;
  const fQty = prodQty[forceps.id] || 0;
  if(fQty <= 0 || fQty > forceps.max_online_qty) return null;
  const fRate = resolveTier(forceps.tiers, fQty).incl_gst_rate;
  let best = null;
  for(const exp of PRODUCTS.filter(p => p.category === 'expander')){
    const eQty = prodQty[exp.id] || 0;
    if(eQty <= 0 || eQty > exp.max_online_qty) continue;
    const currentTotal = resolveTier(exp.tiers, eQty).incl_gst_rate * eQty + fRate * fQty;
    for(const c of COMBOS.filter(x => x.expander_product_id === exp.id && x.forceps_product_id === forceps.id)){
      const maxC = Math.min(Math.floor(eQty / c.expander_qty), Math.floor(fQty / c.forceps_qty));
      if(maxC <= 0) continue;
      const remE = eQty - maxC * c.expander_qty;
      const remF = fQty - maxC * c.forceps_qty;
      const remECost = remE > 0 ? resolveTier(exp.tiers, remE).incl_gst_rate * remE : 0;
      const remFCost = remF > 0 ? resolveTier(forceps.tiers, remF).incl_gst_rate * remF : 0;
      const suggTotal = Math.round((maxC * parseFloat(c.combo_price_incl_gst) + remECost + remFCost) * 100) / 100;
      const sav = Math.round((currentTotal - suggTotal) * 100) / 100;
      if(sav > 0.5 && (!best || sav > best.savings)){
        best = { combo: c, count: maxC, expId: exp.id, frcId: forceps.id, remE, remF, savings: sav };
      }
    }
  }
  return best;
}

let activeSuggestion = null;
function applySuggestion(){
  if(!activeSuggestion) return;
  prodQty[activeSuggestion.expId] = activeSuggestion.remE;
  prodQty[activeSuggestion.frcId] = activeSuggestion.remF;
  comboQty[activeSuggestion.combo.id] = (comboQty[activeSuggestion.combo.id] || 0) + activeSuggestion.count;
  renderAll();
}

function setProdQty(id, val){ prodQty[id] = Math.max(0, Math.min(999, isNaN(val) ? 0 : val)); renderAll(); }
function setComboQty(id, val){ comboQty[id] = Math.max(0, Math.min(50, isNaN(val) ? 0 : val)); renderAll(); }
function resetAll(){ for(const k of Object.keys(prodQty)) prodQty[k]=0; for(const k of Object.keys(comboQty)) comboQty[k]=0; renderAll(); }

function renderProducts(){
  const el = document.getElementById('product-list');
  el.innerHTML = PRODUCTS.map(p => {
    const q = prodQty[p.id] || 0;
    const activeTier = q > 0 && q <= p.max_online_qty ? resolveTier(p.tiers, q) : p.tiers[0];
    const themeCls = 'theme-' + (p.accent_theme || 'blue');
    const tiersHtml = p.tiers.map(t => {
      const isAct = q > 0 && q <= p.max_online_qty && activeTier && activeTier.min_qty === t.min_qty;
      return `<button type="button" class="tier-btn ${isAct ? 'active' : ''}" onclick="setProdQty('${escHtml(p.id)}', ${t.min_qty})">
        <div class="t-top">${escHtml(t.pack_label || (t.min_qty + ' Pc'))}</div>
        <div class="t-rate">${formatINR(t.incl_gst_rate)}/pc</div>
        <div class="t-base">Base ${formatINR(t.base_rate)}</div>
      </button>`;
    }).join('');
    return `<div class="card">
      <div class="prod-top ${themeCls}">
        <strong class="num">${escHtml(p.sku)}</strong>
        <span>MRP ${formatINR(parseFloat(p.mrp))} · ${escHtml(p.expiry_note)} · ${parseFloat(p.gst_rate_pct)}% GST incl.</span>
      </div>
      <div class="prod-body">
        <div class="prod-row">
          <div class="prod-left">
            <div class="prod-thumb"><img src="${escHtml(p.image_path || 'assets/b-hex.jpg')}" alt="${escHtml(p.name)}" /></div>
            <div>
              <h3 class="prod-name">${escHtml(p.name)}</h3>
              <p class="prod-desc">${escHtml(p.description)}</p>
            </div>
          </div>
          <div class="prod-ctrl">
            <div class="rate-label">${q > 0 && q <= p.max_online_qty ? 'Applied rate (incl. GST)' : 'Starting rate (incl. GST)'}</div>
            <div class="rate-val">${activeTier ? formatINR(activeTier.incl_gst_rate) : '—'} <span style="font-size:12px;font-weight:500;color:#64748B;">/ pc</span></div>
            <div class="stepper">
              <button type="button" class="step-btn" aria-label="Decrease ${escHtml(p.name)}" onclick="setProdQty('${escHtml(p.id)}', ${q - 1})">−</button>
              <input type="number" class="qty-box" min="0" max="999" value="${q}" aria-label="Quantity for ${escHtml(p.name)}" onchange="setProdQty('${escHtml(p.id)}', parseInt(this.value || '0', 10))" />
              <button type="button" class="step-btn" aria-label="Increase ${escHtml(p.name)}" onclick="setProdQty('${escHtml(p.id)}', ${q + 1})">+</button>
            </div>
          </div>
        </div>
        ${p.tiers.length ? `<div class="tiers-wrap">
          <div class="tiers-hdr"><span>Quick Pack Tier Select (1–${p.max_online_qty} pcs)</span><span>Intermediate qty uses lower pack rate</span></div>
          <div class="tiers-grid">${tiersHtml}</div>
        </div>` : ''}
        ${q > p.max_online_qty ? `<div class="quote-banner">Quantity above ${p.max_online_qty} pcs — this item will be sent as a Bulk Quotation Request on WhatsApp.</div>` : ''}
      </div>
    </div>`;
  }).join('');
}

function renderCombos(){
  const groups = [
    { expId: 'b-hex', title: 'B-HEX® Pupil Expander', sub: '+ B-HEX 23G Forceps', theme: 'theme-blue' },
    { expId: 'b-hex-2', title: 'B-HEX® Pupil Expander 2.0', sub: '+ B-HEX 23G Forceps', theme: 'theme-lime' },
    { expId: 'b-octa', title: 'B-OCTA® 8.00 Pupil Expander', sub: '+ B-HEX 23G Forceps', theme: 'theme-terracotta' },
  ];
  const extraExpIds = [...new Set(COMBOS.map(c => c.expander_product_id))].filter(id => !groups.some(g => g.expId === id));
  for(const eid of extraExpIds){
    const ep = prodById[eid];
    groups.push({ expId: eid, title: ep ? ep.name : eid, sub: '+ B-HEX 23G Forceps', theme: 'theme-slate' });
  }

  document.getElementById('combo-columns').innerHTML = groups.map(g => {
    const items = COMBOS.filter(c => c.expander_product_id === g.expId);
    if(!items.length) return '';
    return `<div class="combo-col">
      <div class="combo-col-hdr ${g.theme}">
        <div class="combo-col-title">${escHtml(g.title)}</div>
        <div class="combo-col-sub">${escHtml(g.sub)}</div>
      </div>
      ${items.map(c => {
        const q = comboQty[c.id] || 0;
        const sav = comboSavingsVsIndividual(c);
        return `<div class="combo-item">
          <div>
            <div class="combo-label">${c.expander_qty} Expanders + ${c.forceps_qty} Forceps</div>
            <div class="combo-price-row">
              <span class="combo-price">${formatINR(parseFloat(c.combo_price_incl_gst))}</span>
              ${sav > 0 ? `<span class="combo-save">Save ${formatINR(sav)}</span>` : ''}
            </div>
          </div>
          <div class="combo-stepper">
            <button type="button" class="step-btn" onclick="setComboQty('${escHtml(c.id)}', ${q - 1})">−</button>
            <input type="number" class="qty-box" min="0" max="50" value="${q}" onchange="setComboQty('${escHtml(c.id)}', parseInt(this.value || '0', 10))" />
            <button type="button" class="step-btn" onclick="setComboQty('${escHtml(c.id)}', ${q + 1})">+</button>
          </div>
        </div>`;
      }).join('')}
    </div>`;
  }).join('');
}

function renderSummary(){
  let base = 0, gst = 0, grand = 0, totalMrp = 0, expUnits = 0, frcUnits = 0;
  const lines = [];

  for(const p of PRODUCTS){
    const q = prodQty[p.id] || 0;
    if(!q) continue;
    if(p.category === 'expander') expUnits += q;
    if(p.category === 'forceps') frcUnits += q;
    if(q > p.max_online_qty){
      lines.push(`<div class="sum-line"><span>${escHtml(p.name)} × ${q}</span><strong style="color:#B45309;">Quotation</strong></div>`);
      continue;
    }
    const t = resolveTier(p.tiers, q);
    const lGrand = Math.round(t.incl_gst_rate * q * 100) / 100;
    const lBase = Math.round(t.base_rate * q * 100) / 100;
    const lGst = Math.round((lGrand - lBase) * 100) / 100;
    base += lBase; gst += lGst; grand += lGrand; totalMrp += parseFloat(p.mrp) * q;
    lines.push(`<div class="sum-line"><span>${escHtml(p.short_name)} × ${q} <small style="color:#64748B;">(${t.min_qty}+ tier @ ${formatINR(t.incl_gst_rate)})</small></span><strong class="num">${formatINR(lGrand)}</strong></div>`);
  }

  for(const c of COMBOS){
    const q = comboQty[c.id] || 0;
    if(!q) continue;
    expUnits += q * parseInt(c.expander_qty, 10);
    frcUnits += q * parseInt(c.forceps_qty, 10);
    const lGrand = Math.round(parseFloat(c.combo_price_incl_gst) * q * 100) / 100;
    const exp = prodById[c.expander_product_id];
    const pct = exp ? parseFloat(exp.gst_rate_pct) : 5;
    const lBase = Math.round((lGrand / (1 + pct / 100)) * 100) / 100;
    const lGst = Math.round((lGrand - lBase) * 100) / 100;
    base += lBase; gst += lGst; grand += lGrand; totalMrp += parseFloat(c.mrp_total) * q;
    lines.push(`<div class="sum-line"><span>${escHtml(c.name)} × ${q}</span><strong class="num">${formatINR(lGrand)}</strong></div>`);
  }

  activeSuggestion = findBestComboSuggestion();
  const optBox = document.getElementById('combo-opt-box');
  if(activeSuggestion){
    optBox.style.display = 'block';
    optBox.innerHTML = `<div><strong>Save ${formatINR(activeSuggestion.savings)} with Combo Pack!</strong><br>Switch to ${activeSuggestion.count} × ${escHtml(activeSuggestion.combo.name)} instead of buying separately.</div><button type="button" onclick="applySuggestion()">Apply Combo &amp; Save ${formatINR(activeSuggestion.savings)}</button>`;
  } else {
    optBox.style.display = 'none';
  }

  document.getElementById('unit-counts').textContent = `${expUnits} Expanders · ${frcUnits} Forceps`;
  document.getElementById('summary-lines').innerHTML = lines.length
    ? lines.join('')
    : '<div style="padding:14px;background:#F8FAFC;border-radius:10px;text-align:center;font-size:12.5px;color:#64748B;">Select pupil expanders, forceps, or combo packs to see itemized rates and GST breakdown.</div>';
  document.getElementById('sum-base').textContent = formatINR(base);
  document.getElementById('sum-gst').textContent = formatINR(gst);
  document.getElementById('sum-grand').textContent = formatINR(grand);

  const mrpSav = Math.round((totalMrp - grand) * 100) / 100;
  const savRow = document.getElementById('sum-mrp-savings-row');
  if(mrpSav > 0.5 && grand > 0){
    savRow.style.display = 'flex';
    document.getElementById('sum-mrp-savings').textContent = '−' + formatINR(mrpSav);
  } else {
    savRow.style.display = 'none';
  }

  const mc = document.getElementById('mob-counts');
  const mt = document.getElementById('mob-total');
  if(mc) mc.textContent = `${expUnits} Exp · ${frcUnits} Frc · Free Shipping`;
  if(mt) mt.textContent = formatINR(grand);
}

function renderAll(){ renderProducts(); renderCombos(); renderSummary(); }
renderAll();

function toggleRateCard(){
  const box = document.getElementById('rate-card-img');
  const btn = document.getElementById('toggle-rate-btn');
  const show = box.style.display === 'none';
  box.style.display = show ? 'block' : 'none';
  btn.textContent = show ? 'Hide Rate Sheet' : 'View Official Rate Sheet';
}

function openResource(type){
  const modal = document.getElementById('resource-modal');
  const title = document.getElementById('res-modal-title');
  const sub = document.getElementById('res-modal-sub');
  const link = document.getElementById('res-modal-link');
  const body = document.getElementById('res-modal-body');

  if(type === 'catalogue'){
    title.textContent = 'Product Catalogue — B-HEX, B-HEX 2.0, B-OCTA & B-HEX 23G Forceps';
    sub.textContent = 'Official Med Invent Devices Pvt. Ltd. Product Brochure (PDF)';
    link.href = 'assets/catalogue.pdf';
    link.textContent = 'Open / Download PDF';
    body.innerHTML = '<iframe src="assets/catalogue.pdf" title="Med Invent Devices Product Catalogue"></iframe>';
  } else if(type === 'ready-reckoner'){
    title.textContent = 'Ready Reckoner — Which Pupil Expander to Order?';
    sub.textContent = 'Clinical selection guide for PHACO, MSICS, Elastic & Rigid Pupils';
    link.href = 'assets/ready-reckoner.jpg';
    link.textContent = 'Open Full Image';
    body.innerHTML = '<img src="assets/ready-reckoner.jpg" alt="Ready Reckoner" />';
  } else {
    title.textContent = 'Stocking Guide — Wondering Which Pupil Expander to Stock?';
    sub.textContent = 'Choices simplified for PHACO ONLY, MSICS ONLY & PHACO + MSICS surgeons';
    link.href = 'assets/stocking-guide.jpg';
    link.textContent = 'Open Full Image';
    body.innerHTML = '<img src="assets/stocking-guide.jpg" alt="Stocking Guide" />';
  }
  modal.classList.add('open');
}
function closeResource(){ document.getElementById('resource-modal').classList.remove('open'); }

function updateExternalMailLinks(){
  const f = document.getElementById('enquiry-form');
  const sub = f.subject.value || 'Enquiry — Med Invent Devices';
  const body = [f.message.value, f.senderName.value ? 'Name: ' + f.senderName.value : '', f.senderPhone.value ? 'Phone: ' + f.senderPhone.value : ''].filter(Boolean).join('\n');
  document.getElementById('enq-mailto-btn').href = 'mailto:' + encodeURIComponent(SUPPORT_EMAIL) + '?subject=' + encodeURIComponent(sub) + '&body=' + encodeURIComponent(body);
  document.getElementById('enq-gmail-btn').href = 'https://mail.google.com/mail/?view=cm&fs=1&to=' + encodeURIComponent(SUPPORT_EMAIL) + '&su=' + encodeURIComponent(sub) + '&body=' + encodeURIComponent(body);
}
function openEmailModal(){ updateExternalMailLinks(); document.getElementById('email-modal').classList.add('open'); }
function closeEmailModal(){ document.getElementById('email-modal').classList.remove('open'); }

document.getElementById('enquiry-form').addEventListener('input', updateExternalMailLinks);
document.getElementById('enquiry-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const f = ev.target;
  const err = document.getElementById('enq-error');
  const ok = document.getElementById('enq-success');
  const btn = document.getElementById('enq-submit-btn');
  err.textContent = ''; ok.style.display = 'none'; btn.disabled = true;
  try {
    const res = await fetch('api/send_enquiry.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        csrfToken: CSRF_TOKEN,
        senderName: f.senderName.value,
        senderEmail: f.senderEmail.value,
        senderPhone: f.senderPhone.value,
        subject: f.subject.value,
        message: f.message.value
      })
    });
    const data = await res.json();
    if(!res.ok){
      const firstField = data.fieldErrors ? Object.values(data.fieldErrors)[0] : '';
      err.textContent = firstField || data.error || 'Please check your inputs.';
      return;
    }
    ok.textContent = `Message sent to Med Invent Devices Office (Ref: ${data.referenceCode}).`;
    ok.style.display = 'block';
    f.message.value = '';
  } catch {
    err.textContent = 'Network error. You can also use Open Mail App or Compose in Gmail.';
  } finally {
    btn.disabled = false;
  }
});

document.getElementById('order-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const errEl = document.getElementById('form-error');
  const btn = document.getElementById('submit-btn');
  errEl.textContent = ''; btn.disabled = true;
  try {
    const fd = new FormData(ev.target);
    const customer = Object.fromEntries(fd.entries());
    const res = await fetch('api/submit_order.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ csrfToken: CSRF_TOKEN, customer, productQuantities: prodQty, comboQuantities: comboQty })
    });
    const data = await res.json();
    if(!res.ok){
      const firstErr = data.fieldErrors ? Object.values(data.fieldErrors)[0] : '';
      errEl.textContent = firstErr || data.error || 'Please check required fields.';
      return;
    }
    document.getElementById('res-order-no').textContent = data.orderNumber;
    document.getElementById('wa-open-link').href = data.whatsappUrl;
    document.getElementById('order-success').style.display = 'block';
    document.getElementById('order-success').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  } catch {
    errEl.textContent = 'Unable to submit order right now. Please check your connection.';
  } finally {
    btn.disabled = false;
  }
});
</script>
<?php endif; ?>
</body>
</html>
