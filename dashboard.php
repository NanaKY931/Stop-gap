<?php
session_start();
require_once __DIR__ . '/config/db.php';
if (!isset($_SESSION['user_id'])) { header('Location: ' . BASE_URL . '/index.php'); exit(); }

$page_title = 'Dashboard';
$active_nav = 'dashboard';
$role = $_SESSION['role'];

// ——— KPI Queries ———
// Total patients
$total_patients = $pdo->query("SELECT COUNT(*) FROM patients")->fetchColumn();

// Today's new patients
$today_patients = $pdo->query("SELECT COUNT(*) FROM patients WHERE DATE(created_at) = CURDATE()")->fetchColumn();

// Active prescriptions (forwarded or partially_fulfilled)
$active_prescriptions = $pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status IN ('forwarded','acknowledged','partially_fulfilled')")->fetchColumn();

// Pending record transfers for this user
$pending_transfers = $pdo->prepare("SELECT COUNT(*) FROM record_transfers WHERE to_user_id = ? AND status = 'pending'");
$pending_transfers->execute([$_SESSION['user_id']]);
$pending_transfers = (int)$pending_transfers->fetchColumn();

// Outstanding invoices (admin)
$outstanding = $pdo->query("SELECT COALESCE(SUM(balance_due),0) FROM invoices WHERE status IN ('issued','partially_paid','overdue')")->fetchColumn();

// Recent patients (last 8)
$recent_patients = $pdo->query("
    SELECT p.*, d.name AS dept_name, cc.name AS condition_name
    FROM patients p
    LEFT JOIN departments d ON p.department_id = d.id
    LEFT JOIN conditions_catalog cc ON p.primary_condition_id = cc.id
    ORDER BY p.created_at DESC
    LIMIT 8
")->fetchAll();

// Pending prescriptions for pharmacist view
$pending_prescriptions = [];
if ($role === 'pharmacist') {
    $stmt = $pdo->prepare("
        SELECT pr.*, p.first_name, p.last_name, p.patient_id AS pid,
               u.first_name AS doc_first, u.last_name AS doc_last
        FROM prescriptions pr
        JOIN patients p ON pr.patient_id = p.id
        JOIN users u ON pr.prescribed_by = u.id
        WHERE pr.forwarded_to = ? AND pr.status IN ('forwarded','acknowledged','partially_fulfilled')
        ORDER BY pr.forwarded_at DESC
        LIMIT 6
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $pending_prescriptions = $stmt->fetchAll();
}

// Doctor's recent records
$my_records = [];
if ($role === 'doctor') {
    $stmt = $pdo->prepare("
        SELECT mr.*, p.first_name, p.last_name, p.patient_id AS pid
        FROM medical_records mr
        JOIN patients p ON mr.patient_id = p.id
        WHERE mr.created_by = ?
        ORDER BY mr.created_at DESC
        LIMIT 6
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $my_records = $stmt->fetchAll();
}

// Activity log (last 10)
$activity = $pdo->query("
    SELECT al.*, u.first_name, u.last_name
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    ORDER BY al.created_at DESC
    LIMIT 10
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<style>
.welcome-banner {
  background: linear-gradient(135deg, rgba(0,212,170,0.12) 0%, rgba(79,142,247,0.08) 100%);
  border: 1px solid rgba(0,212,170,0.2);
  border-radius: var(--radius-xl);
  padding: var(--space-xl) var(--space-2xl);
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: var(--space-xl);
  gap: var(--space-lg);
}

.welcome-text h2 {
  font-size: 22px;
  font-weight: 800;
  margin-bottom: 4px;
}

.welcome-text p { font-size: 14px; color: var(--txt-secondary); }

.welcome-time {
  font-size: 13px;
  color: var(--txt-muted);
  text-align: right;
}

.welcome-time .time-val {
  font-size: 28px;
  font-weight: 800;
  color: var(--clr-primary);
  font-family: var(--font-mono);
  display: block;
  line-height: 1;
}

.dash-grid {
  display: grid;
  grid-template-columns: 2fr 1fr;
  gap: var(--space-xl);
  margin-top: var(--space-xl);
}

@media (max-width: 1100px) { .dash-grid { grid-template-columns: 1fr; } }

.section-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--txt-primary);
  margin-bottom: var(--space-md);
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.section-title a { font-size: 12px; font-weight: 500; color: var(--clr-primary); }

.transfer-card {
  background: var(--clr-warning-dim);
  border: 1px solid rgba(245,158,11,0.3);
  border-radius: var(--radius-lg);
  padding: var(--space-lg);
  display: flex;
  align-items: center;
  gap: var(--space-md);
  margin-bottom: var(--space-md);
  animation: pulse-border 2s ease infinite;
}

@keyframes pulse-border {
  0%, 100% { border-color: rgba(245,158,11,0.3); }
  50% { border-color: rgba(245,158,11,0.7); }
}

.activity-item {
  display: flex;
  align-items: flex-start;
  gap: var(--space-md);
  padding: var(--space-md) 0;
  border-bottom: 1px solid var(--clr-border);
  font-size: 13px;
}

.activity-item:last-child { border-bottom: none; }

.activity-dot {
  width: 8px; height: 8px;
  border-radius: 50%;
  background: var(--clr-primary);
  margin-top: 5px;
  flex-shrink: 0;
}

.activity-time { font-size: 11px; color: var(--txt-muted); white-space: nowrap; }

.quick-actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--space-md);
  margin-bottom: var(--space-xl);
}

.quick-action-btn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--space-sm);
  padding: var(--space-lg) var(--space-md);
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--radius-lg);
  color: var(--txt-secondary);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all var(--transition-fast);
  text-decoration: none;
}

