<?php
// includes/header.php
// Requires: $pdo, $page_title (optional), $active_nav (optional)
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($pdo)) { require_once __DIR__ . '/../config/db.php'; }

// Fetch unread notification count for pharmacists
$notif_count = 0;
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'pharmacist') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM prescription_notifications WHERE notified_user_id = ? AND is_read = 0");
    $stmt->execute([$_SESSION['user_id']]);
    $notif_count = (int)$stmt->fetchColumn();
}

// Generic unread count (all roles — record transfers)
$transfer_count = 0;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM record_transfers WHERE to_user_id = ? AND status = 'pending'");
    $stmt->execute([$_SESSION['user_id']]);
    $transfer_count = (int)$stmt->fetchColumn();
}

$total_alerts = $notif_count + $transfer_count;
$user_initials = strtoupper(substr($_SESSION['first_name'] ?? 'U', 0, 1) . substr($_SESSION['last_name'] ?? '', 0, 1));
$page_title = $page_title ?? 'Dashboard';
$active_nav = $active_nav ?? '';
$role = $_SESSION['role'] ?? 'guest';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Stop-gap — Secure healthcare patient record and prescription management system.">
  <title><?= htmlspecialchars($page_title) ?> — Stop-gap</title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/main.css?v=<?= time() ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <script>
    if (localStorage.getItem('theme') === 'light') {
      document.documentElement.removeAttribute('data-theme');
    } else {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  </script>
</head>
<body>
<div class="app-shell">

  <!-- SIDEBAR -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
      <div style="display:flex;align-items:center;gap:var(--space-md)">
        <div class="sidebar-logo-icon">⚕</div>
        <div class="sidebar-logo-text"><span>Stop</span>-gap</div>
      </div>
      <button id="sidebar-close" class="mobile-close-btn" aria-label="Close Sidebar"><i class="fa-solid fa-xmark"></i></button>
    </div>

    <nav class="sidebar-nav">
      <!-- Core -->
      <div class="nav-section-label">Core</div>
      <a href="<?= BASE_URL ?>/dashboard.php" class="nav-item <?= $active_nav === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-gauge-high"></i></span> Dashboard
      </a>
      <?php if (has_role(['doctor','nurse','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/patients/list.php" class="nav-item <?= $active_nav === 'patients' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-hospital-user"></i></span> Patients
      </a>
      <?php endif; ?>
      <?php if (has_role(['doctor','nurse','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/records/list.php" class="nav-item <?= $active_nav === 'records' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-file-medical"></i></span> Medical Records
        <?php if ($transfer_count > 0): ?>
          <span class="nav-badge"><?= $transfer_count ?></span>
        <?php endif; ?>
      </a>
      <?php endif; ?>

      <!-- Facilities (Inpatient) -->
      <?php if (has_role(['doctor','nurse','admin'])): ?>
      <div class="nav-section-label">Facilities</div>
      <a href="<?= BASE_URL ?>/modules/inpatient/wards.php" class="nav-item <?= $active_nav === 'wards' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-bed-pulse"></i></span> Wards & Beds
      </a>
      <a href="<?= BASE_URL ?>/modules/inpatient/shifts.php" class="nav-item <?= $active_nav === 'shifts' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-user-nurse"></i></span> Nursing Shifts
      </a>
      <?php endif; ?>

      <!-- Pharmacy -->
      <div class="nav-section-label">Pharmacy</div>
      <a href="<?= BASE_URL ?>/modules/prescriptions/list.php" class="nav-item <?= $active_nav === 'prescriptions' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-prescription-bottle-medical"></i></span> Prescriptions
        <?php if ($notif_count > 0 && $role === 'pharmacist'): ?>
          <span class="nav-badge"><?= $notif_count ?></span>
        <?php endif; ?>
      </a>
      <?php if (has_role(['pharmacist','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/accounting/inventory.php" class="nav-item <?= $active_nav === 'inventory' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-boxes-stacked"></i></span> Inventory
      </a>
      <?php endif; ?>

      <!-- Accounting -->
      <?php if (has_role(['admin'])): ?>
      <div class="nav-section-label">Accounting</div>
      <a href="<?= BASE_URL ?>/modules/accounting/billing.php" class="nav-item <?= $active_nav === 'billing' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-file-invoice-dollar"></i></span> Billing
      </a>
      <a href="<?= BASE_URL ?>/modules/accounting/payments.php" class="nav-item <?= $active_nav === 'payments' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-money-bill-transfer"></i></span> Payments
      </a>
      <a href="<?= BASE_URL ?>/modules/accounting/payroll.php" class="nav-item <?= $active_nav === 'payroll' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-wallet"></i></span> Payroll
      </a>
      <a href="<?= BASE_URL ?>/modules/accounting/expenses.php" class="nav-item <?= $active_nav === 'expenses' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-receipt"></i></span> Expenses
      </a>
      <a href="<?= BASE_URL ?>/modules/accounting/reports.php" class="nav-item <?= $active_nav === 'reports' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-chart-line"></i></span> Reports
      </a>

      <!-- Admin -->
      <div class="nav-section-label">Administration</div>
      <a href="<?= BASE_URL ?>/modules/users/list.php" class="nav-item <?= $active_nav === 'users' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-users-gear"></i></span> Staff
      </a>
      <a href="<?= BASE_URL ?>/auth/register.php" class="nav-item <?= $active_nav === 'register_staff' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-user-plus"></i></span> Register Staff
      </a>
      <a href="<?= BASE_URL ?>/modules/admin/audit_logs.php" class="nav-item <?= $active_nav === 'audit' ? 'active' : '' ?>">
        <span class="nav-icon"><i class="fa-solid fa-shield-halved"></i></span> Audit Logs
      </a>
      <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
      <div class="sidebar-user" onclick="window.location='<?= BASE_URL ?>/auth/profile.php'">
        <div class="user-avatar"><?= $user_initials ?></div>
        <div class="user-info">
          <div class="user-name"><?= htmlspecialchars(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? '')) ?></div>
          <div class="user-role"><?= ucfirst($role) ?></div>
        </div>
        <a href="<?= BASE_URL ?>/auth/logout.php" title="Logout" style="color:var(--txt-muted);padding:4px" onclick="event.stopPropagation()"><i class="fa-solid fa-right-from-bracket"></i></a>
      </div>
    </div>
  </aside>

  <!-- MAIN CONTENT -->
  <div class="main-content">
    <!-- TOPBAR -->
    <header class="topbar">
      <button class="topbar-btn" id="sidebar-toggle" style="display:none" aria-label="Toggle Sidebar">
        <i class="fa-solid fa-bars"></i>
      </button>

      <div>
        <div class="topbar-title"><?= htmlspecialchars($page_title) ?></div>
      </div>

      <div class="topbar-spacer"></div>

      <!-- Search -->
      <div class="topbar-search">
        <i class="fa-solid fa-magnifying-glass search-icon"></i>
        <input type="search" id="global-search" placeholder="Search patients, records..." autocomplete="off">
      </div>

      <button class="theme-toggle" id="theme-toggle-btn" title="Toggle Light/Dark Mode" aria-label="Toggle Theme">
        <i class="fa-solid fa-moon icon-moon"></i>
        <i class="fa-solid fa-sun icon-sun"></i>
      </button>

      <!-- Notifications -->
      <button class="topbar-btn" id="notif-btn" title="Notifications" aria-label="Notifications" onclick="window.location='<?= BASE_URL ?>/modules/prescriptions/list.php'">
        <i class="fa-solid fa-bell"></i>
        <?php if ($total_alerts > 0): ?>
          <span class="topbar-notif-dot"></span>
        <?php endif; ?>
      </button>

      <!-- Quick Add -->
      <?php if (has_role(['doctor','admin'])): ?>
      <a href="<?= BASE_URL ?>/modules/patients/add.php" class="btn btn-primary btn-sm">
        <i class="fa-solid fa-plus"></i> New Patient
      </a>
      <?php endif; ?>
    </header>

    <div class="page-body">