.quick-action-btn i { font-size: 22px; }
.quick-action-btn:hover { background: var(--clr-primary-dim); border-color: var(--clr-primary); color: var(--clr-primary); }

.notif-item {
  padding: var(--space-md);
  border-radius: var(--radius-md);
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  margin-bottom: var(--space-sm);
  font-size: 13px;
  transition: all var(--transition-fast);
}
.notif-item:hover { border-color: var(--clr-border-2); background: var(--clr-surface-2); }
.notif-item .notif-title { font-weight: 600; color: var(--txt-primary); margin-bottom: 2px; }
.notif-item .notif-sub { color: var(--txt-muted); font-size: 12px; }
</style>

<!-- Welcome Banner -->
<div class="welcome-banner">
  <div class="welcome-text">
    <h2>Good <?php
      $h = (int)date('H');
      echo $h < 12 ? 'morning' : ($h < 17 ? 'afternoon' : 'evening');
    ?>, <?= htmlspecialchars($_SESSION['first_name']) ?> 👋</h2>
    <p>
      <?php if ($role === 'doctor'): ?>
        You have <strong><?= $pending_transfers ?></strong> pending record transfer(s) today.
      <?php elseif ($role === 'pharmacist'): ?>
        You have <strong><?= count($pending_prescriptions) ?></strong> prescription(s) awaiting dispensing.
      <?php elseif ($role === 'admin'): ?>
        Outstanding balance: <strong>GHS <?= number_format($outstanding, 2) ?></strong>
      <?php else: ?>
        Welcome to your Stop-gap portal. Stay on top of patient care.
      <?php endif; ?>
    </p>
  </div>
  <div class="welcome-time">
    <span class="time-val" id="live-clock">--:--</span>
    <span id="live-date"></span>
  </div>
</div>

<?php if ($pending_transfers > 0): ?>
<div class="transfer-card">
  <i class="fa-solid fa-arrow-right-arrow-left" style="color:var(--clr-warning);font-size:22px"></i>
  <div>
    <strong><?= $pending_transfers ?> pending record transfer(s)</strong> awaiting your acknowledgement.
  </div>
  <a href="/website/New folder/modules/records/list.php?filter=transfers" class="btn btn-sm" style="margin-left:auto;background:var(--clr-warning-dim);color:var(--clr-warning);border:1px solid rgba(245,158,11,0.3)">
    View Now <i class="fa-solid fa-chevron-right"></i>
  </a>
</div>
<?php endif; ?>

<!-- KPI Stats -->
<div class="stat-grid">
  <div class="stat-card glass-card teal">
    <div class="stat-icon teal"><i class="fa-solid fa-hospital-user"></i></div>
    <div class="stat-value"><?= number_format($total_patients) ?></div>
    <div class="stat-label">Total Patients</div>
    <div class="stat-change up"><i class="fa-solid fa-arrow-trend-up"></i> +<?= $today_patients ?> today</div>
  </div>

  <div class="stat-card glass-card blue">
    <div class="stat-icon blue"><i class="fa-solid fa-prescription-bottle-medical"></i></div>
    <div class="stat-value"><?= $active_prescriptions ?></div>
    <div class="stat-label">Active Prescriptions</div>
    <div class="stat-change up"><i class="fa-solid fa-clock"></i> Pending dispensing</div>
  </div>

  <div class="stat-card glass-card amber">
    <div class="stat-icon amber"><i class="fa-solid fa-arrow-right-arrow-left"></i></div>
    <div class="stat-value"><?= $pending_transfers ?></div>
    <div class="stat-label">Pending Transfers</div>
    <div class="stat-change <?= $pending_transfers > 0 ? 'down' : 'up' ?>">
      <i class="fa-solid fa-<?= $pending_transfers > 0 ? 'triangle-exclamation' : 'check' ?>"></i>
      <?= $pending_transfers > 0 ? 'Needs attention' : 'All clear' ?>
    </div>
  </div>

  <?php if ($role === 'admin'): ?>
  <div class="stat-card glass-card green">
    <div class="stat-icon green"><i class="fa-solid fa-file-invoice-dollar"></i></div>
    <div class="stat-value">GHS <?= number_format($outstanding, 0) ?></div>
    <div class="stat-label">Outstanding Balance</div>
    <div class="stat-change down"><i class="fa-solid fa-exclamation-circle"></i> Receivables</div>
  </div>
  <?php endif; ?>
</div>

<!-- Main Dashboard Grid -->
<div class="dash-grid">

  <!-- LEFT COLUMN -->
  <div>
    <!-- Quick Actions -->
    <div class="section-title">Quick Actions</div>
    <div class="quick-actions mb-xl">
      <?php if (has_role(['doctor','admin'])): ?>
      <a href="/website/New folder/modules/patients/add.php" class="quick-action-btn">
        <i class="fa-solid fa-user-plus"></i> Register Patient
      </a>
      <a href="/website/New folder/modules/records/create.php" class="quick-action-btn">
        <i class="fa-solid fa-file-circle-plus"></i> New Record
      </a>
      <a href="/website/New folder/modules/prescriptions/create.php" class="quick-action-btn">
        <i class="fa-solid fa-prescription"></i> Write Prescription
      </a>
      <?php endif; ?>
      <?php if (has_role(['admin'])): ?>
      <a href="/website/New folder/modules/accounting/billing.php" class="quick-action-btn">
        <i class="fa-solid fa-file-invoice"></i> Create Invoice
      </a>
      <?php endif; ?>
      <?php if (has_role(['pharmacist'])): ?>
      <a href="/website/New folder/modules/prescriptions/list.php" class="quick-action-btn">
        <i class="fa-solid fa-pills"></i> Dispense Rx
      </a>
      <a href="/website/New folder/modules/accounting/inventory.php" class="quick-action-btn">
        <i class="fa-solid fa-boxes-stacked"></i> Inventory
      </a>
      <?php endif; ?>
      <a href="/website/New folder/modules/patients/list.php" class="quick-action-btn">
        <i class="fa-solid fa-magnifying-glass"></i> Find Patient
      </a>
      <a href="/website/New folder/modules/records/list.php" class="quick-action-btn">
        <i class="fa-solid fa-folder-open"></i> All Records
      </a>
    </div>

    <!-- Recent Patients -->
    <div class="section-title">
      Recent Patients
      <a href="/website/New folder/modules/patients/list.php">View all <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="glass-card" style="overflow:hidden">
      <div class="table-wrapper" style="border:none;border-radius:0">
        <table class="data-table">
          <thead>
            <tr>
              <th>Patient ID</th>
              <th>Name</th>
              <th>Department</th>
              <th>Condition</th>
              <th>Registered</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($recent_patients)): ?>
            <tr><td colspan="6" style="text-align:center;padding:32px;color:var(--txt-muted)">No patients registered yet</td></tr>
            <?php else: foreach ($recent_patients as $pt): ?>
            <tr>
              <td><span class="patient-id-pill"><?= htmlspecialchars($pt['patient_id']) ?></span></td>
              <td>
                <strong><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></strong>
                <div class="cell-muted"><?= htmlspecialchars($pt['gender']) ?> • <?= date('Y') - date('Y', strtotime($pt['date_of_birth'])) ?>y</div>
              </td>
              <td><?= htmlspecialchars($pt['dept_name'] ?? '—') ?></td>
              <td><?= htmlspecialchars($pt['condition_name'] ?? '—') ?></td>
              <td><span class="text-muted text-sm"><?= date('M d', strtotime($pt['created_at'])) ?></span></td>
              <td>
                <a href="/website/New folder/modules/patients/view.php?id=<?= $pt['id'] ?>" class="btn btn-ghost btn-sm">
                  <i class="fa-solid fa-eye"></i>
                </a>
              </td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pharmacist: Pending Prescriptions -->
    <?php if ($role === 'pharmacist' && !empty($pending_prescriptions)): ?>
    <div class="section-title mt-xl">
      Prescriptions To Dispense
      <a href="/website/New folder/modules/prescriptions/list.php">View all <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="glass-card" style="overflow:hidden">
      <div class="table-wrapper" style="border:none;border-radius:0">
        <table class="data-table">
          <thead>
            <tr><th>Ref</th><th>Patient</th><th>Doctor</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($pending_prescriptions as $rx): ?>
            <tr>
              <td class="font-mono text-sm"><?= htmlspecialchars($rx['prescription_ref']) ?></td>
              <td>
                <strong><?= htmlspecialchars($rx['first_name'] . ' ' . $rx['last_name']) ?></strong>
                <div class="cell-muted"><?= htmlspecialchars($rx['pid']) ?></div>
              </td>
              <td>Dr. <?= htmlspecialchars($rx['doc_first'] . ' ' . $rx['doc_last']) ?></td>
              <td>
                <span class="badge badge-warning"><?= ucfirst(str_replace('_',' ',$rx['status'])) ?></span>
              </td>
              <td>
                <a href="/website/New folder/modules/prescriptions/fulfill.php?id=<?= $rx['id'] ?>" class="btn btn-primary btn-sm">
                  Dispense
                </a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <!-- Doctor: My Recent Records -->
    <?php if ($role === 'doctor' && !empty($my_records)): ?>
    <div class="section-title mt-xl">
      My Recent Records
      <a href="/website/New folder/modules/records/list.php">View all <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="glass-card" style="overflow:hidden">
      <div class="table-wrapper" style="border:none;border-radius:0">
        <table class="data-table">
          <thead>
            <tr><th>Patient</th><th>Title</th><th>Status</th><th>Date</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($my_records as $rec): ?>
            <tr>
              <td>
                <strong><?= htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']) ?></strong>
                <div class="cell-muted"><?= htmlspecialchars($rec['pid']) ?></div>
              </td>
              <td><?= htmlspecialchars($rec['title']) ?></td>
              <td>
                <?php $sc = ['draft'=>'muted','finalized'=>'success','transferred'=>'info','archived'=>'warning'][$rec['status']] ?? 'muted'; ?>
                <span class="badge badge-<?= $sc ?>"><?= ucfirst($rec['status']) ?></span>
              </td>
              <td class="text-sm text-muted"><?= date('M d', strtotime($rec['created_at'])) ?></td>
              <td>
                <a href="/website/New folder/modules/records/create.php?id=<?= $rec['id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- RIGHT COLUMN -->
  <div>
    <!-- Activity Feed -->
    <div class="section-title">Recent Activity</div>
    <div class="glass-card" style="padding:var(--space-lg)">
      <?php if (empty($activity)): ?>
        <div style="text-align:center;color:var(--txt-muted);padding:var(--space-xl) 0;font-size:13px">No activity yet.</div>
      <?php else: foreach ($activity as $act): ?>
      <div class="activity-item">
        <div class="activity-dot"></div>
        <div style="flex:1;min-width:0">
          <div style="color:var(--txt-primary);font-weight:500">
            <?= htmlspecialchars($act['first_name'] ?? 'System') ?>
            <span style="color:var(--txt-muted);font-weight:400"> — <?= htmlspecialchars($act['description'] ?? $act['action']) ?></span>
          </div>
          <div class="activity-time"><?= date('M d, H:i', strtotime($act['created_at'])) ?></div>
        </div>
      </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

</div><!-- /.dash-grid -->

<script>
// Live clock
function updateClock() {
  const now = new Date();
  document.getElementById('live-clock').textContent = now.toLocaleTimeString('en-US', {hour:'2-digit',minute:'2-digit'});
  document.getElementById('live-date').textContent = now.toLocaleDateString('en-US', {weekday:'long', month:'short', day:'numeric'});
}
updateClock();
setInterval(updateClock, 1000);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
